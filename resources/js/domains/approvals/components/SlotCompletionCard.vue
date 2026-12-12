<script setup lang="ts">
import type { SlotCompletion } from '@/domains/approvals/types/photo-review';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// "Slot Completion Status" of the CGP review: uploaded / approved slots and the missing
// required photos of each module, with every slot in a collapsible list.

defineProps<{ modules: SlotCompletion[] }>();

const slotLook = {
    cgp: { text: '✅ CGP', class: 'bg-green-100 text-green-700' },
    tracer: { text: '👤 Tracer', class: 'bg-blue-100 text-blue-700' },
    draft: { text: '📝 Draft', class: 'bg-gray-100 text-gray-700' },
    process: { text: '🔄 Process', class: 'bg-yellow-100 text-yellow-700' },
    missing: { text: '❌ Missing', class: 'bg-red-100 text-red-700' },
} as const;
</script>

<template>
    <SectionCard v-if="modules.length" title="Slot Completion Status" icon="clipboard-list">
        <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
            <div v-for="module in modules" :key="module.key" class="rounded-lg border p-4">
                <div class="mb-3 flex items-center justify-between">
                    <h3 class="font-semibold text-gray-900">{{ module.label }}</h3>
                    <div class="flex items-center gap-2">
                        <span class="text-sm font-medium" :class="module.is_complete ? 'text-green-600' : 'text-orange-600'">{{ module.percentage }}%</span>
                        <v-chip v-if="module.is_complete" color="success" variant="tonal" size="x-small">✅ Complete</v-chip>
                        <v-chip v-else color="warning" variant="tonal" size="x-small">⚠️ Missing {{ module.missing_required.length }}</v-chip>
                    </div>
                </div>
                <div class="mb-3 grid grid-cols-2 gap-2 text-xs text-gray-600">
                    <div>Total Slots: {{ module.total_slots }}</div>
                    <div>Required: {{ module.required_slots }}</div>
                    <div>Uploaded: {{ module.uploaded_slots }}</div>
                    <div>Approved: {{ module.approved_slots }}</div>
                </div>
                <div v-if="module.missing_required.length" class="mb-3 rounded-sm border border-red-200 bg-red-50 p-2">
                    <p class="mb-1 text-xs font-medium text-red-800">Missing Required:</p>
                    <span v-for="label in module.missing_required" :key="label" class="mr-1 mb-1 inline-block rounded-sm bg-red-100 px-2 py-1 text-xs text-red-700">{{ label }}</span>
                </div>
                <details class="mt-3">
                    <summary class="cursor-pointer text-xs text-blue-600 hover:text-blue-800">Show All Slots ({{ module.slots.length }})</summary>
                    <div class="mt-2 space-y-1">
                        <div v-for="slot in module.slots" :key="slot.label" class="flex items-center justify-between py-1 text-xs">
                            <span class="mr-2 flex-1 truncate" :title="slot.label">
                                {{ slot.label }}<span v-if="slot.required" class="text-red-500">*</span>
                            </span>
                            <span class="rounded-sm px-1.5 py-0.5" :class="slotLook[slot.state].class">{{ slotLook[slot.state].text }}</span>
                        </div>
                    </div>
                </details>
            </div>
        </div>
    </SectionCard>
</template>
