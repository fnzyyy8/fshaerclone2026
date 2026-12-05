<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import LogoutForm from '@/shared/layouts/components/LogoutForm.vue';
import SidebarGroup from '@/shared/layouts/components/SidebarGroup.vue';
import SidebarLink from '@/shared/layouts/components/SidebarLink.vue';

// Vue version of layouts/sidebar.blade.php. The menu itself (which entries a
// role sees, active state, pending counts) comes from the server:
// App\Support\Navigation\SidebarNavigation.

const open = defineModel<boolean>('open', { required: true });

const page = usePage();
const user = computed(() => page.props.auth.user);
const layout = computed(() => page.props.layout);

function roleLabel(role: string): string {
    const text = role.replace(/_/g, ' ');
    return text.charAt(0).toUpperCase() + text.slice(1);
}
</script>

<template>
    <div class="flex">
        <Transition
            enter-active-class="transition-opacity ease-linear duration-300"
            enter-from-class="opacity-0"
            leave-active-class="transition-opacity ease-linear duration-300"
            leave-to-class="opacity-0"
        >
            <div v-if="open" class="fixed inset-0 z-40 bg-gray-600/75 lg:hidden" @click="open = false"></div>
        </Transition>

        <aside
            class="fixed inset-y-0 left-0 z-50 flex w-64 transform flex-col border-r border-gray-200 bg-white shadow-lg transition-transform duration-300 ease-in-out lg:static lg:inset-0 lg:translate-x-0"
            :class="open ? 'translate-x-0' : '-translate-x-full'"
        >
            <div class="flex h-[4.8rem] shrink-0 items-center justify-between border-b border-gray-200 bg-white px-6">
                <div class="flex flex-1 items-center justify-center">
                    <img src="/assets/JARS_ICON_SIDEBAR.png" alt="JARS Logo" class="h-12 w-auto" />
                </div>
                <button
                    type="button"
                    class="rounded-md p-2 text-gray-600 transition-colors hover:bg-gray-100 hover:text-gray-800 lg:hidden"
                    aria-label="Tutup menu"
                    @click="open = false"
                >
                    <i class="fas fa-times text-lg"></i>
                </button>
            </div>

            <div v-if="user" class="shrink-0 border-b border-gray-200 bg-linear-to-br from-gray-50 to-white p-6">
                <div class="flex items-center space-x-3">
                    <div
                        class="flex h-12 w-12 items-center justify-center rounded-full bg-linear-to-br from-aergas-navy to-aergas-orange font-medium text-white shadow-md"
                    >
                        {{ user.name.charAt(0) }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-semibold text-gray-900">{{ user.name }}</div>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <span
                                v-for="role in user.roles"
                                :key="role"
                                class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-500"
                            >
                                {{ roleLabel(role) }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <nav class="sidebar-scroll flex-1 overflow-y-auto px-4 py-6">
                <div class="space-y-1">
                    <template v-for="(item, index) in layout?.navigation ?? []" :key="`${item.type}-${item.label}-${index}`">
                        <div v-if="item.type === 'heading'">
                            <div class="my-4 border-t border-gray-200"></div>
                            <div class="mb-2 px-3">
                                <span class="text-xs font-semibold tracking-wider text-gray-400 uppercase">{{ item.label }}</span>
                            </div>
                        </div>
                        <SidebarGroup v-else-if="item.type === 'group'" :item="item" />
                        <SidebarLink v-else :item="item" />
                    </template>
                </div>
            </nav>

            <div class="shrink-0 space-y-1 border-t border-gray-200 px-4 py-4">
                <SidebarLink v-for="item in layout?.footerNavigation ?? []" :key="item.label" :item="item" />
                <LogoutForm class="pt-1">
                    <button
                        type="submit"
                        class="group flex w-full items-center rounded-lg px-3 py-2.5 text-sm font-medium text-gray-600 transition-all duration-200 hover:bg-red-50 hover:text-red-600"
                    >
                        <i class="fas fa-sign-out-alt mr-3 w-5 text-lg text-gray-400 group-hover:text-red-500"></i>
                        Logout
                    </button>
                </LogoutForm>
            </div>
        </aside>
    </div>
</template>
