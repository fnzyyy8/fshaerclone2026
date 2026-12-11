<script setup lang="ts">
import type { NotificationFilters, NotificationTypeOption } from '@/domains/notifications/types/notification';
import FilterBar from '@/shared/components/ui/FilterBar.vue';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';

// Search + status / type / priority filters. Edits the filters object from
// useListFilters, which reloads the list on change (no "Filter" button needed).

defineProps<{
    types: NotificationTypeOption[];
}>();

const filters = defineModel<NotificationFilters>({ required: true });

defineEmits<{
    reset: [];
}>();

const statusOptions = [
    { value: '0', label: 'Unread' },
    { value: '1', label: 'Read' },
];

const priorityOptions = [
    { value: 'low', label: 'Low' },
    { value: 'medium', label: 'Medium' },
    { value: 'high', label: 'High' },
    { value: 'urgent', label: 'Urgent' },
];
</script>

<template>
    <FilterBar v-model:search="filters.q" placeholder="Search title or message..." @reset="$emit('reset')">
        <FilterSelect v-model="filters.is_read" :options="statusOptions" all-label="All Status" aria-label="Status" />
        <FilterSelect v-model="filters.type" :options="types" all-label="All Types" aria-label="Type" />
        <FilterSelect v-model="filters.priority" :options="priorityOptions" all-label="All Priorities" aria-label="Priority" />
    </FilterBar>
</template>
