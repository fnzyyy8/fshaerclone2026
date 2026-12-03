@props([
    'module',
    'items' => [],
    'reviewer' => 'tracer', // 'tracer' | 'cgp'
])

@php
    $items = is_array($items) ? $items : [];
    $generatedItems = array_values(array_filter($items, fn ($i) => !empty($i['is_generated'])));
    $pendingCount = count(array_filter($generatedItems, function ($i) use ($reviewer) {
        if ($reviewer === 'tracer') {
            return in_array($i['review_status'] ?? '', ['tracer_pending', 'tracer_rejected', 'cgp_rejected'], true);
        }
        return ($i['review_status'] ?? '') === 'cgp_pending';
    }));
@endphp

@if(count($items) > 0)
<div class="px-6 pt-5 pb-2 border-b border-gray-100 bg-slate-50/60">
    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
        <div class="flex items-center gap-2">
            <span class="inline-flex items-center justify-center w-7 h-7 rounded-lg bg-indigo-100 text-indigo-700">
                <i class="fas fa-file-signature text-xs"></i>
            </span>
            <div>
                <h3 class="text-sm font-semibold text-gray-900">
                    Berita Acara (Generated PDF) — {{ strtoupper($module) }}
                </h3>
                <p class="text-xs text-gray-500">
                    Setiap BA yang di-generate wajib direview dan disetujui Tracer &amp; CGP.
                </p>
            </div>
        </div>

        @if(count($generatedItems) > 0)
            @if($pendingCount > 0)
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-800">
                    ⏳ {{ $pendingCount }} BA Menunggu Review {{ strtoupper($reviewer) }}
                </span>
            @else
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">
                    ✅ Semua BA Generated Telah Direview
                </span>
            @endif
        @endif
    </div>

    <div class="grid grid-cols-1 {{ count($items) > 1 ? 'md:grid-cols-2' : '' }} gap-4 mb-3">
        @foreach($items as $ba)
            @php
                $status = $ba['review_status'] ?? 'not_generated';
                $isGenerated = !empty($ba['is_generated']) && !empty($ba['id']);

                $badgeClass = match ($status) {
                    'cgp_approved'    => 'bg-green-100 text-green-800 border-green-200',
                    'cgp_pending'     => 'bg-blue-100 text-blue-800 border-blue-200',
                    'tracer_pending'  => 'bg-amber-100 text-amber-800 border-amber-200',
                    'tracer_rejected', 'cgp_rejected' => 'bg-red-100 text-red-800 border-red-200',
                    default           => 'bg-gray-100 text-gray-600 border-gray-200',
                };

                $cardBorder = match ($status) {
                    'cgp_approved'    => 'border-green-200 bg-white',
                    'cgp_pending'     => 'border-blue-200 bg-white',
                    'tracer_pending'  => 'border-amber-200 bg-white',
                    'tracer_rejected', 'cgp_rejected' => 'border-red-300 bg-red-50/30',
                    default           => 'border-dashed border-gray-300 bg-gray-50/70',
                };
            @endphp

            <div class="rounded-lg border p-4 flex flex-col justify-between gap-3 {{ $cardBorder }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="font-semibold text-sm text-gray-900">{{ $ba['short_label'] }}</div>
                        <div class="text-xs text-gray-500">{{ $ba['label'] }}</div>
                    </div>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border shrink-0 {{ $badgeClass }}">
                        {{ $ba['status_label'] }}
                    </span>
                </div>

                <!-- Signature info -->
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-sm {{ !empty($ba['customer_signed']) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-gray-100 text-gray-500' }}">
                        <i class="fas {{ !empty($ba['customer_signed']) ? 'fa-check-circle' : 'fa-minus-circle' }}"></i>
                        TTD Pelanggan{{ !empty($ba['customer_signed_at']) ? ' (' . $ba['customer_signed_at'] . ')' : '' }}
                    </span>

                    @if(!empty($ba['is_officer_signable']))
                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-sm {{ !empty($ba['officer_signed']) ? 'bg-teal-50 text-teal-700 border border-teal-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                            <i class="fas {{ !empty($ba['officer_signed']) ? 'fa-user-check' : 'fa-hourglass-half' }}"></i>
                            {{ $ba['officer_function_label'] ?? 'Petugas' }}: {{ !empty($ba['officer_signed']) ? ($ba['officer_signer_name'] ?? 'Sudah TTD') : 'Belum TTD' }}
                        </span>
                    @endif
                </div>

                <!-- Review details (Tracer & CGP) -->
                @if($isGenerated)
                    <div class="space-y-1.5 text-xs">
                        @if(!empty($ba['tracer_approved_at']))
                            <div class="p-2 rounded-sm bg-green-50 border border-green-100 text-green-800">
                                <span class="font-medium">✅ Tracer:</span>
                                {{ $ba['tracer_user_name'] ?? 'Tracer' }} ({{ $ba['tracer_approved_at'] }})
                                @if(!empty($ba['tracer_notes']))
                                    <div class="text-green-700 mt-0.5">Catatan: {{ $ba['tracer_notes'] }}</div>
                                @endif
                            </div>
                        @elseif(!empty($ba['tracer_rejected_at']))
                            <div class="p-2 rounded-sm bg-red-50 border border-red-200 text-red-800">
                                <span class="font-medium">❌ Ditolak Tracer:</span>
                                {{ $ba['tracer_user_name'] ?? 'Tracer' }} ({{ $ba['tracer_rejected_at'] }})
                                @if(!empty($ba['tracer_notes']))
                                    <div class="text-red-700 mt-0.5">Alasan: {{ $ba['tracer_notes'] }}</div>
                                @endif
                            </div>
                        @endif

                        @if(!empty($ba['cgp_approved_at']))
                            <div class="p-2 rounded-sm bg-emerald-50 border border-emerald-200 text-emerald-800">
                                <span class="font-medium">✅ CGP:</span>
                                {{ $ba['cgp_user_name'] ?? 'CGP' }} ({{ $ba['cgp_approved_at'] }})
                                @if(!empty($ba['cgp_notes']))
                                    <div class="text-emerald-700 mt-0.5">Catatan: {{ $ba['cgp_notes'] }}</div>
                                @endif
                            </div>
                        @elseif(!empty($ba['cgp_rejected_at']))
                            <div class="p-2 rounded-sm bg-red-50 border border-red-200 text-red-800">
                                <span class="font-medium">❌ Ditolak CGP:</span>
                                {{ $ba['cgp_user_name'] ?? 'CGP' }} ({{ $ba['cgp_rejected_at'] }})
                                @if(!empty($ba['cgp_notes']))
                                    <div class="text-red-700 mt-0.5">Alasan: {{ $ba['cgp_notes'] }}</div>
                                @endif
                            </div>
                        @endif
                    </div>
                @else
                    <div class="text-xs text-gray-500 italic">
                        @if(empty($ba['can_preview_and_sign']) && !empty($ba['blocked_reason']))
                            <i class="fas fa-lock text-gray-400 mr-1"></i>{{ $ba['blocked_reason'] }}
                        @else
                            Dokumen belum ditandatangani / di-generate. Review akan aktif otomatis setelah BA ditandatangani pelanggan atau di-generate.
                        @endif
                    </div>
                @endif

                <!-- Action Buttons -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-gray-100">
                    @if($isGenerated || !empty($ba['can_preview_and_sign']))
                        <a href="{{ $ba['preview_url'] }}"
                           target="_blank"
                           rel="noopener"
                           class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-md hover:bg-indigo-100 transition-colors">
                            <i class="fas fa-file-pdf"></i>
                            Preview BA (PDF)
                        </a>
                    @else
                        <button type="button" disabled
                                title="{{ $ba['blocked_reason'] ?? 'Belum masuk prosesnya atau detail material belum diisi.' }}"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-gray-400 bg-gray-100 border border-gray-200 rounded-md cursor-not-allowed">
                            <i class="fas fa-lock"></i>
                            Preview BA (PDF)
                        </button>
                    @endif

                    @if($isGenerated)
                        <div class="flex items-center gap-2">
                            @if($reviewer === 'tracer')
                                @if(in_array($status, ['tracer_pending', 'tracer_rejected', 'cgp_rejected'], true))
                                    <button type="button"
                                            onclick="reviewGeneratedBa({{ (int) $ba['id'] }}, 'approve', @js($ba['short_label']), 'tracer')"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-green-600 hover:bg-green-700 rounded-md transition-colors">
                                        ✅ Approve BA
                                    </button>
                                    <button type="button"
                                            onclick="reviewGeneratedBa({{ (int) $ba['id'] }}, 'reject', @js($ba['short_label']), 'tracer')"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-md transition-colors">
                                        ❌ Reject BA
                                    </button>
                                @elseif($status === 'cgp_pending')
                                    <span class="text-xs text-blue-700 font-medium">Menunggu Review CGP</span>
                                @elseif($status === 'cgp_approved')
                                    <span class="text-xs text-green-700 font-medium">Selesai (CGP Approved)</span>
                                @endif
                            @elseif($reviewer === 'cgp')
                                @if($status === 'cgp_pending')
                                    <button type="button"
                                            onclick="reviewGeneratedBa({{ (int) $ba['id'] }}, 'approve', @js($ba['short_label']), 'cgp')"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-green-600 hover:bg-green-700 rounded-md transition-colors">
                                        ✅ Approve BA
                                    </button>
                                    <button type="button"
                                            onclick="reviewGeneratedBa({{ (int) $ba['id'] }}, 'reject', @js($ba['short_label']), 'cgp')"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-semibold text-white bg-red-600 hover:bg-red-700 rounded-md transition-colors">
                                        ❌ Reject BA
                                    </button>
                                @elseif($status === 'cgp_approved')
                                    <button type="button"
                                            onclick="revertGeneratedBa({{ (int) $ba['id'] }}, @js($ba['short_label']))"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-amber-800 bg-amber-50 border border-amber-300 hover:bg-amber-100 rounded-md transition-colors">
                                        ↩️ Revert
                                    </button>
                                @elseif(in_array($status, ['tracer_pending', 'tracer_rejected'], true))
                                    <span class="text-xs text-amber-700 font-medium">⏳ Menunggu Tracer</span>
                                @endif
                            @endif
                        </div>
                    @endif
                </div>
            </div>
        @endforeach
    </div>
</div>
@endif
