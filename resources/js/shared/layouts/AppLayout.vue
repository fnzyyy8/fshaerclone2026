<script setup lang="ts">
import { router } from '@inertiajs/vue3';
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
            <header class="border-b border-gray-200 bg-white shadow-xs">
                <div class="flex items-center justify-between px-6 py-4">
                    <div class="flex items-center space-x-4">
                        <button
                            type="button"
                            class="rounded-md p-2 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-500 lg:hidden"
                            aria-label="Buka menu"
                            @click="sidebarOpen = !sidebarOpen"
                        >
                            <i class="fas fa-bars text-lg"></i>
                        </button>
                        <h1 class="text-xl font-semibold text-gray-900">{{ title }}</h1>
                    </div>

                    <div class="flex items-center space-x-4">
                        <NotificationMenu />
                        <UserMenu />
                    </div>
                </div>
            </header>

            <main class="flex-1 overflow-x-hidden overflow-y-auto bg-gray-50">
                <div class="p-6">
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
