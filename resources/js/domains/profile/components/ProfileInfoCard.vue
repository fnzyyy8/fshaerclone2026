<script setup lang="ts">
import { reactive, ref } from 'vue';
import { updateProfile } from '@/domains/profile/services/profileApi';
import type { ProfileUser } from '@/domains/profile/types/profile';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
import { useToast } from '@/shared/composables/useToast';

// Full name + email, read-only until "Edit Profile" is pressed.

const props = defineProps<{ user: ProfileUser }>();
const emit = defineEmits<{ saved: [fullName: string] }>();

const toast = useToast();
const editing = ref(false);
const saving = ref(false);
const initial = () => ({ full_name: props.user.full_name || props.user.name, email: props.user.email ?? '' });
const form = reactive(initial());

function cancel(): void {
    Object.assign(form, initial());
    editing.value = false;
}

async function save(): Promise<void> {
    saving.value = true;
    const result = await updateProfile({ ...form });
    saving.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Failed to update profile');
    toast.success(result.message ?? 'Profile berhasil diperbarui');
    editing.value = false;
    emit('saved', form.full_name);
}
</script>

<template>
    <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
        <div class="mb-6 flex items-center justify-between">
            <h2 class="text-lg font-semibold text-gray-900">Profile Information</h2>
            <button type="button" class="rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white hover:bg-aergas-orange/90" @click="editing ? cancel() : (editing = true)">
                <i class="fas fa-edit mr-2"></i>Edit Profile
            </button>
        </div>

        <form class="space-y-4" @submit.prevent="save">
            <FormField label="Full Name"><TextInput v-model="form.full_name" :disabled="!editing" class="disabled:bg-gray-50" /></FormField>
            <FormField label="Username"><TextInput :model-value="user.username" disabled readonly class="bg-gray-50 text-gray-500" /></FormField>
            <FormField label="Email"><TextInput v-model="form.email" type="email" :disabled="!editing" class="disabled:bg-gray-50" /></FormField>
            <div>
                <span class="mb-2 block text-sm font-medium text-gray-700">Account Status</span>
                <span class="rounded-full px-3 py-1 text-sm font-medium" :class="user.is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'">
                    {{ user.is_active ? 'Active' : 'Inactive' }}
                </span>
            </div>
            <div v-if="editing" class="flex gap-3 border-t border-gray-200 pt-4">
                <button type="submit" :disabled="saving" class="rounded-lg bg-aergas-orange px-4 py-2 text-sm font-medium text-white hover:bg-aergas-orange/90 disabled:opacity-60">
                    <i class="fas fa-save mr-2"></i>Save Changes
                </button>
                <button type="button" class="rounded-lg bg-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-400" @click="cancel">
                    <i class="fas fa-times mr-2"></i>Cancel
                </button>
            </div>
        </form>
    </div>
</template>
