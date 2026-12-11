<script setup lang="ts">
import { mdiCheckCircle, mdiRefresh } from '@mdi/js';
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { onMounted, ref } from 'vue';
import SystemStatsCards from '@/domains/admin/components/SystemStatsCards.vue';
import { fetchSystemStats, testIntegrations } from '@/domains/admin/services/settingsApi';
import type { IntegrationResult, SystemStats } from '@/domains/admin/types/settings';
import PageHeader from '@/shared/components/ui/PageHeader.vue';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// /admin/settings — was resources/views/admin/settings.blade.php.

setLayoutProps({ title: 'System Settings' });

const toast = useToast();
const { confirm } = useConfirm();
const stats = ref<SystemStats>({});
const integrations = ref<Record<string, IntegrationResult>>({});
const loading = ref(false);
const testing = ref(false);

async function loadStats(notify = false): Promise<void> {
    loading.value = true;
    const result = await fetchSystemStats();
    loading.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Failed to load system stats');
    stats.value = result.data ?? {};
    if (notify) toast.success('System stats refreshed');
}

async function runIntegrationTest(): Promise<void> {
    testing.value = true;
    const result = await testIntegrations();
    testing.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Failed to test integrations');
    integrations.value = result.results ?? {};
    if (result.overall_status === 'success') toast.success('All integrations are working properly');
    else toast.warning('Some integrations have issues');
}

const statusDot: Record<string, string> = { success: 'bg-green-500', failed: 'bg-red-500', error: 'bg-red-600', partial: 'bg-yellow-500' };
const statusBadge: Record<string, string> = { success: 'bg-green-100 text-green-800', failed: 'bg-red-100 text-red-800', error: 'bg-red-100 text-red-800', partial: 'bg-yellow-100 text-yellow-800' };
const integrationName = (name: string) => name.replace('_', ' ').replace(/\b\w/g, (l) => l.toUpperCase());

// Placeholders kept from the Blade page: these actions are not built yet.
const actions = [
    { label: 'Clear Cache', icon: 'fa-broom', color: 'neutral', ask: 'Are you sure you want to clear the cache?', info: 'Cache clearing functionality not implemented yet' },
    { label: 'Export Logs', icon: 'fa-download', color: 'primary', ask: null, info: 'Log export functionality not implemented yet' },
    { label: 'Backup Database', icon: 'fa-database', color: 'success', ask: 'Are you sure you want to create a database backup?', info: 'Database backup functionality not implemented yet' },
];

async function runAction(action: (typeof actions)[number]): Promise<void> {
    if (action.ask && !(await confirm({ title: action.label, text: action.ask }))) return;
    toast.info(action.info);
}

onMounted(() => loadStats());
</script>

<template>
    <Head title="System Settings" />

    <div class="space-y-6">
        <PageHeader title="System Settings" subtitle="Monitor system performance and manage integrations">
            <template #actions>
                <v-btn variant="tonal" color="neutral" :prepend-icon="mdiRefresh" :loading="loading" @click="loadStats(true)">Refresh Stats</v-btn>
                <v-btn color="primary" variant="flat" :prepend-icon="mdiCheckCircle" :loading="testing" @click="runIntegrationTest">Test Integrations</v-btn>
            </template>
        </PageHeader>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                <SystemStatsCards :stats="stats" />
            </div>

            <div class="space-y-6">
                <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
                    <h2 class="mb-6 text-xl font-semibold text-gray-900">Integration Status</h2>
                    <div class="space-y-4">
                        <div v-for="(integration, name) in integrations" :key="name" class="flex items-center justify-between rounded-lg border border-gray-200 p-3">
                            <div class="flex items-center gap-3">
                                <div class="flex h-8 w-8 items-center justify-center rounded-full" :class="statusDot[integration.status ?? ''] ?? 'bg-gray-500'">
                                    <i class="fas fa-circle text-xs text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">{{ integrationName(String(name)) }}</div>
                                    <div class="text-sm text-gray-500">{{ integration.message || 'No message' }}</div>
                                </div>
                            </div>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium" :class="statusBadge[integration.status ?? ''] ?? 'bg-gray-100 text-gray-800'">
                                {{ integration.status || 'unknown' }}
                            </span>
                        </div>
                    </div>
                </v-card>

                <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
                    <h2 class="mb-6 text-xl font-semibold text-gray-900">Recent Activities</h2>
                    <div class="space-y-3">
                        <div v-for="activity in stats.recent_activities ?? []" :key="activity.id" class="flex items-start gap-3 rounded-lg p-3 hover:bg-gray-50">
                            <div class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-gray-100"><i class="fas fa-circle text-xs text-gray-400"></i></div>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium text-gray-900">{{ activity.description }}</p>
                                <p class="mt-1 text-xs text-gray-500">{{ activity.user }} • {{ activity.created_at_human }}</p>
                            </div>
                        </div>
                    </div>
                </v-card>

                <v-card variant="flat" rounded="xl" border class="p-6! shadow-xs">
                    <h2 class="mb-6 text-xl font-semibold text-gray-900">System Actions</h2>
                    <div class="space-y-3">
                        <v-btn v-for="action in actions" :key="action.label" block variant="tonal" :color="action.color" height="44" @click="runAction(action)">
                            <i class="fas mr-2" :class="action.icon"></i>{{ action.label }}
                        </v-btn>
                    </div>
                </v-card>
            </div>
        </div>
    </div>
</template>
