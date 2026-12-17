<script setup lang="ts">
import {mdiDelete, mdiDotsVertical, mdiEye, mdiPencil} from '@mdi/js';
import {router, usePage} from '@inertiajs/vue3';
import type {ProjectListItem} from '@/domains/projects/types/project';
import {computed} from "vue";

// Row actions of the projects list, styled like CustomerRowMenu.

const props = defineProps<{ project: ProjectListItem }>();
const emit = defineEmits<{ delete: [] }>();

const isSuperAdmin = computed(() => usePage().props.auth.user?.roles.includes('super_admin') ?? false)
</script>

<template>
    <v-menu location="bottom end" scroll-strategy="close">
        <template #activator="{ props: activator }">
            <v-btn
                v-bind="activator"
                :icon="mdiDotsVertical"
                variant="text"
                size="small"
                density="comfortable"
                aria-label="Menu Aksi"
                class="text-gray-500"
            />
        </template>

        <!-- Each item sets one base-color, so its icon and text share it. -->
        <v-list density="compact" min-width="192" class="row-menu">
            <v-list-item title="Detail" :prepend-icon="mdiEye" base-color="info"
                         @click="router.visit(`/projects/${props.project.id}`)"/>
            <template v-if="isSuperAdmin">
                <v-list-item title="Edit" :prepend-icon="mdiPencil" base-color="warning"
                             @click="router.visit(`/projects/${props.project.id}/edit`)"/>
                <v-list-item title="Hapus" :prepend-icon="mdiDelete" base-color="error" @click="emit('delete')"/>
            </template>
        </v-list>
    </v-menu>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.row-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
