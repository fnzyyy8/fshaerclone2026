// Labels and badge colours for every status the Blade pages display.
// Copied from sk/index, customers/index, sk/show and components/existing-photo.

export interface StatusStyle {
    label: string;
    /** Tailwind classes for a light badge: background + text colour. */
    badgeClass: string;
}

/** Tailwind 600 shades as hex, for Vuetify `color` props (tonal chips tint from it). */
const HEX: Record<string, string> = {
    gray: '#4b5563',
    blue: '#2563eb',
    yellow: '#ca8a04',
    amber: '#d97706',
    green: '#16a34a',
    red: '#dc2626',
    purple: '#9333ea',
    orange: '#ea580c',
};

/** Vuetify colour of a status, taken from its badge colour (bg-blue-100 → blue). */
export function statusColor(status: string | null | undefined): string {
    const name = /bg-(\w+)-\d+/.exec(statusStyle(status).badgeClass)?.[1] ?? 'gray';
    return HEX[name] ?? HEX.gray;
}

const NEUTRAL = 'bg-gray-100 text-gray-700';

const STATUSES: Record<string, StatusStyle> = {
    // SK / SR / Gas In module status
    not_started: { label: 'Not Started', badgeClass: NEUTRAL },
    draft: { label: 'Draft', badgeClass: NEUTRAL },
    ready_for_tracer: { label: 'Ready for Tracer', badgeClass: 'bg-blue-100 text-blue-800' },
    approved_scheduled: { label: 'Approved Scheduled', badgeClass: 'bg-yellow-100 text-yellow-800' },
    tracer_review: { label: 'Tracer Review', badgeClass: 'bg-blue-100 text-blue-800' },
    cgp_review: { label: 'CGP Review', badgeClass: 'bg-yellow-100 text-yellow-800' },
    completed: { label: 'Completed', badgeClass: 'bg-green-100 text-green-800' },
    rejected: { label: 'Rejected', badgeClass: 'bg-red-100 text-red-800' },

    // Photo approval status
    tracer_pending: { label: 'Menunggu Tracer', badgeClass: 'bg-yellow-100 text-yellow-800' },
    tracer_approved: { label: 'Disetujui Tracer', badgeClass: 'bg-purple-100 text-purple-800' },
    tracer_rejected: { label: 'Ditolak Tracer', badgeClass: 'bg-red-100 text-red-800' },
    cgp_pending: { label: 'Menunggu CGP', badgeClass: 'bg-yellow-100 text-yellow-800' },
    cgp_approved: { label: 'Disetujui CGP', badgeClass: 'bg-amber-100 text-amber-800' },
    cgp_rejected: { label: 'Ditolak CGP', badgeClass: 'bg-red-100 text-red-800' },

    // Calon pelanggan status
    pending: { label: 'Pending', badgeClass: 'bg-yellow-100 text-yellow-800' },
    lanjut: { label: 'Lanjut', badgeClass: 'bg-green-100 text-green-800' },
    in_progress: { label: 'In Progress', badgeClass: 'bg-blue-100 text-blue-800' },
    batal: { label: 'Batal', badgeClass: 'bg-red-100 text-red-800' },
};

/** "tracer_rejected" → "Tracer Rejected" for statuses not listed above. */
function headline(status: string): string {
    return status.replace(/_/g, ' ').replace(/\b\w/g, (letter) => letter.toUpperCase());
}

export function statusStyle(status: string | null | undefined): StatusStyle {
    if (!status) {
        return { label: 'Unknown', badgeClass: NEUTRAL };
    }
    const known = STATUSES[status];
    if (known) {
        return known;
    }
    // Any other "*_rejected" status is still shown in red, like sk/show.
    return {
        label: headline(status),
        badgeClass: status.includes('rejected') ? 'bg-red-100 text-red-800' : NEUTRAL,
    };
}
