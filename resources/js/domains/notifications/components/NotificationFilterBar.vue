<script setup lang="ts">
import type { NotificationFilters, NotificationTypeOption } from '@/domains/notifications/types/notification';
import FilterSelect from '@/shared/components/ui/FilterSelect.vue';
import SearchInput from '@/shared/components/ui/SearchInput.vue';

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
    <div class="grid grid-cols-1 gap-4 rounded-lg border border-gray-200 bg-white p-6 shadow-xs md:grid-cols-5">
        <div class="md:col-span-2">
            <label class="mb-2 block text-sm font-medium text-gray-700">Search</label>
            <SearchInput v-model="filters.q" placeholder="Search title or message..." />
        </div>
        <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">Status</label>
            <FilterSelect v-model="filters.is_read" :options="statusOptions" all-label="All" aria-label="Status" />
        </div>
        <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">Type</label>
            <FilterSelect v-model="filters.type" :options="types" all-label="All Types" aria-label="Type" />
        </div>
        <div>
            <label class="mb-2 block text-sm font-medium text-gray-700">Priority</label>
            <div class="flex gap-2">
                <FilterSelect v-model="filters.priority" :options="priorityOptions" all-label="All Priorities" aria-label="Priority" />
                <button
                    type="button"
                    class="shrink-0 rounded-lg bg-gray-100 px-3 text-gray-600 hover:bg-gray-200"
                    title="Reset filter"
                    @click="$emit('reset')"
                >
                    <i class="fas fa-undo"></i>
                </button>
            </div>
        </div>
    </div>
</template>
