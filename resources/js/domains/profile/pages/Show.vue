<script setup lang="ts">
import { Head, setLayoutProps } from '@inertiajs/vue3';
import { ref } from 'vue';
import ChangePasswordCard from '@/domains/profile/components/ChangePasswordCard.vue';
import MySignatureCard from '@/domains/profile/components/MySignatureCard.vue';
import ProfileInfoCard from '@/domains/profile/components/ProfileInfoCard.vue';
import type { ProfileUser } from '@/domains/profile/types/profile';

// /me — was resources/views/auth/profile.blade.php.

const props = defineProps<{ user: ProfileUser }>();

setLayoutProps({ title: 'My Profile' });

const displayName = ref(props.user.full_name || props.user.name);
const roleLabel = (role: string) => role.replace(/_/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
</script>

<template>
    <Head title="My Profile" />

    <div class="mx-auto max-w-4xl space-y-6">
        <v-card variant="flat" rounded="lg" border class="flex! items-center gap-6 p-6! shadow-xs">
            <v-avatar size="80" color="primary" class="text-2xl font-bold">{{ user.name.charAt(0) }}</v-avatar>
            <div class="flex-1">
                <h1 class="text-2xl font-bold text-gray-900">{{ displayName }}</h1>
                <p class="text-gray-600">{{ user.username }}</p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <v-chip v-for="role in user.roles" :key="role" size="small" variant="tonal" color="secondary">{{ roleLabel(role) }}</v-chip>
                </div>
            </div>
            <div class="text-right">
                <p class="text-sm text-gray-500">Last Login</p>
                <p class="text-sm font-medium text-gray-900">{{ user.last_login ?? 'Never' }}</p>
            </div>
        </v-card>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <ProfileInfoCard :user="user" @saved="(name) => (displayName = name)" />
            <ChangePasswordCard />
        </div>

        <MySignatureCard :initial="user.signature" :owner-name="displayName" />

        <v-card variant="flat" rounded="lg" border class="p-6! shadow-xs">
            <h2 class="mb-6 text-lg font-semibold text-gray-900">Account Information</h2>
            <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                <div><p class="text-sm font-medium text-gray-500">Member Since</p><p class="text-lg text-gray-900">{{ user.member_since }}</p></div>
                <div><p class="text-sm font-medium text-gray-500">Last Login</p><p class="text-lg text-gray-900">{{ user.last_login_human ?? 'Never' }}</p></div>
                <div><p class="text-sm font-medium text-gray-500">Active Roles</p><p class="text-lg text-gray-900">{{ user.roles.length }}</p></div>
            </div>
        </v-card>
    </div>
</template>
