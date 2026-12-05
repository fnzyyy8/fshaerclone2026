<script setup lang="ts">
import { computed } from 'vue';
import type { Notification } from '@/domains/notifications/types/notification';

// One row of the notification list: priority icon, title, badges, message,
// time, and the Mark as Read / Delete actions (emitted to the page).

const props = defineProps<{
    notification: Notification;
    busy?: boolean;
}>();

defineEmits<{
    read: [id: number];
    delete: [id: number];
}>();

const priorityIcons = {
    urgent: { circle: 'bg-red-500', icon: 'fa-exclamation-triangle' },
    high: { circle: 'bg-orange-500', icon: 'fa-exclamation-circle' },
    medium: { circle: 'bg-blue-500', icon: 'fa-info-circle' },
    low: { circle: 'bg-gray-400', icon: 'fa-bell' },
} as const;

const priorityBadges = {
    urgent: 'bg-red-100 text-red-800',
    high: 'bg-orange-100 text-orange-800',
    low: 'bg-gray-100 text-gray-600',
} as const;

const icon = computed(() => priorityIcons[props.notification.priority ?? 'low']);

// "medium" is the default, so it gets no badge (same as the Blade page).
const priorityBadge = computed(() => {
    const priority = props.notification.priority;
    return priority && priority !== 'medium' ? priorityBadges[priority] : null;
});

const typeLabel = computed(() =>
    props.notification.type.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase()),
);

const message = computed(() => {
    const text = props.notification.message;
    return text.length > 150 ? `${text.slice(0, 150)}...` : text;
});
</script>

<template>
    <div class="p-6 transition-colors hover:bg-gray-50" :class="{ 'bg-blue-50/30': !notification.is_read }">
        <div class="flex items-start space-x-4">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full text-white" :class="icon.circle">
                <i class="fas" :class="icon.icon"></i>
            </div>

            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h3 class="text-sm text-gray-900" :class="notification.is_read ? 'font-medium' : 'font-semibold'">
                        {{ notification.title }}
                    </h3>
                    <div class="flex items-center space-x-2">
                        <span class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-600">{{ typeLabel }}</span>
                        <span v-if="priorityBadge" class="rounded-full px-2 py-1 text-xs capitalize" :class="priorityBadge">
                            {{ notification.priority }}
                        </span>
                        <span v-if="!notification.is_read" class="h-2 w-2 rounded-full bg-blue-500" title="Belum dibaca"></span>
                    </div>
                </div>

                <p class="mt-1 text-sm text-gray-600">{{ message }}</p>

                <div class="mt-2 flex items-center justify-between">
                    <div class="flex items-center space-x-4 text-xs text-gray-500">
                        <span>{{ notification.created_at_human }}</span>
                        <span v-if="notification.is_read && notification.read_at_human">Read {{ notification.read_at_human }}</span>
                    </div>

                    <div class="flex items-center space-x-3">
                        <button
                            v-if="!notification.is_read"
                            type="button"
                            :disabled="busy"
                            class="text-sm font-medium text-blue-600 hover:text-blue-800 disabled:opacity-50"
                            @click="$emit('read', notification.id)"
                        >
                            Mark as Read
                        </button>
                        <button
                            type="button"
                            :disabled="busy"
                            class="text-sm font-medium text-red-600 hover:text-red-800 disabled:opacity-50"
                            @click="$emit('delete', notification.id)"
                        >
                            Delete
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
