<script setup lang="ts">
import { mdiAlertCircle, mdiBell, mdiCheck, mdiCheckAll, mdiClockOutline, mdiDelete } from '@mdi/js';
import { Head, setLayoutProps } from '@inertiajs/vue3';
import NotificationFilterBar from '@/domains/notifications/components/NotificationFilterBar.vue';
import { useNotificationActions } from '@/domains/notifications/composables/useNotificationActions';
import type {
    Notification,
    NotificationFilters,
    NotificationStats,
    NotificationTypeOption,
} from '@/domains/notifications/types/notification';
import DataTable, { type DataTableColumn } from '@/shared/components/ui/DataTable.vue';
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
    { q: '', is_read: '', type: '', priority: '', per_page: '' },
    props.filters,
);

const { busy, markAsRead, markAllAsRead, remove, refresh } = useNotificationActions();

const columns: DataTableColumn[] = [
    { key: 'notification', label: 'Notifikasi' },
    { key: 'type', label: 'Tipe', class: 'whitespace-nowrap' },
    { key: 'priority', label: 'Prioritas' },
    { key: 'time', label: 'Waktu', class: 'whitespace-nowrap' },
    { key: 'actions', label: 'Aksi', class: 'text-right whitespace-nowrap' },
];

const priorityIcons = {
    urgent: { color: 'error', icon: 'fa-exclamation-triangle' },
    high: { color: '#f97316', icon: 'fa-exclamation-circle' },
    medium: { color: 'primary', icon: 'fa-info-circle' },
    low: { color: 'neutral', icon: 'fa-bell' },
} as const;

const priorityColors = { urgent: 'error', high: '#f97316', medium: 'primary', low: 'neutral' } as const;

const typeLabel = (type: string) => type.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
const shortMessage = (text: string) => (text.length > 150 ? `${text.slice(0, 150)}...` : text);
</script>

<template>
    <Head title="Notifications" />

    <div class="mx-auto max-w-6xl space-y-6">
        <v-card variant="flat" rounded="lg" border class="p-6! shadow-xs">
            <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
                <h1 class="text-2xl font-bold text-gray-900">Notifications</h1>
                <div class="flex items-center gap-3">
                    <v-btn :disabled="busy || stats.unread === 0" @click="markAllAsRead" color="primary" variant="flat">
                        <i class="fas fa-check-double mr-2"></i>Mark All Read
                    </v-btn>
                    <v-btn @click="refresh" color="neutral" variant="tonal">
                        <i class="fas fa-sync-alt mr-2"></i>Refresh
                    </v-btn>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                <StatCard label="Total" :value="stats.total" :icon="mdiBell" color="blue" />
                <StatCard label="Unread" :value="stats.unread" :icon="mdiAlertCircle" color="orange" />
                <StatCard label="Read" :value="stats.read" :icon="mdiCheck" color="green" />
                <StatCard label="7 Hari Terakhir" :value="stats.last_7_days" :icon="mdiClockOutline" color="purple" />
            </div>
        </v-card>

        <NotificationFilterBar v-model="filters" :types="types" @reset="reset" />

        <DataTable
            :columns="columns"
            :paginator="notifications"
            :per-page-options="[5, 15, 25, 50]"
            @per-page="(n) => (filters.per_page = n === 5 ? '' : String(n))"
            row-key="id"
            empty-title="No notifications found"
            empty-description="You don't have any notifications matching the current filters."
            @page="goToPage"
        >
            <template #cell-notification="{ row }">
                <div class="flex items-start gap-3">
                    <v-avatar size="36" :color="priorityIcons[row.priority ?? 'low'].color" variant="tonal" class="shrink-0">
                        <i class="fas" :class="priorityIcons[row.priority ?? 'low'].icon"></i>
                    </v-avatar>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 text-sm text-gray-900" :class="row.is_read ? 'font-medium' : 'font-semibold'">
                            {{ row.title }}
                            <span v-if="!row.is_read" class="h-2 w-2 shrink-0 rounded-full bg-blue-500" title="Belum dibaca"></span>
                        </div>
                        <p class="mt-0.5 text-sm text-gray-600">{{ shortMessage(row.message) }}</p>
                    </div>
                </div>
            </template>
            <template #cell-type="{ row }">
                <v-chip size="small" variant="tonal" color="neutral">{{ typeLabel(row.type) }}</v-chip>
            </template>
            <template #cell-priority="{ row }">
                <v-chip size="small" variant="tonal" class="capitalize" :color="priorityColors[row.priority ?? 'medium']">{{ row.priority ?? 'medium' }}</v-chip>
            </template>
            <template #cell-time="{ row }">
                <div class="text-xs text-gray-600">{{ row.created_at_human }}</div>
                <div v-if="row.is_read && row.read_at_human" class="text-xs text-gray-400">Read {{ row.read_at_human }}</div>
            </template>
            <template #cell-actions="{ row }">
                <v-btn v-if="!row.is_read" :icon="mdiCheckAll" variant="text" size="small" color="primary" title="Mark as Read" :disabled="busy" @click="markAsRead(row.id)" />
                <v-btn :icon="mdiDelete" variant="text" size="small" color="error" title="Delete" :disabled="busy" @click="remove(row.id)" />
            </template>
        </DataTable>
    </div>
</template>
