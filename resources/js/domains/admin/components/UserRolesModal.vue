<script setup lang="ts">
import { mdiFire, mdiPlus, mdiTools } from '@mdi/js';
import { usePage } from '@inertiajs/vue3';
import type { useUserRoles } from '@/domains/admin/composables/useUserRoles';
import { roleBadgeClass, roleLabel } from '@/domains/admin/utils/user-roles';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Manage Roles dialog: remove active roles, add others, or add common pairs.

const props = defineProps<{ state: ReturnType<typeof useUserRoles> }>();

const { open, user, activeRoles, history, busy, rolesToAdd, add, remove, addMany } = props.state;

const authId = usePage().props.auth.user?.id;

// Nobody removes super_admin from their own account.
function canRemove(role: string): boolean {
    return role !== 'super_admin' || user.value?.id !== authId;
}

const quickSets = [
    { roles: ['sr', 'gas_in'], label: 'SR + GasIn', icon: mdiFire, color: 'warning' },
    { roles: ['sk', 'sr'], label: 'SK + SR', icon: mdiTools, color: 'success' },
];
</script>

<template>
    <BaseModal v-model:open="open" title="Manage User Roles" size="lg">
        <div class="space-y-6">
            <p v-if="user" class="text-sm text-gray-500">
                Managing roles for: <span class="font-medium text-gray-900">{{ user.full_name }}</span>
            </p>

            <section>
                <h4 class="mb-3 font-medium text-gray-900">Current Active Roles</h4>
                <div class="flex flex-wrap gap-2">
                    <!-- variant="text": no Vuetify tint, so the role colours of roleBadgeClass show. -->
                    <v-chip
                        v-for="role in activeRoles"
                        :key="role"
                        variant="text"
                        :closable="canRemove(role)"
                        :disabled="busy"
                        :close-label="`Hapus role ${roleLabel(role)}`"
                        class="font-medium"
                        :class="roleBadgeClass(role)"
                        @click:close="remove(role)"
                    >
                        {{ roleLabel(role) }}
                    </v-chip>
                    <span v-if="activeRoles.length === 0" class="text-gray-500 italic">No active roles assigned</span>
                </div>
            </section>

            <section>
                <h4 class="mb-3 font-medium text-gray-900">Available Roles</h4>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <v-btn
                        v-for="role in rolesToAdd"
                        :key="role"
                        variant="outlined"
                        color="neutral"
                        :prepend-icon="mdiPlus"
                        :disabled="busy"
                        class="border-dashed!"
                        @click="add(role)"
                    >
                        {{ roleLabel(role) }}
                    </v-btn>
                    <div v-if="rolesToAdd.length === 0" class="col-span-full py-4 text-center text-gray-500 italic">All available roles are already assigned</div>
                </div>
            </section>

            <section>
                <h4 class="mb-3 font-medium text-gray-900">Quick Multi-Role Assignments</h4>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <v-btn v-for="set in quickSets" :key="set.label" variant="tonal" :color="set.color" :prepend-icon="set.icon" :disabled="busy" @click="addMany(set.roles)">
                        {{ set.label }}
                    </v-btn>
                </div>
            </section>

            <section v-if="history.length > 0">
                <h4 class="mb-3 font-medium text-gray-900">Role Assignments</h4>
                <ul class="max-h-32 space-y-1 overflow-y-auto rounded-lg bg-gray-50 p-3 text-xs text-gray-600">
                    <li v-for="item in history" :key="item.id">
                        <span class="font-medium">{{ roleLabel(item.role) }}</span>
                        <span v-if="item.assigned_at_human"> · {{ item.assigned_at_human }}</span>
                    </li>
                </ul>
            </section>
        </div>

        <template #footer>
            <v-btn variant="outlined" color="neutral" @click="open = false">Close</v-btn>
        </template>
    </BaseModal>
</template>
