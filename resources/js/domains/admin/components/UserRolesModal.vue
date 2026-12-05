<script setup lang="ts">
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
    { roles: ['sr', 'gas_in'], label: 'SR + GasIn', icon: 'fa-fire text-orange-600', class: 'border-yellow-300 from-yellow-100 to-orange-100' },
    { roles: ['sk', 'sr'], label: 'SK + SR', icon: 'fa-tools text-green-600', class: 'border-green-300 from-green-100 to-yellow-100' },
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
                    <span v-for="role in activeRoles" :key="role" class="inline-flex items-center rounded-full px-3 py-1 text-sm font-medium" :class="roleBadgeClass(role)">
                        {{ roleLabel(role) }}
                        <button
                            v-if="canRemove(role)"
                            type="button"
                            :disabled="busy"
                            class="ml-2 text-red-500 hover:text-red-700"
                            :aria-label="`Hapus role ${roleLabel(role)}`"
                            @click="remove(role)"
                        >
                            <i class="fas fa-times text-xs"></i>
                        </button>
                    </span>
                    <span v-if="activeRoles.length === 0" class="text-gray-500 italic">No active roles assigned</span>
                </div>
            </section>

            <section>
                <h4 class="mb-3 font-medium text-gray-900">Available Roles</h4>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <button
                        v-for="role in rolesToAdd"
                        :key="role"
                        type="button"
                        :disabled="busy"
                        class="flex items-center justify-center rounded-lg border-2 border-dashed border-gray-300 px-3 py-2 text-sm transition-colors hover:border-purple-400 hover:bg-purple-50 disabled:opacity-50"
                        @click="add(role)"
                    >
                        <i class="fas fa-plus mr-2 text-xs"></i>{{ roleLabel(role) }}
                    </button>
                    <div v-if="rolesToAdd.length === 0" class="col-span-full py-4 text-center text-gray-500 italic">All available roles are already assigned</div>
                </div>
            </section>

            <section>
                <h4 class="mb-3 font-medium text-gray-900">Quick Multi-Role Assignments</h4>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <button
                        v-for="set in quickSets"
                        :key="set.label"
                        type="button"
                        :disabled="busy"
                        class="flex items-center justify-center rounded-lg border bg-linear-to-r px-4 py-2 text-sm font-medium text-gray-700 hover:brightness-95 disabled:opacity-50"
                        :class="set.class"
                        @click="addMany(set.roles)"
                    >
                        <i class="fas mr-2" :class="set.icon"></i>{{ set.label }}
                    </button>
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
            <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" @click="open = false">
                Close
            </button>
        </template>
    </BaseModal>
</template>
