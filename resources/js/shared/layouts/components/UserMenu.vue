<script setup lang="ts">
import { mdiAccount, mdiChevronDown, mdiFileSign, mdiLogout } from '@mdi/js';
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LogoutForm from '@/shared/layouts/components/LogoutForm.vue';

// Avatar + name in the header with the Tugas Anda / My Profile / Logout menu,
// as in layouts/app.blade.php.

const page = usePage();
const user = computed(() => page.props.auth.user);
const hasPendingTasks = computed(() => (page.props.layout?.pendingOfficerTasks ?? 0) > 0);
const roleLabel = computed(() => {
    const text = (user.value?.role ?? '').replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
});

/** Submit the surrounding LogoutForm (a plain POST, see LogoutForm.vue). */
function logout(event: MouseEvent | KeyboardEvent): void {
    (event.currentTarget as HTMLElement).closest('form')?.submit();
}
</script>

<template>
    <v-menu v-if="user" location="bottom end" offset="8">
        <template #activator="{ props: activator }">
            <v-btn v-bind="activator" variant="text" color="neutral" height="48" class="px-2!">
                <v-badge :model-value="hasPendingTasks" dot color="error" title="Ada dokumen menunggu tanda tangan Anda">
                    <v-avatar size="34" color="primary" class="font-semibold">{{ user.name.charAt(0) }}</v-avatar>
                </v-badge>
                <span class="ml-3 hidden text-left md:block">
                    <span class="block text-sm font-medium text-gray-700">{{ user.name }}</span>
                    <span class="block text-xs font-normal text-gray-500">{{ roleLabel }}</span>
                </span>
                <v-icon :icon="mdiChevronDown" size="18" class="ml-2 text-gray-400" />
            </v-btn>
        </template>

        <v-list density="compact" min-width="200" rounded="lg" class="user-menu">
            <v-list-item title="Tugas Anda" :prepend-icon="mdiFileSign" base-color="neutral" @click="router.visit('/tugas-anda')">
                <template v-if="hasPendingTasks" #append>
                    <span class="block h-2.5 w-2.5 animate-pulse rounded-full bg-red-500"></span>
                </template>
            </v-list-item>
            <v-list-item title="My Profile" :prepend-icon="mdiAccount" base-color="neutral" @click="router.visit('/me')" />
            <v-divider class="my-1 border-gray-200" opacity="1" />
            <LogoutForm>
                <v-list-item link title="Logout" :prepend-icon="mdiLogout" base-color="error" @click="logout" />
            </LogoutForm>
        </v-list>
    </v-menu>
</template>

<style scoped>
/* Vuetify dims list icons (medium emphasis); keep them as strong as the text. */
.user-menu :deep(.v-list-item__prepend > .v-icon) {
    opacity: 1;
}
</style>
