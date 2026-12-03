@extends('layouts.app')

@section('title', 'System Settings')
@section('page-title', 'System Settings')

@section('content')
<div class="space-y-6" x-data="systemSettings()">

    <x-page-header title="System Settings" subtitle="Monitor system performance and manage integrations">
        <x-slot:actions>
            <button @click="refreshStats()"
                    :disabled="loading"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-all duration-300 disabled:opacity-50">
                <i class="fas fa-sync-alt" :class="{ 'animate-spin': loading }"></i>
                <span>Refresh Stats</span>
            </button>
            <button @click="testIntegrations()"
                    :disabled="testing"
                    class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium bg-linear-to-r from-aergas-navy to-aergas-orange text-white rounded-lg hover:shadow-lg transition-all duration-300 disabled:opacity-50">
                <i class="fas fa-check-circle" :class="{ 'animate-spin': testing }"></i>
                <span x-text="testing ? 'Testing...' : 'Test Integrations'">Test Integrations</span>
            </button>
        </x-slot:actions>

        <x-slot:mobileActions>
            <button type="button" @click="testIntegrations()" :disabled="testing"
                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 text-left disabled:opacity-50" role="menuitem">
                <i class="fas fa-check-circle w-4 text-aergas-orange" :class="{ 'animate-spin': testing }"></i>
                <span x-text="testing ? 'Testing...' : 'Test Integrations'">Test Integrations</span>
            </button>
            <button type="button" @click="refreshStats()" :disabled="loading"
                    class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100 text-left disabled:opacity-50" role="menuitem">
                <i class="fas fa-sync-alt w-4 text-gray-500" :class="{ 'animate-spin': loading }"></i>
                <span>Refresh Stats</span>
            </button>
        </x-slot:mobileActions>
    </x-page-header>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="lg:col-span-2 space-y-6">
            <div class="bg-white rounded-xl shadow-lg p-6 border border-orange-100">
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center space-x-3">
                        <div class="w-10 h-10 bg-linear-to-br from-aergas-navy to-aergas-orange rounded-lg flex items-center justify-center">
                            <i class="fas fa-map-marked-alt text-white"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-semibold text-gray-900">Pengaturan Wilayah Default</h2>
                            <p class="text-sm text-gray-600">Digunakan sebagai default pada form Calon Pelanggan dan fallback dokumen Berita Acara</p>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="saveLocationSettings()" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Provinsi Default <span class="text-red-500">*</span></label>
                            <select x-model="location.provinsi"
                                    @change="onDefaultProvinsiChange()"
                                    required
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                                <option value="">-- Pilih Provinsi --</option>
                                <template x-for="opt in locationOptions.provinsi || []" :key="opt.id">
                                    <option :value="opt.name" :selected="location.provinsi === opt.name" x-text="opt.name"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Kota / Kabupaten Default <span class="text-red-500">*</span></label>
                            <select x-model="location.kota_kabupaten"
                                    @change="onDefaultKotaChange()"
                                    :disabled="!location.provinsi"
                                    required
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent disabled:bg-gray-100">
                                <option value="" x-text="location.provinsi ? '-- Pilih Kota/Kabupaten --' : '-- Pilih Provinsi dulu --'"></option>
                                <template x-for="opt in defaultKotaOptions" :key="opt.id">
                                    <option :value="opt.name" :selected="location.kota_kabupaten === opt.name" x-text="opt.name"></option>
                                </template>
                            </select>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700 mb-1">Kecamatan Default <span class="text-red-500">*</span></label>
                            <select x-model="location.kecamatan"
                                    :disabled="!location.kota_kabupaten"
                                    required
                                    class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent disabled:bg-gray-100">
                                <option value="" x-text="location.kota_kabupaten ? '-- Pilih Kecamatan --' : '-- Pilih Kota dulu --'"></option>
                                <template x-for="opt in defaultKecamatanOptions" :key="opt.id">
                                    <option :value="opt.name" :selected="location.kecamatan === opt.name" x-text="opt.name"></option>
                                </template>
                            </select>
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-2">
                        <button type="submit"
                                :disabled="savingLocation"
                                class="flex items-center space-x-2 px-5 py-2.5 bg-linear-to-r from-aergas-navy to-aergas-orange text-white rounded-lg hover:shadow-lg transition-all duration-300 disabled:opacity-50">
                            <i class="fas fa-save" :class="{ 'animate-spin fa-spinner': savingLocation }"></i>
                            <span x-text="savingLocation ? 'Menyimpan...' : 'Simpan Pengaturan Wilayah'">Simpan Pengaturan Wilayah</span>
                        </button>
                    </div>
                </form>

                <hr class="my-6 border-gray-200">

                <div>
                    <h3 class="text-base font-semibold text-gray-900 mb-1">Daftar Opsi Wilayah Berkelompok (Provinsi → Kota → Kecamatan → Kelurahan)</h3>
                    <p class="text-sm text-gray-600 mb-4">Klik salah satu item untuk mengelola sub-wilayah di bawahnya. Opsi yang sudah digunakan pada data/dokumen pelanggan, menjadi default, atau masih memiliki sub-wilayah tidak dapat dihapus.</p>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <!-- 1. Provinsi -->
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50/50">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-sm font-semibold text-gray-800">1. Provinsi</span>
                                <span class="text-xs text-gray-500" x-text="`${(locationOptions.provinsi || []).length} opsi`"></span>
                            </div>

                            <form @submit.prevent="addLocationOption('provinsi')" class="flex space-x-2 mb-3">
                                <input type="text"
                                       x-model="newOption.provinsi"
                                       placeholder="Tambah provinsi (mis. DKI Jakarta)..."
                                       maxlength="120"
                                       class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                                <button type="submit"
                                        :disabled="addingOption.provinsi || !(newOption.provinsi || '').trim()"
                                        class="px-3 py-1.5 text-sm font-medium bg-aergas-navy text-white rounded-lg hover:bg-aergas-orange transition-colors disabled:opacity-50">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </form>

                            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                                <template x-for="opt in locationOptions.provinsi || []" :key="opt.id">
                                    <span @click="selectProvinsi(opt.id)"
                                          class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full border cursor-pointer transition-colors"
                                          :class="selectedProvinsiId === opt.id ? 'bg-aergas-navy text-white border-aergas-navy' : (opt.can_delete ? 'bg-white border-gray-200 text-gray-800 hover:border-aergas-orange' : 'bg-orange-50 border-orange-200 text-orange-900 hover:border-aergas-orange')">
                                        <span x-text="opt.name"></span>
                                        <template x-if="opt.usage_count > 0">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded-full"
                                                  :class="selectedProvinsiId === opt.id ? 'bg-white/20 text-white' : 'bg-orange-100 text-orange-700'"
                                                  x-text="opt.usage_count"
                                                  :title="`Digunakan pada ${opt.usage_count} data/dokumen pelanggan`"></span>
                                        </template>
                                        <template x-if="opt.can_delete">
                                            <button type="button"
                                                    @click.stop="deleteLocationOption(opt.id, opt.name)"
                                                    :class="selectedProvinsiId === opt.id ? 'text-white/70 hover:text-white' : 'text-gray-400 hover:text-red-600'"
                                                    class="focus:outline-hidden"
                                                    title="Hapus opsi">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </template>
                                        <template x-if="!opt.can_delete">
                                            <span :class="selectedProvinsiId === opt.id ? 'text-white/80' : 'text-orange-500'"
                                                  :title="getLockReason(opt)">
                                                <i class="fas fa-lock text-[10px]"></i>
                                            </span>
                                        </template>
                                    </span>
                                </template>
                                <span x-show="!(locationOptions.provinsi || []).length" class="text-xs text-gray-400 italic">Belum ada provinsi</span>
                            </div>
                        </div>

                        <!-- 2. Kota / Kabupaten -->
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50/50">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-sm font-semibold text-gray-800">
                                    2. Kota / Kabupaten
                                    <span x-show="selectedProvinsiName" class="text-xs font-normal text-aergas-orange" x-text="`(${selectedProvinsiName})`"></span>
                                </span>
                                <span class="text-xs text-gray-500" x-text="`${filteredKotaOptions.length} opsi`"></span>
                            </div>

                            <form @submit.prevent="addLocationOption('kota_kabupaten')" class="flex space-x-2 mb-3">
                                <input type="text"
                                       x-model="newOption.kota_kabupaten"
                                       :disabled="!selectedProvinsiId"
                                       :placeholder="selectedProvinsiId ? `Tambah kota di ${selectedProvinsiName}...` : 'Pilih provinsi dulu...'"
                                       maxlength="120"
                                       class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange focus:border-transparent disabled:bg-gray-100">
                                <button type="submit"
                                        :disabled="!selectedProvinsiId || addingOption.kota_kabupaten || !(newOption.kota_kabupaten || '').trim()"
                                        class="px-3 py-1.5 text-sm font-medium bg-aergas-navy text-white rounded-lg hover:bg-aergas-orange transition-colors disabled:opacity-50">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </form>

                            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                                <template x-for="opt in filteredKotaOptions" :key="opt.id">
                                    <span @click="selectKota(opt.id)"
                                          class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full border cursor-pointer transition-colors"
                                          :class="selectedKotaId === opt.id ? 'bg-aergas-navy text-white border-aergas-navy' : (opt.can_delete ? 'bg-white border-gray-200 text-gray-800 hover:border-aergas-orange' : 'bg-orange-50 border-orange-200 text-orange-900 hover:border-aergas-orange')">
                                        <span x-text="opt.name"></span>
                                        <template x-if="opt.usage_count > 0">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded-full"
                                                  :class="selectedKotaId === opt.id ? 'bg-white/20 text-white' : 'bg-orange-100 text-orange-700'"
                                                  x-text="opt.usage_count"></span>
                                        </template>
                                        <template x-if="opt.can_delete">
                                            <button type="button"
                                                    @click.stop="deleteLocationOption(opt.id, opt.name)"
                                                    :class="selectedKotaId === opt.id ? 'text-white/70 hover:text-white' : 'text-gray-400 hover:text-red-600'"
                                                    class="focus:outline-hidden"
                                                    title="Hapus opsi">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </template>
                                        <template x-if="!opt.can_delete">
                                            <span :class="selectedKotaId === opt.id ? 'text-white/80' : 'text-orange-500'"
                                                  :title="getLockReason(opt)">
                                                <i class="fas fa-lock text-[10px]"></i>
                                            </span>
                                        </template>
                                    </span>
                                </template>
                                <span x-show="!selectedProvinsiId" class="text-xs text-gray-400 italic">Pilih provinsi terlebih dahulu</span>
                                <span x-show="selectedProvinsiId && !filteredKotaOptions.length" class="text-xs text-gray-400 italic">Belum ada kota/kabupaten di provinsi ini</span>
                            </div>
                        </div>

                        <!-- 3. Kecamatan -->
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50/50">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-sm font-semibold text-gray-800">
                                    3. Kecamatan
                                    <span x-show="selectedKotaName" class="text-xs font-normal text-aergas-orange" x-text="`(${selectedKotaName})`"></span>
                                </span>
                                <span class="text-xs text-gray-500" x-text="`${filteredKecamatanOptions.length} opsi`"></span>
                            </div>

                            <form @submit.prevent="addLocationOption('kecamatan')" class="flex space-x-2 mb-3">
                                <input type="text"
                                       x-model="newOption.kecamatan"
                                       :disabled="!selectedKotaId"
                                       :placeholder="selectedKotaId ? `Tambah kecamatan di ${selectedKotaName}...` : 'Pilih kota/kabupaten dulu...'"
                                       maxlength="120"
                                       class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange focus:border-transparent disabled:bg-gray-100">
                                <button type="submit"
                                        :disabled="!selectedKotaId || addingOption.kecamatan || !(newOption.kecamatan || '').trim()"
                                        class="px-3 py-1.5 text-sm font-medium bg-aergas-navy text-white rounded-lg hover:bg-aergas-orange transition-colors disabled:opacity-50">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </form>

                            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                                <template x-for="opt in filteredKecamatanOptions" :key="opt.id">
                                    <span @click="selectKecamatan(opt.id)"
                                          class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full border cursor-pointer transition-colors"
                                          :class="selectedKecamatanId === opt.id ? 'bg-aergas-navy text-white border-aergas-navy' : (opt.can_delete ? 'bg-white border-gray-200 text-gray-800 hover:border-aergas-orange' : 'bg-orange-50 border-orange-200 text-orange-900 hover:border-aergas-orange')">
                                        <span x-text="opt.name"></span>
                                        <template x-if="opt.usage_count > 0">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded-full"
                                                  :class="selectedKecamatanId === opt.id ? 'bg-white/20 text-white' : 'bg-orange-100 text-orange-700'"
                                                  x-text="opt.usage_count"></span>
                                        </template>
                                        <template x-if="opt.can_delete">
                                            <button type="button"
                                                    @click.stop="deleteLocationOption(opt.id, opt.name)"
                                                    :class="selectedKecamatanId === opt.id ? 'text-white/70 hover:text-white' : 'text-gray-400 hover:text-red-600'"
                                                    class="focus:outline-hidden"
                                                    title="Hapus opsi">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </template>
                                        <template x-if="!opt.can_delete">
                                            <span :class="selectedKecamatanId === opt.id ? 'text-white/80' : 'text-orange-500'"
                                                  :title="getLockReason(opt)">
                                                <i class="fas fa-lock text-[10px]"></i>
                                            </span>
                                        </template>
                                    </span>
                                </template>
                                <span x-show="!selectedKotaId" class="text-xs text-gray-400 italic">Pilih kota/kabupaten terlebih dahulu</span>
                                <span x-show="selectedKotaId && !filteredKecamatanOptions.length" class="text-xs text-gray-400 italic">Belum ada kecamatan di kota ini</span>
                            </div>
                        </div>

                        <!-- 4. Kelurahan -->
                        <div class="border border-gray-200 rounded-lg p-4 bg-gray-50/50">
                            <div class="flex items-center justify-between mb-3">
                                <span class="text-sm font-semibold text-gray-800">
                                    4. Kelurahan
                                    <span x-show="selectedKecamatanName" class="text-xs font-normal text-aergas-orange" x-text="`(${selectedKecamatanName})`"></span>
                                </span>
                                <span class="text-xs text-gray-500" x-text="`${filteredKelurahanOptions.length} opsi`"></span>
                            </div>

                            <form @submit.prevent="addLocationOption('kelurahan')" class="flex space-x-2 mb-3">
                                <input type="text"
                                       x-model="newOption.kelurahan"
                                       :disabled="!selectedKecamatanId"
                                       :placeholder="selectedKecamatanId ? `Tambah kelurahan di ${selectedKecamatanName}...` : 'Pilih kecamatan dulu...'"
                                       maxlength="120"
                                       class="flex-1 px-3 py-1.5 text-sm border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange focus:border-transparent disabled:bg-gray-100">
                                <button type="submit"
                                        :disabled="!selectedKecamatanId || addingOption.kelurahan || !(newOption.kelurahan || '').trim()"
                                        class="px-3 py-1.5 text-sm font-medium bg-aergas-navy text-white rounded-lg hover:bg-aergas-orange transition-colors disabled:opacity-50">
                                    <i class="fas fa-plus"></i>
                                </button>
                            </form>

                            <div class="flex flex-wrap gap-1.5 max-h-40 overflow-y-auto">
                                <template x-for="opt in filteredKelurahanOptions" :key="opt.id">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-medium rounded-full border"
                                          :class="opt.can_delete ? 'bg-white border-gray-200 text-gray-800' : 'bg-orange-50 border-orange-200 text-orange-900'">
                                        <span x-text="opt.name"></span>
                                        <template x-if="opt.usage_count > 0">
                                            <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-orange-100 text-orange-700"
                                                  x-text="opt.usage_count"></span>
                                        </template>
                                        <template x-if="opt.can_delete">
                                            <button type="button"
                                                    @click="deleteLocationOption(opt.id, opt.name)"
                                                    class="text-gray-400 hover:text-red-600 focus:outline-hidden"
                                                    title="Hapus opsi">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </template>
                                        <template x-if="!opt.can_delete">
                                            <span class="text-orange-500" :title="getLockReason(opt)">
                                                <i class="fas fa-lock text-[10px]"></i>
                                            </span>
                                        </template>
                                    </span>
                                </template>
                                <span x-show="!selectedKecamatanId" class="text-xs text-gray-400 italic">Pilih kecamatan terlebih dahulu</span>
                                <span x-show="selectedKecamatanId && !filteredKelurahanOptions.length" class="text-xs text-gray-400 italic">Belum ada kelurahan di kecamatan ini</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Spesifikasi Material Isometrik (ASME B31.3) -->
            <div class="bg-white rounded-xl shadow-lg p-6 border border-slate-200">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-4">
                    <div class="flex items-center space-x-3">
                        <div class="w-10 h-10 bg-linear-to-br from-slate-800 to-aergas-navy rounded-lg flex items-center justify-center shrink-0">
                            <i class="fas fa-drafting-compass text-aergas-orange"></i>
                        </div>
                        <div>
                            <h2 class="text-xl font-semibold text-gray-900">Spesifikasi Isometrik (ASME B31.3)</h2>
                            <p class="text-sm text-gray-600">Atur standar desain, catatan umum, dan spesifikasi material Bill of Materials (BOM) untuk PDF Isometrik SK & SR</p>
                        </div>
                    </div>
                </div>

                <form @submit.prevent="saveAsmeSpecs()" class="space-y-5">
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Design Code <span class="text-red-500">*</span></label>
                            <input type="text" x-model="asmeSpecs.design_code" required maxlength="120"
                                   class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                                   placeholder="ASME B31.3">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Test Standard <span class="text-red-500">*</span></label>
                            <input type="text" x-model="asmeSpecs.test_standard" required maxlength="200"
                                   class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                                   placeholder="Pneumatic Test per ASME B31.3 Para. 345.5">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700 mb-1">Pressure Rating <span class="text-red-500">*</span></label>
                            <input type="text" x-model="asmeSpecs.pressure_rating" required maxlength="150"
                                   class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                                   placeholder="Low Pressure Natural Gas Distribution">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700 mb-1">General Notes (Dicetak di Lembar Isometrik)</label>
                        <textarea x-model="asmeSpecs.general_notes" rows="3" maxlength="3000"
                                  class="w-full px-3 py-2 text-xs font-mono border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent"
                                  placeholder="1. ALL DIMENSIONS IN METERS UNLESS OTHERWISE NOTED..."></textarea>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <span class="text-sm font-semibold text-gray-800">Spesifikasi Material BOM</span>
                            <div class="inline-flex rounded-lg border border-gray-200 bg-gray-50 p-0.5 text-xs">
                                <button type="button" @click="asmeTab = 'sk'"
                                        :class="asmeTab === 'sk' ? 'bg-aergas-navy text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                                        class="px-3 py-1 rounded-md font-semibold transition-colors">
                                    Material SK
                                </button>
                                <button type="button" @click="asmeTab = 'sr'"
                                        :class="asmeTab === 'sr' ? 'bg-aergas-navy text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                                        class="px-3 py-1 rounded-md font-semibold transition-colors">
                                    Material SR
                                </button>
                            </div>
                        </div>

                        <div class="overflow-x-auto border border-gray-200 rounded-lg">
                            <table class="min-w-full divide-y divide-gray-200 text-xs">
                                <thead class="bg-gray-50">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold text-gray-600">Nama Material</th>
                                        <th class="px-3 py-2 text-left font-semibold text-gray-600 w-28">Size / NPS</th>
                                        <th class="px-3 py-2 text-left font-semibold text-gray-600">Material Spec (ASTM/ASME)</th>
                                        <th class="px-3 py-2 text-left font-semibold text-gray-600 w-28">Sch / Rating</th>
                                        <th class="px-3 py-2 text-left font-semibold text-gray-600 w-20">Unit</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 bg-white">
                                    <template x-for="item in asmeMaterialList" :key="item.field">
                                        <tr class="hover:bg-gray-50">
                                            <td class="px-3 py-1.5">
                                                <input type="text" x-model="asmeSpecs.materials[item.field].label"
                                                       class="w-full px-2 py-1 border border-gray-200 rounded-sm focus:ring-1 focus:ring-aergas-orange text-xs">
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input type="text" x-model="asmeSpecs.materials[item.field].size"
                                                       class="w-full px-2 py-1 border border-gray-200 rounded-sm focus:ring-1 focus:ring-aergas-orange text-xs">
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input type="text" x-model="asmeSpecs.materials[item.field].spec"
                                                       class="w-full px-2 py-1 border border-gray-200 rounded-sm focus:ring-1 focus:ring-aergas-orange text-xs">
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input type="text" x-model="asmeSpecs.materials[item.field].schedule"
                                                       class="w-full px-2 py-1 border border-gray-200 rounded-sm focus:ring-1 focus:ring-aergas-orange text-xs">
                                            </td>
                                            <td class="px-3 py-1.5">
                                                <input type="text" x-model="asmeSpecs.materials[item.field].unit"
                                                       class="w-full px-2 py-1 border border-gray-200 rounded-sm focus:ring-1 focus:ring-aergas-orange text-xs">
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="flex items-center justify-end pt-1">
                        <button type="submit"
                                :disabled="savingAsme"
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-linear-to-r from-slate-800 to-aergas-orange text-white text-sm font-medium rounded-lg hover:shadow-lg transition-all duration-300 disabled:opacity-50">
                            <i class="fas" :class="savingAsme ? 'fa-spinner fa-spin' : 'fa-save'"></i>
                            <span x-text="savingAsme ? 'Menyimpan...' : 'Simpan Spesifikasi ASME B31.3'">Simpan Spesifikasi ASME B31.3</span>
                        </button>
                    </div>
                </form>
            </div>

            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">System Overview</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between p-4 bg-blue-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-blue-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-users text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">Total Users</div>
                                    <div class="text-sm text-gray-600" x-text="`${stats.users?.active || 0} active / ${stats.users?.total || 0} total`">0 active / 0 total</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-blue-600" x-text="stats.users?.total || 0">0</div>
                        </div>

                        <div class="flex items-center justify-between p-4 bg-green-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-green-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-user-check text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">Customers</div>
                                    <div class="text-sm text-gray-600">Registered customers</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-green-600" x-text="stats.customers?.total || 0">0</div>
                        </div>

                        <div class="flex items-center justify-between p-4 bg-purple-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-purple-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-camera text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">Photo Approvals</div>
                                    <div class="text-sm text-gray-600" x-text="`${stats.photos?.approval_rate || 0}% approval rate`">0% approval rate</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-purple-600" x-text="stats.photos?.total || 0">0</div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="flex items-center justify-between p-4 bg-orange-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-orange-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-tasks text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">SK Module</div>
                                    <div class="text-sm text-gray-600" x-text="`${stats.modules?.sk?.completed || 0} completed`">0 completed</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-orange-600" x-text="stats.modules?.sk?.total || 0">0</div>
                        </div>

                        <div class="flex items-center justify-between p-4 bg-yellow-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-yellow-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-route text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">SR Module</div>
                                    <div class="text-sm text-gray-600" x-text="`${stats.modules?.sr?.completed || 0} completed`">0 completed</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-yellow-600" x-text="stats.modules?.sr?.total || 0">0</div>
                        </div>

                        <div class="flex items-center justify-between p-4 bg-red-50 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-10 h-10 bg-red-500 rounded-lg flex items-center justify-center">
                                    <i class="fas fa-gas-pump text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900">Gas In Module</div>
                                    <div class="text-sm text-gray-600" x-text="`${stats.modules?.gas_in?.completed || 0} completed`">0 completed</div>
                                </div>
                            </div>
                            <div class="text-2xl font-bold text-red-600" x-text="stats.modules?.gas_in?.total || 0">0</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">Storage Statistics</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                    <div class="space-y-4">
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-700">Total Files</span>
                            <span class="text-sm text-gray-900" x-text="stats.storage?.total_files || 0">0</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-700">Total Size</span>
                            <span class="text-sm text-gray-900" x-text="stats.storage?.total_size_human || '0 B'">0 B</span>
                        </div>
                        <div class="flex items-center justify-between">
                            <span class="text-sm font-medium text-gray-700">Recent Uploads</span>
                            <span class="text-sm text-gray-900" x-text="stats.storage?.recent_uploads || 0">0</span>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <div class="text-sm font-medium text-gray-700 mb-3">Storage by Module</div>
                        <template x-for="(module, name) in stats.storage?.by_module || {}" :key="name">
                            <div class="flex items-center justify-between text-sm">
                                <span class="text-gray-600" x-text="name.toUpperCase()">MODULE</span>
                                <div class="text-right">
                                    <div class="text-gray-900" x-text="module.count + ' files'">0 files</div>
                                    <div class="text-gray-500 text-xs" x-text="module.size_human">0 B</div>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">Performance Metrics</h2>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="text-center">
                        <div class="text-3xl font-bold text-green-600" x-text="stats.performance?.daily_completions || 0">0</div>
                        <div class="text-sm text-gray-600">Daily Completions</div>
                    </div>
                    <div class="text-center">
                        <div class="text-3xl font-bold text-blue-600" x-text="(stats.performance?.avg_processing_time || 0).toFixed(1) + 'h'">0h</div>
                        <div class="text-sm text-gray-600">Avg Processing Time</div>
                    </div>
                    <div class="text-center">
                        <div class="text-3xl font-bold text-purple-600" x-text="(stats.performance?.sla_compliance?.compliance_rate || 0) + '%'">0%</div>
                        <div class="text-sm text-gray-600">SLA Compliance</div>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-6">
            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">Integration Status</h2>

                <div class="space-y-4">
                    <template x-for="(integration, name) in integrations" :key="name">
                        <div class="flex items-center justify-between p-3 border border-gray-200 rounded-lg">
                            <div class="flex items-center space-x-3">
                                <div class="w-8 h-8 rounded-full flex items-center justify-center"
                                     :class="getStatusColor(integration.status)">
                                    <i class="fas fa-circle text-xs text-white"></i>
                                </div>
                                <div>
                                    <div class="font-medium text-gray-900" x-text="formatIntegrationName(name)">Integration</div>
                                    <div class="text-sm text-gray-500" x-text="integration.message || 'No message'">Status message</div>
                                </div>
                            </div>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium"
                                  :class="getStatusBadgeClass(integration.status)"
                                  x-text="integration.status || 'unknown'">
                            </span>
                        </div>
                    </template>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">Recent Activities</h2>

                <div class="space-y-3">
                    <template x-for="activity in stats.recent_activities || []" :key="activity.id">
                        <div class="flex items-start space-x-3 p-3 hover:bg-gray-50 rounded-lg">
                            <div class="w-8 h-8 bg-gray-100 rounded-full flex items-center justify-center shrink-0">
                                <i class="fas fa-circle text-xs text-gray-400"></i>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm text-gray-900 font-medium" x-text="activity.description">Activity description</p>
                                <div class="flex items-center space-x-2 mt-1">
                                    <span class="text-xs text-gray-500" x-text="activity.user">User</span>
                                    <span class="text-xs text-gray-400">•</span>
                                    <span class="text-xs text-gray-500" x-text="activity.created_at_human">Time ago</span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-lg p-6">
                <h2 class="text-xl font-semibold text-gray-900 mb-6">System Actions</h2>

                <div class="space-y-3">
                    <button @click="clearCache()"
                            class="w-full flex items-center justify-center space-x-2 px-4 py-3 bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200 transition-all duration-300">
                        <i class="fas fa-broom"></i>
                        <span>Clear Cache</span>
                    </button>

                    <button @click="exportLogs()"
                            class="w-full flex items-center justify-center space-x-2 px-4 py-3 bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-all duration-300">
                        <i class="fas fa-download"></i>
                        <span>Export Logs</span>
                    </button>

                    <button @click="backupDatabase()"
                            class="w-full flex items-center justify-center space-x-2 px-4 py-3 bg-green-100 text-green-700 rounded-lg hover:bg-green-200 transition-all duration-300">
                        <i class="fas fa-database"></i>
                        <span>Backup Database</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
@php
    $locationDefaultsData = $locationDefaults ?? ['kecamatan' => 'DEPOK', 'kota_kabupaten' => 'SLEMAN', 'provinsi' => 'D.I. YOGYAKARTA'];
    $locationOptionsData = $locationOptions ?? ['provinsi' => [], 'kota_kabupaten' => [], 'kecamatan' => [], 'kelurahan' => []];
    $asmeSpecsData = $asmeSpecs ?? \App\Models\AppSetting::getIsometricAsmeSpecs();
@endphp
<script>
function systemSettings() {
    return {
        stats: {},
        integrations: {},
        location: @json($locationDefaultsData),
        locationOptions: @json($locationOptionsData),
        asmeSpecs: @json($asmeSpecsData),
        asmeTab: 'sk',
        savingAsme: false,
        skMaterialFields: [
            'panjang_pipa_gl_medium_m', 'qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2',
            'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2',
            'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2',
            'qty_seal_tape', 'qty_tee_1_2'
        ],
        srMaterialFields: [
            'qty_tapping_saddle', 'qty_coupler_20mm', 'panjang_pipa_pe_20mm_m',
            'qty_elbow_90x20', 'qty_transition_fitting', 'panjang_pondasi_tiang_sr_m',
            'panjang_pipa_galvanize_3_4_m', 'qty_klem_pipa', 'qty_ball_valve_3_4',
            'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service',
            'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'panjang_casing_1_inch_m',
            'qty_sealtape'
        ],
        selectedProvinsiId: null,
        selectedKotaId: null,
        selectedKecamatanId: null,
        newOption: {
            provinsi: '',
            kota_kabupaten: '',
            kecamatan: '',
            kelurahan: '',
        },
        addingOption: {
            provinsi: false,
            kota_kabupaten: false,
            kecamatan: false,
            kelurahan: false,
        },
        loading: false,
        testing: false,
        savingLocation: false,

        init() {
            this.loadStats();
            const defaultProv = (this.locationOptions.provinsi || []).find(p => p.name === this.location.provinsi)
                || (this.locationOptions.provinsi || [])[0];
            if (defaultProv) {
                this.selectProvinsi(defaultProv.id);
                const defaultKota = this.filteredKotaOptions.find(k => k.name === this.location.kota_kabupaten)
                    || this.filteredKotaOptions[0];
                if (defaultKota) {
                    this.selectKota(defaultKota.id);
                    const defaultKec = this.filteredKecamatanOptions.find(k => k.name === this.location.kecamatan)
                        || this.filteredKecamatanOptions[0];
                    if (defaultKec) {
                        this.selectKecamatan(defaultKec.id);
                    }
                }
            }
        },

        get selectedProvinsiName() {
            const p = (this.locationOptions.provinsi || []).find(i => i.id === this.selectedProvinsiId);
            return p ? p.name : '';
        },

        get selectedKotaName() {
            const k = (this.locationOptions.kota_kabupaten || []).find(i => i.id === this.selectedKotaId);
            return k ? k.name : '';
        },

        get selectedKecamatanName() {
            const k = (this.locationOptions.kecamatan || []).find(i => i.id === this.selectedKecamatanId);
            return k ? k.name : '';
        },

        get filteredKotaOptions() {
            if (!this.selectedProvinsiId) return [];
            return (this.locationOptions.kota_kabupaten || []).filter(i => i.parent_id === this.selectedProvinsiId);
        },

        get filteredKecamatanOptions() {
            if (!this.selectedKotaId) return [];
            return (this.locationOptions.kecamatan || []).filter(i => i.parent_id === this.selectedKotaId);
        },

        get filteredKelurahanOptions() {
            if (!this.selectedKecamatanId) return [];
            return (this.locationOptions.kelurahan || []).filter(i => i.parent_id === this.selectedKecamatanId);
        },

        get defaultKotaOptions() {
            const prov = (this.locationOptions.provinsi || []).find(p => p.name === this.location.provinsi);
            if (!prov) return [];
            return (this.locationOptions.kota_kabupaten || []).filter(k => k.parent_id === prov.id);
        },

        get defaultKecamatanOptions() {
            const prov = (this.locationOptions.provinsi || []).find(p => p.name === this.location.provinsi);
            const kota = (this.locationOptions.kota_kabupaten || []).find(k => k.name === this.location.kota_kabupaten && (!prov || k.parent_id === prov.id));
            if (!kota) return [];
            return (this.locationOptions.kecamatan || []).filter(k => k.parent_id === kota.id);
        },

        get asmeMaterialList() {
            const fields = this.asmeTab === 'sk' ? this.skMaterialFields : this.srMaterialFields;
            const mats = this.asmeSpecs?.materials || {};
            return fields
                .filter(f => mats[f])
                .map(f => ({ field: f, ...mats[f] }));
        },

        async saveAsmeSpecs() {
            if (this.savingAsme) return;
            this.savingAsme = true;
            try {
                const res = await fetch('{{ route('isometrics.asme-specs.update') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.csrfToken,
                    },
                    body: JSON.stringify({
                        design_code: this.asmeSpecs.design_code,
                        test_standard: this.asmeSpecs.test_standard,
                        pressure_rating: this.asmeSpecs.pressure_rating,
                        general_notes: this.asmeSpecs.general_notes,
                        materials: this.asmeSpecs.materials,
                    }),
                });
                const json = await res.json().catch(() => ({}));
                if (!res.ok || !json.success) {
                    throw new Error(json.message || 'Gagal menyimpan spesifikasi ASME B31.3');
                }
                if (json.data) this.asmeSpecs = json.data;
                window.showToast('success', json.message || 'Spesifikasi ASME B31.3 berhasil disimpan');
            } catch (error) {
                console.error('Error saving ASME specs:', error);
                window.showToast('error', error.message || 'Gagal menyimpan spesifikasi ASME B31.3');
            } finally {
                this.savingAsme = false;
            }
        },

        onDefaultProvinsiChange() {
            this.location.kota_kabupaten = '';
            this.location.kecamatan = '';
        },

        onDefaultKotaChange() {
            this.location.kecamatan = '';
        },

        selectProvinsi(id) {
            this.selectedProvinsiId = id;
            this.selectedKotaId = null;
            this.selectedKecamatanId = null;
        },

        selectKota(id) {
            this.selectedKotaId = id;
            this.selectedKecamatanId = null;
        },

        selectKecamatan(id) {
            this.selectedKecamatanId = id;
        },

        getLockReason(opt) {
            if (opt.usage_count > 0) {
                return `Tidak bisa dihapus: sudah digunakan pada ${opt.usage_count} data/dokumen pelanggan`;
            }
            if (opt.children_count > 0) {
                return `Tidak bisa dihapus: masih memiliki ${opt.children_count} sub-wilayah di bawahnya`;
            }
            return 'Tidak bisa dihapus: sedang digunakan sebagai wilayah default';
        },

        async saveLocationSettings() {
            this.savingLocation = true;
            try {
                const result = await window.safeFetchJSON('{{ route('admin.api.location-settings.update', [], false) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': window.csrfToken
                    },
                    body: JSON.stringify(this.location)
                });
                if (result.success) {
                    if (result.data) this.location = result.data;
                    if (result.options) this.locationOptions = result.options;
                    window.showToast('success', result.message || 'Pengaturan wilayah berhasil disimpan');
                }
            } catch (error) {
                console.error('Error saving location settings:', error);
                window.showToast('error', error.message || 'Gagal menyimpan pengaturan wilayah');
            } finally {
                this.savingLocation = false;
            }
        },

        async addLocationOption(type) {
            const name = (this.newOption[type] || '').trim();
            if (!name) return;

            let parent_id = null;
            if (type === 'kota_kabupaten') parent_id = this.selectedProvinsiId;
            if (type === 'kecamatan') parent_id = this.selectedKotaId;
            if (type === 'kelurahan') parent_id = this.selectedKecamatanId;

            if (type !== 'provinsi' && !parent_id) {
                window.showToast('warning', 'Pilih wilayah induknya terlebih dahulu');
                return;
            }

            this.addingOption[type] = true;
            try {
                const result = await window.safeFetchJSON('{{ route('admin.api.location-options.store', [], false) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': window.csrfToken
                    },
                    body: JSON.stringify({ type, name, parent_id })
                });
                if (result.success) {
                    if (result.data) this.locationOptions = result.data;
                    this.newOption[type] = '';
                    if (result.option && result.option.id) {
                        if (type === 'provinsi') this.selectProvinsi(result.option.id);
                        if (type === 'kota_kabupaten') this.selectKota(result.option.id);
                        if (type === 'kecamatan') this.selectKecamatan(result.option.id);
                    }
                    window.showToast('success', result.message || 'Opsi wilayah ditambahkan');
                }
            } catch (error) {
                console.error('Error adding location option:', error);
                window.showToast('error', error.message || 'Gagal menambahkan opsi');
            } finally {
                this.addingOption[type] = false;
            }
        },

        async deleteLocationOption(id, name) {
            if (!confirm(`Hapus opsi "${name}"?`)) return;
            try {
                const result = await window.safeFetchJSON(`/admin/api/location-options/${id}`, {
                    method: 'DELETE',
                    headers: {
                        'X-CSRF-TOKEN': window.csrfToken
                    }
                });
                if (result.success) {
                    if (result.data) this.locationOptions = result.data;
                    if (this.selectedProvinsiId === id) { this.selectedProvinsiId = null; this.selectedKotaId = null; this.selectedKecamatanId = null; }
                    if (this.selectedKotaId === id) { this.selectedKotaId = null; this.selectedKecamatanId = null; }
                    if (this.selectedKecamatanId === id) { this.selectedKecamatanId = null; }
                    window.showToast('success', result.message || 'Opsi wilayah dihapus');
                }
            } catch (error) {
                console.error('Error deleting location option:', error);
                window.showToast('error', error.message || 'Gagal menghapus opsi');
            }
        },

        async loadStats() {
            this.loading = true;
            try {
                const response = await fetch('{{ route('admin.api.system-stats') }}', {
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.csrfToken
                    }
                });

                const result = await response.json();
                if (result.success) {
                    this.stats = result.data;
                }
            } catch (error) {
                console.error('Error loading stats:', error);
                window.showToast('error', 'Failed to load system stats');
            } finally {
                this.loading = false;
            }
        },

        async refreshStats() {
            await this.loadStats();
            window.showToast('success', 'System stats refreshed');
        },

        async testIntegrations() {
            this.testing = true;
            try {
                const response = await fetch('{{ route('admin.api.test-integrations') }}', {
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': window.csrfToken
                    }
                });

                const result = await response.json();
                if (result.success) {
                    this.integrations = result.results;
                    const overall = result.overall_status;

                    if (overall === 'success') {
                        window.showToast('success', 'All integrations are working properly');
                    } else {
                        window.showToast('warning', 'Some integrations have issues');
                    }
                }
            } catch (error) {
                console.error('Error testing integrations:', error);
                window.showToast('error', 'Failed to test integrations');
            } finally {
                this.testing = false;
            }
        },

        formatIntegrationName(name) {
            return name.replace('_', ' ').replace(/\b\w/g, l => l.toUpperCase());
        },

        getStatusColor(status) {
            const colors = {
                'success': 'bg-green-500',
                'failed': 'bg-red-500',
                'error': 'bg-red-600',
                'partial': 'bg-yellow-500'
            };
            return colors[status] || 'bg-gray-500';
        },

        getStatusBadgeClass(status) {
            const classes = {
                'success': 'bg-green-100 text-green-800',
                'failed': 'bg-red-100 text-red-800',
                'error': 'bg-red-100 text-red-800',
                'partial': 'bg-yellow-100 text-yellow-800'
            };
            return classes[status] || 'bg-gray-100 text-gray-800';
        },

        async clearCache() {
            if (confirm('Are you sure you want to clear the cache?')) {
                try {
                    window.showToast('info', 'Cache clearing functionality not implemented yet');
                } catch (error) {
                    window.showToast('error', 'Failed to clear cache');
                }
            }
        },

        async exportLogs() {
            try {
                window.showToast('info', 'Log export functionality not implemented yet');
            } catch (error) {
                window.showToast('error', 'Failed to export logs');
            }
        },

        async backupDatabase() {
            if (confirm('Are you sure you want to create a database backup?')) {
                try {
                    window.showToast('info', 'Database backup functionality not implemented yet');
                } catch (error) {
                    window.showToast('error', 'Failed to backup database');
                }
            }
        }
    }
}
</script>
@endpush
@endsection
