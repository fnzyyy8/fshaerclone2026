import { router } from '@inertiajs/vue3';
import { reactive, watch } from 'vue';

// Filters + page of an index page, kept in the URL query string.
// Replaces savePageState/restorePageState (sessionStorage) of the Blade index
// pages: because the state is in the URL, "Back" from a detail page, reload and
// shared links all restore it without extra code.
//
// Usage:
//   const { filters, goToPage } = useListFilters('/sk', { search: '', status: '' }, props.filters);
//   <SearchInput v-model="filters.search" />
//   <DataTable :paginator="props.items" @page="goToPage" ... />  (or <Pagination> without a table)

type FilterValue = string | number | boolean | null;

export function useListFilters<T extends Record<string, FilterValue>>(
    url: string,
    defaults: T,
    initial: Partial<T> = {},
    debounceMs = 300,
) {
    const filters = reactive({ ...defaults, ...initial }) as T;

    let timer: number | undefined;

    function visit(page?: number): void {
        // Leave out empty values so the URL stays short.
        const query: Record<string, FilterValue> = {};
        for (const [key, value] of Object.entries(filters)) {
            if (value !== '' && value !== null && value !== false) {
                query[key] = value;
            }
        }
        if (page && page > 1) {
            query.page = page;
        }

        router.get(url, query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    }

    // Any filter change starts again from page 1, after a short pause for typing.
    watch(
        () => ({ ...filters }),
        () => {
            window.clearTimeout(timer);
            timer = window.setTimeout(() => visit(), debounceMs);
        },
    );

    function goToPage(page: number): void {
        window.clearTimeout(timer);
        visit(page);
    }

    function reset(): void {
        Object.assign(filters, defaults);
    }

    return { filters, goToPage, reset };
}
