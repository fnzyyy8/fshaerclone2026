<script setup lang="ts" generic="K extends string">
// Pill-style tab switcher (grey track, white active tab), e.g. Draw / Upload,
// built on v-btn-toggle.

export interface SegmentedTab<Key extends string = string> {
    key: Key;
    label: string;
    /** Font Awesome icon class, e.g. "fa-clock". */
    icon?: string;
    count?: number;
    countClass?: string;
}

defineProps<{ tabs: SegmentedTab<K>[] }>();

const active = defineModel<K>({ required: true });
</script>

<template>
    <v-btn-toggle v-model="active" mandatory rounded="xl" color="primary" variant="text" density="comfortable" class="bg-gray-100 p-1">
        <v-btn v-for="tab in tabs" :key="tab.key" :value="tab.key" rounded="lg" class="text-xs sm:text-sm" :class="{ 'bg-white! shadow-xs': active === tab.key }">
            <i v-if="tab.icon" class="fas mr-2" :class="tab.icon"></i>
            <span>{{ tab.label }}</span>
            <span v-if="tab.count !== undefined" class="ml-2 rounded-full px-2 py-0.5 text-xs" :class="tab.countClass ?? 'bg-gray-200 text-gray-600'">{{ tab.count }}</span>
        </v-btn>
    </v-btn-toggle>
</template>
