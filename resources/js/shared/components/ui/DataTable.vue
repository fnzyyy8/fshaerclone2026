<script setup lang="ts" generic="T extends Record<string, unknown>">
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import LoadingSpinner from '@/shared/components/ui/LoadingSpinner.vue';

// Table with the look of the Blade index pages (gray header, divided rows).
// Each cell shows row[column.key] unless a `cell-<key>` slot is given:
//   <DataTable :columns="columns" :rows="items.data" row-key="id">
//     <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
//   </DataTable>
// Put <Pagination> in the `footer` slot.

export interface DataTableColumn {
    key: string;
    label: string;
    /** Extra classes for the <th> and <td> of this column. */
    class?: string;
}

withDefaults(
    defineProps<{
        columns: DataTableColumn[];
        rows: T[];
        rowKey: keyof T & string;
        loading?: boolean;
        emptyTitle?: string;
        emptyDescription?: string;
    }>(),
    { loading: false, emptyTitle: 'Belum ada data', emptyDescription: '' },
);

defineSlots<
    {
        [key: `cell-${string}`]: (props: { row: T; index: number }) => unknown;
    } & {
        empty?: () => unknown;
        footer?: () => unknown;
    }
>();
</script>

<template>
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xs">
        <div v-if="loading" class="p-8">
            <LoadingSpinner label="Memuat data..." size="lg" />
        </div>

        <div v-else class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200">
                <thead class="bg-gray-50">
                    <tr>
                        <th
                            v-for="column in columns"
                            :key="column.key"
                            scope="col"
                            class="px-4 py-3 text-left text-xs font-medium tracking-wider text-gray-500 uppercase"
                            :class="column.class"
                        >
                            {{ column.label }}
                        </th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    <tr v-for="(row, index) in rows" :key="String(row[rowKey])" class="hover:bg-gray-50">
                        <td
                            v-for="column in columns"
                            :key="column.key"
                            class="px-4 py-3 text-sm text-gray-900"
                            :class="column.class"
                        >
                            <slot :name="`cell-${column.key}`" :row="row" :index="index">
                                {{ row[column.key] ?? '-' }}
                            </slot>
                        </td>
                    </tr>

                    <tr v-if="rows.length === 0">
                        <td :colspan="columns.length">
                            <slot name="empty">
                                <EmptyState :title="emptyTitle" :description="emptyDescription" />
                            </slot>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <slot name="footer" />
    </div>
</template>
