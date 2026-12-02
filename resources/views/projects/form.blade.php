@extends('layouts.app')

@section('title', ($isEdit ? 'Edit Proyek' : 'Tambah Proyek') . ' - JARS')
@section('page-title', $isEdit ? 'Edit Proyek' : 'Tambah Proyek')

@section('content')
@php
    $oldRegions = old('regions');
    $seedRegions = is_array($oldRegions) && count($oldRegions) > 0
        ? array_values($oldRegions)
        : (count($initialRegions) > 0
            ? $initialRegions
            : [['provinsi' => '', 'kota_kabupaten' => '', 'kecamatan' => '', 'kelurahan' => '', 'padukuhan' => '']]);
    $initialHasPadukuhan = (bool) old('has_padukuhan_detail', $project->has_padukuhan_detail);
    $seedSpks = count($initialSpks ?? []) > 0
        ? $initialSpks
        : [['id' => null, 'judul_spk' => 'SPK Pertama', 'nomor_spk' => old('nomor_spk', $project->nomor_spk ?? ''), 'keterangan' => '', 'has_file' => false, 'original_name' => '', 'preview_url' => null, 'remove_file' => false]];
@endphp

<div class="max-w-5xl mx-auto space-y-6" x-data="projectForm({
    regions: @js($seedRegions),
    spks: @js($seedSpks),
    hasPadukuhanDetail: @js($initialHasPadukuhan),
    locationHierarchy: @js($locationHierarchy)
})">
    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">{{ $isEdit ? 'Edit Proyek' : 'Tambah Proyek Baru' }}</h1>
            <p class="text-sm text-gray-600 mt-1">Atur identitas proyek, SPK, jadwal, dan cakupan wilayah (fleksibel multi provinsi/kota/kecamatan/kelurahan).</p>
        </div>
        <a href="{{ route('projects.index') }}"
           class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
            <i class="fas fa-arrow-left"></i>
            <span>Kembali</span>
        </a>
    </div>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm">
            <div class="font-semibold mb-1"><i class="fas fa-exclamation-triangle mr-1"></i> Periksa kembali isian form:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST"
          action="{{ $isEdit ? route('projects.update', $project) : route('projects.store') }}"
          enctype="multipart/form-data"
          class="space-y-6">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <!-- Informasi Proyek -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4 flex items-center gap-2">
                <i class="fas fa-briefcase text-aergas-orange"></i>
                <span>Informasi Proyek &amp; SPK</span>
            </h2>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">
                        Nama Proyek <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="nama_proyek" value="{{ old('nama_proyek', $project->nama_proyek) }}" required
                           placeholder="Contoh: Jargas Jabebog / Jargas Surabaya Barat"
                           class="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">
                        Kode Unik Proyek <span class="text-red-500">*</span>
                    </label>
                    <input type="text" name="kode_proyek" value="{{ old('kode_proyek', $project->kode_proyek) }}" required
                           placeholder="Contoh: PRJ-JBB-2026 / SBY-BRT-01"
                           class="w-full px-3.5 py-2 text-sm uppercase font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal Mulai</label>
                    <input type="date" name="tanggal_mulai"
                           value="{{ old('tanggal_mulai', $project->tanggal_mulai?->format('Y-m-d')) }}"
                           class="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">Tanggal Selesai</label>
                    <input type="date" name="tanggal_selesai"
                           value="{{ old('tanggal_selesai', $project->tanggal_selesai?->format('Y-m-d')) }}"
                           class="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>

                <div class="md:col-span-2 flex flex-wrap items-center gap-6 pt-2">
                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="hidden" name="is_active" value="0">
                        <input type="checkbox" name="is_active" value="1"
                               {{ old('is_active', $project->is_active ?? true) ? 'checked' : '' }}
                               class="w-4 h-4 rounded text-aergas-orange focus:ring-aergas-orange">
                        <span class="text-sm font-medium text-gray-700">Proyek Aktif</span>
                    </label>

                    <label class="inline-flex items-center gap-2 cursor-pointer">
                        <input type="hidden" name="has_padukuhan_detail" value="0">
                        <input type="checkbox" name="has_padukuhan_detail" value="1"
                               x-model="hasPadukuhanDetail"
                               class="w-4 h-4 rounded text-aergas-orange focus:ring-aergas-orange">
                        <span class="text-sm font-medium text-gray-700">Terdapat detail Padukuhan / Desa</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Dokumen SPK & Amandemen (Bisa Upload Banyak) -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-file-contract text-aergas-orange"></i>
                        <span>Dokumen SPK &amp; Amandemen</span>
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Tambahkan SPK Pertama, SPK Amandemen 1, dst. beserta nomor, keterangan amandemen, dan file dokumen (PDF/JPG/PNG maks. 10MB). Nomor SPK terakhir otomatis digunakan pada dokumen Berita Acara.
                    </p>
                </div>
                <button type="button" @click="addSpk()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-aergas-navy hover:bg-aergas-navy-dark rounded-lg transition-colors flex-shrink-0">
                    <i class="fas fa-plus"></i>
                    <span>Tambah SPK / Amandemen</span>
                </button>
            </div>

            <div class="space-y-4">
                <template x-for="(spk, sIdx) in spks" :key="sIdx">
                    <div class="p-4 rounded-xl border border-gray-200 bg-slate-50/70 space-y-3">
                        <input type="hidden" :name="`spks[${sIdx}][id]`" :value="spk.id || ''">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-semibold uppercase tracking-wide text-aergas-navy"
                                  x-text="sIdx === 0 ? 'SPK Utama' : ('Amandemen #' + sIdx)"></span>
                            <button type="button" @click="removeSpk(sIdx)" :disabled="spks.length <= 1"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 rounded-lg border border-red-200 disabled:opacity-40 disabled:cursor-not-allowed">
                                <i class="fas fa-trash"></i> Hapus
                            </button>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Judul / Tahap SPK</label>
                                <input type="text"
                                       :name="`spks[${sIdx}][judul_spk]`"
                                       x-model="spk.judul_spk"
                                       placeholder="Contoh: SPK Pertama / SPK Amandemen 1"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Nomor SPK</label>
                                <input type="text"
                                       :name="`spks[${sIdx}][nomor_spk]`"
                                       x-model="spk.nomor_spk"
                                       placeholder="Contoh: 001/SPK/PGN/2026"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Keterangan Amandemen / Catatan</label>
                                <input type="text"
                                       :name="`spks[${sIdx}][keterangan]`"
                                       x-model="spk.keterangan"
                                       placeholder="Contoh: Perpanjangan waktu / penambahan volume"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div>
                                <label class="block text-xs font-medium text-gray-600 mb-1">Upload File SPK (PDF / JPG / PNG)</label>
                                <input type="file"
                                       :name="`spks[${sIdx}][file]`"
                                       accept=".pdf,.jpg,.jpeg,.png"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-aergas-light-blue file:text-aergas-navy hover:file:bg-blue-100">
                                <template x-if="spk.has_file && spk.preview_url">
                                    <div class="mt-1.5 flex items-center justify-between gap-2 text-xs bg-white border border-slate-200 rounded-lg px-2.5 py-1.5">
                                        <a :href="spk.preview_url" target="_blank" rel="noopener"
                                           class="text-aergas-navy font-medium hover:underline truncate">
                                            <i class="fas fa-file-pdf text-red-500 mr-1"></i>
                                            <span x-text="spk.original_name || 'Lihat File SPK'"></span>
                                        </a>
                                        <label class="inline-flex items-center gap-1 text-red-600 cursor-pointer flex-shrink-0">
                                            <input type="checkbox" :name="`spks[${sIdx}][remove_file]`" value="1" x-model="spk.remove_file" class="rounded">
                                            <span>Hapus file</span>
                                        </label>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Cakupan Wilayah Fleksibel -->
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                <div>
                    <h2 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                        <i class="fas fa-map-marked-alt text-aergas-orange"></i>
                        <span>Cakupan Wilayah Proyek</span>
                    </h2>
                    <p class="text-xs text-gray-500 mt-0.5">
                        Tambahkan satu atau beberapa wilayah (bisa lintas provinsi / kota / kecamatan / kelurahan). Form pendaftaran pelanggan hanya bisa memilih wilayah yang terdaftar di sini.
                    </p>
                </div>
                <button type="button" @click="addRow()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-white bg-aergas-navy hover:bg-aergas-navy-dark rounded-lg transition-colors flex-shrink-0">
                    <i class="fas fa-plus"></i>
                    <span>Tambah Baris Wilayah</span>
                </button>
            </div>

            <!-- Datalist suggestions from existing LocationOptions -->
            <datalist id="dl-provinsi">
                <template x-for="opt in locationHierarchy.provinsi" :key="'p-' + opt.id">
                    <option :value="opt.name"></option>
                </template>
            </datalist>
            <datalist id="dl-kota">
                <template x-for="opt in locationHierarchy.kota_kabupaten" :key="'k-' + opt.id">
                    <option :value="opt.name"></option>
                </template>
            </datalist>
            <datalist id="dl-kecamatan">
                <template x-for="opt in locationHierarchy.kecamatan" :key="'kc-' + opt.id">
                    <option :value="opt.name"></option>
                </template>
            </datalist>
            <datalist id="dl-kelurahan">
                <template x-for="opt in locationHierarchy.kelurahan" :key="'kl-' + opt.id">
                    <option :value="opt.name"></option>
                </template>
            </datalist>

            <div class="space-y-3">
                <template x-for="(row, idx) in regions" :key="idx">
                    <div class="p-3.5 rounded-xl border border-gray-200 bg-slate-50/70">
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                            <div :class="hasPadukuhanDetail ? 'lg:col-span-2' : 'lg:col-span-3'">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Provinsi <span class="text-red-500">*</span></label>
                                <input type="text" list="dl-provinsi"
                                       :name="`regions[${idx}][provinsi]`"
                                       x-model="row.provinsi" required
                                       placeholder="Provinsi"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div :class="hasPadukuhanDetail ? 'lg:col-span-2' : 'lg:col-span-3'">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Kota/Kab <span class="text-red-500">*</span></label>
                                <input type="text" list="dl-kota"
                                       :name="`regions[${idx}][kota_kabupaten]`"
                                       x-model="row.kota_kabupaten" required
                                       placeholder="Kota/Kabupaten"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div :class="hasPadukuhanDetail ? 'lg:col-span-2' : 'lg:col-span-2'">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Kecamatan <span class="text-red-500">*</span></label>
                                <input type="text" list="dl-kecamatan"
                                       :name="`regions[${idx}][kecamatan]`"
                                       x-model="row.kecamatan" required
                                       placeholder="Kecamatan"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div :class="hasPadukuhanDetail ? 'lg:col-span-2' : 'lg:col-span-3'">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Kelurahan <span class="text-red-500">*</span></label>
                                <input type="text" list="dl-kelurahan"
                                       :name="`regions[${idx}][kelurahan]`"
                                       x-model="row.kelurahan" required
                                       placeholder="Kelurahan"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div x-show="hasPadukuhanDetail" class="lg:col-span-2">
                                <label class="block text-xs font-medium text-gray-600 mb-1">Padukuhan/Desa</label>
                                <input type="text"
                                       :name="`regions[${idx}][padukuhan]`"
                                       x-model="row.padukuhan"
                                       placeholder="Padukuhan/Desa"
                                       class="w-full px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                            </div>

                            <div :class="hasPadukuhanDetail ? 'lg:col-span-2' : 'lg:col-span-1'" class="flex items-center justify-end gap-1.5">
                                <button type="button" @click="duplicateRow(idx)" title="Duplikat baris ini (Prov/Kota/Kec sama)"
                                        class="p-2 text-xs text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg border border-blue-200">
                                    <i class="fas fa-copy"></i>
                                </button>
                                <button type="button" @click="removeRow(idx)" :disabled="regions.length <= 1" title="Hapus baris"
                                        class="p-2 text-xs text-red-700 bg-red-50 hover:bg-red-100 rounded-lg border border-red-200 disabled:opacity-40 disabled:cursor-not-allowed">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('projects.index') }}"
               class="px-5 py-2.5 text-sm font-medium text-gray-700 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                Batal
            </a>
            <button type="submit"
                    class="px-6 py-2.5 text-sm font-semibold text-white bg-gradient-to-r from-aergas-navy to-aergas-orange rounded-lg hover:shadow-md transition-all">
                <i class="fas fa-save mr-1.5"></i>
                {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Proyek' }}
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
function projectForm(config) {
    return {
        regions: config.regions || [],
        spks: config.spks || [],
        hasPadukuhanDetail: !!config.hasPadukuhanDetail,
        locationHierarchy: config.locationHierarchy || { provinsi: [], kota_kabupaten: [], kecamatan: [], kelurahan: [] },

        addSpk() {
            const nextNum = this.spks.length;
            this.spks.push({
                id: null,
                judul_spk: nextNum === 0 ? 'SPK Pertama' : ('SPK Amandemen ' + nextNum),
                nomor_spk: '',
                keterangan: '',
                has_file: false,
                original_name: '',
                preview_url: null,
                remove_file: false
            });
        },

        removeSpk(idx) {
            if (this.spks.length <= 1) return;
            this.spks.splice(idx, 1);
        },

        addRow() {
            const last = this.regions[this.regions.length - 1] || {};
            this.regions.push({
                provinsi: last.provinsi || '',
                kota_kabupaten: last.kota_kabupaten || '',
                kecamatan: last.kecamatan || '',
                kelurahan: '',
                padukuhan: ''
            });
        },

        duplicateRow(idx) {
            const src = this.regions[idx];
            if (!src) return;
            this.regions.splice(idx + 1, 0, {
                provinsi: src.provinsi || '',
                kota_kabupaten: src.kota_kabupaten || '',
                kecamatan: src.kecamatan || '',
                kelurahan: this.hasPadukuhanDetail ? (src.kelurahan || '') : '',
                padukuhan: ''
            });
        },

        removeRow(idx) {
            if (this.regions.length <= 1) return;
            this.regions.splice(idx, 1);
        }
    };
}
</script>
@endpush
@endsection
