<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import type { NavLink } from '@/shared/types/layout';

// One sidebar entry as a Vuetify list item; `nested` is the smaller style used
// inside a group. Links to Inertia (Vue) pages open with router.visit, so the
// page changes without a full reload; Blade pages keep a normal link. The item
// stays a real <a>, so Ctrl/Cmd/Shift or middle click still opens a new tab.

const props = defineProps<{
    item: NavLink;
    nested?: boolean;
}>();

function open(event: MouseEvent | KeyboardEvent): void {
    if (!props.item.inertia || !props.item.href) return;
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    if ('button' in event && event.button !== 0) return;
    event.preventDefault();
    router.visit(props.item.href);
}

// Hovering (or tabbing to) a link loads its page in the background, so the click
// shows it at once. Kept 30 s; the current page is not fetched again.
function prefetch(): void {
    if (!props.item.inertia || !props.item.href || props.item.disabled || props.item.active) return;
    router.prefetch(props.item.href, { method: 'get' }, { cacheFor: '30s' });
}
</script>

<template>
    <v-list-item
        :href="item.disabled ? undefined : (item.href ?? undefined)"
        :disabled="item.disabled || !item.href"
        :active="item.active"
        :title="item.label"
        :density="nested ? 'compact' : 'default'"
        color="secondary"
        base-color="neutral"
        rounded="lg"
        @click="open"
        @mouseenter="prefetch"
        @focus="prefetch"
    >
        <template #prepend>
            <i class="fas mr-3 w-5 text-center" :class="[`fa-${item.icon}`, nested ? 'text-xs' : 'text-sm', { 'text-gray-400': !item.active }]"></i>
        </template>
        <template #append>
            <span v-if="item.badge" class="rounded-full px-2 py-0.5 text-xs" :class="item.disabled ? 'bg-gray-200 text-gray-500' : ['text-white', item.badgeClass]">
                {{ item.badge }}
            </span>
            <span v-else-if="item.dot" class="block h-2.5 w-2.5 animate-pulse rounded-full bg-red-500" :title="item.title"></span>
        </template>
    </v-list-item>
</template>
