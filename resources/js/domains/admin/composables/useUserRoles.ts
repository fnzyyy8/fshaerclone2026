import { computed, ref } from 'vue';
import { assignRole, fetchUserRoles, removeRole, syncRoles } from '@/domains/admin/services/userApi';
import type { ManagedUser, RoleAssignment } from '@/domains/admin/types/user';
import { roleLabel } from '@/domains/admin/utils/user-roles';
import { useConfirm } from '@/shared/composables/useConfirm';
import { useToast } from '@/shared/composables/useToast';

// State of the Manage Roles modal. Every change is saved at once through the
// role endpoints, then the modal and the user list are refreshed.

export function useUserRoles(allRoles: () => string[], onChanged: () => void) {
    const toast = useToast();
    const { confirm } = useConfirm();

    const open = ref(false);
    const user = ref<ManagedUser | null>(null);
    const activeRoles = ref<string[]>([]);
    const history = ref<RoleAssignment[]>([]);
    const busy = ref(false);

    const rolesToAdd = computed(() => allRoles().filter((role) => !activeRoles.value.includes(role)));

    async function load(): Promise<void> {
        if (!user.value) return;
        const result = await fetchUserRoles(user.value.id);
        if (result.success && result.data) {
            activeRoles.value = result.data.active_roles;
            history.value = result.data.all_roles;
        } else {
            toast.error(result.message ?? 'Failed to load user roles');
        }
    }

    async function start(target: ManagedUser): Promise<void> {
        user.value = target;
        activeRoles.value = [...target.roles];
        history.value = [];
        open.value = true;
        await load();
    }

    async function run(request: Promise<{ success: boolean; message?: string }>): Promise<void> {
        busy.value = true;
        const result = await request;
        busy.value = false;
        if (!result.success) {
            toast.error(result.message ?? 'Request failed');
            return;
        }
        toast.success(result.message ?? 'Roles updated');
        await load();
        onChanged();
    }

    async function add(role: string): Promise<void> {
        if (user.value) await run(assignRole(user.value.id, role));
    }

    async function remove(role: string): Promise<void> {
        if (!user.value) return;
        const ok = await confirm({ text: `Hapus role "${roleLabel(role)}" dari user ini?`, confirmText: 'Hapus', variant: 'danger' });
        if (ok) await run(removeRole(user.value.id, role));
    }

    async function addMany(roles: string[]): Promise<void> {
        if (!user.value) return;
        const missing = roles.filter((role) => !activeRoles.value.includes(role));
        if (missing.length === 0) {
            toast.info('User already has all these roles');
            return;
        }
        const ok = await confirm({ text: `Tambahkan role ${missing.map(roleLabel).join(', ')} ke user ini?` });
        if (ok) await run(syncRoles(user.value.id, [...new Set([...activeRoles.value, ...missing])]));
    }

    return { open, user, activeRoles, history, busy, rolesToAdd, start, add, remove, addMany };
}
