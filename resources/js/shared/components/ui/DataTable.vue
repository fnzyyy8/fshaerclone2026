<script setup lang="ts" generic="T extends object">
import { computed } from 'vue';
import EmptyState from '@/shared/components/ui/EmptyState.vue';
import type { Paginator } from '@/shared/types/pagination';

// Vuetify VDataTableServer for a Laravel paginator (`->paginate()` sent as an Inertia prop).
// Sorting (column headers), "1-15 dari 120", rows per page and page buttons all live in the
// table; the page reloads through Inertia, so the table only emits what the user changed:
//   <DataTable :columns="columns" :paginator="items" row-key="id"
//              :sort="{ by: filters.sort_by, direction: filters.sort_direction }"
//              :per-page-options="[15, 25, 50]"
//              @page="goToPage" @sort="applySort" @per-page="(n) => (filters.per_page = String(n))">
//     <template #cell-status="{ row }"><StatusBadge :status="row.status" /></template>
//   </DataTable>
// Each cell shows row[column.key] unless a `cell-<key>` slot is given; a `head-<key>`
// slot replaces a column's header text.
// Without `perPageOptions` the rows-per-page select is hidden; `hideFooter` hides the whole
// footer, for a short list that is not paged (pass all rows as one page).

export interface DataTableColumn {
    key: string;
    label: string;
    /** Extra classes for the <th> and <td> of this column. */
    class?: string;
    /** Extra classes for the <td> only (e.g. align-top for multi-line rows). */
    cellClass?: string;
    /** Server field to sort by (the `sort_by` value); leave out for a column that cannot be sorted. */
    sortKey?: string;
}

export interface DataTableSort {
    by: string;
    /** 'asc', 'desc', or '' for the server's default order. */
    direction: string;
}

interface TableOptions {
    page: number;
    itemsPerPage: number;
    sortBy: readonly { key: string; order?: boolean | 'asc' | 'desc' }[];
}

const props = withDefaults(
    defineProps<{
        columns: DataTableColumn[];
        paginator: Pick<Paginator<T>, 'data' | 'current_page' | 'per_page' | 'total'>;
        rowKey: keyof T & string;
        sort?: DataTableSort;
        perPageOptions?: number[];
        loading?: boolean;
        emptyTitle?: string;
        emptyDescription?: string;
        hideFooter?: boolean;
    }>(),
    { sort: undefined, perPageOptions: undefined, loading: false, emptyTitle: 'Belum ada data', emptyDescription: '', hideFooter: false },
);

const emit = defineEmits<{
    page: [page: number];
    sort: [sort: DataTableSort];
    perPage: [perPage: number];
}>();

defineSlots<{
    [key: `cell-${string}`]: (props: { row: T; index: number }) => unknown;
    [key: `head-${string}`]: () => unknown;
    empty?: () => unknown;
}>();

// A sortable column is keyed by its sort field, so the table's sortBy maps straight
// onto `sort_by`; `slots` maps that key back to the column's `cell-<key>` slot.
const headers = computed(() =>
    props.columns.map((column) => ({
        key: column.sortKey ?? column.key,
        title: column.label,
        sortable: Boolean(column.sortKey),
        headerProps: { class: column.class },
        cellProps: { class: [column.class, column.cellClass] },
    })),
);

const slots = computed(() => props.columns.map((column) => ({ field: column.sortKey ?? column.key, name: column.key })));

const sortBy = computed(() =>
    props.sort?.by ? [{ key: props.sort.by, order: props.sort.direction === 'asc' ? ('asc' as const) : ('desc' as const) }] : [],
);

const itemsPerPageOptions = computed(() =>
    (props.perPageOptions ?? [props.paginator.per_page]).map((n) => ({ value: n, title: String(n) })),
);

// Row types are plain interfaces (no index signature), so read a column by name here.
function cellValue(row: T, key: string): unknown {
    return (row as Record<string, unknown>)[key] ?? '-';
}

// One user action can change several options at once (a new sort also resets the
// page), so emit only the one that matters, in this order: sort, per page, page.
function onOptions(options: TableOptions): void {
    const next = options.sortBy[0];
    const by = next?.key ?? '';
    const direction = next ? (next.order === 'asc' ? 'asc' : 'desc') : '';
    const currentBy = props.sort?.by ?? '';
    const currentDirection = currentBy ? props.sort?.direction || 'desc' : '';

    if (by !== currentBy || direction !== currentDirection) {
        emit('sort', { by, direction });
    } else if (options.itemsPerPage !== props.paginator.per_page) {
        emit('perPage', options.itemsPerPage);
    } else if (options.page !== props.paginator.current_page) {
        emit('page', options.page);
    }
}
</script>

<template>
    <v-card variant="flat" rounded="lg" border class="overflow-hidden! shadow-xs">
        <v-data-table-server
            :headers="headers"
            :items="paginator.data"
            :items-length="paginator.total"
            :page="paginator.current_page"
            :items-per-page="paginator.per_page"
            :items-per-page-options="itemsPerPageOptions"
            :sort-by="sortBy"
            :item-value="rowKey"
            :loading="loading"
            :hide-default-footer="hideFooter"
            :class="{ 'hide-per-page': !perPageOptions }"
            loading-text="Memuat data..."
            items-per-page-text="Baris per halaman:"
            page-text="{0}-{1} dari {2}"
            hover
            striped="even"
            @update:options="onOptions"
        >
            <template v-for="slot in slots" :key="slot.field" #[`item.${slot.field}`]="{ item, index }">
                <slot :name="`cell-${slot.name}`" :row="item" :index="index">
                    {{ cellValue(item, slot.name) }}
                </slot>
            </template>
            <template
                v-for="slot in slots.filter((s) => $slots[`head-${s.name}`])"
                :key="`head-${slot.field}`"
                #[`header.${slot.field}`]
            >
                <slot :name="`head-${slot.name}`" />
            </template>
            <template #no-data>
                <slot name="empty">
                    <EmptyState :title="emptyTitle" :description="emptyDescription" />
                </slot>
            </template>
        </v-data-table-server>
    </v-card>
</template>

<style scoped>
/* Room above and below the content of every row, so multi-line cells do not touch the row lines. */
:deep(.v-data-table__tbody > tr > td) {
    padding-top: 0.75rem !important;
    padding-bottom: 0.75rem !important;
}

.hide-per-page :deep(.v-data-table-footer__items-per-page) {
    display: none;
}
</style>
