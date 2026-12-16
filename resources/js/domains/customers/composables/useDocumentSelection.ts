import { computed, ref } from 'vue';
import { fetchAllCustomerIds } from '@/domains/customers/services/customerApi';
import type { CustomerFilters, DocType, SelectedCustomer } from '@/domains/customers/types/customer';
import { docTypeMeta } from '@/domains/customers/utils/customer-format';
import { useToast } from '@/shared/composables/useToast';

// "Download Dokumen" mode of the customers list: pick customers (across pages),
// pick document types, preview them one by one, then download.

/** Posts a hidden form so the browser downloads the server's file response. */
export function postDownload(url: string, fields: Record<string, string[]>): void {
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = url;
    form.style.display = 'none';
    const token = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const append = (name: string, value: string) => {
        const input = document.createElement('input');
        input.name = name;
        input.value = value;
        form.appendChild(input);
    };
    append('_token', token);
    for (const [name, values] of Object.entries(fields)) values.forEach((value) => append(name, value));
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

export function useDocumentSelection(allowedTypes: DocType[], currentFilters: () => Partial<CustomerFilters>) {
    const toast = useToast();

    const active = ref(false);
    const selected = ref<Map<string, SelectedCustomer>>(new Map());
    const docTypes = ref<DocType[]>(allowedTypes.slice(0, 1));
    const allPages = ref(false);
    const loadingAll = ref(false);

    const preview = ref({ open: false, tab: allowedTypes[0] ?? 'gas_in', index: 0, merge: false });

    const ids = computed(() => [...selected.value.keys()]);

    function toggleMode(): void {
        active.value = !active.value;
        if (!active.value) clear();
    }

    function clear(): void {
        selected.value = new Map();
        allPages.value = false;
    }

    function isSelected(reffId: string): boolean {
        return selected.value.has(reffId);
    }

    function toggle(customer: SelectedCustomer): void {
        const next = new Map(selected.value);
        if (next.has(customer.reff_id_pelanggan)) next.delete(customer.reff_id_pelanggan);
        else next.set(customer.reff_id_pelanggan, { reff_id_pelanggan: customer.reff_id_pelanggan, nama_pelanggan: customer.nama_pelanggan });
        selected.value = next;
    }

    function setMany(customers: SelectedCustomer[], checked: boolean): void {
        const next = new Map(selected.value);
        for (const c of customers) {
            if (checked) next.set(c.reff_id_pelanggan, { reff_id_pelanggan: c.reff_id_pelanggan, nama_pelanggan: c.nama_pelanggan });
            else next.delete(c.reff_id_pelanggan);
        }
        selected.value = next;
    }

    async function selectAllPages(): Promise<void> {
        loadingAll.value = true;
        const result = await fetchAllCustomerIds(currentFilters());
        loadingAll.value = false;
        if (!result.success || !result.customers) {
            toast.error(result.message ?? 'Gagal memilih semua customer');
            return;
        }
        setMany(result.customers, true);
        allPages.value = true;
        toast.success(`${result.customers.length} customer dipilih dari semua halaman`);
    }

    function openPreview(): void {
        if (ids.value.length === 0 || docTypes.value.length === 0) return;
        preview.value = { ...preview.value, open: true, tab: docTypes.value[0], index: 0 };
    }

    const previewUrl = computed(() => {
        const id = ids.value[preview.value.index];
        return id ? `/customers/${encodeURIComponent(id)}/${docTypeMeta[preview.value.tab].previewPath}/preview` : '';
    });

    function bulkDownload(types: DocType[], merged = preview.value.merge): void {
        postDownload(merged ? '/customers/documents/bulk-download-merged' : '/customers/documents/bulk-download', {
            'ids[]': ids.value,
            'doc_types[]': types,
        });
    }

    /** BA Gas In and BA MGRT have their own ZIP endpoints (GET). */
    function downloadTab(): void {
        const type = preview.value.tab;
        if (!preview.value.merge && (type === 'gas_in' || type === 'mgrt')) {
            const params = new URLSearchParams();
            ids.value.forEach((id) => params.append('ids[]', id));
            window.location.href = `/customers/${type === 'gas_in' ? 'download-bulk-ba' : 'download-bulk-ba-mgrt'}?${params}`;
            return;
        }
        bulkDownload([type]);
    }

    return {
        active, selected, ids, docTypes, allPages, loadingAll, preview, previewUrl,
        toggleMode, clear, isSelected, toggle, setMany, selectAllPages, openPreview, downloadTab,
        downloadAll: () => bulkDownload(docTypes.value),
    };
}
