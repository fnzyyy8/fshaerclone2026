<script setup lang="ts">
import { computed } from 'vue';
import type { Paginator } from '@/shared/types/pagination';

// Vue version of <x-pagination>: "Showing X to Y of Z" + Previous, current ±2
// pages, Next. Emits `change` with the page number; useListFilters().goToPage
// is the usual handler.

const props = defineProps<{
    paginator: Pick<Paginator<unknown>, 'current_page' | 'last_page' | 'total' | 'from' | 'to'>;
}>();

const emit = defineEmits<{
    change: [page: number];
}>();

const pages = computed(() => {
    const { current_page: current, last_page: last } = props.paginator;
    const start = Math.max(1, current - 2);
    const end = Math.min(last, current + 2);
    return Array.from({ length: end - start + 1 }, (_, i) => start + i);
});

const isFirst = computed(() => props.paginator.current_page <= 1);
const isLast = computed(() => props.paginator.current_page >= props.paginator.last_page);

function go(page: number): void {
    if (page >= 1 && page <= props.paginator.last_page && page !== props.paginator.current_page) {
        emit('change', page);
    }
}

const buttonClass = 'px-3 py-1 border border-gray-300 rounded-md text-sm font-medium transition-colors';
</script>

<template>
    <nav
        v-if="paginator.total > 0"
        aria-label="Pagination"
        class="flex flex-col gap-3 border-t border-gray-200 bg-white px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6"
    >
        <p class="text-sm text-gray-700">
            Showing
            <span class="font-medium">{{ paginator.from ?? 0 }}</span>
            to
            <span class="font-medium">{{ paginator.to ?? 0 }}</span>
            of
            <span class="font-medium">{{ paginator.total }}</span>
            results
        </p>

        <div class="flex flex-wrap items-center gap-2">
            <button
                type="button"
                :disabled="isFirst"
                :class="[buttonClass, 'text-gray-700', isFirst ? 'cursor-not-allowed opacity-50' : 'hover:bg-gray-100']"
                @click="go(paginator.current_page - 1)"
            >
                Previous
            </button>

            <button
                v-for="page in pages"
                :key="page"
                type="button"
                :aria-current="page === paginator.current_page ? 'page' : undefined"
                :class="[
                    buttonClass,
                    page === paginator.current_page ? 'bg-aergas-orange text-white' : 'text-gray-700 hover:bg-gray-100',
                ]"
                @click="go(page)"
            >
                {{ page }}
            </button>

            <button
                type="button"
                :disabled="isLast"
                :class="[buttonClass, 'text-gray-700', isLast ? 'cursor-not-allowed opacity-50' : 'hover:bg-gray-100']"
                @click="go(paginator.current_page + 1)"
            >
                Next
            </button>
        </div>
    </nav>
</template>
