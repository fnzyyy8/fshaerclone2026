<script setup lang="ts">
import { computed } from 'vue';
import PasswordChecklist from '@/domains/admin/components/PasswordChecklist.vue';
import UserProjectPicker from '@/domains/admin/components/UserProjectPicker.vue';
import type { useUserForm } from '@/domains/admin/composables/useUserForm';
import type { UserProject } from '@/domains/admin/types/user';
import { roleLabel } from '@/domains/admin/utils/user-roles';
import CheckboxInput from '@/shared/components/form/CheckboxInput.vue';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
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
                <FormField label="Name" required :error="errors.name">
                    <TextInput v-model="form.name" required autofocus :invalid="!!errors.name" @input="clearError('name')" />
                </FormField>
                <FormField label="Full Name" required :error="errors.full_name">
                    <TextInput v-model="form.full_name" required :invalid="!!errors.full_name" @input="clearError('full_name')" />
                </FormField>
                <FormField label="Username" required :error="errors.username">
                    <TextInput v-model="form.username" required :invalid="!!errors.username" @input="clearError('username')" />
                </FormField>
                <FormField label="Email" required :error="errors.email">
                    <TextInput v-model="form.email" type="email" required :invalid="!!errors.email" @input="clearError('email')" />
                </FormField>
            </div>

            <FormField label="Roles" required :error="errors.roles">
                <div class="grid grid-cols-2 gap-2 rounded-lg border border-gray-200 p-2 md:grid-cols-3">
                    <label v-for="role in assignableRoles" :key="role" class="flex cursor-pointer items-center gap-2 rounded-md p-2 hover:bg-gray-50">
                        <input
                            v-model="form.roles"
                            type="checkbox"
                            :value="role"
                            class="h-4 w-4 rounded-sm border-gray-300 text-aergas-orange focus:ring-aergas-orange"
                            @change="clearError('roles')"
                        />
                        <span class="text-sm text-gray-800">{{ roleLabel(role) }}</span>
                    </label>
                </div>
            </FormField>

            <FormField v-if="!isSuperAdminAccount" label="Proyek" required hint="Bisa pilih lebih dari satu" :error="errors.project_ids">
                <UserProjectPicker v-model="form.project_ids" :projects="projects" @update:model-value="clearError('project_ids')" />
            </FormField>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <FormField
                    label="Password"
                    :required="!editing"
                    :hint="editing ? 'Leave blank to keep current password' : undefined"
                    :error="errors.password"
                >
                    <TextInput v-model="form.password" type="password" autocomplete="new-password" :required="!editing" @input="clearError('password')" />
                    <PasswordChecklist v-if="!editing || form.password" :items="passwordItems" />
                </FormField>
                <FormField label="Confirm Password" :error="errors.password_confirmation">
                    <TextInput
                        v-model="form.password_confirmation"
                        type="password"
                        autocomplete="new-password"
                        :required="form.password.length > 0"
                        @input="clearError('password_confirmation')"
                    />
                    <PasswordChecklist v-if="form.password_confirmation" :items="[{ ok: passwordChecks.confirmation, label: 'Passwords match' }]" />
                </FormField>
            </div>

            <CheckboxInput v-model="form.is_active" label="Active User" />
        </form>

        <template #footer>
            <button type="button" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50" @click="open = false">
                Cancel
            </button>
            <button
                type="submit"
                form="user-form"
                :disabled="submitting || !canSubmit"
                class="inline-flex items-center rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white hover:bg-aergas-orange/90 disabled:opacity-50"
            >
                <i v-if="submitting" class="fas fa-spinner mr-2 animate-spin"></i>
                {{ submitting ? 'Saving...' : editing ? 'Update' : 'Create' }}
            </button>
        </template>
    </BaseModal>
</template>
