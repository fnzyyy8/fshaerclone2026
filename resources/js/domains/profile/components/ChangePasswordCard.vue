<script setup lang="ts">
import { reactive, ref } from 'vue';
import { changePassword } from '@/domains/profile/services/profileApi';
import FormField from '@/shared/components/form/FormField.vue';
import TextInput from '@/shared/components/form/TextInput.vue';
import { useToast } from '@/shared/composables/useToast';

const toast = useToast();
const saving = ref(false);
const empty = () => ({ current_password: '', new_password: '', new_password_confirmation: '' });
const form = reactive(empty());

async function submit(): Promise<void> {
    saving.value = true;
    const result = await changePassword({ ...form });
    saving.value = false;
    if (!result.success) return void toast.error(result.message ?? 'Failed to change password');
    toast.success(result.message ?? 'Password berhasil diubah');
    Object.assign(form, empty());
}
</script>

<template>
    <div class="rounded-lg border border-gray-200 bg-white p-6 shadow-xs">
        <h2 class="mb-6 text-lg font-semibold text-gray-900">Change Password</h2>
        <form class="space-y-4" @submit.prevent="submit">
            <FormField label="Current Password"><TextInput v-model="form.current_password" type="password" autocomplete="current-password" required /></FormField>
            <FormField label="New Password"><TextInput v-model="form.new_password" type="password" autocomplete="new-password" required /></FormField>
            <FormField label="Confirm New Password"><TextInput v-model="form.new_password_confirmation" type="password" autocomplete="new-password" required /></FormField>
            <div class="pt-4">
                <button type="submit" :disabled="saving" class="w-full rounded-lg bg-aergas-navy px-4 py-2 text-sm font-medium text-white hover:bg-aergas-navy/90 disabled:opacity-60">
                    <i class="fas fa-key mr-2"></i>Change Password
                </button>
            </div>
        </form>
    </div>
</template>
