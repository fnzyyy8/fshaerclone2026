<script setup lang="ts">
import { computed } from 'vue';
import PasswordChecklist from '@/domains/admin/components/PasswordChecklist.vue';
import UserProjectPicker from '@/domains/admin/components/UserProjectPicker.vue';
import type { useUserForm } from '@/domains/admin/composables/useUserForm';
import type { UserProject } from '@/domains/admin/types/user';
import { roleLabel } from '@/domains/admin/utils/user-roles';
import BaseModal from '@/shared/components/ui/BaseModal.vue';

// Create / Edit User dialog. All state lives in useUserForm (passed as `state`).

const props = defineProps<{
    state: ReturnType<typeof useUserForm>;
    roles: string[];
    projects: UserProject[];
}>();

const { open, editing, form, errors, submitting, isSuperAdminAccount, passwordChecks, canSubmit, submit, clearError } = props.state;

// super_admin is never given from this form (as in the Blade page).
const assignableRoles = computed(() => props.roles.filter((role) => role !== 'super_admin'));

const passwordItems = computed(() => [
    { ok: passwordChecks.value.length, label: 'At least 6 characters' },
    { ok: passwordChecks.value.hasLetter, label: 'Contains at least one letter' },
    { ok: passwordChecks.value.hasNumber, label: 'Contains at least one number' },
]);
</script>

<template>
    <BaseModal v-model:open="open" :title="editing ? 'Edit User' : 'Create New User'" size="lg">
        <form id="user-form" class="space-y-4" @submit.prevent="submit">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <v-text-field v-model="form.name" label="Name *" autofocus :error-messages="errors.name" @input="clearError('name')" />
                <v-text-field v-model="form.full_name" label="Full Name *" :error-messages="errors.full_name" @input="clearError('full_name')" />
                <v-text-field v-model="form.username" label="Username *" :error-messages="errors.username" @input="clearError('username')" />
                <v-text-field v-model="form.email" label="Email *" type="email" :error-messages="errors.email" @input="clearError('email')" />
            </div>

            <!-- Checkbox groups: v-input gives the Vuetify label and error message. -->
            <v-input :error-messages="errors.roles">
                <div class="w-full">
                    <v-label class="mb-1 text-sm">Roles *</v-label>
                    <div class="grid grid-cols-2 gap-1 rounded-lg border border-gray-200 p-2 md:grid-cols-3">
                        <v-checkbox
                            v-for="role in assignableRoles"
                            :key="role"
                            v-model="form.roles"
                            :value="role"
                            :label="roleLabel(role)"
                            color="primary"
                            density="compact"
                            hide-details
                            @update:model-value="clearError('roles')"
                        />
                    </div>
                </div>
            </v-input>

            <v-input v-if="!isSuperAdminAccount" :error-messages="errors.project_ids" hint="Bisa pilih lebih dari satu" persistent-hint>
                <div class="w-full">
                    <v-label class="mb-1 text-sm">Proyek *</v-label>
                    <UserProjectPicker v-model="form.project_ids" :projects="projects" @update:model-value="clearError('project_ids')" />
                </div>
            </v-input>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <v-text-field
                        v-model="form.password"
                        :label="editing ? 'Password' : 'Password *'"
                        type="password"
                        autocomplete="new-password"
                        :hint="editing ? 'Leave blank to keep current password' : undefined"
                        persistent-hint
                        :error-messages="errors.password"
                        @input="clearError('password')"
                    />
                    <PasswordChecklist v-if="!editing || form.password" :items="passwordItems" />
                </div>
                <div>
                    <v-text-field
                        v-model="form.password_confirmation"
                        label="Confirm Password"
                        type="password"
                        autocomplete="new-password"
                        :error-messages="errors.password_confirmation"
                        @input="clearError('password_confirmation')"
                    />
                    <PasswordChecklist v-if="form.password_confirmation" :items="[{ ok: passwordChecks.confirmation, label: 'Passwords match' }]" />
                </div>
            </div>

            <v-checkbox v-model="form.is_active" label="Active User" color="primary" density="compact" hide-details />
        </form>

        <template #footer>
            <v-btn variant="outlined" color="neutral" @click="open = false">Cancel</v-btn>
            <v-btn type="submit" form="user-form" color="primary" variant="flat" :loading="submitting" :disabled="!canSubmit">
                {{ editing ? 'Update' : 'Create' }}
            </v-btn>
        </template>
    </BaseModal>
</template>
