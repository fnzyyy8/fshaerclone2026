<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import NotificationFilterBar from '@/domains/notifications/components/NotificationFilterBar.vue';
import NotificationItem from '@/domains/notifications/components/NotificationItem.vue';
import { useNotificationActions } from '@/domains/notifications/composables/useNotificationActions';
import type {
    Notification,
    NotificationFilters,
    NotificationStats,
    NotificationTypeOption,
} from '@/domains/notifications/types/notification';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import Pagination from '@/shared/components/ui/Pagination.vue';
import StatCard from '@/shared/components/ui/StatCard.vue';
import { useListFilters } from '@/shared/composables/useListFilters';
import type { Paginator } from '@/shared/types/pagination';

// /notifications — was resources/views/notifications/index.blade.php.

const props = defineProps<{
    notifications: Paginator<Notification>;
    stats: NotificationStats;
    filters: NotificationFilters;
    types: NotificationTypeOption[];
}>();

setLayoutProps({ title: 'Notifications' });

const { filters, goToPage, reset } = useListFilters<NotificationFilters>(
    '/notifications',
    { q: '', is_read: '', type: '', priority: '' },
    props.filters,
);

const { busy, markAsRead, markAllAsRead, remove, refresh } = useNotificationActions();
</script>

<template>
    <Head title="Notifications" />

    <div class="mx-auto max-w-6xl space-y-6">
        <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-900">Notifications</h1>
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        :disabled="busy || stats.unread === 0"
                        class="rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-aergas-orange/90 disabled:opacity-50"
                        @click="markAllAsRead"
                    >
                        <i class="fas fa-check-double mr-2"></i>Mark All Read
                    </button>
                    <button
                        type="button"
                        class="rounded-lg bg-gray-100 px-4 py-2 text-sm font-medium text-gray-700 transition-colors hover:bg-gray-200"
                        @click="refresh"
                    >
                        <i class="fas fa-sync-alt mr-2"></i>Refresh
                    </button>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <StatCard label="Total" :value="stats.total" icon="bell" color="blue" />
                <StatCard label="Unread" :value="stats.unread" icon="exclamation-circle" color="orange" />
                <StatCard label="Read" :value="stats.read" icon="check" color="green" />
                <StatCard label="7 Hari Terakhir" :value="stats.last_7_days" icon="clock" color="purple" />
            </div>
        </div>

        <NotificationFilterBar v-model="filters" :types="types" @reset="reset" />

        <div class="overflow-hidden rounded-lg border border-gray-200 bg-white shadow-xs">
            <div class="border-b border-gray-200 p-6">
                <h2 class="text-lg font-semibold text-gray-900">Your Notifications</h2>
            </div>

            <div v-if="notifications.data.length > 0" class="divide-y divide-gray-200">
                <NotificationItem
                    v-for="notification in notifications.data"
                    :key="notification.id"
                    :notification="notification"
                    :busy="busy"
                    @read="markAsRead"
                    @delete="remove"
                />
            </div>
            <EmptyState
                v-else
                icon="bell-slash"
                title="No notifications found"
                description="You don't have any notifications matching the current filters."
            />

            <Pagination :paginator="notifications" @change="goToPage" />
        </div>
    </div>
</template>
