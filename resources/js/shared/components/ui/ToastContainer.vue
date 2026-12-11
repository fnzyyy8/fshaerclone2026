<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { watch } from 'vue';
import { useToast } from '@/shared/composables/useToast';

// Renders the toasts from useToast(). Mounted once in AppLayout.
// Also turns Laravel flash messages (->with('success', ...)) into toasts,
// like the @if(session('success')) block in layouts/app.blade.php.

const toast = useToast();
const page = usePage();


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
            <v-alert
                v-for="item in toast.toasts.value"
                :key="item.id"
                role="status"
                :type="item.type"
                variant="flat"
                bg-color="white"
                border="start"
                elevation="6"
                rounded="xl"
                density="compact"
                closable
                class="pointer-events-auto max-w-[400px] min-w-[300px] text-sm text-gray-700"
                @click:close="toast.dismiss(item.id)"
            >
                {{ item.message }}
            </v-alert>
        </TransitionGroup>
    </div>
</template>
