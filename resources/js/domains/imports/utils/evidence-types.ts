import type { FilterOption } from '@/shared/components/ui/FilterSelect.vue';

// Evidence types per module, as EvidenceImport accepts them.

export type EvidenceModule = 'SK' | 'SR' | 'GAS_IN';

export const evidenceModules: FilterOption[] = [
    { value: 'SK', label: 'SK (Sambungan Kompor)' },
    { value: 'SR', label: 'SR (Sambungan Rumah)' },
    { value: 'GAS_IN', label: 'GAS IN (Gas Masuk)' },
];

export const evidenceTypes: Record<EvidenceModule, FilterOption[]> = {
    SK: [
        { value: 'berita_acara', label: '📋 Berita Acara' },
        { value: 'isometrik_scan', label: '📐 Isometrik Scan' },
        { value: 'pneumatic_start', label: '🔧 Pneumatic Start' },
        { value: 'pneumatic_finish', label: '✅ Pneumatic Finish' },
        { value: 'valve', label: '🚰 Valve' },
    ],
    SR: [
        { value: 'pneumatic_start', label: '🔧 Pneumatic Start SR' },
        { value: 'pneumatic_finish', label: '✅ Pneumatic Finish SR' },
        { value: 'jenis_tapping', label: '🔨 Jenis Tapping' },
        { value: 'mgrt', label: '⚙️ MGRT (Meter Gas)' },
        { value: 'pondasi', label: '🏗️ Pondasi' },
        { value: 'isometrik_scan', label: '📐 Isometrik Scan SR' },
    ],
    GAS_IN: [
        { value: 'ba_gas_in', label: '📋 Berita Acara Gas In' },
        { value: 'foto_bubble_test', label: '🫧 Foto Bubble Test (Uji Kebocoran)' },
        { value: 'foto_regulator', label: '⚙️ Foto Regulator Service' },
        { value: 'foto_kompor_menyala', label: '🔥 Foto Kompor Menyala' },
    ],
};
