<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { DIAGONAL_DIRS, useIsometricEditor } from '@/domains/modules/composables/useIsometricEditor';
import type { BomItem, IsometricSettings } from '@/domains/modules/types/form';
import { useToast } from '@/shared/composables/useToast';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// SK / SR isometric editor: draw the pipe route, place fittings, save the drawing
// (/isometrics/{reff}/{module}) and fill the material form from its bill of materials.
// Vue version of components/isometric-editor.blade.php; the logic is in useIsometricEditor.

const props = defineProps<{
    module: 'sk' | 'sr';
    /** Customer reff id; empty until a customer is picked (drawing works, saving does not). */
    reffId: string;
    settings: IsometricSettings;
}>();

const emit = defineEmits<{
    materials: [materials: Record<string, number>, bom: BomItem[]];
}>();

const toast = useToast();
const editor = useIsometricEditor({
    module: props.module,
    reffId: () => props.reffId.trim(),
    specs: props.settings.specs,
    drawing: props.settings.drawing,
    locked: props.settings.locked,
    lockReason: props.settings.lock_reason,
    notify: (type, message) => toast.show(type, message),
    onMaterials: (materials, bom) => emit('materials', materials, bom),
});
const { state, svg, cadLayer, palette, bomList } = editor;

const designCode = (props.settings.specs.design_code as string | undefined) || 'ASME B31.3';
const presets = [0.5, 1, 1.5, 2, 3];
const straightDirs = [
    { dir: 'W', arrow: '↖', label: 'Barat', vertical: false },
    { dir: 'UP', arrow: '↑', label: 'Naik', vertical: true },
    { dir: 'N', arrow: '↗', label: 'Utara', vertical: false },
    { dir: 'S', arrow: '↙', label: 'Selatan', vertical: false },
    { dir: 'DOWN', arrow: '↓', label: 'Turun', vertical: true },
    { dir: 'E', arrow: '↘', label: 'Timur', vertical: false },
] as const;

// public/js/isometric-symbols.js draws the fitting symbols; without it the canvas
// still works with plain joint dots.
const SYMBOLS_SRC = '/js/isometric-symbols.js';

function loadSymbols(): Promise<void> {
    if (window.IsoSymbols) return Promise.resolve();
    return new Promise((resolve) => {
        const existing = document.querySelector<HTMLScriptElement>(`script[src="${SYMBOLS_SRC}"]`);
        const script = existing ?? document.createElement('script');
        script.addEventListener('load', () => resolve());
        script.addEventListener('error', () => resolve());
        if (!existing) {
            script.src = SYMBOLS_SRC;
            document.head.appendChild(script);
        }
    });
}

// The palette / BOM icons re-render once the symbol library is there.
const symbolsReady = ref(!!window.IsoSymbols);

onMounted(async () => {
    await loadSymbols();
    symbolsReady.value = !!window.IsoSymbols;
    editor.init();
});

function icon(field: string, size?: number): string {
    return symbolsReady.value ? editor.symbolIcon(field, size) : '';
}

function previewPdf(): void {
    if (state.locked) {
        window.open(pdfTabUrl(editor.pdfUrl()), '_blank');
    } else {
        void editor.saveDrawing(true);
    }
}
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
        <!-- Header -->
        <div class="flex flex-col gap-2 bg-linear-to-r from-aergas-navy to-slate-800 px-4 py-3.5 text-white sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-white/15">
                    <i class="fas fa-drafting-compass text-lg text-aergas-orange"></i>
                </div>
                <div>
                    <h3 class="text-sm font-semibold sm:text-base">Editor Isometrik {{ module.toUpperCase() }} — Standar {{ designCode }}</h3>
                    <p class="text-[11px] text-white/80 sm:text-xs">
                        Gambar jalur pipa terlebih dahulu untuk mengisi form material otomatis (tetap dapat diedit manual).
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    :disabled="state.locked"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-aergas-orange px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-aergas-orange-dark disabled:cursor-not-allowed disabled:opacity-45"
                    @click="editor.syncToMaterialForm(true)"
                >
                    <i class="fas fa-sync-alt"></i>
                    <span>Isi Form Material</span>
                </button>

                <button
                    type="button"
                    :disabled="state.locked || state.saving || !reffId"
                    class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-45"
                    @click="editor.saveDrawing(false)"
                >
                    <i class="fas" :class="state.locked ? 'fa-lock' : state.saving ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                    <span>{{ state.locked ? 'Terkunci (Sudah TTD)' : state.saving ? 'Menyimpan...' : 'Simpan Isometrik' }}</span>
                </button>

                <button
                    type="button"
                    :disabled="state.saving || !reffId"
                    class="inline-flex items-center gap-1.5 rounded-lg border border-white/25 bg-white/15 px-3 py-1.5 text-xs font-semibold text-white transition-colors hover:bg-white/25 disabled:opacity-45"
                    @click="previewPdf"
                >
                    <i class="fas fa-file-pdf"></i>
                    <span>Preview PDF</span>
                </button>
            </div>
        </div>

        <div class="space-y-4 p-3 sm:p-5">
            <!-- Lock banner once signed -->
            <div v-if="state.locked" class="flex items-start gap-2.5 rounded-lg border border-red-200 bg-red-50 p-3 text-xs text-red-800">
                <i class="fas fa-lock mt-0.5 text-red-600"></i>
                <div>
                    <div class="font-semibold">Gambar Isometrik Terkunci (Read-Only)</div>
                    <p class="mt-0.5">{{ state.lockReason || 'Dokumen sudah ditandatangani. Hapus/batalkan tanda tangan terlebih dahulu untuk mengedit.' }}</p>
                </div>
            </div>
            <!-- No reff id yet -->
            <div v-if="!reffId" class="flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 p-2.5 text-xs text-amber-800">
                <i class="fas fa-info-circle"></i>
                <span>Anda sudah bisa mulai menggambar sekarang. Pilih <b>Reference ID Pelanggan</b> terlebih dahulu untuk menyimpan & mencetak PDF Isometrik.</span>
            </div>

            <!-- Drawing metadata (Line No, Drawing No, Spool No) -->
            <fieldset :disabled="state.locked" class="grid grid-cols-1 gap-2.5 rounded-xl border border-slate-200 bg-slate-50 p-3 disabled:opacity-65 sm:grid-cols-3">
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Line No. <span class="font-normal text-slate-400">(isi sendiri)</span></label>
                    <input
                        v-model="state.lineNumber"
                        type="text"
                        maxlength="80"
                        placeholder='Contoh: 1/2"-GAS-001'
                        class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100"
                    />
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Drawing No. <span class="font-normal text-slate-400">(nomor gambar)</span></label>
                    <input
                        v-model="state.drawingNumber"
                        type="text"
                        maxlength="80"
                        placeholder="Contoh: PGAS-GKA001-PKB-ENG-DWG-0001"
                        class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100"
                    />
                </div>
                <div>
                    <label class="mb-1 block text-[11px] font-semibold text-slate-700">Spool No.</label>
                    <input
                        v-model="state.spoolNumber"
                        type="text"
                        maxlength="40"
                        placeholder="SP-001"
                        class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs font-medium focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100"
                    />
                </div>
            </fieldset>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <!-- Canvas -->
                <div class="flex flex-col lg:col-span-7">
                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5">
                            <button
                                type="button"
                                :disabled="state.locked || state.history.length === 0"
                                class="rounded-md bg-gray-100 px-2.5 py-1.5 text-xs text-gray-700 hover:bg-gray-200 disabled:opacity-40"
                                title="Undo"
                                @click="editor.undo()"
                            >
                                <i class="fas fa-undo"></i> Undo
                            </button>
                            <button
                                type="button"
                                :disabled="state.locked"
                                class="rounded-md bg-red-50 px-2.5 py-1.5 text-xs text-red-700 hover:bg-red-100 disabled:opacity-40"
                                title="Reset Gambar"
                                @click="editor.resetCanvas()"
                            >
                                <i class="fas fa-trash-alt"></i> Reset
                            </button>
                            <button
                                type="button"
                                :disabled="state.locked"
                                class="rounded-md bg-blue-50 px-2.5 py-1.5 text-xs text-blue-700 hover:bg-blue-100 disabled:opacity-40"
                                title="Putar Arah Utara"
                                @click="editor.rotateNorth()"
                            >
                                <i class="fas fa-compass"></i> Utara {{ state.northAngle }}°
                            </button>
                        </div>
                        <div class="flex items-center gap-1">
                            <button type="button" class="flex h-7 w-7 items-center justify-center rounded-md bg-gray-100 text-xs hover:bg-gray-200" title="Zoom In" @click="editor.zoomBy(0.2)">
                                <i class="fas fa-search-plus"></i>
                            </button>
                            <button type="button" class="flex h-7 w-7 items-center justify-center rounded-md bg-gray-100 text-xs hover:bg-gray-200" title="Zoom Out" @click="editor.zoomBy(-0.2)">
                                <i class="fas fa-search-minus"></i>
                            </button>
                            <button type="button" class="flex h-7 items-center justify-center rounded-md bg-gray-100 px-2 text-xs hover:bg-gray-200" title="Fit Layar" @click="editor.autoFit()">Fit</button>
                        </div>
                    </div>

                    <!-- SVG viewport (CAD isometric grid) -->
                    <div
                        class="relative h-[340px] w-full touch-none overflow-hidden rounded-lg border-2 border-slate-800 bg-white select-none sm:h-[400px] lg:h-[440px]"
                        @pointerdown="editor.startPan"
                        @pointermove="editor.doPan"
                        @pointerup="editor.endPan"
                        @pointercancel="editor.endPan"
                        @wheel.prevent="editor.onWheel"
                    >
                        <svg ref="svg" class="h-full w-full cursor-grab active:cursor-grabbing" viewBox="0 0 520 360" xmlns="http://www.w3.org/2000/svg" @click="editor.onSvgClick">
                            <defs>
                                <pattern :id="`isoGrid-${module}`" width="52" height="30" patternUnits="userSpaceOnUse">
                                    <path d="M 0 15 L 26 0 L 52 15 L 26 30 Z" fill="none" stroke="#cfe2f3" stroke-width="0.65" />
                                    <path d="M 26 0 L 26 30" fill="none" stroke="#ddebf7" stroke-width="0.5" />
                                    <path d="M 0 0 L 0 30 M 52 0 L 52 30" fill="none" stroke="#ddebf7" stroke-width="0.5" />
                                </pattern>
                            </defs>
                            <rect x="-5000" y="-5000" width="12000" height="12000" :fill="`url(#isoGrid-${module})`" />

                            <!-- CAD layer, drawn from markup by useIsometricEditor (same markup as the saved PDF SVG) -->
                            <g ref="cadLayer"></g>
                        </svg>

                        <!-- North arrow -->
                        <div class="pointer-events-none absolute top-2.5 left-2.5 rounded-md border border-slate-300 bg-white/95 px-2 py-1 shadow-xs">
                            <svg width="44" height="30" viewBox="-26 -18 52 36" xmlns="http://www.w3.org/2000/svg">
                                <g :transform="`rotate(${state.northAngle})`">
                                    <line x1="-22" y1="12" x2="22" y2="-12" stroke="#111827" stroke-width="1" />
                                    <line x1="-22" y1="-12" x2="22" y2="12" stroke="#111827" stroke-width="0.8" />
                                    <ellipse cx="0" cy="0" rx="16" ry="11" fill="#ffffff" stroke="#111827" stroke-width="1.2" />
                                    <text x="0" y="5" text-anchor="middle" font-family="Arial, sans-serif" font-size="14" font-weight="bold" fill="#111827">N</text>
                                </g>
                            </svg>
                        </div>

                        <div class="pointer-events-none absolute bottom-2 left-2 rounded-md bg-slate-900/75 px-2.5 py-1 text-[10px] text-white">
                            Tap titik untuk pindah cabang • Geser angka dimensi dan nomor material untuk merapikan • Dimensi dalam mm
                        </div>
                    </div>
                </div>

                <!-- Controls -->
                <div class="space-y-3 lg:col-span-5">
                    <!-- Step 1: pipe -->
                    <fieldset :disabled="state.locked" class="space-y-3 rounded-xl border border-gray-200 bg-slate-50/70 p-3.5 disabled:opacity-55">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold tracking-wide text-aergas-navy uppercase">1. Tambah Jalur Pipa (30° Iso)</span>
                            <span class="text-[11px] font-medium text-gray-600">
                                Titik aktif: <b class="text-aergas-orange">#{{ state.activeNodeId }}</b>
                            </span>
                        </div>

                        <!-- SR has PE 20mm + Galv 3/4"; SK has GL 1/2" only -->
                        <div v-if="module === 'sr'" class="grid grid-cols-2 gap-1.5">
                            <button
                                type="button"
                                class="rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors"
                                :class="state.pipeField === 'panjang_pipa_pe_20mm_m' ? 'border-amber-600 bg-amber-600 text-white' : 'border-gray-300 bg-white text-gray-700'"
                                @click="state.pipeField = 'panjang_pipa_pe_20mm_m'"
                            >
                                Pipa PE 20mm
                            </button>
                            <button
                                type="button"
                                class="rounded-lg border px-2.5 py-1.5 text-xs font-semibold transition-colors"
                                :class="state.pipeField === 'panjang_pipa_galvanize_3_4_m' ? 'border-slate-800 bg-slate-800 text-white' : 'border-gray-300 bg-white text-gray-700'"
                                @click="state.pipeField = 'panjang_pipa_galvanize_3_4_m'"
                            >
                                Pipa Galv. 3/4"
                            </button>
                        </div>

                        <div class="flex items-center gap-2">
                            <div class="flex-1">
                                <label class="mb-1 block text-[11px] font-medium text-gray-600">Panjang Pipa (meter)</label>
                                <input
                                    v-model.number="state.pipeLength"
                                    type="number"
                                    step="0.1"
                                    min="0.1"
                                    max="100"
                                    class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold focus:ring-2 focus:ring-aergas-orange"
                                />
                            </div>
                            <div class="flex flex-wrap gap-1 pt-4">
                                <button
                                    v-for="preset in presets"
                                    :key="preset"
                                    type="button"
                                    class="rounded-md border px-2 py-1.5 text-xs font-medium"
                                    :class="Number(state.pipeLength) === preset ? 'border-aergas-orange bg-aergas-orange text-white' : 'border-gray-300 bg-white text-gray-700 hover:bg-gray-100'"
                                    @click="state.pipeLength = preset"
                                >
                                    {{ preset }}m
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-[11px] font-medium text-gray-600">Pilih Arah (langsung menggambar)</label>
                            <div class="grid grid-cols-3 gap-1.5">
                                <button
                                    v-for="d in straightDirs"
                                    :key="d.dir"
                                    type="button"
                                    class="flex items-center justify-center gap-1 rounded-lg border px-2 py-2.5 text-xs font-semibold transition active:scale-95"
                                    :class="d.vertical ? 'border-blue-300 bg-blue-50 text-blue-800 hover:bg-blue-100' : 'border-gray-300 bg-white text-gray-800 hover:bg-aergas-light-blue'"
                                    @click="editor.addPipe(d.dir)"
                                >
                                    <span>{{ d.arrow }}</span><span>{{ d.label }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- 45° offset bends in the horizontal plane (drawn with a hatched offset triangle) -->
                        <div>
                            <label class="mb-1.5 block text-[11px] font-medium text-gray-600">
                                Belokan Miring 45° <span class="font-normal text-gray-400">(offset, dihitung 1 Elbow 90°)</span>
                            </label>
                            <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
                                <button
                                    v-for="d in DIAGONAL_DIRS"
                                    :key="d.dir"
                                    type="button"
                                    :aria-label="`Belokan miring ke ${d.label}`"
                                    class="flex min-h-11 items-center justify-center gap-1.5 rounded-lg border border-amber-300 bg-amber-50 px-2 py-2 text-sm font-semibold text-amber-900 transition hover:bg-amber-100 active:scale-95 sm:text-xs"
                                    @click="editor.addPipe(d.dir)"
                                >
                                    <span class="text-base leading-none">{{ d.arrow }}</span>
                                    <span>{{ d.label }}</span>
                                </button>
                            </div>
                        </div>
                    </fieldset>

                    <!-- Step 2: fittings -->
                    <fieldset :disabled="state.locked" class="space-y-2 rounded-xl border border-gray-200 bg-slate-50/70 p-3.5 disabled:opacity-55">
                        <div class="text-xs font-bold tracking-wide text-aergas-navy uppercase">2. Pasang Fitting / Valve di Titik #{{ state.activeNodeId }}</div>
                        <div class="flex flex-wrap gap-1.5">
                            <button
                                v-for="comp in palette"
                                :key="comp.field"
                                type="button"
                                :title="`Simbol isometrik: ${comp.btn}`"
                                class="inline-flex items-center gap-1 rounded-lg border border-gray-300 bg-white py-1 pr-2.5 pl-1 text-xs font-medium text-gray-800 transition hover:border-blue-400 hover:bg-blue-50 active:scale-95"
                                @click="editor.addComponent(comp)"
                            >
                                <!-- Trusted markup from public/js/isometric-symbols.js -->
                                <span class="inline-flex shrink-0" v-html="icon(comp.field)"></span>
                                <span>{{ comp.btn }}</span>
                            </button>
                        </div>
                    </fieldset>

                    <!-- Live BOM -->
                    <div class="space-y-2 rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-900"><i class="fas fa-list-ol mr-1 text-aergas-orange"></i>Bill of Materials ({{ designCode }})</span>
                            <span class="text-[11px] font-medium text-slate-600">{{ bomList.length }} item</span>
                        </div>
                        <div class="max-h-36 space-y-1 overflow-y-auto text-xs">
                            <div v-for="item in bomList" :key="item.field" class="flex items-center justify-between rounded-sm border border-slate-200 bg-white px-2.5 py-1">
                                <span class="truncate pr-2 text-gray-800">
                                    <span class="mr-1 inline-flex h-4 w-4 items-center justify-center border border-slate-700 text-[10px] font-bold text-slate-900">{{ item.no }}</span>
                                    <span class="mr-1 inline-flex align-middle" v-html="icon(item.field, 20)"></span>
                                    <span>{{ item.label }}</span>
                                </span>
                                <span class="font-semibold whitespace-nowrap text-slate-900">{{ item.qty }} {{ item.unit }}</span>
                            </div>
                            <div v-if="bomList.length === 0" class="py-2 text-center text-[11px] text-gray-500">Klik arah pipa di atas untuk mulai menggambar isometrik.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
