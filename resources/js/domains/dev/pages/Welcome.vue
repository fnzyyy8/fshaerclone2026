<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Starter page that proves the Laravel → Inertia → Vue pipeline works.
// Page-specific props are typed with defineProps; shared props come from usePage().
defineProps<{
    laravelVersion: string;
}>();

const user = computed(() => usePage().props.auth.user);
</script>

<template>
    <Head title="Vue" />

    <div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
        <h1 class="text-xl font-semibold text-gray-900">Inertia + Vue aktif</h1>
        <p class="mt-2 text-sm text-gray-600">
            Halo, {{ user?.name }}. Halaman ini dirender oleh Vue lewat Inertia di Laravel {{ laravelVersion }}.
        </p>
    </div>
</template>
