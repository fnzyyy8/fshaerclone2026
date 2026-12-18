<script setup lang="ts">
import { mdiClose } from '@mdi/js';
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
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

// Groups that are expanded (by label). The group holding the current page opens
// after every visit; groups the user opened stay open.
const opened = ref<string[]>([]);
watch(
    () => layout.value?.navigation,
    (items) => {
        const active = (items ?? []).filter((item) => item.type === 'group' && item.active).map((item) => item.label);
        opened.value = [...new Set([...opened.value, ...active])];
    },
    { immediate: true },
);

/** Submit the surrounding LogoutForm (a plain POST, see LogoutForm.vue). */
function logout(event: MouseEvent | KeyboardEvent): void {
    (event.currentTarget as HTMLElement).closest('form')?.submit();
}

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
                    <img src="/assets/Jarvis-rs-long-text.svg" alt="JARS Logo" class="h-10 w-auto" />
                </div>
                <v-btn :icon="mdiClose" variant="text" size="small" color="neutral" class="lg:hidden!" aria-label="Tutup menu" @click="open = false" />
            </div>

            <div v-if="user" class="shrink-0 border-b border-gray-200 bg-linear-to-br from-gray-50 to-white p-6">
                <div class="flex items-center gap-3">
                    <v-avatar size="44" color="primary" class="font-semibold">
                        {{ user.name.charAt(0) }}
                    </v-avatar>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-semibold text-gray-900">{{ user.name }}</div>
                        <div class="mt-1 flex flex-wrap gap-1">
                            <v-chip v-for="role in user.roles" :key="role" size="x-small" color="neutral" variant="tonal">
                                {{ roleLabel(role) }}
                            </v-chip>
                        </div>
                    </div>
                </div>
            </div>

            <v-list v-model:opened="opened" nav density="compact" class="sidebar-scroll flex-1 px-3! py-3!">
                <template v-for="(item, index) in layout?.navigation ?? []" :key="`${item.type}-${item.label}-${index}`">
                    <template v-if="item.type === 'heading'">
                        <v-divider class="mt-3 mb-1 border-gray-200" opacity="1" />
                        <v-list-subheader class="text-[0.7rem]! font-semibold tracking-wider text-gray-400! uppercase">{{ item.label }}</v-list-subheader>
                    </template>
                    <SidebarGroup v-else-if="item.type === 'group'" :item="item" />
                    <SidebarLink v-else :item="item" />
                </template>
            </v-list>

            <v-divider class="border-gray-200" opacity="1" />
            <v-list nav density="compact" class="shrink-0 px-3! py-2!">
                <SidebarLink v-for="item in layout?.footerNavigation ?? []" :key="item.label" :item="item" />
                <LogoutForm>
                    <!-- A list item (not a <button>) keeps Vuetify's hover and left-aligned text; it submits the form itself. -->
                    <v-list-item link title="Logout" base-color="error" rounded="lg" @click="logout">
                        <template #prepend>
                            <i class="fas fa-sign-out-alt mr-3 w-5 text-center text-sm"></i>
                        </template>
                    </v-list-item>
                </LogoutForm>
            </v-list>
        </aside>
    </div>
</template>
