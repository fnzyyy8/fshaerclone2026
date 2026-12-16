@props([
    'customer',
    'baType' => null,
    'baTypes' => null,
    'title' => 'Tanda Tangan Pelanggan Berita Acara',
    'compact' => false,
])

@php
    $sigService = app(\App\Services\BaSignatureService::class);
    $allowedDocTypes = auth()->user()?->allowedDocumentTypes() ?? [];

    if ($baType) {
        $requestedTypes = [$baType];
    } elseif (is_array($baTypes) && count($baTypes) > 0) {
        $requestedTypes = $baTypes;
    } else {
        $requestedTypes = \App\Models\BaSignature::allTypes();
    }

    $visibleTypes = [];
    foreach ($requestedTypes as $type) {
        $meta = \App\Models\BaSignature::registry()[$type] ?? null;
        if ($meta && in_array($meta['doc_type'], $allowedDocTypes, true)) {
            $visibleTypes[] = $type;
        }
    }

    $initialStatuses = count($visibleTypes) > 0
        ? $sigService->getStatusForCustomer($customer->reff_id_pelanggan, $visibleTypes)
        : [];
    $canCancelSignature = auth()->user()?->isAdminLike() ?? false;
@endphp

@if(count($initialStatuses) > 0)
<div class="bg-white rounded-xl shadow-xs border border-gray-200 {{ $compact ? 'p-4' : 'p-6' }}"
     x-data="{
         reffId: @js($customer->reff_id_pelanggan),
         customerName: @js($customer->nama_pelanggan ?? ''),
         canCancelSignature: @js($canCancelSignature),
         items: @js($initialStatuses),
         deleting: {},
         init() {
             window.addEventListener('ba-signature-updated', (e) => {
                 if (e.detail && e.detail.reffId === this.reffId && this.items[e.detail.baType]) {
                     this.items[e.detail.baType] = e.detail.data;
                 }
             });
         },
         openSign(type) {
             const item = this.items[type];
             if (!item || typeof window.openBaSignatureModal !== 'function') return;
             if (!item.can_preview_and_sign) {
                 window.showToast?.('warning', item.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.');
                 return;
             }
             if (item.signed && !this.canCancelSignature) {
                 window.showToast?.('warning', 'Pembatalan atau penggantian tanda tangan hanya dapat dilakukan oleh Admin atau Super Admin.');
                 return;
             }
             if (item.signed && item.officer_signed) {
                 window.showToast?.('warning', `Batalkan tanda tangan ${item.officer_function_label || 'Pembuat Dokumen'} terlebih dahulu sebelum mengubah tanda tangan pelanggan.`);
                 return;
             }
             window.openBaSignatureModal({
                 reffId: this.reffId,
                 baType: type,
                 baLabel: item.label,
                 customerName: this.customerName,
                 previewUrl: item.preview_url
             });
         },
         async removeSign(type, role = 'pelanggan') {
             if (!this.canCancelSignature) return;
             const item = this.items[type];
             if (!item) return;

             const isOfficer = role === 'petugas';
             if (!isOfficer && item.officer_signed) {
                 window.showToast?.('warning', `Batalkan tanda tangan ${item.officer_function_label || 'Pembuat Dokumen'} terlebih dahulu sebelum membatalkan tanda tangan pelanggan.`);
                 return;
             }

             const title = isOfficer
                 ? `Batalkan TTD ${item.officer_function_label || 'Pembuat Dokumen'}?`
                 : 'Batalkan Tanda Tangan Pelanggan?';
             const text = isOfficer
                 ? `Tanda tangan ${item.officer_function_label || 'Pembuat Dokumen'} untuk ${item.short_label} akan dibatalkan. Setelah dibatalkan, tanda tangan pelanggan baru dapat dibatalkan atau dokumen dapat ditandatangani ulang oleh petugas.`
                 : `Tanda tangan pelanggan untuk ${item.short_label} akan dibatalkan dan pelanggan harus menandatangani ulang.`;

             const confirmed = typeof window.showConfirm === 'function'
                 ? await window.showConfirm({
                     title,
                     text,
                     confirmText: 'Ya, Batalkan',
                     cancelText: 'Tutup'
                 })
                 : confirm(text);
             if (!confirmed) return;

             const key = type + ':' + role;
             this.deleting[key] = true;
             try {
                 const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                 const res = await fetch(`/signatures/${encodeURIComponent(this.reffId)}/${encodeURIComponent(type)}`, {
                     method: 'DELETE',
                     headers: {
                         'Content-Type': 'application/json',
                         'Accept': 'application/json',
                         'X-CSRF-TOKEN': csrf,
                         'X-Requested-With': 'XMLHttpRequest'
                     },
                     body: JSON.stringify({ signer_role: role })
                 });
                 const json = await res.json();
                 if (res.ok && json.success) {
                     if (json.data) {
                         this.items[type] = json.data;
                     } else if (isOfficer) {
                         this.items[type] = {
                             ...this.items[type],
                             officer_signed: false,
                             officer_signer_name: null,
                             officer_signed_at_formatted: null
                         };
                     } else {
                         this.items[type] = {
                             ...this.items[type],
                             signed: false,
                             signer_name: null,
                             signed_at: null,
                             signed_at_formatted: null,
                             signed_on_preview: false,
                             signed_by: null,
                             image_url: null,
                             officer_signed: false,
                             officer_signer_name: null,
                             officer_signed_at_formatted: null
                         };
                     }
                     if (typeof json.pending_count === 'number') {
                         document.querySelectorAll('[data-tasks-bullet]').forEach(el => {
                             el.classList.toggle('hidden', json.pending_count <= 0);
                         });
                     }
                     if (typeof window.showToast === 'function') {
                         window.showToast('success', json.message || 'Tanda tangan berhasil dibatalkan.');
                     }
                 } else if (typeof window.showToast === 'function') {
                     window.showToast('error', json.message || 'Gagal membatalkan tanda tangan.');
                 }
             } finally {
                 this.deleting[key] = false;
             }
         }
     }">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-4">
        <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-lg bg-linear-to-br from-aergas-navy to-aergas-orange text-white flex items-center justify-center shrink-0">
                <i class="fas fa-signature"></i>
            </div>
            <div>
                <h3 class="text-base font-semibold text-gray-900">{{ $title }}</h3>
                <p class="text-xs text-gray-500">Setiap Berita Acara wajib ditandatangani secara terpisah oleh pelanggan.</p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 {{ count($initialStatuses) > 1 ? 'md:grid-cols-2' : '' }} gap-4">
        <template x-for="(item, type) in items" :key="type">
            <div class="rounded-xl border p-4 flex flex-col justify-between gap-3 transition-colors"
                 :class="item.signed ? 'border-aergas-orange/40 bg-emerald-50/30' : (item.can_preview_and_sign ? 'border-amber-200 bg-amber-50/40' : 'border-gray-200 bg-gray-50/70')">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-semibold text-sm text-gray-900" x-text="item.short_label"></div>
                        <div class="text-xs text-gray-600" x-text="item.label"></div>
                    </div>
                    <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold shrink-0"
                          :class="item.signed ? 'bg-aergas-orange/15 text-aergas-orange-dark' : (item.can_preview_and_sign ? 'bg-amber-100 text-amber-800' : 'bg-gray-200 text-gray-600')">
                        <i class="fas" :class="item.signed ? 'fa-check-circle' : (item.can_preview_and_sign ? 'fa-clock' : 'fa-lock')"></i>
                        <span x-text="item.signed ? 'Sudah TTD' : (item.can_preview_and_sign ? 'Wajib TTD' : 'Belum Siap')"></span>
                    </span>
                </div>

                <!-- Preview Tanda Tangan -->
                <template x-if="item.signed && item.image_url">
                    <div class="bg-white rounded-lg border border-gray-200 p-2.5 flex flex-col items-center">
                        <img :src="item.image_url" :alt="'Tanda tangan ' + item.short_label"
                             class="max-h-20 w-auto object-contain">
                        <div class="mt-2 pt-2 border-t border-gray-100 w-full flex flex-wrap items-center justify-between gap-1 text-[11px] text-gray-500">
                            <span><i class="fas fa-user mr-1"></i><span x-text="item.signer_name || customerName"></span></span>
                            <span><i class="fas fa-calendar-check mr-1"></i><span x-text="item.signed_at_formatted"></span></span>
                        </div>
                        <p x-show="item.signed_on_preview" class="mt-1.5 w-full text-center text-[11px] text-amber-700">
                            <i class="fas fa-mobile-screen mr-1"></i>Ditandatangani atas pratinjau offline
                        </p>
                    </div>
                </template>

                <template x-if="!item.signed && item.can_preview_and_sign">
                    <div class="bg-white/80 rounded-lg border border-dashed border-amber-300 px-3 py-4 text-center text-xs text-amber-800">
                        Belum ada tanda tangan pelanggan untuk <strong x-text="item.short_label"></strong>.
                    </div>
                </template>

                <template x-if="!item.signed && !item.can_preview_and_sign">
                    <div class="bg-white/80 rounded-lg border border-dashed border-gray-300 px-3 py-4 text-center text-xs text-gray-600">
                        <i class="fas fa-lock text-gray-400 mr-1"></i>
                        <span x-text="item.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.'"></span>
                    </div>
                </template>

                <!-- Status Tanda Tangan Pembuat Dokumen (Dibuat oleh / Pelaksana Tugas) -->
                <template x-if="item.is_officer_signable && item.signed">
                    <div class="rounded-lg border px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs"
                         :class="item.officer_signed ? 'bg-teal-50/70 border-teal-200 text-teal-900' : 'bg-gray-50 border-gray-200 text-gray-600'">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <i class="fas" :class="item.officer_signed ? 'fa-user-check text-teal-600' : 'fa-hourglass-half text-gray-400'"></i>
                            <span class="truncate">
                                <strong x-text="item.officer_function_label || 'Pembuat Dokumen'"></strong>:
                                <span x-text="item.officer_signed ? (item.officer_signer_name + ' (' + (item.officer_signed_at_formatted || '-') + ')') : 'Menunggu TTD petugas'"></span>
                            </span>
                        </div>
                        <template x-if="canCancelSignature && item.officer_signed">
                            <button type="button"
                                    @click="removeSign(type, 'petugas')"
                                    :disabled="deleting[type + ':petugas']"
                                    class="inline-flex items-center gap-1 px-2 py-1 text-[11px] font-medium text-red-600 bg-white border border-red-200 rounded-md hover:bg-red-50 transition-colors disabled:opacity-50 shrink-0">
                                <i class="fas fa-ban"></i>
                                Batalkan TTD Pembuat
                            </button>
                        </template>
                    </div>
                </template>

                <!-- Status Review Tracer & CGP untuk BA Generated -->
                <template x-if="item.signed && item.review">
                    <div class="rounded-lg border px-3 py-2 text-xs"
                         :class="{
                             'bg-green-50 border-green-200 text-green-800': item.review.review_status === 'cgp_approved',
                             'bg-blue-50 border-blue-200 text-blue-800': item.review.review_status === 'cgp_pending',
                             'bg-amber-50 border-amber-200 text-amber-800': item.review.review_status === 'tracer_pending',
                             'bg-red-50 border-red-200 text-red-800': item.review.review_status === 'tracer_rejected' || item.review.review_status === 'cgp_rejected'
                         }">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold">
                                <i class="fas mr-1"
                                   :class="{
                                       'fa-check-double': item.review.review_status === 'cgp_approved',
                                       'fa-user-check': item.review.review_status === 'cgp_pending',
                                       'fa-clock': item.review.review_status === 'tracer_pending',
                                       'fa-times-circle': item.review.review_status === 'tracer_rejected' || item.review.review_status === 'cgp_rejected'
                                   }"></i>
                                Review BA: <span x-text="item.review.status_label"></span>
                            </span>
                        </div>
                        <template x-if="item.review.review_status === 'tracer_rejected' && item.review.tracer_notes">
                            <div class="mt-1 text-[11px] text-red-700">Alasan Tracer: <span x-text="item.review.tracer_notes"></span></div>
                        </template>
                        <template x-if="item.review.review_status === 'cgp_rejected' && item.review.cgp_notes">
                            <div class="mt-1 text-[11px] text-red-700">Alasan CGP: <span x-text="item.review.cgp_notes"></span></div>
                        </template>
                    </div>
                </template>

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <template x-if="item.can_preview_and_sign || item.signed">
                        <a :href="item.preview_url"
                           target="_blank"
                           rel="noopener"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-aergas-navy bg-white border border-aergas-navy/30 rounded-lg hover:bg-aergas-light-blue transition-colors">
                            <i class="fas fa-eye"></i>
                            Preview BA
                        </a>
                    </template>
                    <template x-if="!item.can_preview_and_sign && !item.signed">
                        <button type="button" disabled
                                :title="item.blocked_reason || 'Belum siap'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-400 bg-gray-100 border border-gray-200 rounded-lg cursor-not-allowed">
                            <i class="fas fa-lock"></i>
                            Preview BA
                        </button>
                    </template>
                    <template x-if="canCancelSignature && item.signed">
                        <button type="button"
                                @click="removeSign(type, 'pelanggan')"
                                :disabled="deleting[type + ':pelanggan'] || item.officer_signed"
                                :title="item.officer_signed ? ('Batalkan TTD ' + (item.officer_function_label || 'Pembuat Dokumen') + ' terlebih dahulu') : 'Batalkan Tanda Tangan Pelanggan'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-lg hover:bg-red-50 transition-colors disabled:opacity-45 disabled:cursor-not-allowed">
                            <i class="fas fa-ban"></i>
                            Batalkan TTD Pelanggan
                        </button>
                    </template>
                    <template x-if="(!item.signed && item.can_preview_and_sign) || (item.signed && canCancelSignature && !item.officer_signed && item.can_preview_and_sign)">
                        <button type="button"
                                @click="openSign(type)"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-white rounded-lg transition-all"
                                :class="item.signed ? 'bg-aergas-navy hover:bg-aergas-navy-dark' : 'bg-linear-to-r from-aergas-navy to-aergas-orange hover:shadow-sm'">
                            <i class="fas fa-pen-nib"></i>
                            <span x-text="item.signed ? 'Preview & TTD Ulang' : 'Preview & Tanda Tangan'"></span>
                        </button>
                    </template>
                    <template x-if="!item.signed && !item.can_preview_and_sign">
                        <button type="button" disabled
                                :title="item.blocked_reason || 'Belum siap'"
                                class="inline-flex items-center gap-1.5 px-3.5 py-1.5 text-xs font-semibold text-gray-400 bg-gray-200 rounded-lg cursor-not-allowed">
                            <i class="fas fa-lock"></i>
                            Preview &amp; Tanda Tangan
                        </button>
                    </template>
                </div>
                <template x-if="canCancelSignature && item.signed && item.officer_signed">
                    <p class="text-[11px] text-amber-700 text-right">
                        <i class="fas fa-info-circle mr-1"></i>
                        Batalkan TTD <span x-text="item.officer_function_label || 'Pembuat Dokumen'"></span> terlebih dahulu untuk membatalkan TTD Pelanggan.
                    </p>
                </template>
            </div>
        </template>
    </div>
</div>
@endif
