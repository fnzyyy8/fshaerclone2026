<script setup lang="ts">
import { mdiClose, mdiContentSave, mdiPencil } from '@mdi/js';
import { reactive, ref } from 'vue';
import { updateProfile } from '@/domains/profile/services/profileApi';
import type { ProfileUser } from '@/domains/profile/types/profile';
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
    <v-card variant="flat" rounded="lg" border class="p-6! shadow-xs">
        <div class="mb-6 flex items-center justify-between">
            <h2 class="text-lg font-semibold text-gray-900">Profile Information</h2>
            <v-btn color="secondary" variant="flat" :prepend-icon="mdiPencil" @click="editing ? cancel() : (editing = true)">Edit Profile</v-btn>
        </div>

        <form class="space-y-4" @submit.prevent="save">
            <v-text-field v-model="form.full_name" label="Full Name" :disabled="!editing" />
            <v-text-field :model-value="user.username" label="Username" disabled />
            <v-text-field v-model="form.email" label="Email" type="email" :disabled="!editing" />
            <div>
                <span class="mb-2 block text-sm font-medium text-gray-700">Account Status</span>
                <v-chip size="small" variant="tonal" :color="user.is_active ? 'success' : 'error'">{{ user.is_active ? 'Active' : 'Inactive' }}</v-chip>
            </div>
            <div v-if="editing" class="flex gap-3 pt-2">
                <v-btn type="submit" color="secondary" variant="flat" :prepend-icon="mdiContentSave" :loading="saving">Save Changes</v-btn>
                <v-btn variant="tonal" color="neutral" :prepend-icon="mdiClose" @click="cancel">Cancel</v-btn>
            </div>
        </form>
    </v-card>
</template>
