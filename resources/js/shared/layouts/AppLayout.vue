<script setup lang="ts">
import { mdiMenu } from '@mdi/js';
import { Link, router, usePage } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import BaSignatureModal from '@/shared/components/ba-signature/BaSignatureModal.vue';
import ConfirmDialog from '@/shared/components/ui/ConfirmDialog.vue';
import BroadcastPopup from '@/shared/layouts/components/BroadcastPopup.vue';
import ToastContainer from '@/shared/components/ui/ToastContainer.vue';
import AppSidebar from '@/shared/layouts/components/AppSidebar.vue';
import NotificationMenu from '@/shared/layouts/components/NotificationMenu.vue';
import UserMenu from '@/shared/layouts/components/UserMenu.vue';

// Vue version of layouts/app.blade.php: sidebar, top bar, page content.
// Pages set the top-bar title with setLayoutProps({ title: '...' }).

withDefaults(
    defineProps<{
        title?: string;
    }>(),
    { title: 'Dashboard' },
);

const page = usePage();
const sidebarOpen = ref(false);

// Close the mobile sidebar after moving to another Inertia page.
const stopListening = router.on('navigate', () => {
    sidebarOpen.value = false;
});
onBeforeUnmount(stopListening);
</script>

<template>
    <div class="flex h-screen overflow-hidden bg-gray-50 font-sans antialiased">
        <AppSidebar v-model:open="sidebarOpen" />

        <div class="flex flex-1 flex-col overflow-hidden">
            <header class="h-18 shrink-0 border-b border-gray-200 bg-white shadow-xs">
                <div class="flex h-full items-center justify-between px-6">
                    <div class="flex items-center space-x-4">
                        <v-btn
                            :icon="mdiMenu"
                            variant="text"
                            color="neutral"
                            class="lg:hidden!"
                            aria-label="Buka menu"
                            @click="sidebarOpen = !sidebarOpen"
                        />
                        <h1 class="text-xl font-semibold text-gray-900">{{ title }}</h1>
                    </div>

                    <div class="flex items-center gap-2">
                        <NotificationMenu />
                        <UserMenu />
                    </div>
                </div>
            </header>

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50">
                <div class="p-6">
                    <v-alert v-if="page.props.auth.user?.needs_signature && page.url !== '/me'" type="warning" variant="tonal" density="compact" class="mb-4">
                        Anda belum punya tanda tangan. Berita Acara dan approval membutuhkannya.
                        <Link href="/me" class="font-semibold underline">Buat di My Profile</Link>
                    </v-alert>
                    <slot />
                </div>
            </main>
        </div>

        <!-- Shared by every page: flash messages and useToast() / useConfirm().
             Toasts use z-10000 so they stay above modals (z-9999). -->
        <ToastContainer />
        <ConfirmDialog />
        <BroadcastPopup />
        <BaSignatureModal />
    </div>
</template>
