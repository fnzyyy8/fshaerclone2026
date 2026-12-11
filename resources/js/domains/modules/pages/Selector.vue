<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import type { InputModule, JalurExtraLink } from '@/domains/modules/types/module';
import EmptyState from '@/shared/components/ui/EmptyState.vue';

// /pilih-modul — was resources/views/modules/selector.blade.php.

defineProps<{
    userName: string;
    modules: InputModule[];
    jalurExtras: JalurExtraLink[];
}>();

setLayoutProps({ title: 'Pilih Modul' });
</script>

<template>
    <Head title="Pilih Modul" />

    <div class="mx-auto max-w-4xl px-4 py-6 sm:px-6 sm:py-10">
        <div class="mb-6 sm:mb-8">
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 sm:text-3xl">Pilih Modul Input</h1>
            <p class="mt-1.5 text-sm text-slate-600 sm:text-base">
                Halo, <span class="font-semibold text-slate-800">{{ userName }}</span>. Pilih modul di bawah untuk langsung
                membuka halaman pembuatan data.
            </p>
        </div>

        <template v-if="modules.length > 0">
            <div class="grid gap-4 sm:gap-5" :class="modules.length === 1 ? 'max-w-md grid-cols-1' : 'grid-cols-1 sm:grid-cols-2'">
                <v-card
                    v-for="module in modules"
                    :key="module.key"
                    :href="module.url"
                    variant="flat"
                    rounded="xl"
                    border
                    class="group flex! min-h-[136px] flex-col justify-between p-5! shadow-xs hover:border-aergas-navy! sm:p-6!"
                >
                    <div class="flex items-start gap-4">
                        <div
                            class="flex h-12 w-12 shrink-0 items-center justify-center rounded-lg bg-aergas-navy/10 text-aergas-navy transition-colors duration-150 group-hover:bg-aergas-navy group-hover:text-white"
                        >
                            <i class="text-xl" :class="module.icon" aria-hidden="true"></i>
                        </div>
                        <div class="min-w-0 flex-1">
                            <h2 class="text-base font-semibold text-slate-900 transition-colors group-hover:text-aergas-navy-dark sm:text-lg">
                                {{ module.title }}
                            </h2>
                            <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ module.description }}</p>
                        </div>
                    </div>
                    <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-3">
                        <span class="inline-flex items-center gap-2 text-sm font-semibold text-aergas-navy group-hover:text-aergas-navy-dark">
                            <i class="fas fa-plus-circle text-aergas-orange" aria-hidden="true"></i>
                            {{ module.action }}
                        </span>
                        <i class="fas fa-chevron-right text-xs text-slate-400 transition-colors group-hover:text-aergas-navy" aria-hidden="true"></i>
                    </div>
                </v-card>
            </div>

            <v-card v-if="jalurExtras.length > 0" variant="flat" rounded="xl" border class="mt-6 p-4! shadow-xs sm:mt-8 sm:p-5!">
                <h2 class="mb-3 text-sm font-semibold text-slate-700">Input Data Pendukung Jalur</h2>
                <div class="flex flex-wrap gap-2.5">
                    <v-btn v-for="extra in jalurExtras" :key="extra.url" :href="extra.url" color="primary" variant="outlined">
                        <i class="mr-2" :class="extra.icon" aria-hidden="true"></i>{{ extra.label }}
                    </v-btn>
                </div>
            </v-card>
        </template>

        <v-card v-else variant="flat" rounded="xl" border class="shadow-xs">
            <EmptyState
                icon="lock"
                title="Belum Ada Modul yang Dapat Diakses"
                description="Akun Anda belum memiliki akses modul input. Hubungi administrator untuk mengatur role akun Anda."
            />
        </v-card>
    </div>
</template>
