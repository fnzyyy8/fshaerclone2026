import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import type { CustomerEditData, CustomerFormFields, ProjectRegionHierarchy } from '@/domains/customers/types/customer';
import { useToast } from '@/shared/composables/useToast';

// Form state for creating or editing a customer (was the Alpine
// customerCreateData() / customerEditData() of customers/create|edit.blade.php).
// The controller answers an Inertia request with a redirect to the detail page,
// or with validation errors on form.errors.

const blank = (projectId: string): CustomerFormFields => ({
    project_id: projectId,
    reff_id_pelanggan: '',
    nama_pelanggan: '',
    alamat: '',
    no_telepon: '',
    no_ktp: '',
    email: '',
    provinsi: '',
    kota_kabupaten: '',
    kecamatan: '',
    kelurahan: '',
    padukuhan: '',
    rt: '',
    rw: '',
    jenis_pelanggan: 'pengembangan',
    keterangan: '',
    latitude: '',
    longitude: '',
    coordinate_source: 'manual',
});

/** 6 digits are stored with two leading zeros; anything else in upper case. */
export function displayReffId(value: string): string {
    const v = value.trim();
    return /^\d{6}$/.test(v) ? `00${v}` : v.toUpperCase();
}

export function useCustomerForm(customer: CustomerEditData | null, defaultProjectId: string, projectRegions: Record<string, ProjectRegionHierarchy>) {
    const toast = useToast();
    const editing = customer !== null;

    const { created_at: _c, updated_at: _u, tanggal_registrasi: _t, ...initial } = customer ?? { ...blank(defaultProjectId), created_at: null, updated_at: null, tanggal_registrasi: null };
    const form = useForm<CustomerFormFields & { status?: string; progress_status?: string }>(editing ? initial : blank(defaultProjectId));

    const project = computed<ProjectRegionHierarchy | null>(() => (form.project_id ? (projectRegions[form.project_id] ?? null) : null));

    // ── Reference ID check (create only) ──
    const reffState = ref<'idle' | 'checking' | 'available' | 'taken' | 'error'>('idle');
    let reffTimer: number | undefined;

    function checkReffId(): void {
        window.clearTimeout(reffTimer);
        const value = form.reff_id_pelanggan.trim();
        if (value.length < 3) {
            reffState.value = 'idle';
            return;
        }
        reffTimer = window.setTimeout(async () => {
            reffState.value = 'checking';
            try {
                const { data } = await window.axios.get<{ exists?: boolean }>(`/customers/validate-reff/${encodeURIComponent(value.toUpperCase())}`);
                reffState.value = data.exists ? 'taken' : 'available';
            } catch (error) {
                const status = (error as { response?: { status?: number } }).response?.status;
                // 404 = no customer with this ID, so it is free. Other failures: let the server decide on submit.
                reffState.value = status === 404 || status === undefined ? 'available' : 'error';
            }
        }, 500);
    }

    // ── GPS ──
    const locating = ref(false);

    function useCurrentLocation(): void {
        if (!navigator.geolocation) {
            toast.error('Geolocation tidak didukung browser Anda');
            return;
        }
        locating.value = true;
        navigator.geolocation.getCurrentPosition(
            (position) => {
                form.latitude = position.coords.latitude.toFixed(6);
                form.longitude = position.coords.longitude.toFixed(6);
                form.coordinate_source = 'gps';
                locating.value = false;
                toast.success('Lokasi berhasil didapatkan');
            },
            (error) => {
                locating.value = false;
                const messages: Record<number, string> = {
                    [error.PERMISSION_DENIED]: 'Akses lokasi ditolak. Silakan izinkan akses lokasi.',
                    [error.POSITION_UNAVAILABLE]: 'Informasi lokasi tidak tersedia',
                    [error.TIMEOUT]: 'Request lokasi timeout',
                };
                toast.error(messages[error.code] ?? 'Gagal mendapatkan lokasi');
            },
            { enableHighAccuracy: true, timeout: 5000, maximumAge: 0 },
        );
    }

    const canSubmit = computed(() => {
        if (form.processing) return false;
        if (editing) return form.isDirty;
        return Boolean(form.reff_id_pelanggan && form.nama_pelanggan && form.alamat && form.no_telepon) && reffState.value !== 'taken' && reffState.value !== 'checking';
    });

    function submit(): void {
        if (!canSubmit.value) return;
        const options = { preserveScroll: true, onError: () => toast.error('Ada kesalahan validasi dalam form') };
        if (editing) {
            form.put(`/customers/${encodeURIComponent(customer.reff_id_pelanggan)}`, options);
        } else {
            form.post('/customers', options);
        }
    }

    function reset(): void {
        form.reset();
        form.clearErrors();
        reffState.value = 'idle';
    }

    return { form, editing, project, reffState, checkReffId, locating, useCurrentLocation, canSubmit, submit, reset };
}
