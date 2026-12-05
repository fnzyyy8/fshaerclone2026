<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import { useDropdown } from '@/shared/composables/useDropdown';
import LogoutForm from '@/shared/layouts/components/LogoutForm.vue';

// Avatar + name in the header with the Tugas Anda / My Profile / Logout menu,
// as in layouts/app.blade.php.

const page = usePage();
const user = computed(() => page.props.auth.user);
const hasPendingTasks = computed(() => (page.props.layout?.pendingOfficerTasks ?? 0) > 0);
const roleLabel = computed(() => {
    const text = (user.value?.role ?? '').replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
});

const { open, root, toggle } = useDropdown();

const itemClass = 'flex w-full items-center px-4 py-2 text-sm text-gray-700 transition-colors hover:bg-gray-100';
</script>

<template>
    <div v-if="user" ref="root" class="relative">
        <button
            type="button"
            class="flex items-center space-x-3 rounded-full text-sm transition-all focus:ring-2 focus:ring-aergas-orange focus:ring-offset-2 focus:outline-hidden"
            @click="toggle"
        >
            <div
                class="relative flex h-8 w-8 items-center justify-center rounded-full bg-linear-to-br from-aergas-navy to-aergas-orange font-medium text-white shadow-md"
            >
                {{ user.name.charAt(0) }}
                <span
                    v-if="hasPendingTasks"
                    class="absolute -top-0.5 -right-0.5 h-2.5 w-2.5 animate-pulse rounded-full bg-red-500 ring-2 ring-white"
                    title="Ada dokumen menunggu tanda tangan Anda"
                ></span>
            </div>
            <div class="hidden text-left md:block">
                <div class="text-sm font-medium text-gray-700">{{ user.name }}</div>
                <div class="text-xs text-gray-500">{{ roleLabel }}</div>
            </div>
            <i class="fas fa-chevron-down text-xs text-gray-400"></i>
        </button>

        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 scale-95"
            leave-active-class="transition ease-in duration-75"
            leave-to-class="opacity-0 scale-95"
        >
            <div v-if="open" class="absolute right-0 z-50 mt-2 w-48 rounded-md border border-gray-200 bg-white py-1 shadow-lg">
                <a href="/tugas-anda" :class="itemClass">
                    <i class="fas fa-file-signature mr-3 text-gray-400"></i>
                    <span class="flex-1">Tugas Anda</span>
                    <span v-if="hasPendingTasks" class="h-2.5 w-2.5 animate-pulse rounded-full bg-red-500"></span>
                </a>
                <a href="/me" :class="itemClass">
                    <i class="fas fa-user mr-3 text-gray-400"></i>
                    My Profile
                </a>
                <hr class="my-1" />
                <LogoutForm>
                    <button type="submit" :class="itemClass">
                        <i class="fas fa-sign-out-alt mr-3 text-gray-400"></i>
                        Logout
                    </button>
                </LogoutForm>
            </div>
        </Transition>
    </div>
</template>
