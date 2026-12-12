<script setup lang="ts">
import { mdiPencil } from '@mdi/js';
import { Head, setLayoutProps } from '@inertiajs/vue3';
import ApprovalTimeline from '@/domains/modules/components/ApprovalTimeline.vue';
import MaterialCard from '@/domains/modules/components/MaterialCard.vue';
import ModuleCustomerCard from '@/domains/modules/components/ModuleCustomerCard.vue';
import ModuleDocumentButtons from '@/domains/modules/components/ModuleDocumentButtons.vue';
import ModuleInfoCard from '@/domains/modules/components/ModuleInfoCard.vue';
import PhotoSlotCard from '@/domains/modules/components/PhotoSlotCard.vue';
import WorkflowActions from '@/domains/modules/components/WorkflowActions.vue';
import type { ModuleRecordDetail } from '@/domains/modules/types/record';
import BaSignatureCard from '@/shared/components/ba-signature/BaSignatureCard.vue';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import SectionCard from '@/shared/components/ui/SectionCard.vue';

// Detail page of an input module record: /sk/{id}, /sr/{id}, /gas-in/{id} (was
// sk|sr|gas-in/show.blade.php). Same layout for every module; ModuleDetailService decides
// what each one shows (extra fields, materials, documents, signatures).

const props = defineProps<{
    module: { key: string; label: string };
    record: ModuleRecordDetail;
}>();

setLayoutProps({ title: `Detail ${props.module.label}` });

/** The list page with the page and filters the user came from (saved by RecordIndex). */
function backUrl(): string {
    try {
        const saved = JSON.parse(localStorage.getItem(`${props.module.key}_pagination_state`) ?? 'null') as { search?: string; timestamp?: number } | null;
        if (saved?.search && saved.timestamp && Date.now() - saved.timestamp < 600_000) return props.record.urls.index + saved.search;
    } catch {
        // Ignore a broken saved state.
    }
    return props.record.urls.index;
}
</script>

<template>
    <Head :title="`Detail ${module.label} ${record.reff_id_pelanggan}`" />

    <div class="space-y-6">
        <PageHeader :title="`Detail ${module.label}`" :subtitle="`Reff ID: ${record.reff_id_pelanggan}`" :back-url="backUrl()">
            <template #actions>
                <v-btn v-if="record.urls.edit" :href="record.urls.edit" color="primary" variant="tonal" :prepend-icon="mdiPencil">Edit</v-btn>
                <ModuleDocumentButtons :documents="record.documents" :reff-id="record.reff_id_pelanggan" :customer-name="record.customer?.nama_pelanggan ?? ''" />
            </template>
        </PageHeader>

        <BaSignatureCard
            v-if="record.customer && Object.keys(record.signature.statuses).length"
            :reff-id="record.reff_id_pelanggan"
            :customer-name="record.customer.nama_pelanggan"
            :statuses="record.signature.statuses"
            :title="record.signature.title"
            compact
        />

        <ModuleInfoCard :title="`Informasi ${module.label}`" :record="record" />

        <ApprovalTimeline :events="record.timeline" />

        <ModuleCustomerCard v-if="record.customer" :customer="record.customer" />

        <MaterialCard v-if="record.materials" :title="`Material ${module.label}`" :materials="record.materials" />

        <WorkflowActions :label="module.label" :workflow="record.workflow" />

        <SectionCard title="Dokumentasi Foto" icon="camera">
            <div v-if="record.photos.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                <PhotoSlotCard v-for="photo in record.photos" :key="photo.field" :photo="photo" />
            </div>
            <v-alert v-else type="info" variant="tonal" density="compact">Belum ada slot foto untuk modul ini.</v-alert>
        </SectionCard>
    </div>
</template>
