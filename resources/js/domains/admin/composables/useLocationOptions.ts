import { computed, reactive, ref } from 'vue';
import * as settingsApi from '@/domains/admin/services/settingsApi';
import type { LocationDefaults, LocationLevel, LocationOptionGroups, ManagedLocationOption } from '@/domains/admin/types/settings';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// The location hierarchy editor (Provinsi → Kota → Kecamatan → Kelurahan) and
// the default-location form of the System Settings page.

const PARENT: Record<LocationLevel, LocationLevel | null> = { provinsi: null, kota_kabupaten: 'provinsi', kecamatan: 'kota_kabupaten', kelurahan: 'kecamatan' };

export function useLocationOptions(initialOptions: LocationOptionGroups, initialDefaults: LocationDefaults) {
    const toast = useToast();
    const { confirm } = useConfirm();

    const options = ref<LocationOptionGroups>(initialOptions);
    const defaults = reactive<LocationDefaults>({ ...initialDefaults });
    const savingDefaults = ref(false);
    // Selected item per level; a level's list shows the children of the level above.
    const selected = reactive<Record<LocationLevel, number | null>>({ provinsi: null, kota_kabupaten: null, kecamatan: null, kelurahan: null });
    const adding = reactive<Record<LocationLevel, boolean>>({ provinsi: false, kota_kabupaten: false, kecamatan: false, kelurahan: false });

    const byName = (level: LocationLevel, name: string, parentId?: number) =>
        options.value[level].find((o) => o.name === name && (parentId === undefined || o.parent_id === parentId));

    function visible(level: LocationLevel): ManagedLocationOption[] {
        const parent = PARENT[level];
        if (!parent) return options.value[level];
        const parentId = selected[parent];
        return parentId ? options.value[level].filter((o) => o.parent_id === parentId) : [];
    }

    function nameOf(level: LocationLevel): string {
        return options.value[level].find((o) => o.id === selected[level])?.name ?? '';
    }

    function select(level: LocationLevel, id: number | null): void {
        selected[level] = id;
        const levels: LocationLevel[] = ['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'];
        levels.slice(levels.indexOf(level) + 1).forEach((below) => (selected[below] = null));
    }

    // Open the tree at the current defaults (or the first item of each level).
    const prov = byName('provinsi', defaults.provinsi) ?? options.value.provinsi[0];
    if (prov) {
        select('provinsi', prov.id);
        const kota = visible('kota_kabupaten').find((o) => o.name === defaults.kota_kabupaten) ?? visible('kota_kabupaten')[0];
        if (kota) {
            select('kota_kabupaten', kota.id);
            const kec = visible('kecamatan').find((o) => o.name === defaults.kecamatan) ?? visible('kecamatan')[0];
            if (kec) select('kecamatan', kec.id);
        }
    }

    // Choices of the default-location selects follow the chosen parent names.
    const defaultKotaOptions = computed(() => {
        const p = byName('provinsi', defaults.provinsi);
        return p ? options.value.kota_kabupaten.filter((k) => k.parent_id === p.id) : [];
    });
    const defaultKecamatanOptions = computed(() => {
        const p = byName('provinsi', defaults.provinsi);
        const k = options.value.kota_kabupaten.find((o) => o.name === defaults.kota_kabupaten && (!p || o.parent_id === p.id));
        return k ? options.value.kecamatan.filter((o) => o.parent_id === k.id) : [];
    });

    async function saveDefaults(): Promise<void> {
        savingDefaults.value = true;
        const result = await settingsApi.saveLocationDefaults({ ...defaults });
        savingDefaults.value = false;
        if (!result.success) return void toast.error(result.message ?? 'Gagal menyimpan pengaturan wilayah');
        if (result.data) Object.assign(defaults, result.data);
        if (result.options) options.value = result.options;
        toast.success(result.message ?? 'Pengaturan wilayah berhasil disimpan');
    }

    async function add(level: LocationLevel, name: string): Promise<boolean> {
        const parent = PARENT[level];
        const parentId = parent ? selected[parent] : null;
        if (parent && !parentId) return toast.warning('Pilih wilayah induknya terlebih dahulu'), false;

        adding[level] = true;
        const result = await settingsApi.addLocationOption(level, name.trim(), parentId);
        adding[level] = false;
        if (!result.success) return toast.error(result.message ?? 'Gagal menambahkan opsi'), false;
        if (result.data) options.value = result.data;
        if (result.option?.id && level !== 'kelurahan') select(level, result.option.id);
        toast.success(result.message ?? 'Opsi wilayah ditambahkan');
        return true;
    }

    async function remove(level: LocationLevel, option: ManagedLocationOption): Promise<void> {
        if (!(await confirm({ title: 'Hapus opsi wilayah?', text: `Hapus opsi "${option.name}"?`, confirmText: 'Hapus', variant: 'danger' }))) return;
        const result = await settingsApi.deleteLocationOption(option.id);
        if (!result.success) return void toast.error(result.message ?? 'Gagal menghapus opsi');
        if (result.data) options.value = result.data;
        if (selected[level] === option.id) select(level, null);
        toast.success(result.message ?? 'Opsi wilayah dihapus');
    }

    return { options, defaults, savingDefaults, selected, adding, visible, nameOf, select, defaultKotaOptions, defaultKecamatanOptions, saveDefaults, add, remove };
}
