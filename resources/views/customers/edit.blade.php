@extends('layouts.app')

@section('title', 'Edit Calon Pelanggan - JARS')
@section('page-title', 'Edit Calon Pelanggan')

@section('content')
<div class="max-w-4xl mx-auto space-y-6" x-data="customerEditData()">

    <div class="flex items-center justify-between">
        <div class="flex items-center space-x-4">
            <div class="w-12 h-12 bg-gradient-to-br from-aergas-navy to-aergas-orange rounded-xl flex items-center justify-center text-white text-lg font-bold">
                {{ substr($customer->nama_pelanggan, 0, 1) }}
            </div>
            <div>
                <h1 class="text-2xl font-bold text-gray-900">Edit Calon Pelanggan</h1>
                <p class="text-gray-600">{{ $customer->reff_id_pelanggan }} - {{ $customer->nama_pelanggan }}</p>
            </div>
        </div>

        <div class="flex items-center space-x-3">
            <a href="{{ route('customers.show', $customer->reff_id_pelanggan) }}"
               class="flex items-center space-x-2 px-4 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                <i class="fas fa-eye"></i>
                <span>View Detail</span>
            </a>

            <a href="{{ route('customers.index') }}"
               class="flex items-center space-x-2 px-4 py-2 bg-gray-400 text-white rounded-lg hover:bg-gray-500 transition-colors">
                <i class="fas fa-arrow-left"></i>
                <span>Kembali</span>
            </a>
        </div>
    </div>

    <div class="bg-gradient-to-r from-blue-50 to-blue-100 border border-blue-200 rounded-xl p-4">
        <div class="flex items-center space-x-3">
            <i class="fas fa-info-circle text-blue-600"></i>
            <div>
                <div class="font-medium text-blue-900">Status Calon Pelanggan Saat Ini</div>
                <div class="text-sm text-blue-700">
                    Status: <span class="font-medium">{{ ucfirst($customer->status) }}</span> |
                    Progress: <span class="font-medium">{{ ucfirst($customer->progress_status) }}</span>
                </div>
            </div>
        </div>
    </div>

    <form @submit.prevent="submitForm()" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center mb-6">
                <div class="w-10 h-10 bg-gradient-to-br from-aergas-navy to-aergas-orange rounded-lg flex items-center justify-center mr-3">
                    <i class="fas fa-user text-white"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Informasi Dasar</h2>
                    <p class="text-sm text-gray-600">Update data identitas calon pelanggan</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Proyek</label>
                    <select x-model="form.project_id"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                            @if(!auth()->user()->isSuperAdmin() && ($accessibleProjects ?? collect())->count() <= 1) disabled @endif>
                        <option value="">-- Belum Ada Proyek --</option>
                        @foreach(($accessibleProjects ?? collect()) as $proj)
                            <option value="{{ $proj->id }}">{{ $proj->nama_proyek }} ({{ $proj->kode_proyek }})</option>
                        @endforeach
                    </select>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Reference ID</label>
                    <input type="text"
                           value="{{ $customer->reff_id_pelanggan }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-500 cursor-not-allowed"
                           readonly>
                    <p class="mt-1 text-xs text-gray-500">Reference ID tidak dapat diubah</p>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        Nama Calon Pelanggan <span class="text-red-500">*</span>
                    </label>
                    <input type="text"
                           x-model="form.nama_pelanggan"
                           :class="errors.nama_pelanggan ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           required>
                    <div x-show="errors.nama_pelanggan" class="mt-1 text-sm text-red-600" x-text="errors.nama_pelanggan"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        Nomor Telepon <span class="text-red-500">*</span>
                    </label>
                    <input type="tel"
                           x-model="form.no_telepon"
                           :class="errors.no_telepon ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           required>
                    <div x-show="errors.no_telepon" class="mt-1 text-sm text-red-600" x-text="errors.no_telepon"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">No. KTP / NIK</label>
                    <input type="text"
                           x-model="form.no_ktp"
                           :class="errors.no_ktp ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="3374012345678901"
                           maxlength="20">
                    <div x-show="errors.no_ktp" class="mt-1 text-sm text-red-600" x-text="errors.no_ktp"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Jenis Calon Pelanggan</label>
                    <select x-model="form.jenis_pelanggan"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                        <option value="pengembangan">Pengembangan</option>
                        <option value="penetrasi">Penetrasi</option>
                        <option value="on_the_spot_penetrasi">On The Spot Penetrasi</option>
                        <option value="on_the_spot_pengembangan">On The Spot Pengembangan</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">
                        Alamat Lengkap <span class="text-red-500">*</span>
                    </label>
                    <textarea x-model="form.alamat"
                              :class="errors.alamat ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                              class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                              rows="3"
                              required></textarea>
                    <div x-show="errors.alamat" class="mt-1 text-sm text-red-600" x-text="errors.alamat"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                    <input type="email"
                           x-model="form.email"
                           :class="errors.email ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="email@example.com">
                    <div x-show="errors.email" class="mt-1 text-sm text-red-600" x-text="errors.email"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Provinsi</label>
                    <select x-model="form.provinsi"
                            @change="handleLocationSelect('provinsi', $event.target.value)"
                            :class="errors.provinsi ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                            class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors">
                        <option value="">-- Pilih Provinsi --</option>
                        <template x-for="opt in locationOptions.provinsi" :key="opt.id">
                            <option :value="opt.name" :selected="form.provinsi === opt.name" x-text="opt.name"></option>
                        </template>
                        <option value="__add_new__">+ Tambah provinsi baru...</option>
                    </select>
                    <div x-show="addingLocation.provinsi" class="mt-2 flex space-x-2">
                        <input type="text"
                               x-model="customLocation.provinsi"
                               @keydown.enter.prevent="commitCustomLocation('provinsi')"
                               placeholder="Ketik nama provinsi baru"
                               class="flex-1 px-3 py-1.5 text-sm border border-aergas-orange rounded-lg focus:ring-2 focus:ring-aergas-orange">
                        <button type="button" @click="commitCustomLocation('provinsi')" class="px-3 py-1.5 text-xs font-medium bg-aergas-orange text-white rounded-lg hover:bg-aergas-orange-dark">Tambah</button>
                        <button type="button" @click="cancelCustomLocation('provinsi')" class="px-2.5 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Batal</button>
                    </div>
                    <div x-show="errors.provinsi" class="mt-1 text-sm text-red-600" x-text="errors.provinsi"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Kota/Kabupaten</label>
                    <select x-model="form.kota_kabupaten"
                            @change="handleLocationSelect('kota_kabupaten', $event.target.value)"
                            :disabled="!form.provinsi"
                            :class="errors.kota_kabupaten ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                            class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors disabled:bg-gray-100">
                        <option value="" x-text="form.provinsi ? '-- Pilih Kota/Kabupaten --' : '-- Pilih Provinsi dulu --'"></option>
                        <template x-for="opt in filteredKotaOptions" :key="opt.id">
                            <option :value="opt.name" :selected="form.kota_kabupaten === opt.name" x-text="opt.name"></option>
                        </template>
                        <option value="__add_new__" x-show="form.provinsi">+ Tambah kota/kabupaten baru...</option>
                    </select>
                    <div x-show="addingLocation.kota_kabupaten" class="mt-2 flex space-x-2">
                        <input type="text"
                               x-model="customLocation.kota_kabupaten"
                               @keydown.enter.prevent="commitCustomLocation('kota_kabupaten')"
                               placeholder="Ketik nama kota/kabupaten baru"
                               class="flex-1 px-3 py-1.5 text-sm border border-aergas-orange rounded-lg focus:ring-2 focus:ring-aergas-orange">
                        <button type="button" @click="commitCustomLocation('kota_kabupaten')" class="px-3 py-1.5 text-xs font-medium bg-aergas-orange text-white rounded-lg hover:bg-aergas-orange-dark">Tambah</button>
                        <button type="button" @click="cancelCustomLocation('kota_kabupaten')" class="px-2.5 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Batal</button>
                    </div>
                    <div x-show="errors.kota_kabupaten" class="mt-1 text-sm text-red-600" x-text="errors.kota_kabupaten"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Kecamatan</label>
                    <select x-model="form.kecamatan"
                            @change="handleLocationSelect('kecamatan', $event.target.value)"
                            :disabled="!form.kota_kabupaten"
                            :class="errors.kecamatan ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                            class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors disabled:bg-gray-100">
                        <option value="" x-text="form.kota_kabupaten ? '-- Pilih Kecamatan --' : '-- Pilih Kota/Kabupaten dulu --'"></option>
                        <template x-for="opt in filteredKecamatanOptions" :key="opt.id">
                            <option :value="opt.name" :selected="form.kecamatan === opt.name" x-text="opt.name"></option>
                        </template>
                        <option value="__add_new__" x-show="form.kota_kabupaten">+ Tambah kecamatan baru...</option>
                    </select>
                    <div x-show="addingLocation.kecamatan" class="mt-2 flex space-x-2">
                        <input type="text"
                               x-model="customLocation.kecamatan"
                               @keydown.enter.prevent="commitCustomLocation('kecamatan')"
                               placeholder="Ketik nama kecamatan baru"
                               class="flex-1 px-3 py-1.5 text-sm border border-aergas-orange rounded-lg focus:ring-2 focus:ring-aergas-orange">
                        <button type="button" @click="commitCustomLocation('kecamatan')" class="px-3 py-1.5 text-xs font-medium bg-aergas-orange text-white rounded-lg hover:bg-aergas-orange-dark">Tambah</button>
                        <button type="button" @click="cancelCustomLocation('kecamatan')" class="px-2.5 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Batal</button>
                    </div>
                    <div x-show="errors.kecamatan" class="mt-1 text-sm text-red-600" x-text="errors.kecamatan"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Kelurahan</label>
                    <select x-model="form.kelurahan"
                            @change="handleLocationSelect('kelurahan', $event.target.value)"
                            :disabled="!form.kecamatan"
                            :class="errors.kelurahan ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                            class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors disabled:bg-gray-100">
                        <option value="" x-text="form.kecamatan ? '-- Pilih Kelurahan --' : '-- Pilih Kecamatan dulu --'"></option>
                        <template x-for="opt in filteredKelurahanOptions" :key="opt.id">
                            <option :value="opt.name" :selected="form.kelurahan === opt.name" x-text="opt.name"></option>
                        </template>
                        <option value="__add_new__" x-show="form.kecamatan">+ Tambah kelurahan baru...</option>
                    </select>
                    <div x-show="addingLocation.kelurahan" class="mt-2 flex space-x-2">
                        <input type="text"
                               x-model="customLocation.kelurahan"
                               @keydown.enter.prevent="commitCustomLocation('kelurahan')"
                               placeholder="Ketik nama kelurahan baru"
                               class="flex-1 px-3 py-1.5 text-sm border border-aergas-orange rounded-lg focus:ring-2 focus:ring-aergas-orange">
                        <button type="button" @click="commitCustomLocation('kelurahan')" class="px-3 py-1.5 text-xs font-medium bg-aergas-orange text-white rounded-lg hover:bg-aergas-orange-dark">Tambah</button>
                        <button type="button" @click="cancelCustomLocation('kelurahan')" class="px-2.5 py-1.5 text-xs font-medium bg-gray-100 text-gray-600 rounded-lg hover:bg-gray-200">Batal</button>
                    </div>
                    <div x-show="errors.kelurahan" class="mt-1 text-sm text-red-600" x-text="errors.kelurahan"></div>
                </div>

                <div class="md:col-span-1" x-show="!form.project_id || !!projectsRegionData[form.project_id]?.has_padukuhan_detail" x-cloak>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Padukuhan/Desa</label>
                    <input type="text"
                           x-model="form.padukuhan"
                           :class="errors.padukuhan ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="Nama padukuhan/dusun">
                    <div x-show="errors.padukuhan" class="mt-1 text-sm text-red-600" x-text="errors.padukuhan"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">RT</label>
                    <input type="text"
                           x-model="form.rt"
                           :class="errors.rt ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="01"
                           maxlength="10">
                    <div x-show="errors.rt" class="mt-1 text-sm text-red-600" x-text="errors.rt"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">RW</label>
                    <input type="text"
                           x-model="form.rw"
                           :class="errors.rw ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="02"
                           maxlength="10">
                    <div x-show="errors.rw" class="mt-1 text-sm text-red-600" x-text="errors.rw"></div>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Keterangan</label>
                    <textarea x-model="form.keterangan"
                              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                              rows="2"
                              placeholder="Catatan tambahan (opsional)"></textarea>
                </div>
            </div>
        </div>

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center mb-6">
                <div class="w-10 h-10 bg-gradient-to-br from-aergas-navy to-aergas-orange rounded-lg flex items-center justify-center mr-3">
                    <i class="fas fa-map-marker-alt text-white"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Informasi Lokasi</h2>
                    <p class="text-sm text-gray-600">Update koordinat GPS lokasi calon pelanggan</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Latitude</label>
                    <input type="number"
                           x-model="form.latitude"
                           step="any"
                           :class="errors.latitude ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="-7.8014">
                    <div x-show="errors.latitude" class="mt-1 text-sm text-red-600" x-text="errors.latitude"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Longitude</label>
                    <input type="number"
                           x-model="form.longitude"
                           step="any"
                           :class="errors.longitude ? 'border-red-300 focus:ring-red-500 focus:border-red-500' : 'border-gray-300 focus:ring-aergas-orange focus:border-transparent'"
                           class="w-full px-3 py-2 border rounded-lg focus:ring-2 transition-colors"
                           placeholder="110.3695">
                    <div x-show="errors.longitude" class="mt-1 text-sm text-red-600" x-text="errors.longitude"></div>
                </div>

                <div class="md:col-span-1">
                    <label class="block text-sm font-medium text-gray-700 mb-2">Sumber Koordinat</label>
                    <select x-model="form.coordinate_source"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                        <option value="manual">Manual Input</option>
                        <option value="gps">GPS</option>
                        <option value="maps">Google Maps</option>
                        <option value="survey">Survey</option>
                    </select>
                </div>

                <div class="md:col-span-1 flex items-end">
                    <button type="button"
                            @click="getCurrentLocation()"
                            :disabled="gettingLocation"
                            class="w-full px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                        <span x-show="!gettingLocation">
                            <i class="fas fa-location-arrow mr-2"></i>Ambil Lokasi Saat Ini
                        </span>
                        <span x-show="gettingLocation">
                            <i class="fas fa-spinner animate-spin mr-2"></i>Mendapatkan Lokasi...
                        </span>
                    </button>
                </div>

                <div class="md:col-span-2" x-show="form.latitude && form.longitude">
                    <div class="bg-green-50 border border-green-200 p-4 rounded-lg">
                        <div class="flex items-start">
                            <i class="fas fa-map-marker-alt text-green-600 mr-2 mt-0.5"></i>
                            <div>
                                <p class="font-medium text-green-800">Koordinat Valid</p>
                                <p class="text-green-700 text-sm mt-1">
                                    Lokasi: <span x-text="form.latitude + ', ' + form.longitude"></span>
                                </p>
                                <div class="mt-2">
                                    <span class="text-xs text-green-600 mr-3">
                                        <i class="fas fa-clock mr-1"></i>
                                        Terakhir update: <span x-text="form.coordinate_updated_at ? new Date(form.coordinate_updated_at).toLocaleDateString('id-ID') : 'Belum pernah'"></span>
                                    </span>
                                    <a :href="'https://www.google.com/maps?q=' + form.latitude + ',' + form.longitude"
                                       target="_blank"
                                       class="text-blue-600 hover:text-blue-800 text-sm inline-flex items-center">
                                        <i class="fas fa-external-link-alt mr-1"></i>Lihat di Google Maps
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        @if(auth()->user()->hasAnyRole(['admin', 'tracer', 'super_admin']))
        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center mb-6">
                <div class="w-10 h-10 bg-yellow-500 rounded-lg flex items-center justify-center mr-3">
                    <i class="fas fa-cog text-white"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Manajemen Status</h2>
                    <p class="text-sm text-gray-600">Update status dan progress calon pelanggan</p>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Status Calon Pelanggan</label>
                    <select x-model="form.status"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                        <option value="pending">Pending</option>
                        <option value="lanjut">Lanjut</option>
                        <option value="in_progress">In Progress</option>
                        <option value="batal">Batal</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Status workflow calon pelanggan</p>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Progress Status</label>
                    <select x-model="form.progress_status"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                        <option value="validasi">Validasi</option>
                        <option value="sk">SK</option>
                        <option value="sr">SR</option>
                        <option value="gas_in">Gas In</option>
                        <option value="done">Done</option>
                        <option value="batal">Batal</option>
                    </select>
                    <p class="mt-1 text-xs text-gray-500">Tahapan progress saat ini</p>
                </div>
            </div>

            <div x-show="form.status !== '{{ $customer->status }}' || form.progress_status !== '{{ $customer->progress_status }}'"
                 class="mt-4 p-4 bg-yellow-50 border border-yellow-200 rounded-lg">
                <div class="flex items-start space-x-2">
                    <i class="fas fa-exclamation-triangle text-yellow-600 mt-0.5"></i>
                    <div class="text-sm text-yellow-700">
                        <p class="font-medium">Perhatian: Perubahan Status</p>
                        <p>Perubahan status atau progress dapat mempengaruhi workflow calon pelanggan. Pastikan perubahan sudah sesuai dengan kondisi aktual.</p>
                    </div>
                </div>
            </div>
        </div>
        @endif

        <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-6">
            <div class="flex items-center mb-4">
                <div class="w-10 h-10 bg-gray-500 rounded-lg flex items-center justify-center mr-3">
                    <i class="fas fa-history text-white"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Riwayat Perubahan</h2>
                    <p class="text-sm text-gray-600">Catatan perubahan terakhir</p>
                </div>
            </div>

            <div class="text-sm text-gray-600 space-y-1">
                <p><strong>Dibuat:</strong> {{ $customer->created_at->format('d/m/Y H:i') }}</p>
                <p><strong>Diperbarui:</strong> {{ $customer->updated_at->format('d/m/Y H:i') }}</p>
                <p><strong>Registrasi:</strong> {{ $customer->tanggal_registrasi ? $customer->tanggal_registrasi->format('d/m/Y H:i') : '-' }}</p>
            </div>
        </div>

        <div class="flex items-center justify-between space-x-4">
            <div class="flex items-center space-x-3">
                <button type="button"
                        @click="resetForm()"
                        class="px-6 py-2 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 transition-colors">
                    Reset Changes
                </button>

                <button type="button"
                        @click="confirmCancel()"
                        class="px-6 py-2 bg-gray-500 text-white rounded-lg hover:bg-gray-600 transition-colors">
                    Cancel
                </button>
            </div>

            <div class="flex items-center space-x-3">
                <button type="submit"
                        :disabled="submitting || !hasChanges"
                        :class="hasChanges ? 'bg-gradient-to-r from-aergas-navy to-aergas-orange hover:shadow-lg' : 'bg-gray-400 cursor-not-allowed'"
                        class="px-6 py-2 text-white rounded-lg transition-all duration-300 disabled:opacity-50">
                    <span x-show="!submitting">Update Calon Pelanggan</span>
                    <span x-show="submitting">
                        <i class="fas fa-spinner animate-spin mr-2"></i>Updating...
                    </span>
                </button>
            </div>
        </div>
    </form>
</div>

@push('scripts')
@php
    $locationOptionsData = $locationOptions ?? ['provinsi' => [], 'kota_kabupaten' => [], 'kecamatan' => [], 'kelurahan' => []];
@endphp
<script>
function customerEditData() {
    return {
        projectsRegionData: @json($projectsRegionData ?? []),

        originalForm: {
            project_id: @json($customer->project_id ? (string) $customer->project_id : ''),
            reff_id_pelanggan: @json($customer->reff_id_pelanggan),
            nama_pelanggan: @json($customer->nama_pelanggan),
            alamat: @json($customer->alamat),
            no_telepon: @json($customer->no_telepon),
            no_ktp: @json($customer->no_ktp ?? ''),
            email: @json($customer->email ?? ''),
            kelurahan: @json($customer->kelurahan ?? ''),
            kota_kabupaten: @json($customer->kota_kabupaten ?? ''),
            kecamatan: @json($customer->kecamatan ?? ''),
            provinsi: @json($customer->provinsi ?? ''),
            padukuhan: @json($customer->padukuhan ?? ''),
            rt: @json($customer->rt ?? ''),
            rw: @json($customer->rw ?? ''),
            jenis_pelanggan: @json($customer->jenis_pelanggan ?? 'pengembangan'),
            keterangan: @json($customer->keterangan ?? ''),
            latitude: @json($customer->latitude ?? ''),
            longitude: @json($customer->longitude ?? ''),
            coordinate_source: @json($customer->coordinate_source ?? 'manual'),
            coordinate_updated_at: @json($customer->coordinate_updated_at ?? ''),
            status: @json($customer->status),
            progress_status: @json($customer->progress_status)
        },

        form: {
            project_id: @json($customer->project_id ? (string) $customer->project_id : ''),
            reff_id_pelanggan: @json($customer->reff_id_pelanggan),
            nama_pelanggan: @json($customer->nama_pelanggan),
            alamat: @json($customer->alamat),
            no_telepon: @json($customer->no_telepon),
            no_ktp: @json($customer->no_ktp ?? ''),
            email: @json($customer->email ?? ''),
            kelurahan: @json($customer->kelurahan ?? ''),
            kota_kabupaten: @json($customer->kota_kabupaten ?? ''),
            kecamatan: @json($customer->kecamatan ?? ''),
            provinsi: @json($customer->provinsi ?? ''),
            padukuhan: @json($customer->padukuhan ?? ''),
            rt: @json($customer->rt ?? ''),
            rw: @json($customer->rw ?? ''),
            jenis_pelanggan: @json($customer->jenis_pelanggan ?? 'pengembangan'),
            keterangan: @json($customer->keterangan ?? ''),
            latitude: @json($customer->latitude ?? ''),
            longitude: @json($customer->longitude ?? ''),
            coordinate_source: @json($customer->coordinate_source ?? 'manual'),
            coordinate_updated_at: @json($customer->coordinate_updated_at ?? ''),
            status: @json($customer->status),
            progress_status: @json($customer->progress_status)
        },

        locationOptions: @json($locationOptionsData),
        addingLocation: { kelurahan: false, kecamatan: false, kota_kabupaten: false, provinsi: false },
        customLocation: { kelurahan: '', kecamatan: '', kota_kabupaten: '', provinsi: '' },
        prevLocation: {
            kelurahan: @json($customer->kelurahan ?? ''),
            kecamatan: @json($customer->kecamatan ?? ''),
            kota_kabupaten: @json($customer->kota_kabupaten ?? ''),
            provinsi: @json($customer->provinsi ?? '')
        },
        tempOptionId: -1,

        init() {
            const normalize = (v) => (v || '').trim().toLowerCase();
            if (this.form.provinsi) {
                const p = (this.locationOptions.provinsi || []).find(o => normalize(o.name) === normalize(this.form.provinsi));
                if (p) {
                    this.form.provinsi = p.name;
                    this.originalForm.provinsi = p.name;
                    this.prevLocation.provinsi = p.name;
                }
            }
            if (this.form.kota_kabupaten && this.selectedProvinsiObj) {
                const k = this.filteredKotaOptions.find(o => normalize(o.name) === normalize(this.form.kota_kabupaten));
                if (k) {
                    this.form.kota_kabupaten = k.name;
                    this.originalForm.kota_kabupaten = k.name;
                    this.prevLocation.kota_kabupaten = k.name;
                }
            }
            if (this.form.kecamatan && this.selectedKotaObj) {
                const kec = this.filteredKecamatanOptions.find(o => normalize(o.name) === normalize(this.form.kecamatan));
                if (kec) {
                    this.form.kecamatan = kec.name;
                    this.originalForm.kecamatan = kec.name;
                    this.prevLocation.kecamatan = kec.name;
                }
            }
            if (this.form.kelurahan && this.selectedKecamatanObj) {
                const kel = this.filteredKelurahanOptions.find(o => normalize(o.name) === normalize(this.form.kelurahan));
                if (kel) {
                    this.form.kelurahan = kel.name;
                    this.originalForm.kelurahan = kel.name;
                    this.prevLocation.kelurahan = kel.name;
                }
            }
        },

        get selectedProvinsiObj() {
            const target = (this.form.provinsi || '').trim().toLowerCase();
            if (!target) return null;
            return (this.locationOptions.provinsi || []).find(p => p.name.trim().toLowerCase() === target) || null;
        },

        get filteredKotaOptions() {
            if (!this.selectedProvinsiObj) return [];
            return (this.locationOptions.kota_kabupaten || []).filter(k => k.parent_id === this.selectedProvinsiObj.id);
        },

        get selectedKotaObj() {
            const target = (this.form.kota_kabupaten || '').trim().toLowerCase();
            if (!target) return null;
            return this.filteredKotaOptions.find(k => k.name.trim().toLowerCase() === target) || null;
        },

        get filteredKecamatanOptions() {
            if (!this.selectedKotaObj) return [];
            return (this.locationOptions.kecamatan || []).filter(k => k.parent_id === this.selectedKotaObj.id);
        },

        get selectedKecamatanObj() {
            const target = (this.form.kecamatan || '').trim().toLowerCase();
            if (!target) return null;
            return this.filteredKecamatanOptions.find(k => k.name.trim().toLowerCase() === target) || null;
        },

        get filteredKelurahanOptions() {
            if (!this.selectedKecamatanObj) return [];
            return (this.locationOptions.kelurahan || []).filter(k => k.parent_id === this.selectedKecamatanObj.id);
        },

        handleLocationSelect(field, value) {
            if (value === '__add_new__') {
                this.addingLocation[field] = true;
                this.customLocation[field] = '';
                this.form[field] = this.prevLocation[field] || '';
                return;
            }
            this.prevLocation[field] = value;
            this.addingLocation[field] = false;
            if (field === 'provinsi') {
                this.form.kota_kabupaten = '';
                this.form.kecamatan = '';
                this.form.kelurahan = '';
                this.prevLocation.kota_kabupaten = '';
                this.prevLocation.kecamatan = '';
                this.prevLocation.kelurahan = '';
            } else if (field === 'kota_kabupaten') {
                this.form.kecamatan = '';
                this.form.kelurahan = '';
                this.prevLocation.kecamatan = '';
                this.prevLocation.kelurahan = '';
            } else if (field === 'kecamatan') {
                this.form.kelurahan = '';
                this.prevLocation.kelurahan = '';
            }
        },

        commitCustomLocation(field) {
            const val = (this.customLocation[field] || '').trim();
            if (!val) return;
            let parent_id = null;
            if (field === 'kota_kabupaten') parent_id = this.selectedProvinsiObj ? this.selectedProvinsiObj.id : null;
            if (field === 'kecamatan') parent_id = this.selectedKotaObj ? this.selectedKotaObj.id : null;
            if (field === 'kelurahan') parent_id = this.selectedKecamatanObj ? this.selectedKecamatanObj.id : null;

            const existing = (this.locationOptions[field] || []).find(
                o => o.name.trim().toLowerCase() === val.toLowerCase() && o.parent_id === parent_id
            );
            const chosenName = existing ? existing.name : val;
            if (!existing) {
                this.locationOptions[field].push({ id: this.tempOptionId--, parent_id, name: chosenName });
                this.locationOptions[field].sort((a, b) => a.name.localeCompare(b.name));
            }
            this.form[field] = chosenName;
            this.prevLocation[field] = chosenName;
            this.customLocation[field] = '';
            this.addingLocation[field] = false;
            if (field === 'provinsi') {
                this.form.kota_kabupaten = '';
                this.form.kecamatan = '';
                this.form.kelurahan = '';
                this.prevLocation.kota_kabupaten = '';
                this.prevLocation.kecamatan = '';
                this.prevLocation.kelurahan = '';
            } else if (field === 'kota_kabupaten') {
                this.form.kecamatan = '';
                this.form.kelurahan = '';
                this.prevLocation.kecamatan = '';
                this.prevLocation.kelurahan = '';
            } else if (field === 'kecamatan') {
                this.form.kelurahan = '';
                this.prevLocation.kelurahan = '';
            }
            this.$nextTick(() => {
                this.form[field] = chosenName;
            });
        },

        cancelCustomLocation(field) {
            this.customLocation[field] = '';
            this.addingLocation[field] = false;
        },

        errors: {},
        submitting: false,
        gettingLocation: false,

        get hasChanges() {
            return JSON.stringify(this.form) !== JSON.stringify(this.originalForm);
        },

        async getCurrentLocation() {
            if (!navigator.geolocation) {
                window.showToast('error', 'Geolocation tidak didukung browser Anda');
                return;
            }

            this.gettingLocation = true;

            navigator.geolocation.getCurrentPosition(
                (position) => {
                    this.form.latitude = position.coords.latitude.toFixed(6);
                    this.form.longitude = position.coords.longitude.toFixed(6);
                    this.form.coordinate_source = 'gps';
                    this.form.coordinate_updated_at = new Date().toISOString();
                    this.gettingLocation = false;
                    window.showToast('success', 'Lokasi berhasil didapatkan');
                },
                (error) => {
                    this.gettingLocation = false;
                    let message = 'Gagal mendapatkan lokasi';
                    switch(error.code) {
                        case error.PERMISSION_DENIED:
                            message = 'Akses lokasi ditolak. Silakan izinkan akses lokasi.';
                            break;
                        case error.POSITION_UNAVAILABLE:
                            message = 'Informasi lokasi tidak tersedia';
                            break;
                        case error.TIMEOUT:
                            message = 'Request lokasi timeout';
                            break;
                    }
                    window.showToast('error', message);
                },
                {
                    enableHighAccuracy: true,
                    timeout: 5000,
                    maximumAge: 0
                }
            );
        },

        resetForm() {
            this.form = { ...this.originalForm };
            this.errors = {};
        },

        confirmCancel() {
            if (this.hasChanges) {
                if (confirm('Ada perubahan yang belum disimpan. Yakin ingin membatalkan?')) {
                    window.location.href = '{{ route("customers.index") }}';
                }
            } else {
                window.location.href = '{{ route("customers.index") }}';
            }
        },

        async submitForm() {
            // Auto-commit jika user mengetik lokasi baru lalu langsung klik Update
            ['provinsi', 'kota_kabupaten', 'kecamatan', 'kelurahan'].forEach(field => {
                if (this.addingLocation[field] && (this.customLocation[field] || '').trim()) {
                    this.commitCustomLocation(field);
                }
            });

            if (!this.hasChanges) {
                this.showNotification('Tidak ada perubahan yang perlu disimpan', 'info');
                return;
            }

            this.submitting = true;
            this.errors = {};

            try {
                const formData = new FormData();
                
                // Add CSRF token and method override
                formData.append('_token', '{{ csrf_token() }}');
                formData.append('_method', 'PUT');
                
                // Always send nullable fields (termasuk provinsi, kota_kabupaten, kecamatan, kelurahan)
                // meski kosong agar perubahan/reset lokasi benar-benar tersimpan ke database.
                const alwaysSendFields = new Set([
                    'provinsi',
                    'kota_kabupaten',
                    'kecamatan',
                    'kelurahan',
                    'padukuhan',
                    'rt',
                    'rw',
                    'no_ktp',
                    'email',
                    'keterangan'
                ]);

                // Add form data
                Object.keys(this.form).forEach(key => {
                    if (key === 'coordinate_updated_at') {
                        return;
                    }
                    const value = this.form[key];
                    if (alwaysSendFields.has(key)) {
                        formData.append(key, value ?? '');
                    } else if (value !== null && value !== '') {
                        formData.append(key, value);
                    }
                });
                
                // Debug: log form data
                console.log('Form data being sent:');
                for (let [key, value] of formData.entries()) {
                    console.log(key, ':', value);
                }

                const response = await fetch('{{ route("customers.update", $customer->reff_id_pelanggan) }}', {
                    method: 'POST', // Use POST with _method override
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'Cache-Control': 'no-cache'
                    },
                    body: formData
                });

                let result;
                try {
                    const responseText = await response.text();
                    console.log('Raw response:', responseText);
                    
                    result = JSON.parse(responseText);
                } catch (parseError) {
                    console.error('Failed to parse JSON:', parseError);
                    throw new Error('Server returned invalid response. Please check logs.');
                }

                if (response.ok && result.success) {
                    this.showNotification('Data calon pelanggan berhasil diperbarui!', 'success');
                    this.originalForm = { ...this.form };

                    setTimeout(() => {
                        // Use the updated reff_id from server response
                        const reffId = result.data?.reff_id_pelanggan || this.form.reff_id_pelanggan;
                        window.location.href = `/customers/${reffId}`;
                    }, 1500);
                } else {
                    console.error('Update failed:', result);
                    if (result.errors) {
                        this.errors = result.errors;
                        this.showNotification('Ada kesalahan validasi dalam form', 'error');
                    } else {
                        this.showNotification(result.message || 'Terjadi kesalahan saat menyimpan data', 'error');
                    }
                }
            } catch (error) {
                console.error('Submit Error:', error);
                this.showNotification(`Terjadi kesalahan jaringan: ${error.message}`, 'error');
            } finally {
                this.submitting = false;
            }
        },

        showNotification(message, type = 'info') {
            const notification = document.createElement('div');
            notification.className = `fixed top-4 right-4 z-50 px-4 py-3 rounded-lg text-white shadow-lg transform transition-transform duration-300 translate-x-full`;

            switch (type) {
                case 'success':
                    notification.className += ' bg-green-500';
                    break;
                case 'error':
                    notification.className += ' bg-red-500';
                    break;
                case 'warning':
                    notification.className += ' bg-yellow-500';
                    break;
                default:
                    notification.className += ' bg-blue-500';
            }

            notification.innerHTML = `
                <div class="flex items-center space-x-2">
                    <i class="fas fa-${type === 'success' ? 'check-circle' : type === 'error' ? 'exclamation-circle' : 'info-circle'}"></i>
                    <span>${message}</span>
                </div>
            `;

            document.body.appendChild(notification);

            requestAnimationFrame(() => {
                notification.classList.remove('translate-x-full');
            });

            setTimeout(() => {
                notification.classList.add('translate-x-full');
                setTimeout(() => {
                    document.body.removeChild(notification);
                }, 300);
            }, 3000);
        }
    };
}
</script>
@endpush

@endsection
