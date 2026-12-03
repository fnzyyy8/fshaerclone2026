{{--
    The broadcast card shared by the user popup and the super admin preview.
    `item` is an Alpine expression for an object with title, message and image (URL).
    The slot holds the footer buttons; `counter` is an optional Alpine expression for "1 / 3".
--}}
@props(['item', 'counter' => null])

<div {{ $attributes->merge(['class' => 'relative w-full max-w-lg max-h-[90vh] flex flex-col bg-white rounded-2xl shadow-2xl overflow-hidden']) }}>
    <div class="flex items-center justify-between gap-3 px-5 py-3 bg-gray-900 text-white">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-8 h-8 rounded-full bg-aergas-orange/15 text-aergas-orange inline-flex items-center justify-center shrink-0">
                <i class="fas fa-bullhorn text-sm"></i>
            </span>
            <h2 class="font-semibold truncate" x-text="{{ $item }}.title || 'Pengumuman'"></h2>
        </div>
        @if ($counter)
            <span x-show="{{ $counter }}" class="text-xs bg-white/15 text-gray-100 rounded-full px-2 py-0.5 shrink-0" x-text="{{ $counter }}"></span>
        @endif
    </div>

    <div class="overflow-y-auto">
        <img x-show="{{ $item }}.image" :src="{{ $item }}.image" alt="Gambar pengumuman" class="w-full object-contain max-h-[60vh] bg-gray-50">
        <p x-show="{{ $item }}.message" class="px-5 py-4 text-sm text-gray-700 whitespace-pre-line break-words" x-text="{{ $item }}.message"></p>
    </div>

    <div class="px-5 py-3 border-t border-gray-100 flex justify-end gap-2">
        {{ $slot }}
    </div>
</div>
