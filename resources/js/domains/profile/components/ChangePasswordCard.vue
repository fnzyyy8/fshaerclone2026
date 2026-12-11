<script setup lang="ts">
import { mdiKey } from '@mdi/js';
import { reactive, ref } from 'vue';
import { changePassword } from '@/domains/profile/services/profileApi';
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
    <v-card variant="flat" rounded="lg" border class="p-6! shadow-xs">
        <h2 class="mb-6 text-lg font-semibold text-gray-900">Change Password</h2>
        <form class="space-y-4" @submit.prevent="submit">
            <v-text-field v-model="form.current_password" label="Current Password" type="password" autocomplete="current-password" required />
            <v-text-field v-model="form.new_password" label="New Password" type="password" autocomplete="new-password" required />
            <v-text-field v-model="form.new_password_confirmation" label="Confirm New Password" type="password" autocomplete="new-password" required />
            <div class="pt-2">
                <v-btn type="submit" block color="primary" variant="flat" height="42" :prepend-icon="mdiKey" :loading="saving">Change Password</v-btn>
            </div>
        </form>
    </v-card>
</template>
