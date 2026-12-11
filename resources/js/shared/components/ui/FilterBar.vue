<script setup lang="ts">
import { mdiRefresh } from '@mdi/js';
import SearchInput from '@/shared/components/ui/SearchInput.vue';

// Filter card above a list: search box first, then the page's <FilterSelect>s in the
// default slot, and a Reset button when the page listens to `@reset`.
//   <FilterBar v-model:search="filters.search" placeholder="Cari..." @reset="reset">
//     <FilterSelect v-model="filters.status" :options="statusOptions" all-label="Semua Status" />
//   </FilterBar>

defineProps<{
    placeholder?: string;
    /** Set by `@reset`; the Reset button only shows when it is given. */
    onReset?: () => void;
}>();

const search = defineModel<string>('search', { required: true });

defineSlots<{ default?: () => unknown }>();
</script>

<template>
    <v-card variant="flat" rounded="xl" border class="flex! flex-col gap-3 p-4! md:flex-row md:items-center shadow-xs">
        <div class="min-w-0 md:flex-[2]">
            <SearchInput v-model="search" :placeholder="placeholder" />
        </div>
        <div class="contents [&>*]:min-w-0 md:[&>*]:flex-1">
            <slot />
        </div>
        <v-btn
            v-if="onReset"
            :prepend-icon="mdiRefresh"
            variant="outlined"
            color="neutral"
            height="40"
            class="shrink-0"
            @click="onReset"
        >
            Reset
        </v-btn>
    </v-card>
</template>
