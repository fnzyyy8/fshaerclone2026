<script setup lang="ts">
import SidebarLink from '@/shared/layouts/components/SidebarLink.vue';
import type { NavGroup } from '@/shared/types/layout';

// Collapsible sidebar section (Dashboard, Jalur Management, Tracer Review, ...).
// Open/closed state lives in the parent v-list (`opened`, keyed by label), which
// starts with the group of the current page open.

defineProps<{
    item: NavGroup;
}>();
</script>

<template>
    <!-- Vuetify indents children by the icon column (40 px) + 16 px: too far for a narrow
         sidebar with truncated labels. Keep a small step only. -->
    <v-list-group :value="item.label" style="--v-list-group-prepend: 12px; --v-list-indent: 0px">
        <template #activator="{ props: activator }">
            <v-list-item v-bind="activator" :active="item.active" color="secondary" base-color="neutral" rounded="lg">
                <template #prepend>
                    <i class="fas mr-3 w-5 text-center text-sm" :class="[`fa-${item.icon}`, { 'text-gray-400': !item.active }]"></i>
                </template>
                <!-- Badge in the title slot: the append slot holds the group's chevron. -->
                <template #title>
                    <span class="flex items-center justify-between gap-2">
                        {{ item.label }}
                        <span v-if="item.badge" class="rounded-full px-2 py-0.5 text-xs text-white" :class="item.badgeClass">{{ item.badge }}</span>
                    </span>
                </template>
            </v-list-item>
        </template>

        <SidebarLink v-for="child in item.children" :key="child.label" :item="child" nested />
    </v-list-group>
</template>
