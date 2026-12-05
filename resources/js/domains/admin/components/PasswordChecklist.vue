<script setup lang="ts">
// Green/red ticks under the password fields of the user form.

defineProps<{ items: { ok: boolean; label: string }[] }>();
</script>

<template>
    <ul class="mt-2 space-y-1">
        <li v-for="item in items" :key="item.label" class="flex items-center gap-2 text-xs" :class="item.ok ? 'text-green-600' : 'text-red-600'">
            <i class="fas text-xs" :class="item.ok ? 'fa-check text-green-500' : 'fa-times text-red-500'"></i>
            {{ item.label }}
        </li>
    </ul>
</template>
