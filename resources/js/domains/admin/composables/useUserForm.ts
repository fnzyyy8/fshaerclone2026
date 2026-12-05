import { computed, reactive, ref } from 'vue';
import { saveUser } from '@/domains/admin/services/userApi';
import type { ManagedUser, UserFormData } from '@/domains/admin/types/user';
import { useToast } from '@/shared/composables/useToast';

// State of the Create/Edit User modal: form data, client checks (the same
// rules as the Blade page) and saving through the JSON endpoint.

function emptyForm(): UserFormData {
    return {
        name: '',
        full_name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        roles: [],
        project_ids: [],
        is_active: true,
    };
}

export function useUserForm(onSaved: () => void) {
    const toast = useToast();
    const open = ref(false);
    const editing = ref<ManagedUser | null>(null);
    const form = reactive<UserFormData>(emptyForm());
    const errors = ref<Record<string, string>>({});
    const submitting = ref(false);

    const isSuperAdminAccount = computed(() => form.roles.includes('super_admin'));

    const passwordChecks = computed(() => ({
        length: form.password.length >= 6,
        hasLetter: /[a-zA-Z]/.test(form.password),
        hasNumber: /\d/.test(form.password),
        confirmation: form.password === form.password_confirmation,
    }));

    // A new user needs a password; an edited one keeps the old one when blank.
    const canSubmit = computed(() => {
        if (editing.value && !form.password) return true;
        return Object.values(passwordChecks.value).every(Boolean);
    });

    function start(user: ManagedUser | null): void {
        editing.value = user;
        errors.value = {};
        Object.assign(form, emptyForm());
        if (user) {
            Object.assign(form, {
                name: user.name,
                full_name: user.full_name,
                username: user.username,
                email: user.email,
                roles: [...user.roles],
                project_ids: user.projects.map((p) => Number(p.id)),
                is_active: user.is_active,
            });
        }
        open.value = true;
    }

    function validate(): Record<string, string> {
        const e: Record<string, string> = {};
        if (form.name.trim().length < 2) e.name = 'Name must be at least 2 characters long';
        if (form.full_name.trim().length < 2) e.full_name = 'Full name must be at least 2 characters long';
        if (form.username.trim().length < 3) e.username = 'Username must be at least 3 characters long';
        else if (!/^[a-zA-Z0-9_]+$/.test(form.username)) e.username = 'Username can only contain letters, numbers, and underscores';
        if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(form.email)) e.email = 'Please enter a valid email address';
        if (form.roles.length === 0) e.roles = 'Please select at least one role';
        if (!isSuperAdminAccount.value && form.project_ids.length === 0) {
            e.project_ids = 'Minimal 1 proyek wajib dipilih untuk akun selain Super Admin';
        }
        if (!editing.value || form.password) {
            if (form.password.length < 6) e.password = 'Password must be at least 6 characters long';
            else if (!passwordChecks.value.hasLetter || !passwordChecks.value.hasNumber) {
                e.password = 'Password should contain at least one letter and one number';
            }
            if (!passwordChecks.value.confirmation) e.password_confirmation = 'Password confirmation does not match';
        }
        return e;
    }

    async function submit(): Promise<void> {
        errors.value = validate();
        const first = Object.values(errors.value)[0];
        if (first) {
            toast.error(first);
            return;
        }

        const data: Partial<UserFormData> = { ...form };
        if (editing.value && !form.password) {
            delete data.password;
            delete data.password_confirmation;
        }

        submitting.value = true;
        const result = await saveUser(editing.value?.id ?? null, data);
        submitting.value = false;

        if (result.success) {
            toast.success(result.message ?? 'User saved');
            open.value = false;
            onSaved();
            return;
        }
        if (result.errors) {
            errors.value = Object.fromEntries(Object.entries(result.errors).map(([field, list]) => [field, list[0]]));
        }
        toast.error(Object.values(errors.value)[0] ?? result.message ?? 'Validation failed. Please check your input.');
    }

    function clearError(field: string): void {
        if (errors.value[field]) {
            const next = { ...errors.value };
            delete next[field];
            errors.value = next;
        }
    }

    return { open, editing, form, errors, submitting, isSuperAdminAccount, passwordChecks, canSubmit, start, submit, clearError };
}
