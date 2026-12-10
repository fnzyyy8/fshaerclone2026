<?php

namespace App\Http\Requests\Project;

use App\Http\Requests\BaseFormRequest;
use Illuminate\Validation\Rule;

/** New project, from the web form or the mobile app (route is limited to super_admin). */
class StoreProjectRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'nama_proyek' => ['required', 'string', 'max:180'],
            'kode_proyek' => [
                'required',
                'string',
                'max:60',
                Rule::unique('projects', 'kode_proyek')->ignore($this->ignoredProjectId())->whereNull('deleted_at'),
            ],
            // Area on the BA PDFs; empty = the customer's kota/kabupaten.
            'area' => ['nullable', 'string', 'max:120'],
            'nomor_spk' => ['nullable', 'string', 'max:180'],
            'spk_file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'spks' => ['nullable', 'array'],
            'spks.*.id' => ['nullable', 'integer'],
            'spks.*.judul_spk' => ['nullable', 'string', 'max:150'],
            'spks.*.nomor_spk' => ['nullable', 'string', 'max:180'],
            'spks.*.keterangan' => ['nullable', 'string', 'max:1000'],
            'spks.*.file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'spks.*.remove_file' => ['nullable', 'boolean'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'has_padukuhan_detail' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'regions' => ['required', 'array', 'min:1'],
            'regions.*.provinsi' => ['required', 'string', 'max:120'],
            'regions.*.kota_kabupaten' => ['required', 'string', 'max:120'],
            'regions.*.kecamatan' => ['required', 'string', 'max:120'],
            'regions.*.kelurahan' => ['required', 'string', 'max:120'],
            'regions.*.padukuhan' => ['nullable', 'string', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'nama_proyek.required' => 'Nama proyek wajib diisi.',
            'kode_proyek.required' => 'Kode unik proyek wajib diisi.',
            'kode_proyek.unique' => 'Kode unik proyek sudah digunakan.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai harus sama atau setelah tanggal mulai.',
            'regions.required' => 'Minimal 1 wilayah cakupan proyek wajib ditambahkan.',
            'regions.min' => 'Minimal 1 wilayah cakupan proyek wajib ditambahkan.',
            'regions.*.provinsi.required' => 'Provinsi pada setiap baris wilayah wajib diisi.',
            'regions.*.kota_kabupaten.required' => 'Kota/Kabupaten pada setiap baris wilayah wajib diisi.',
            'regions.*.kecamatan.required' => 'Kecamatan pada setiap baris wilayah wajib diisi.',
            'regions.*.kelurahan.required' => 'Kelurahan pada setiap baris wilayah wajib diisi.',
        ];
    }

    /** The project being edited keeps its own code (UpdateProjectRequest). */
    protected function ignoredProjectId(): ?int
    {
        return null;
    }
}
