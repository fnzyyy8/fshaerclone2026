<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useDropdown } from '@/shared/composables/useDropdown';

// Bell icon with the unread count and the 5 latest notifications,
// as in the header of layouts/app.blade.php.

const page = usePage();
const unread = computed(() => page.props.layout?.unreadNotifications ?? 0);
const recent = computed(() => page.props.layout?.recentNotifications ?? []);

const { open, root, toggle } = useDropdown();
</script>

<template>
    <div ref="root" class="relative">
        <button
            type="button"
            class="relative rounded-full p-2 text-gray-400 transition-colors hover:bg-gray-100 hover:text-gray-500"
            aria-label="Notifikasi"
            @click="toggle"
        >
            <i class="fas fa-bell text-lg"></i>
            <span
                v-if="unread > 0"
                class="absolute -top-1 -right-1 flex h-5 w-5 animate-pulse items-center justify-center rounded-full bg-red-500 text-xs font-medium text-white"
            >
                {{ unread > 9 ? '9+' : unread }}
            </span>
        </button>

        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 scale-95"
            leave-active-class="transition ease-in duration-75"
            leave-to-class="opacity-0 scale-95"
        >
            <div v-if="open" class="absolute right-0 z-50 mt-2 w-80 rounded-lg border border-gray-200 bg-white shadow-lg">
                <div class="flex items-center justify-between border-b border-gray-200 p-4">
                    <h3 class="text-lg font-semibold text-gray-900">Notifications</h3>
                    <span v-if="unread > 0" class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-500">{{ unread }} new</span>
                </div>

                <div class="max-h-64 overflow-y-auto">
                    <div
                        v-for="notification in recent"
                        :key="notification.id"
                        class="border-b border-gray-100 p-4 transition-colors hover:bg-gray-50"
                    >
                        <div class="flex items-start space-x-3">
                            <div
                                class="mt-2 h-2 w-2 shrink-0 rounded-full"
                                :class="notification.is_read ? 'bg-gray-300' : 'bg-aergas-orange'"
                            ></div>
                            <div class="flex-1">
                                <p class="text-sm font-medium text-gray-900">{{ notification.title }}</p>
                                <p class="mt-1 text-xs text-gray-500">{{ notification.message }}</p>
                                <p class="mt-1 text-xs text-gray-400">{{ notification.created_at_human }}</p>
                            </div>
                        </div>
                    </div>

                    <div v-if="recent.length === 0" class="p-4 text-center text-gray-500">
                        <i class="fas fa-bell-slash mb-2 text-2xl"></i>
                        <p class="text-sm">No notifications yet</p>
                    </div>
                    <div v-else class="p-4 text-center">
                        <a href="/notifications" class="text-sm font-medium text-aergas-orange transition-colors hover:text-aergas-navy">
                            View all notifications
                        </a>
                    </div>
                </div>
            </div>
        </Transition>
    </div>
</template>
