<script setup lang="ts">
import { onBeforeUnmount, reactive, ref } from 'vue';
import { useBaSignature } from '@/shared/composables/useBaSignature';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';
import { removeSignature } from '@/shared/services/baSignatureApi';
import type { BaSignatureStatus, BaSignatureStatusMap, BaSignerRole } from '@/shared/types/ba-signature';

// Customer signature status of each Berita Acara, with preview / sign / cancel
// buttons (Vue version of components/ba-signature-card.blade.php).
// The server sends `statuses` already filtered to the user's document types.

const props = withDefaults(
    defineProps<{
        reffId: string;
        customerName?: string;
        statuses: BaSignatureStatusMap;
        canCancel?: boolean;
        title?: string;
        compact?: boolean;
    }>(),
    { customerName: '', canCancel: false, title: 'Tanda Tangan Pelanggan Berita Acara', compact: false },
);

const { open, notifyUpdated, onSignatureUpdated } = useBaSignature();
const { confirm } = useConfirm();
const toast = useToast();

const items = ref<BaSignatureStatusMap>({ ...props.statuses });
const busy = reactive<Record<string, boolean>>({});

const stopListening = onSignatureUpdated((reffId, baType, data) => {
    if (reffId === props.reffId && data && items.value[baType]) items.value[baType] = data;
});
onBeforeUnmount(stopListening);

const officerLabel = (item: BaSignatureStatus) => item.officer_function_label || 'Pembuat Dokumen';
const blockedReason = (item: BaSignatureStatus) => item.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.';

function cardClass(item: BaSignatureStatus): string {
    if (item.signed) return 'border-aergas-orange/40 bg-emerald-50/30';
    return item.can_preview_and_sign ? 'border-amber-200 bg-amber-50/40' : 'border-gray-200 bg-gray-50/70';
}

function badge(item: BaSignatureStatus): { label: string; icon: string; class: string } {
    if (item.signed) return { label: 'Sudah TTD', icon: 'fa-check-circle', class: 'bg-aergas-orange/15 text-aergas-orange-dark' };
    if (item.can_preview_and_sign) return { label: 'Wajib TTD', icon: 'fa-clock', class: 'bg-amber-100 text-amber-800' };
    return { label: 'Belum Siap', icon: 'fa-lock', class: 'bg-gray-200 text-gray-600' };
}

const reviewClass: Record<string, string> = {
    cgp_approved: 'bg-green-50 border-green-200 text-green-800',
    cgp_pending: 'bg-blue-50 border-blue-200 text-blue-800',
    tracer_pending: 'bg-amber-50 border-amber-200 text-amber-800',
    tracer_rejected: 'bg-red-50 border-red-200 text-red-800',
    cgp_rejected: 'bg-red-50 border-red-200 text-red-800',
};

const canSign = (item: BaSignatureStatus) => item.can_preview_and_sign && (!item.signed || (props.canCancel && !item.officer_signed));

function sign(type: string): void {
    const item = items.value[type];
    if (!item) return;
    open({ reffId: props.reffId, baType: type, baLabel: item.label, customerName: props.customerName, previewUrl: item.preview_url });
}

async function remove(type: string, role: BaSignerRole): Promise<void> {
    const item = items.value[type];
    if (!item || !props.canCancel) return;
    const isOfficer = role === 'petugas';

    const ok = await confirm({
        title: isOfficer ? `Batalkan TTD ${officerLabel(item)}?` : 'Batalkan Tanda Tangan Pelanggan?',
        text: isOfficer
            ? `Tanda tangan ${officerLabel(item)} untuk ${item.short_label} akan dibatalkan. Setelah dibatalkan, tanda tangan pelanggan baru dapat dibatalkan atau dokumen dapat ditandatangani ulang oleh petugas.`
            : `Tanda tangan pelanggan untuk ${item.short_label} akan dibatalkan dan pelanggan harus menandatangani ulang.`,
        confirmText: 'Ya, Batalkan',
        cancelText: 'Tutup',
        variant: 'danger',
    });
    if (!ok) return;

    const key = `${type}:${role}`;
    busy[key] = true;
    const result = await removeSignature(props.reffId, type, role);
    busy[key] = false;

    if (!result.success) {
        toast.error(result.message || 'Gagal membatalkan tanda tangan.');
        return;
    }
    if (result.data) items.value[type] = result.data;
    toast.success(result.message || 'Tanda tangan berhasil dibatalkan.');
    notifyUpdated(props.reffId, type, result.data ?? null);
}
</script>

<template>
    <div v-if="Object.keys(items).length" class="rounded-xl border border-gray-200 bg-white shadow-xs" :class="compact ? 'p-4' : 'p-6'">
        <div class="mb-4 flex items-center gap-2.5">
            <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-linear-to-br from-aergas-navy to-aergas-orange text-white">
                <i class="fas fa-signature"></i>
            </div>
            <div>
                <h3 class="text-base font-semibold text-gray-900">{{ title }}</h3>
                <p class="text-xs text-gray-500">Setiap Berita Acara wajib ditandatangani secara terpisah oleh pelanggan.</p>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4" :class="{ 'md:grid-cols-2': Object.keys(items).length > 1 }">
            <div v-for="(item, type) in items" :key="type" class="flex flex-col justify-between gap-3 rounded-xl border p-4" :class="cardClass(item)">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-sm font-semibold text-gray-900">{{ item.short_label }}</div>
                        <div class="text-xs text-gray-600">{{ item.label }}</div>
                    </div>
                    <span class="inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold" :class="badge(item).class">
                        <i class="fas" :class="badge(item).icon"></i>{{ badge(item).label }}
                    </span>
                </div>

                <div v-if="item.signed && item.image_url" class="flex flex-col items-center rounded-lg border border-gray-200 bg-white p-2.5">
                    <img :src="item.image_url" :alt="`Tanda tangan ${item.short_label}`" class="max-h-20 w-auto object-contain" />
                    <div class="mt-2 flex w-full flex-wrap items-center justify-between gap-1 border-t border-gray-100 pt-2 text-[11px] text-gray-500">
                        <span><i class="fas fa-user mr-1"></i>{{ item.signer_name || customerName }}</span>
                        <span><i class="fas fa-calendar-check mr-1"></i>{{ item.signed_at_formatted }}</span>
                    </div>
                </div>
                <div v-else-if="item.can_preview_and_sign" class="rounded-lg border border-dashed border-amber-300 bg-white/80 px-3 py-4 text-center text-xs text-amber-800">
                    Belum ada tanda tangan pelanggan untuk <strong>{{ item.short_label }}</strong>.
                </div>
                <div v-else-if="!item.signed" class="rounded-lg border border-dashed border-gray-300 bg-white/80 px-3 py-4 text-center text-xs text-gray-600">
                    <i class="fas fa-lock mr-1 text-gray-400"></i>{{ blockedReason(item) }}
                </div>

                <div
                    v-if="item.is_officer_signable && item.signed"
                    class="flex flex-wrap items-center justify-between gap-2 rounded-lg border px-3 py-2 text-xs"
                    :class="item.officer_signed ? 'border-teal-200 bg-teal-50/70 text-teal-900' : 'border-gray-200 bg-gray-50 text-gray-600'"
                >
                    <span class="min-w-0 truncate">
                        <i class="fas mr-1" :class="item.officer_signed ? 'fa-user-check text-teal-600' : 'fa-hourglass-half text-gray-400'"></i>
                        <strong>{{ officerLabel(item) }}</strong>:
                        {{ item.officer_signed ? `${item.officer_signer_name} (${item.officer_signed_at_formatted || '-'})` : 'Menunggu TTD petugas' }}
                    </span>
                    <button
                        v-if="canCancel && item.officer_signed"
                        type="button"
                        :disabled="busy[`${type}:petugas`]"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-red-200 bg-white px-2 py-1 text-[11px] font-medium text-red-600 hover:bg-red-50 disabled:opacity-50"
                        @click="remove(type, 'petugas')"
                    >
                        <i class="fas fa-ban"></i>Batalkan TTD Pembuat
                    </button>
                </div>

                <div v-if="item.signed && item.review" class="rounded-lg border px-3 py-2 text-xs" :class="reviewClass[item.review.review_status]">
                    <span class="font-semibold">Review BA: {{ item.review.status_label }}</span>
                    <div v-if="item.review.review_status === 'tracer_rejected' && item.review.tracer_notes" class="mt-1 text-[11px] text-red-700">Alasan Tracer: {{ item.review.tracer_notes }}</div>
                    <div v-if="item.review.review_status === 'cgp_rejected' && item.review.cgp_notes" class="mt-1 text-[11px] text-red-700">Alasan CGP: {{ item.review.cgp_notes }}</div>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2">
                    <a
                        v-if="item.can_preview_and_sign || item.signed"
                        :href="item.preview_url"
                        target="_blank"
                        rel="noopener"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-aergas-navy/30 bg-white px-3 py-1.5 text-xs font-medium text-aergas-navy hover:bg-aergas-light-blue"
                    >
                        <i class="fas fa-eye"></i>Preview BA
                    </a>
                    <button
                        v-if="canCancel && item.signed"
                        type="button"
                        :disabled="busy[`${type}:pelanggan`] || item.officer_signed"
                        :title="item.officer_signed ? `Batalkan TTD ${officerLabel(item)} terlebih dahulu` : 'Batalkan Tanda Tangan Pelanggan'"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-white px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-45"
                        @click="remove(type, 'pelanggan')"
                    >
                        <i class="fas fa-ban"></i>Batalkan TTD Pelanggan
                    </button>
                    <button
                        v-if="canSign(item)"
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold text-white"
                        :class="item.signed ? 'bg-aergas-navy hover:bg-aergas-navy-dark' : 'bg-linear-to-r from-aergas-navy to-aergas-orange hover:shadow-sm'"
                        @click="sign(type)"
                    >
                        <i class="fas fa-pen-nib"></i>{{ item.signed ? 'Preview & TTD Ulang' : 'Preview & Tanda Tangan' }}
                    </button>
                    <button
                        v-if="!item.signed && !item.can_preview_and_sign"
                        type="button"
                        disabled
                        :title="blockedReason(item)"
                        class="inline-flex cursor-not-allowed items-center gap-1.5 rounded-lg bg-gray-200 px-3.5 py-1.5 text-xs font-semibold text-gray-400"
                    >
                        <i class="fas fa-lock"></i>Preview &amp; Tanda Tangan
                    </button>
                </div>
                <p v-if="canCancel && item.signed && item.officer_signed" class="text-right text-[11px] text-amber-700">
                    <i class="fas fa-info-circle mr-1"></i>Batalkan TTD {{ officerLabel(item) }} terlebih dahulu untuk membatalkan TTD Pelanggan.
                </p>
            </div>
        </div>
    </div>
</template>
