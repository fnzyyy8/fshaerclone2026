@extends('layouts.app')

@section('title', 'Pilih Modul - JARS System')

@section('content')
<div class="max-w-4xl mx-auto px-4 sm:px-6 py-6 sm:py-10">
    <div class="mb-6 sm:mb-8">
        <h1 class="text-2xl sm:text-3xl font-bold text-slate-900 tracking-tight">
            Pilih Modul Input
        </h1>
        <p class="mt-1.5 text-sm sm:text-base text-slate-600">
            Halo, <span class="font-semibold text-slate-800">{{ $user->full_name ?: $user->name }}</span>.
            Pilih modul di bawah untuk langsung membuka halaman pembuatan data.
        </p>
    </div>

    @if(count($modules) > 0)
        @php
            $gridClass = count($modules) === 1
                ? 'grid-cols-1 max-w-md'
                : 'grid-cols-1 sm:grid-cols-2';
        @endphp

        <div class="grid {{ $gridClass }} gap-4 sm:gap-5">
            @foreach($modules as $module)
                <a href="{{ $module['url'] }}"
                   class="group flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-5 sm:p-6 shadow-sm transition-colors duration-150 hover:border-aergas-navy hover:bg-aergas-light-blue/40 active:bg-aergas-light-blue focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-aergas-navy focus-visible:ring-offset-2 min-h-[136px]">
                    <div class="flex items-start gap-4">
                        <div class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-lg bg-aergas-navy/10 text-aergas-navy group-hover:bg-aergas-navy group-hover:text-white transition-colors duration-150">
                            <i class="{{ $module['icon'] }} text-xl" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-base sm:text-lg font-semibold text-slate-900 group-hover:text-aergas-navy-dark transition-colors">
                                {{ $module['title'] }}
                            </h2>
                            <p class="mt-1 text-sm text-slate-600 leading-relaxed">
                                {{ $module['description'] }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-5 pt-3 border-t border-slate-100 flex items-center justify-between">
                        <span class="inline-flex items-center gap-2 text-sm font-semibold text-aergas-navy group-hover:text-aergas-navy-dark">
                            <i class="fas fa-plus-circle text-aergas-orange" aria-hidden="true"></i>
                            {{ $module['action'] }}
                        </span>
                        <i class="fas fa-chevron-right text-xs text-slate-400 group-hover:text-aergas-navy transition-colors" aria-hidden="true"></i>
                    </div>
                </a>
            @endforeach
        </div>

        @if(count($jalurExtras) > 0)
            <div class="mt-6 sm:mt-8 rounded-xl border border-slate-200 bg-white p-4 sm:p-5">
                <h2 class="text-sm font-semibold text-slate-700 mb-3">
                    Input Data Pendukung Jalur
                </h2>
                <div class="flex flex-wrap gap-2.5">
                    @foreach($jalurExtras as $extra)
                        <a href="{{ $extra['url'] }}"
                           class="inline-flex items-center gap-2 min-h-[44px] px-4 py-2 rounded-lg border border-slate-200 bg-slate-50 text-sm font-medium text-slate-700 hover:border-aergas-navy hover:bg-aergas-light-blue/60 hover:text-aergas-navy-dark focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-aergas-navy focus-visible:ring-offset-1 transition-colors">
                            <i class="{{ $extra['icon'] }} text-aergas-navy" aria-hidden="true"></i>
                            <span>{{ $extra['label'] }}</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @endif
    @else
        <div class="rounded-xl border border-slate-200 bg-white p-6 sm:p-8 text-center">
            <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-full bg-slate-100 text-slate-500">
                <i class="fas fa-lock text-lg" aria-hidden="true"></i>
            </div>
            <h2 class="text-base font-semibold text-slate-900">Belum Ada Modul yang Dapat Diakses</h2>
            <p class="mt-1 text-sm text-slate-600">
                Akun Anda belum memiliki akses modul input. Hubungi administrator untuk mengatur role akun Anda.
            </p>
        </div>
    @endif
</div>
@endsection
