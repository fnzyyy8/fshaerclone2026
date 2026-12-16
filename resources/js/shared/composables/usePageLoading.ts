import { router } from '@inertiajs/vue3';
import { computed, onBeforeUnmount, ref } from 'vue';

// Whether the page is busy: an Inertia visit is running (filter, page, sort, reload,
// delete) or an action wrapped in track() (an API call such as validate or delete).
//
// Rule for every list page: while it loads, disable each v-menu and its activator
// button (and pass it to <DataTable :loading>), so nobody acts on a row that is
// about to change.
//
// Usage:
//   const { loading, track } = usePageLoading();
//   <DataTable :loading="loading" ...>  <RowMenu :disabled="loading" ... />
//   const result = await track(() => deleteCustomer(reff));

export function usePageLoading() {
    const visiting = ref(false);
    const actions = ref(0);

    const stopStart = router.on('start', () => {
        visiting.value = true;
    });
    const stopFinish = router.on('finish', () => {
        visiting.value = false;
    });
    onBeforeUnmount(() => {
        stopStart();
        stopFinish();
    });

    async function track<T>(work: () => Promise<T>): Promise<T> {
        actions.value++;
        try {
            return await work();
        } finally {
            actions.value--;
        }
    }

    return { loading: computed(() => visiting.value || actions.value > 0), track };
}
