<script setup lang="ts">
import type { ModuleRecordDetail } from '@/domains/modules/types/record';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Materials used by a record (SK, SR): only items above zero, then the total pipe length.

defineProps<{ title: string; materials: NonNullable<ModuleRecordDetail['materials']> }>();
</script>

<template>
    <SectionCard :title="title" icon="toolbox">
        <v-alert v-if="!materials.items.length" type="info" variant="tonal" density="compact">Belum ada data material</v-alert>
        <template v-else>
            <v-table density="compact">
                <tbody>
                    <tr v-for="item in materials.items" :key="item.label">
                        <td class="text-sm text-gray-700">{{ item.label }}</td>
                        <td class="text-right font-semibold whitespace-nowrap text-gray-900">
                            {{ item.value }} <span class="text-xs font-normal text-gray-500">{{ item.unit }}</span>
                        </td>
                    </tr>
                </tbody>
            </v-table>
            <div v-if="materials.pipe_total" class="mt-3 flex justify-between rounded-lg bg-blue-50 px-4 py-2 text-sm">
                <span class="text-gray-700">Total Panjang Pipa</span>
                <span class="font-semibold text-gray-900">{{ materials.pipe_total }} meter</span>
            </div>
        </template>
    </SectionCard>
</template>
