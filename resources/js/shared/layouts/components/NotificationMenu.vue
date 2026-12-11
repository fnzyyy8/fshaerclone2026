<script setup lang="ts">
import { mdiArrowRight, mdiBellOffOutline, mdiBellOutline } from '@mdi/js';
import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Bell icon with the unread count and the 5 latest notifications,
// as in the header of layouts/app.blade.php.

const page = usePage();
const unread = computed(() => page.props.layout?.unreadNotifications ?? 0);
const recent = computed(() => page.props.layout?.recentNotifications ?? []);
</script>

<template>
    <v-menu location="bottom end" offset="8" :close-on-content-click="false">
        <template #activator="{ props: activator }">
            <v-btn v-bind="activator" icon variant="text" color="neutral" aria-label="Notifikasi">
                <v-badge :model-value="unread > 0" :content="unread > 9 ? '9+' : unread" color="error">
                    <v-icon :icon="mdiBellOutline" />
                </v-badge>
            </v-btn>
        </template>

        <v-card width="340" rounded="lg" border>
            <div class="flex items-center justify-between px-4 py-3">
                <span class="text-base font-semibold text-gray-900">Notifikasi</span>
                <v-chip v-if="unread > 0" size="small" color="secondary" variant="tonal">{{ unread }} baru</v-chip>
            </div>
            <v-divider class="border-gray-200" opacity="1" />

            <v-list v-if="recent.length" density="compact" lines="three" class="max-h-72 py-0!">
                <v-list-item v-for="notification in recent" :key="notification.id" :title="notification.title">
                    <template #prepend>
                        <span class="mt-1.5 mr-3 block h-2 w-2 rounded-full" :class="notification.is_read ? 'bg-gray-300' : 'bg-aergas-orange'"></span>
                    </template>
                    <v-list-item-subtitle class="mt-0.5">{{ notification.message }}</v-list-item-subtitle>
                    <div class="mt-1 text-xs text-gray-400">{{ notification.created_at_human }}</div>
                </v-list-item>
            </v-list>

            <div v-else class="px-4 py-6 text-center text-gray-500">
                <v-icon :icon="mdiBellOffOutline" size="28" class="mb-2" />
                <p class="text-sm">Belum ada notifikasi</p>
            </div>

            <template v-if="recent.length">
                <v-divider class="border-gray-200" opacity="1" />
                <div class="p-2">
                    <v-btn block variant="text" color="secondary" :append-icon="mdiArrowRight" @click="router.visit('/notifications')">
                        Lihat semua notifikasi
                    </v-btn>
                </div>
            </template>
        </v-card>
    </v-menu>
</template>
