<script setup lang="ts">
import { mdiCalendarCheck, mdiCheckAll, mdiCheckCircle, mdiCloseCircle, mdiFlagCheckered } from '@mdi/js';
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { ModuleRecordDetail, WorkflowActionKey } from '@/domains/modules/types/record';
import DatePickerField from '@/shared/components/form/DatePickerField.vue';
import BaseModal from '@/shared/components/ui/BaseModal.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';
import { useToast } from '@/shared/composables/useToast';
import { api } from '@/shared/utils/api';

// Review actions of a record (approve / reject tracer and CGP, schedule, complete). Each
// opens a dialog for its notes or date, then posts to the module's JSON endpoint and
// reloads the page. Only the actions the server allows are sent.

const props = defineProps<{ label: string; workflow: ModuleRecordDetail['workflow'] }>();

interface ActionLook {
    title: string;
    hint: string;
    icon: string;
    color: string;
    /** What the dialog asks for. */
    input: 'notes' | 'reason' | 'date' | 'none';
    done: string;
}

const looks = computed<Record<WorkflowActionKey, ActionLook>>(() => ({
    approve_tracer: { title: 'Approve Tracer', hint: 'Setujui sebagai tracer', icon: mdiCheckCircle, color: 'success', input: 'notes', done: 'Disetujui tracer.' },
    reject_tracer: { title: 'Reject Tracer', hint: 'Tolak dengan alasan', icon: mdiCloseCircle, color: 'error', input: 'reason', done: 'Ditolak tracer.' },
    approve_cgp: { title: 'Approve CGP', hint: 'Persetujuan akhir CGP', icon: mdiCheckAll, color: 'success', input: 'notes', done: 'Disetujui CGP.' },
    reject_cgp: { title: 'Reject CGP', hint: 'Tolak dengan alasan', icon: mdiCloseCircle, color: 'error', input: 'reason', done: 'Ditolak CGP.' },
    schedule: { title: `Jadwalkan ${props.label}`, hint: 'Atur tanggal pemasangan', icon: mdiCalendarCheck, color: 'primary', input: 'date', done: 'Jadwal disimpan.' },
    complete: { title: `Selesaikan ${props.label}`, hint: 'Tandai sebagai selesai', icon: mdiFlagCheckered, color: 'secondary', input: 'none', done: 'Ditandai selesai.' },
}));

const toast = useToast();
const active = ref<{ key: WorkflowActionKey; url: string } | null>(null);
const open = ref(false);
const notes = ref('');
const date = ref<string | null>('');
const sending = ref(false);

const look = computed(() => (active.value ? looks.value[active.value.key] : null));
const canSend = computed(() => {
    if (!look.value) return false;
    if (look.value.input === 'reason') return notes.value.trim() !== '';
    if (look.value.input === 'date') return !!date.value;
    return true;
});

function start(action: { key: WorkflowActionKey; url: string }): void {
    active.value = action;
    notes.value = '';
    date.value = '';
    open.value = true;
}

async function send(): Promise<void> {
    if (!active.value || !look.value || !canSend.value) return;
    sending.value = true;
    const data = look.value.input === 'date' ? { scheduled_date: date.value } : look.value.input === 'none' ? {} : { notes: notes.value };
    const result = await api({ method: 'post', url: active.value.url, data });
    sending.value = false;

    if (!result.success) {
        toast.error(result.message ?? 'Gagal menyimpan.');
        return;
    }
    toast.success(result.message ?? look.value.done);
    open.value = false;
    router.reload();
}
</script>

<template>
    <SectionCard v-if="workflow.visible" title="Workflow" icon="tasks" description="Aksi yang tersedia sesuai peran Anda dan status saat ini">
        <div v-if="workflow.actions.length" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <v-btn
                v-for="action in workflow.actions"
                :key="action.key"
                :color="looks[action.key].color"
                :prepend-icon="looks[action.key].icon"
                variant="tonal"
                height="56"
                class="justify-start!"
                @click="start(action)"
            >
                <div class="text-left">
                    <div class="font-semibold">{{ looks[action.key].title }}</div>
                    <div class="text-xs normal-case opacity-80">{{ looks[action.key].hint }}</div>
                </div>
            </v-btn>
        </div>
        <v-alert v-else type="info" variant="tonal" density="compact">Belum ada aksi yang bisa dilakukan untuk status ini.</v-alert>

        <BaseModal v-model:open="open" :title="look?.title ?? ''" size="sm">
            <v-textarea
                v-if="look?.input === 'notes' || look?.input === 'reason'"
                v-model="notes"
                :label="look.input === 'reason' ? 'Alasan penolakan *' : 'Catatan (opsional)'"
                rows="3"
                auto-grow
                autofocus
            />
            <DatePickerField v-else-if="look?.input === 'date'" v-model="date" label="Tanggal jadwal *" />
            <p v-else class="text-sm text-gray-700">Tandai {{ label }} ini sebagai selesai?</p>
            <template #footer>
                <v-btn variant="text" color="neutral" @click="open = false">Batal</v-btn>
                <v-btn :color="look?.color" variant="flat" :loading="sending" :disabled="!canSend" @click="send">Simpan</v-btn>
            </template>
        </BaseModal>
    </SectionCard>
</template>
