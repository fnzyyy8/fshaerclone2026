import { useForm } from '@inertiajs/vue3';
import type { ProjectConversionItemRow, ProjectFormData, ProjectRegion, ProjectSpkRow } from '@/domains/projects/types/project';

// Form state + row helpers for the project create/edit page
// (was the Alpine projectForm() of projects/form.blade.php).

const emptyRegion = (): ProjectRegion => ({ provinsi: '', kota_kabupaten: '', kecamatan: '', kelurahan: '', padukuhan: '' });

function newSpk(index: number, nomor = ''): ProjectSpkRow {
    return {
        id: null,
        judul_spk: index === 0 ? 'SPK Pertama' : `SPK Amandemen ${index}`,
        nomor_spk: nomor,
        keterangan: '',
        has_file: false,
        original_name: '',
        preview_url: null,
        remove_file: false,
        file: null,
    };
}

export function useProjectForm(
    project: ProjectFormData,
    regions: ProjectRegion[],
    spks: Omit<ProjectSpkRow, 'file'>[],
    conversionItems: ProjectConversionItemRow[],
) {
    const form = useForm({
        ...project,
        spks: spks.length > 0 ? spks.map((spk) => ({ ...spk, file: null as File | null })) : [newSpk(0, project.nomor_spk)],
        regions: regions.length > 0 ? regions : [emptyRegion()],
        conversion_items: conversionItems.map((item) => ({ ...item })),
    });

    function addConversionItem(): void {
        form.conversion_items.push({ id: null, kode: '', nama: '', satuan: 'unit', is_active: true, used: false });
    }

    // A used item is only deactivated (the server keeps it for the SKs that counted it).
    function removeConversionItem(index: number): void {
        const item = form.conversion_items[index];
        if (!item) return;
        if (item.used) item.is_active = false;
        else form.conversion_items.splice(index, 1);
    }

    function addSpk(): void {
        form.spks.push(newSpk(form.spks.length));
    }

    function removeSpk(index: number): void {
        if (form.spks.length > 1) form.spks.splice(index, 1);
    }

    // A new row copies Prov/Kota/Kec from the last row, since most projects stay in one area.
    function addRegion(): void {
        const last = form.regions[form.regions.length - 1] ?? emptyRegion();
        form.regions.push({ ...emptyRegion(), provinsi: last.provinsi, kota_kabupaten: last.kota_kabupaten, kecamatan: last.kecamatan });
    }

    function duplicateRegion(index: number): void {
        const src = form.regions[index];
        if (!src) return;
        form.regions.splice(index + 1, 0, {
            ...src,
            kelurahan: form.has_padukuhan_detail ? src.kelurahan : '',
            padukuhan: '',
        });
    }

    function removeRegion(index: number): void {
        if (form.regions.length > 1) form.regions.splice(index, 1);
    }

    function submit(): void {
        const editing = project.id !== null;
        form.transform((data) => ({
            ...data,
            kode_proyek: data.kode_proyek.toUpperCase(),
            conversion_items: data.conversion_items.map(({ used: _used, ...item }) => ({ ...item, kode: item.kode.trim().toLowerCase() })),
            ...(editing ? { _method: 'put' } : {}),
        })).post(editing ? `/projects/${project.id}` : '/projects', {
            forceFormData: true,
            // spks[0][judul_spk], not spks[][judul_spk], so PHP keeps each row together.
            queryStringArrayFormat: 'indices',
            preserveScroll: true,
        });
    }

    return { form, addSpk, removeSpk, addRegion, duplicateRegion, removeRegion, addConversionItem, removeConversionItem, submit };
}
