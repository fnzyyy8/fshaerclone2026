<script setup lang="ts" generic="K extends string">
// Pill-style tab switcher (grey track, white active tab), e.g. Draw / Upload.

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
    <div class="inline-flex rounded-xl bg-gray-100 p-1">
        <button
            v-for="tab in tabs"
            :key="tab.key"
            type="button"
            class="inline-flex flex-1 items-center justify-center gap-2 rounded-lg px-3.5 py-2 text-xs transition-all sm:flex-initial sm:text-sm"
            :class="active === tab.key ? 'bg-white font-semibold text-aergas-navy shadow-xs' : 'font-medium text-gray-600 hover:text-gray-900'"
            @click="active = tab.key"
        >
            <i v-if="tab.icon" class="fas" :class="tab.icon"></i>
            <span>{{ tab.label }}</span>
            <span v-if="tab.count !== undefined" class="rounded-full px-2 py-0.5 text-xs" :class="tab.countClass ?? 'bg-gray-200 text-gray-600'">{{ tab.count }}</span>
        </button>
    </div>
</template>
