@props([
    'title',
    'subtitle' => null,
    'backUrl' => null,
    'backOnclick' => null,
    'backLabel' => 'Kembali',
    'menuLabel' => 'Aksi',
    'hasActions' => true,
])

<div {{ $attributes->merge(['class' => 'flex items-start sm:items-center justify-between gap-3']) }}>
    <!-- Left: Back button + Responsive Title -->
    <div class="flex items-start sm:items-center gap-2.5 sm:gap-3 min-w-0 flex-1">
        @if($backUrl || $backOnclick)
            <a href="{{ $backUrl ?? 'javascript:void(0)' }}"
               @if($backOnclick) onclick="{{ $backOnclick }}" @endif
               title="{{ $backLabel }}"
               aria-label="{{ $backLabel }}"
               class="mt-0.5 sm:mt-0 w-9 h-9 sm:w-10 sm:h-10 rounded-xl bg-white border border-gray-200 text-gray-600 hover:text-aergas-navy hover:border-aergas-navy/40 hover:bg-aergas-light-blue/60 inline-flex items-center justify-center flex-shrink-0 shadow-sm transition-colors">
                <i class="fas fa-arrow-left text-sm sm:text-base"></i>
            </a>
        @endif

        <div class="min-w-0 flex-1">
            <h1 class="text-xl sm:text-2xl lg:text-3xl font-bold text-gray-900 leading-tight break-words">
                {{ $title }}
            </h1>

            @if(isset($subtitleSlot))
                <div class="text-xs sm:text-sm text-gray-600 mt-0.5">
                    {{ $subtitleSlot }}
                </div>
            @elseif($subtitle)
                <p class="text-xs sm:text-sm text-gray-600 mt-0.5">
                    {{ $subtitle }}
                </p>
            @endif

            @if(isset($badges))
                <div class="flex flex-wrap items-center gap-2 mt-2">
                    {{ $badges }}
                </div>
            @endif
        </div>
    </div>

    <!-- Right: Desktop buttons + Mobile dropdown -->
    @if($hasActions && (isset($actions) || isset($mobileActions)))
        <div class="flex items-center gap-2 flex-shrink-0">
            @if(isset($actions))
                <div class="hidden md:flex items-center gap-2 flex-wrap justify-end">
                    {{ $actions }}
                </div>
            @endif

            <div class="md:hidden relative"
                 x-data="{ menuOpen: false }"
                 @click.outside="menuOpen = false"
                 @keydown.escape.window="menuOpen = false">
                <button type="button"
                        @click="menuOpen = !menuOpen"
                        :aria-expanded="menuOpen"
                        aria-haspopup="true"
                        class="inline-flex items-center gap-1.5 px-3 py-2 text-xs sm:text-sm font-medium bg-white border border-gray-300 text-gray-700 rounded-xl shadow-sm hover:bg-gray-50 transition-colors">
                    <i class="fas fa-ellipsis-v text-aergas-navy"></i>
                    <span>{{ $menuLabel }}</span>
                    <i class="fas fa-chevron-down text-[10px] text-gray-400 transition-transform" :class="menuOpen ? 'rotate-180' : ''"></i>
                </button>

                <div x-show="menuOpen"
                     x-cloak
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95"
                     @click="menuOpen = false"
                     class="absolute right-0 mt-2 w-56 max-w-[calc(100vw-2rem)] bg-white rounded-xl shadow-xl border border-gray-200 py-1.5 z-50 origin-top-right"
                     role="menu">
                    {{ $mobileActions ?? $actions }}
                </div>
            </div>
        </div>
    @endif
</div>
