<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import { useToast, type ToastType } from '@/shared/composables/useToast';

// Renders the toasts from useToast(). Mounted once in AppLayout.
// Also turns Laravel flash messages (->with('success', ...)) into toasts,
// like the @if(session('success')) block in layouts/app.blade.php.

const toast = useToast();
const page = usePage();

const styles: Record<ToastType, { icon: string; border: string; badge: string }> = {
    success: { icon: 'fa-check-circle', border: 'border-l-emerald-500', badge: 'bg-emerald-100 text-emerald-600' },
    error: { icon: 'fa-times-circle', border: 'border-l-red-500', badge: 'bg-red-100 text-red-600' },
    warning: { icon: 'fa-exclamation-triangle', border: 'border-l-amber-500', badge: 'bg-amber-100 text-amber-600' },
    info: { icon: 'fa-info-circle', border: 'border-l-blue-500', badge: 'bg-blue-100 text-blue-600' },
};

watch(
    () => page.props.flash,
    (flash) => {
        if (flash.success) toast.success(flash.success);
        if (flash.warning) toast.warning(flash.warning);
        if (flash.error) toast.error(flash.error);
    },
    { immediate: true },
);
</script>

<template>
    <div class="pointer-events-none fixed top-20 right-6 z-10000 flex flex-col gap-3">
        <TransitionGroup
            enter-active-class="transition duration-300 ease-out"
            enter-from-class="translate-x-full opacity-0"
            leave-active-class="transition duration-300 ease-in"
            leave-to-class="translate-x-full opacity-0"
        >
            <div
                v-for="item in toast.toasts.value"
                :key="item.id"
                role="status"
                class="pointer-events-auto flex max-w-[400px] min-w-[300px] items-center gap-3 rounded-xl border-l-4 bg-white px-5 py-4 shadow-lg"
                :class="styles[item.type].border"
            >
                <div
                    class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full text-sm"
                    :class="styles[item.type].badge"
                >
                    <i class="fas" :class="styles[item.type].icon"></i>
                </div>
                <div class="flex-1 text-sm leading-normal text-gray-700">{{ item.message }}</div>
                <button
                    type="button"
                    class="shrink-0 text-gray-400 transition-colors hover:text-gray-600"
                    aria-label="Tutup"
                    @click="toast.dismiss(item.id)"
                >
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </TransitionGroup>
    </div>
</template>
