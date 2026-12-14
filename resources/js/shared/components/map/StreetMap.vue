<script setup lang="ts">
import { mdiClose, mdiFormatListBulleted } from '@mdi/js';
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { INDONESIA_BOUNDS, isInIndonesia } from '@/shared/utils/geo';
import { formatCoordinate } from '@/shared/utils/format';
import { googleRoadmap } from './googleTiles';

// Street map (OpenStreetMap, or satellite) with coloured points, a legend that filters
// them (a panel rising over the bottom of the map) and room for your own filters (top-right), e.g.
//   <StreetMap
//       :points="[{ id: '330101', name: 'Budi', lat: -7.80, lng: 110.36, layer: 'sk' }]"
//       :legend="[
//           { key: 'modul', label: 'Modul', items: [{ key: 'sk', label: 'SK', color: '#257de0' }, ...] },
//           { key: 'status', label: 'Status', toggleItems: false, items: [...] },
//       ]"
//       v-model:hidden-layers="hidden"
//       @point-click="(point) => open(point.id)"
//   >
//       <template #filters><FilterSelect v-model="zone" :options="zones" all-label="Pilih Zona" /></template>
//   </StreetMap>
//
// Legend: groups of layers. Each point belongs to the layer named by `point.layer` and takes
// its colour (unless the point sets its own). The group's checkbox shows/hides the whole
// group; with `toggleItems` (default true) each layer also has its own checkbox, and with
// `single: true` only one layer of the group is shown at a time (radio buttons).
// `hiddenLayers` (optional v-model) holds the keys of the hidden layers. Points without a
// layer are always shown. The legend can be closed and opened again.
//
// View: zooms to the points on load and whenever `fitKey` changes (e.g. new data); hiding
// a layer keeps the current view. The view stays inside Indonesia, unless a point lies
// outside it (often a wrong coordinate): then the whole world map is open so that point
// can still be seen. Hovering a point shows its name and coordinates.
//
// Base maps: "Jalan" is Google Maps when the server has GOOGLE_MAPS_API_KEY (googleTiles.ts),
// otherwise OpenStreetMap; "Satelit" is Esri imagery.
// Leaflet 1.9: https://leafletjs.com/reference-1.9.4.html

export interface StreetMapPoint {
    /** Your own key for the point (e.g. reff_id), handed back by `pointClick`. */
    id: string | number;
    name: string;
    lat: number;
    lng: number;
    /** Key of the legend layer the point belongs to. */
    layer?: string;
    /** Overrides the layer's colour. */
    color?: string;
}

export interface StreetMapLayer {
    key: string;
    label: string;
    color?: string;
}

export interface StreetMapLegendGroup {
    key: string;
    label: string;
    items: StreetMapLayer[];
    /** Checkbox per layer (default true); false = only the group's checkbox filters. */
    toggleItems?: boolean;
    /** Only one layer of the group visible at a time (radio buttons). */
    single?: boolean;
}

const props = withDefaults(
    defineProps<{
        points?: StreetMapPoint[];
        legend?: StreetMapLegendGroup[];
        legendTitle?: string;
        /** Change it to zoom to the points again, e.g. after new data is loaded. */
        fitKey?: string | number;
        height?: string;
    }>(),
    { points: () => [], legend: () => [], legendTitle: 'Legenda', fitKey: undefined, height: '460px' },
);

const hiddenLayers = defineModel<string[]>('hiddenLayers', { default: () => [] });

const emit = defineEmits<{ pointClick: [point: StreetMapPoint] }>();

const slots = defineSlots<{ filters?: () => unknown }>();

const DEFAULT_COLOR = '#257de0';
const INDONESIA_VIEW = L.latLngBounds(INDONESIA_BOUNDS).pad(0.1);
const WORLD_VIEW = L.latLngBounds([-85, -180], [85, 180]);

const el = ref<HTMLElement | null>(null);
const filtersBox = ref<HTMLElement | null>(null);
const legendOpen = ref(true);
let map: L.Map | null = null;
let markers: L.LayerGroup | null = null;

const layerColor = computed(() => {
    const result: Record<string, string | undefined> = {};
    for (const group of props.legend) {
        for (const item of group.items) {
            result[item.key] = item.color;
        }
    }
    return result;
});

const counts = computed(() => {
    const result: Record<string, number> = {};
    for (const point of props.points) {
        if (point.layer) {
            result[point.layer] = (result[point.layer] ?? 0) + 1;
        }
    }
    return result;
});

const isShown = (key: string) => !hiddenLayers.value.includes(key);

/** Group checkbox: checked when every layer shows, "mixed" when only some do. */
function groupState(group: StreetMapLegendGroup): 'all' | 'some' | 'none' {
    const shown = group.items.filter((item) => isShown(item.key)).length;
    return shown === group.items.length ? 'all' : shown === 0 ? 'none' : 'some';
}

function setHidden(keys: string[], hide: boolean): void {
    const rest = hiddenLayers.value.filter((key) => !keys.includes(key));
    hiddenLayers.value = hide ? [...rest, ...keys] : rest;
}

function toggleGroup(group: StreetMapLegendGroup): void {
    const keys = group.items.map((item) => item.key);
    if (group.single && groupState(group) === 'none') {
        setHidden(keys.slice(1), true); // re-show a single-choice group with its first layer
        setHidden(keys.slice(0, 1), false);
        return;
    }
    setHidden(keys, groupState(group) !== 'none');
}

function toggleItem(group: StreetMapLegendGroup, key: string): void {
    if (group.single) {
        setHidden(
            group.items.map((item) => item.key).filter((other) => other !== key),
            true,
        );
        setHidden([key], false);
        return;
    }
    setHidden([key], isShown(key));
}

function escapeHtml(text: string): string {
    return text.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
}

function drawPoints(): void {
    if (!map || !markers) {
        return;
    }
    markers.clearLayers();
    for (const point of props.points) {
        if (point.layer && !isShown(point.layer)) {
            continue;
        }
        L.circleMarker([point.lat, point.lng], {
            radius: 6,
            weight: 2,
            color: '#ffffff', // ring keeps overlapping points apart
            fillColor: point.color ?? (point.layer ? layerColor.value[point.layer] : undefined) ?? DEFAULT_COLOR,
            fillOpacity: 0.9,
        })
            .bindTooltip(`<strong>${escapeHtml(point.name)}</strong><br>${formatCoordinate(point.lat, point.lng)}`)
            .on('click', () => emit('pointClick', point))
            .addTo(markers);
    }
}

function fitToPoints(): void {
    if (!map) {
        return;
    }
    const world = props.points.some((point) => !isInIndonesia(point.lat, point.lng));
    map.setMinZoom(world ? 1 : 4);
    map.setMaxBounds(world ? WORLD_VIEW : INDONESIA_VIEW);

    if (props.points.length > 0) {
        const bounds = L.latLngBounds(props.points.map((p) => [p.lat, p.lng] as L.LatLngTuple));
        // With a point abroad, keep Indonesia in view too, so the map shows both.
        if (world) {
            bounds.extend(INDONESIA_BOUNDS);
        }
        map.fitBounds(bounds, { padding: [32, 32], maxZoom: 16 });
    } else {
        map.fitBounds(INDONESIA_BOUNDS);
    }
}

/** Swaps OpenStreetMap for Google Maps as "Jalan" when Google tiles are on. */
async function useGoogleStreets(streets: L.TileLayer, satellite: L.TileLayer, baseMaps: L.Control.Layers): Promise<void> {
    const google = await googleRoadmap();
    if (!google || !map) {
        return;
    }
    baseMaps.removeLayer(streets).removeLayer(satellite).addBaseLayer(google, 'Jalan').addBaseLayer(satellite, 'Satelit');
    if (map.hasLayer(streets)) {
        map.removeLayer(streets);
        google.addTo(map);
    }
}

onMounted(() => {
    if (!el.value) {
        return;
    }
    map = L.map(el.value, {
        preferCanvas: true, // fast with ~1000 points
        maxBounds: INDONESIA_VIEW, // widened by fitToPoints() when needed
        maxBoundsViscosity: 1,
        minZoom: 4,
    });

    // OSM tile policy: this exact URL and a visible attribution (operations.osmfoundation.org/policies/tiles).
    const streets = L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    });
    // Same imagery as the jalur maps (jalur-maps-view.blade.php).
    const satellite = L.tileLayer('https://server.arcgisonline.com/ArcGIS/rest/services/World_Imagery/MapServer/tile/{z}/{y}/{x}', {
        maxZoom: 19,
        attribution: 'Tiles &copy; Esri',
    });

    streets.addTo(map);
    // Top-right is left for the `filters` slot.
    const baseMaps = L.control.layers({ Jalan: streets, Satelit: satellite }, undefined, { position: 'bottomleft' }).addTo(map);
    void useGoogleStreets(streets, satellite, baseMaps);
    L.control.scale({ imperial: false }).addTo(map);

    // Clicks and scrolls in the filters box must not drag or zoom the map.
    if (filtersBox.value) {
        L.DomEvent.disableClickPropagation(filtersBox.value);
        L.DomEvent.disableScrollPropagation(filtersBox.value);
    }

    markers = L.layerGroup().addTo(map);
    drawPoints();
    fitToPoints();
});

watch([() => props.points, () => props.legend, hiddenLayers], drawPoints);
watch(() => props.fitKey, fitToPoints, { flush: 'post' });

onBeforeUnmount(() => {
    map?.remove();
    map = null;
    markers = null;
});
</script>

<template>
    <!-- `isolate` keeps Leaflet's own z-indexes (up to 1000) below the app's header and dialogs. -->
    <div class="relative isolate w-full overflow-hidden rounded-lg border border-gray-200" :style="{ height }">
        <div ref="el" class="absolute inset-0"></div>

        <div v-if="slots.filters" ref="filtersBox" class="absolute top-2.5 right-2.5 z-[1000] w-72 max-w-[calc(100%-4rem)]">
            <div class="rounded-lg bg-white/95 p-2 shadow-md">
                <slot name="filters" />
            </div>
        </div>

        <v-btn
            v-if="legend.length && !legendOpen"
            class="absolute! right-2.5 bottom-6 z-[1000]"
            size="small"
            color="white"
            :prepend-icon="mdiFormatListBulleted"
            @click="legendOpen = true"
        >
            {{ legendTitle }}
        </v-btn>

        <!-- The legend rises over the bottom of the map; bottom-6 keeps the map attribution visible. -->
        <Transition name="legend-up">
            <section
                v-if="legend.length && legendOpen"
                class="absolute inset-x-2.5 bottom-6 z-[1000] max-h-[65%] overflow-y-auto rounded-lg bg-white/95 shadow-lg"
                :aria-label="legendTitle"
            >
                <div class="sticky top-0 flex items-center justify-between border-b border-gray-100 bg-white px-3 py-2">
                    <h3 class="text-sm font-semibold text-gray-800">{{ legendTitle }}</h3>
                    <v-btn :icon="mdiClose" size="x-small" variant="text" :aria-label="`Tutup ${legendTitle}`" @click="legendOpen = false" />
                </div>

                <div class="flex flex-wrap gap-3 p-3">
                    <fieldset v-for="group in legend" :key="group.key" class="min-w-44 flex-1 rounded-md border border-gray-200 px-3 py-2">
                        <legend class="sr-only">{{ group.label }}</legend>
                        <label class="mb-1.5 flex cursor-pointer items-center gap-2 text-sm font-semibold text-gray-800">
                            <input
                                type="checkbox"
                                class="h-4 w-4 accent-[#049bd5]"
                                :checked="groupState(group) === 'all'"
                                :indeterminate="groupState(group) === 'some'"
                                @change="toggleGroup(group)"
                            />
                            {{ group.label }}
                        </label>

                        <div class="grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-2">
                            <label
                                v-for="item in group.items"
                                :key="item.key"
                                class="flex items-center gap-2 text-sm"
                                :class="[group.toggleItems === false ? 'pl-6' : 'cursor-pointer', { 'opacity-50': !isShown(item.key) }]"
                            >
                                <input
                                    v-if="group.toggleItems !== false"
                                    :type="group.single ? 'radio' : 'checkbox'"
                                    :name="group.single ? `legend-${group.key}` : undefined"
                                    class="h-4 w-4 accent-[#049bd5]"
                                    :checked="isShown(item.key)"
                                    @change="toggleItem(group, item.key)"
                                />
                                <span class="h-3 w-3 shrink-0 rounded-sm" :style="{ background: item.color ?? DEFAULT_COLOR }"></span>
                                <span class="flex-1 text-gray-800">{{ item.label }}</span>
                                <span class="text-gray-500 tabular-nums">{{ counts[item.key] ?? 0 }}</span>
                            </label>
                        </div>
                    </fieldset>
                </div>
            </section>
        </Transition>
    </div>
</template>

<style scoped>
.legend-up-enter-active,
.legend-up-leave-active {
    transition:
        transform 0.2s ease,
        opacity 0.2s ease;
}
.legend-up-enter-from,
.legend-up-leave-to {
    transform: translateY(1rem);
    opacity: 0;
}
</style>
