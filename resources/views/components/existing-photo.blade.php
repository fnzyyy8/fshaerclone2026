{{--
  Current (already uploaded) photo of a slot on the Upload / Re-upload screens.
  Shown while no new file is picked; picking or taking a new photo replaces it in the preview.

  @param \App\Models\PhotoApproval|null $photo  the slot's photo approval, or null
  @param string $label  slot label (preview modal title)
--}}
@php
  $existingUrl = $photo?->photo_url;
@endphp

@if ($existingUrl)
  @php
    $existingIsPdf = str_ends_with(\Illuminate\Support\Str::lower(strtok($existingUrl, '?')), '.pdf');
    $existingThumb = $existingUrl;
    $existingFull = $existingUrl;
    if (preg_match('~drive\.google\.com/file/d/([a-zA-Z0-9_-]+)~', $existingUrl, $m)) {
        $existingThumb = $existingIsPdf
            ? "https://drive.google.com/thumbnail?id={$m[1]}&sz=w400"
            : "https://lh3.googleusercontent.com/d/{$m[1]}";
        $existingFull = $existingIsPdf ? "https://drive.google.com/file/d/{$m[1]}/preview" : $existingThumb;
    }

    $statusMap = [
        'draft' => ['Draft', 'bg-gray-600'],
        'tracer_pending' => ['Menunggu Tracer', 'bg-yellow-500'],
        'tracer_approved' => ['Disetujui Tracer', 'bg-blue-600'],
        'tracer_rejected' => ['Ditolak Tracer', 'bg-red-600'],
        'cgp_pending' => ['Menunggu CGP', 'bg-yellow-500'],
        'cgp_approved' => ['Disetujui CGP', 'bg-green-600'],
        'cgp_rejected' => ['Ditolak CGP', 'bg-red-600'],
    ];
    [$statusText, $statusClass] = $statusMap[$photo->photo_status] ?? [\Illuminate\Support\Str::headline((string) $photo->photo_status), 'bg-gray-600'];
  @endphp

  <div class="relative">
    @if ($existingIsPdf)
      <a href="{{ $existingFull }}" target="_blank" rel="noopener" class="block" title="Buka PDF">
        <img src="{{ $existingThumb }}" alt="{{ $label }}" loading="lazy" referrerpolicy="no-referrer"
          class="h-32 w-full object-cover rounded-sm border bg-gray-50"
          onerror="this.replaceWith(Object.assign(document.createElement('div'), {className: 'h-32 flex items-center justify-center bg-gray-50 rounded-sm border text-gray-500 text-sm', innerHTML: '<i class=\'fas fa-file-pdf text-red-600 mr-2\'></i>PDF tersimpan'}))">
      </a>
    @else
      <img src="{{ $existingThumb }}" alt="{{ $label }}" loading="lazy" referrerpolicy="no-referrer"
        class="h-32 w-full object-cover rounded-sm border cursor-zoom-in"
        @click="Alpine.store('previewModal').open(@js($existingFull), @js($label))"
        onerror="this.onerror=null; this.src=@js($existingUrl);">
    @endif

    <span class="absolute top-1 left-1 bg-black/60 text-white text-[11px] px-2 py-0.5 rounded-sm">
      <i class="fas fa-image mr-1"></i>Foto saat ini
    </span>
    <span class="absolute bottom-1 left-1 {{ $statusClass }} text-white text-[11px] px-2 py-0.5 rounded-sm shadow-sm">
      {{ $statusText }}
    </span>
    @if ($photo->created_at)
      <span class="absolute bottom-1 right-1 bg-black/60 text-white text-[11px] px-2 py-0.5 rounded-sm">
        {{ $photo->created_at->format('d/m/Y H:i') }}
      </span>
    @endif
  </div>
@else
  <div class="h-32 flex items-center justify-center bg-gray-50 rounded-sm border-dashed border text-gray-400">Tidak ada file</div>
@endif
