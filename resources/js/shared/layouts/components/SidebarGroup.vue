<script setup lang="ts">
import { ref } from 'vue';
import SidebarLink from '@/shared/layouts/components/SidebarLink.vue';
import type { NavGroup } from '@/shared/types/layout';

// Collapsible sidebar section (Dashboard, Jalur Management, Tracer Review, ...).
// Starts open when one of its links is the current page.

const props = defineProps<{
    item: NavGroup;
}>();

const open = ref(props.item.active);
</script>

<template>
    <div class="space-y-1">
        <button
            type="button"
            :aria-expanded="open"
            class="group flex w-full items-center rounded-lg px-3 py-2.5 text-sm font-medium transition-all duration-200"
            :class="item.active ? 'sidebar-active' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'"
            @click="open = !open"
        >
            <i
                class="fas mr-3 w-5 text-lg"
                :class="[`fa-${item.icon}`, item.active ? 'text-aergas-orange' : 'text-gray-400 group-hover:text-gray-600']"
            ></i>
            <span class="flex-1 text-left">{{ item.label }}</span>
            <span v-if="item.badge" class="mr-2 rounded-full px-2 py-1 text-xs text-white" :class="item.badgeClass">
                {{ item.badge }}
            </span>
            <i class="fas fa-chevron-down text-xs transition-transform duration-200" :class="{ 'rotate-180': open }"></i>
        </button>

        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 -translate-y-1"
            leave-active-class="transition ease-in duration-150"
            leave-to-class="opacity-0 -translate-y-1"
        >
            <div v-if="open" class="mt-1 ml-6 space-y-1">
                <SidebarLink v-for="child in item.children" :key="child.label" :item="child" nested />
            </div>
        </Transition>
    </div>
</template>
