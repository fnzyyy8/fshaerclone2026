// Labels and colours of the account roles (UserRole::AVAILABLE_ROLES).

export function roleLabel(role: string): string {
    return role.replace('_', ' ').toUpperCase();
}

// Full class names so Tailwind can find them.
const badgeClasses: Record<string, string> = {
    super_admin: 'bg-purple-100 text-purple-800',
    admin: 'bg-blue-100 text-blue-800',
    sk: 'bg-green-100 text-green-800',
    sr: 'bg-yellow-100 text-yellow-800',
    gas_in: 'bg-orange-100 text-orange-800',
    tracer: 'bg-indigo-100 text-indigo-800',
    cgp: 'bg-pink-100 text-pink-800',
    jalur: 'bg-teal-100 text-teal-800',
    customer_inputer: 'bg-cyan-100 text-cyan-800',
};

export function roleBadgeClass(role: string): string {
    return badgeClasses[role] ?? 'bg-gray-100 text-gray-800';
}
