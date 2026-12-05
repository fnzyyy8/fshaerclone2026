import { computed, ref, watch } from 'vue';
import type { EvidenceResults } from '@/domains/imports/types/import';
import { evidenceTypes, type EvidenceModule } from '@/domains/imports/utils/evidence-types';
import { api } from '@/shared/utils/api';

// Form, request and progress state of the Evidence import page.
// The server answers only when the whole file is done, so the progress bar is
// an estimate that creeps to 90% and jumps to 100% on the answer.

export function useEvidenceImport(importUrl: string) {
    const form = ref({
        file: null as File | null,
        drive_folder_link: '',
        module: 'SK' as EvidenceModule,
        evidence_type: '',
        mode: 'dry-run',
        force_update: false,
        heading_row: 1,
        save_report: false,
    });

    const errors = ref<Record<string, string>>({});
    const progress = ref({ open: false, running: false, percent: 0, error: '' });
    const results = ref<EvidenceResults | null>(null);

    const typeOptions = computed(() => evidenceTypes[form.value.module] ?? []);
    watch(() => form.value.module, () => (form.value.evidence_type = ''));

    const stepLabel = computed(() => {
        if (!progress.value.running) return progress.value.error ? 'Proses dihentikan' : 'Import selesai!';
        if (progress.value.percent < 20) return 'Membaca file Excel...';
        if (progress.value.percent < 40) return 'Mengakses Google Drive...';
        if (progress.value.percent < 60) return 'Memproses data...';
        return 'Menyelesaikan...';
    });

    let timer: number | undefined;

    async function submit(): Promise<void> {
        if (!form.value.file) return;
        errors.value = {};
        results.value = null;
        Object.assign(progress.value, { open: true, running: true, percent: 0, error: '' });
        timer = window.setInterval(() => {
            if (progress.value.percent < 90) progress.value.percent += 0.5;
        }, 100);

        const data = new FormData();
        for (const [key, value] of Object.entries(form.value)) {
            if (value === null) continue;
            data.append(key, typeof value === 'boolean' ? (value ? '1' : '0') : value instanceof File ? value : String(value));
        }

        const response = await api<{ results?: EvidenceResults; errors?: Record<string, string[]> }>(
            { method: 'post', url: importUrl, data, headers: { Accept: 'application/json' } },
            'Terjadi kesalahan pada server',
        );

        window.clearInterval(timer);
        progress.value.running = false;
        if (response.success && response.results) {
            progress.value.percent = 100;
            results.value = response.results;
            return;
        }
        if (response.errors) {
            errors.value = Object.fromEntries(Object.entries(response.errors).map(([field, list]) => [field, list[0]]));
        }
        progress.value.error = response.message ?? 'Import gagal';
    }

    return { form, errors, progress, results, typeOptions, stepLabel, submit };
}
