<script setup lang="ts">
// Coloured number tile (icon, label, value), as in the stats rows of the
// Blade pages, e.g. <StatCard label="Total" :value="stats.total" icon="bell" color="blue" />.

withDefaults(
    defineProps<{
        label: string;
        value: number | string;
        /** Font Awesome icon name without the "fa-" prefix. */
        icon: string;
        color?: 'blue' | 'orange' | 'green' | 'purple' | 'red' | 'gray';
    }>(),
    { color: 'blue' },
);

// Full class names (not built from `color`) so Tailwind can find them.
const styles = {
    blue: { box: 'bg-blue-50 border-blue-200', icon: 'bg-blue-500', label: 'text-blue-600', value: 'text-blue-900' },
    orange: { box: 'bg-orange-50 border-orange-200', icon: 'bg-orange-500', label: 'text-orange-600', value: 'text-orange-900' },
    green: { box: 'bg-green-50 border-green-200', icon: 'bg-green-500', label: 'text-green-600', value: 'text-green-900' },
    purple: { box: 'bg-purple-50 border-purple-200', icon: 'bg-purple-500', label: 'text-purple-600', value: 'text-purple-900' },
    red: { box: 'bg-red-50 border-red-200', icon: 'bg-red-500', label: 'text-red-600', value: 'text-red-900' },
    gray: { box: 'bg-gray-50 border-gray-200', icon: 'bg-gray-500', label: 'text-gray-600', value: 'text-gray-900' },
} as const;
</script>

<template>
    <div class="rounded-lg border p-4" :class="styles[color].box">
        <div class="flex items-center">
            <div class="flex h-10 w-10 items-center justify-center rounded-lg text-white" :class="styles[color].icon">
                <i class="fas" :class="`fa-${icon}`"></i>
            </div>
            <div class="ml-4">
                <p class="text-sm font-medium" :class="styles[color].label">{{ label }}</p>
                <p class="text-2xl font-bold" :class="styles[color].value">{{ value }}</p>
            </div>
        </div>
    </div>
</template>
