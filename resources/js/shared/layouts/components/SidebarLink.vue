<script setup lang="ts">
import type { NavLink } from '@/shared/types/layout';

// One sidebar entry. `nested` renders the smaller style used inside a group.
// Plain <a> (full page load): most targets are still Blade pages.

defineProps<{
    item: NavLink;
    nested?: boolean;
}>();
</script>

<template>
    <span
        v-if="item.disabled || !item.href"
        class="flex cursor-not-allowed items-center rounded-lg px-3 py-2.5 text-sm font-medium text-gray-400"
    >
        <i class="fas mr-3 w-5 text-lg text-gray-300" :class="`fa-${item.icon}`"></i>
        {{ item.label }}
        <span v-if="item.badge" class="ml-auto rounded-full bg-gray-200 px-2 py-1 text-xs text-gray-500">
            {{ item.badge }}
        </span>
    </span>

    <a
        v-else-if="nested"
        :href="item.href"
        :title="item.title"
        class="flex items-center rounded-lg px-3 py-2 text-sm transition-all duration-200"
        :class="item.active ? 'bg-aergas-orange/10 text-aergas-orange' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'"
    >
        <i class="fas mr-3 w-5 text-sm" :class="`fa-${item.icon}`"></i>
        <span class="flex-1">{{ item.label }}</span>
        <span v-if="item.badge" class="rounded-full px-2 py-0.5 text-xs text-white" :class="item.badgeClass">
            {{ item.badge }}
        </span>
    </a>

    <a
        v-else
        :href="item.href"
        :title="item.title"
        class="group flex items-center rounded-lg px-3 py-2.5 text-sm font-medium transition-all duration-200"
        :class="item.active ? 'sidebar-active' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'"
    >
        <i
            class="fas mr-3 w-5 text-lg"
            :class="[`fa-${item.icon}`, item.active ? 'text-aergas-orange' : 'text-gray-400 group-hover:text-gray-600']"
        ></i>
        <span class="flex-1">{{ item.label }}</span>
        <span v-if="item.badge" class="rounded-full px-2 py-1 text-xs text-white" :class="item.badgeClass">
            {{ item.badge }}
        </span>
        <span v-else-if="item.dot" class="block h-2.5 w-2.5 animate-pulse rounded-full bg-red-500"></span>
        <span v-else-if="item.active" class="h-2 w-2 rounded-full bg-aergas-orange"></span>
    </a>
</template>
