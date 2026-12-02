@extends('layouts.app')

@section('title', 'Buat SR - JARS')

@section('content')

  @php
    $cfgAll = config('aergas_photos') ?: [];
    $cfgSlots = (array) (data_get($cfgAll, 'modules.SR.slots', []));
    $photoDefs = [];
    foreach ($cfgSlots as $key => $rule) {
      $accept = $rule['accept'] ?? ['image/*'];
      if (is_string($accept))
        $accept = [$accept];
      $photoDefs[] = [
        'field' => $key,
        'label' => $rule['label'] ?? $key,
        'accept' => $accept,
      ];
    }
    if (empty($photoDefs)) {
      $photoDefs = [
        ['field' => 'pneumatic_start', 'label' => 'Foto Pneumatic START SR', 'accept' => ['image/*']],
        ['field' => 'pneumatic_finish', 'label' => 'Foto Pneumatic FINISH SR', 'accept' => ['image/*']],
        ['field' => 'jenis_tapping', 'label' => 'Foto Jenis Tapping', 'accept' => ['image/*']],
        ['field' => 'mgrt', 'label' => 'Foto MGRT', 'accept' => ['image/*']],
        ['field' => 'pondasi', 'label' => 'Foto Pondasi', 'accept' => ['image/*']],
        ['field' => 'isometrik_scan', 'label' => 'Scan Isometrik SR (TTD lengkap)', 'accept' => ['image/*', 'application/pdf']],
      ];
    }

    $materialLabels = [
      'qty_tapping_saddle' => 'Tapping Saddle (Pcs)',
      'qty_coupler_20mm' => 'Coupler 20 mm (Pcs)',
      'panjang_pipa_pe_20mm_m' => 'Pipa PE 20 mm (meter)',
      'qty_elbow_90x20' => 'Elbow 90 x 20 mm (Pcs)',
      'qty_transition_fitting' => 'Transition Fitting (Pcs)',
      'panjang_pondasi_tiang_sr_m' => 'Pondasi Tiang SR (meter)',
      'panjang_pipa_galvanize_3_4_m' => 'Pipa Galvanize 3/4" (meter)',
      'qty_klem_pipa' => 'Klem Pipa (Pcs)',
      'qty_ball_valve_3_4' => 'Ball Valve 3/4" (Pcs)',
      'qty_double_nipple_3_4' => 'Double Nipple 3/4" (Pcs)',
      'qty_long_elbow_3_4' => 'Long Elbow 3/4" (Pcs)',
      'qty_regulator_service' => 'Regulator Service (Pcs)',
      'qty_coupling_mgrt' => 'Coupling MGRT (Pcs)',
      'qty_meter_gas_rumah_tangga' => 'Meter Gas Rumah Tangga (Pcs)',
      'panjang_casing_1_inch_m' => 'Casing 1" (meter)',
      'qty_sealtape' => 'Sealtape (Pcs)',
    ];

    $tappingOptions = ['63x20', '90x20', '63x32', '180x90', '180x63', '125x63', '90x63', '180x32', '125x32', '90x32'];
  @endphp

  <div class="space-y-6" x-data="srCreate()" x-init="init()"
       @isometric-bom-updated.window="applyIsometricMaterials($event.detail)">

    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-800">Buat SR</h1>
        <p class="text-gray-600 mt-1">Masukkan Reference ID untuk auto-fill data customer</p>
      </div>
      <a href="javascript:void(0)" onclick="goBackWithPagination('{{ route('sr.index') }}')"
        class="px-4 py-2 bg-gray-100 text-gray-700 rounded hover:bg-gray-200">Kembali</a>
    </div>

    @if ($errors->any())
      <div class="bg-red-50 border border-red-200 text-red-700 p-4 rounded">
        <div class="font-semibold mb-2">Periksa input:</div>
        <ul class="list-disc ml-5 space-y-1">
          @foreach ($errors->all() as $err)
            <li>{{ $err }}</li>
          @endforeach
        </ul>
      </div>
    @endif

    <form class="bg-white rounded-xl card-shadow p-6 space-y-8" @submit.prevent="onSubmit">
      @csrf

      <div class="space-y-3">
        <div class="flex items-center gap-3">
          <i class="fas fa-user text-blue-600"></i>
          <h2 class="font-semibold text-gray-800">Informasi Customer</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3">
          <div class="md:col-span-10">
            <input type="text" x-model="reff" placeholder="Ketik Reference ID…"
              class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500">
          </div>
          <div class="md:col-span-2">
            <button type="button" @click="findCustomer"
              class="w-full inline-flex items-center justify-center px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700">
              <i class="fas fa-search mr-2"></i> Cari
            </button>
          </div>
        </div>

        <p class="text-sm mt-1" :class="reffMsgClass()" x-text="reffMsg"></p>

        <template x-if="customer">
          <div class="space-y-3">
            <!-- Customer cancelled warning -->
            <template x-if="customer.status === 'batal'">
              <div class="bg-red-50 border border-red-200 p-4 rounded">
                <div class="flex items-start">
                  <i class="fas fa-exclamation-triangle text-red-600 mr-2 mt-0.5"></i>
                  <div>
                    <p class="font-medium text-red-800">Customer Dibatalkan</p>
                    <p class="text-red-700 text-sm mt-1">Customer ini memiliki status "batal" dan tidak dapat melanjutkan
                      ke modul SR. Silakan hubungi admin untuk informasi lebih lanjut.</p>
                  </div>
                </div>
              </div>
            </template>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-gray-50 p-4 rounded border">
              <div>
                <div class="text-xs text-gray-500">Nama Pelanggan</div>
                <div class="font-medium" x-text="customer.nama_pelanggan"></div>
              </div>
              <div>
                <div class="text-xs text-gray-500">No. Telepon</div>
                <div class="font-medium" x-text="customer.no_telepon || '-'"></div>
              </div>
              <div class="md:col-span-2">
                <div class="text-xs text-gray-500">Alamat</div>
                <div class="font-medium" x-text="customer.alamat || '-' "></div>
                <div class="text-sm text-gray-600 mt-1">
                  <span class="mr-4">Kelurahan: <b x-text="customer.kelurahan || '-'"></b></span>
                  <span>Padukuhan: <b x-text="customer.padukuhan || '-'"></b></span>
                </div>
              </div>
            </div>
          </div>
        </template>
      </div>

      <div class="space-y-4">
        <div class="flex items-center gap-3">
          <i class="fas fa-wrench text-green-600"></i>
          <h2 class="font-semibold text-gray-800">Informasi Instalasi SR</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-4 gap-6">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Nama Petugas SR</label>
            <input type="text" value="{{ auth()->user()->name ?? '-' }}" readonly
              class="w-full px-3 py-2 border rounded bg-gray-100 text-gray-700">
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Pemasangan <span
                class="text-red-500">*</span></label>
            <input type="date" x-model="tanggal" class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500"
              required>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Jenis Tapping</label>
            <select x-model="jenisTapping" class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500">
              <option value="">Pilih Jenis Tapping</option>
              @foreach($tappingOptions as $option)
                <option value="{{ $option }}">{{ $option }}</option>
              @endforeach
            </select>

            <template x-if="jenisTapping">
              <div class="mt-2 p-2 bg-gray-50 rounded border">
                <div class="text-xs text-gray-500 mb-1">Preview Jenis Tapping:</div>
                <div class="w-full h-20 bg-gray-200 rounded flex items-center justify-center">
                  <span class="text-xs text-gray-600" x-text="`Tapping ${jenisTapping}`"></span>
                </div>
                <div class="text-xs text-gray-500 mt-1">
                  Pastikan foto jenis tapping sesuai dengan pilihan ini
                </div>
              </div>
            </template>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">No Seri MGRT <span
                class="text-red-500">*</span></label>
            <input type="text" x-model="noSeriMgrt" maxlength="50"
              class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500"
              placeholder="Masukkan nomor seri MGRT" required>
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Merk/Brand MGRT</label>
            <input type="text" x-model="merkBrandMgrt" maxlength="50"
              class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500"
              placeholder="Masukkan merk/brand MGRT (opsional)">
          </div>

          <div class="md:col-span-3">
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
            <textarea x-model="notes" rows="3" class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500"
              placeholder="Catatan atau keterangan (opsional)"></textarea>
          </div>
        </div>
      </div>

      <div class="space-y-4">
        <x-isometric-editor module="sr" :reff-id="request('reff_id', old('reff_id_pelanggan', ''))" />
      </div>

      <div class="space-y-4">
        <div class="flex items-center gap-3">
          <i class="fas fa-clipboard-list text-orange-600"></i>
          <h2 class="font-semibold text-gray-800">Daftar Material SR</h2>
          <div class="px-3 py-1 bg-orange-100 text-orange-700 rounded-full text-xs font-medium">
            Otomatis dari Isometrik (Dapat Diedit)
          </div>
        </div>

        <div class="bg-gray-50 p-4 rounded border">
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach(['qty_tapping_saddle', 'qty_coupler_20mm', 'qty_elbow_90x20', 'qty_transition_fitting', 'qty_klem_pipa', 'qty_ball_valve_3_4', 'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service', 'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'qty_sealtape'] as $field)
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  {{ $materialLabels[$field] }} <span class="text-red-500">*</span>
                </label>
                <input type="number" x-model="material.{{ $field }}" min="0" max="100"
                  class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="0" required>
              </div>
            @endforeach

            @foreach(['panjang_pipa_pe_20mm_m', 'panjang_pondasi_tiang_sr_m', 'panjang_pipa_galvanize_3_4_m', 'panjang_casing_1_inch_m'] as $field)
              <div>
                <label class="block text-sm font-medium text-gray-700 mb-1">
                  {{ $materialLabels[$field] }} <span class="text-red-500">*</span>
                </label>
                <input type="number" x-model="material.{{ $field }}" step="0.01" min="0" max="1000"
                  class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="0.00" required>
              </div>
            @endforeach
          </div>
        </div>

        <div class="bg-orange-50 border border-orange-200 p-3 rounded text-sm">
          <div class="flex items-start">
            <i class="fas fa-info-circle text-orange-600 mr-2 mt-0.5"></i>
            <div>
              <p class="font-medium text-orange-800 mb-1">Catatan Material:</p>
              <ul class="text-orange-700 space-y-1">
                <li>• Semua field bertanda (*) merah wajib diisi</li>
                <li>• Material harus sesuai dengan gambar isometrik SR</li>
                <li>• Pastikan quantity sudah benar sebelum submit</li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <div class="space-y-4">
        <div class="flex items-center gap-3">
          <i class="fas fa-camera text-purple-600"></i>
          <h2 class="font-semibold text-gray-800">Upload Foto</h2>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          <template x-for="ph in photoDefs" :key="ph.field">
            <div
              class="border-2 border-dashed border-gray-300 rounded-lg p-4 bg-gray-50 hover:bg-gray-100 cursor-pointer min-h-[250px]"
              :class="dragStates[ph.field] ? 'border-blue-400 bg-blue-50 scale-105' : ''"
              @click="openFileDialog(ph.field)" @dragover.prevent="setDragging(ph.field, true)"
              @dragleave.prevent="setDragging(ph.field, false)" @drop.prevent="handleDrop($event, ph.field)">

              <!-- Hidden file input -->
              <input type="file" :id="`inp_${ph.field}`" :accept="acceptString(ph.accept)" class="hidden"
                :disabled="!customer || !reff" @change="handleFileSelect($event, ph.field)">

              <!-- Header -->
              <div class="mb-3">
                <h4 class="font-semibold text-gray-800" x-text="ph.label"></h4>
                <p class="text-xs text-gray-500" x-text="`Accept: ${acceptString(ph.accept)}`"></p>
                @include('components.geo-camera-button')
              </div>

              <!-- Preview (Image or PDF thumbnail) -->
              <template x-if="previews[ph.field]">
                <div class="relative">
                  <img :src="previews[ph.field]" :alt="ph.label"
                    class="w-full h-40 object-cover rounded border shadow-sm">
                  <template x-if="isPdf(ph.field)">
                    <span class="absolute bottom-2 left-2 bg-red-600 text-white text-xs px-2 py-1 rounded shadow z-10">
                      <i class="fas fa-file-pdf mr-1"></i>PDF
                    </span>
                  </template>
                  <button type="button" @click.stop="isPdf(ph.field) ? previewPdf(ph.field) : previewImage(ph.field)"
                    class="absolute top-2 right-2 bg-blue-500 text-white p-1 rounded text-xs hover:bg-blue-600">
                    <i class="fas fa-eye"></i>
                  </button>
                  <button type="button" @click.stop="clearPick(ph.field)"
                    class="absolute top-2 left-2 bg-red-500 text-white p-1 rounded text-xs hover:bg-red-600">
                    <i class="fas fa-trash"></i>
                  </button>
                </div>
              </template>

              <!-- Empty State -->
              <template x-if="!previews[ph.field]">
                <div class="flex flex-col items-center justify-center py-8 text-center">
                  <i class="fas fa-cloud-upload-alt text-3xl mb-3"
                    :class="dragStates[ph.field] ? 'text-blue-500 animate-bounce' : 'text-gray-400'"></i>
                  <p class="font-medium" :class="dragStates[ph.field] ? 'text-blue-600' : 'text-gray-600'">
                    <span x-show="!dragStates[ph.field]">Klik untuk upload</span>
                    <span x-show="dragStates[ph.field]">Lepaskan file di sini</span>
                  </p>
                  <p class="text-xs mt-1" :class="dragStates[ph.field] ? 'text-blue-400' : 'text-gray-400'">
                    <span x-show="!dragStates[ph.field]">Drag & drop juga didukung</span>
                    <span x-show="dragStates[ph.field]">File siap di-upload</span>
                  </p>

                  <div x-show="!customer || !reff" class="mt-3 text-xs text-red-500">
                    Isi Reference ID terlebih dahulu
                  </div>
                </div>
              </template>

              <!-- Status -->
              <div x-show="uploadStatuses[ph.field]" class="mt-2 text-xs p-2 bg-blue-100 rounded">
                <span x-text="uploadStatuses[ph.field]"></span>
              </div>
            </div>
          </template>
        </div>

        <div class="bg-blue-50 border border-blue-200 p-3 rounded text-sm">
          <div class="flex items-start">
            <i class="fas fa-info-circle text-blue-600 mr-2 mt-0.5"></i>
            <div>
              <p class="font-medium text-blue-800 mb-1">Catatan Upload:</p>
              <ul class="text-blue-700 space-y-1">
                <li>• Format: JPG/PNG/WEBP untuk foto, PDF untuk dokumen Isometrik</li>
                <li>• Maksimal 35 MB per file</li>
                <li>• Foto akan disimpan sebagai draft dan dianalisa AI saat proses approval</li>
                <li>• Pastikan foto sudah jelas dan sesuai dengan yang diminta</li>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <div class="flex justify-end gap-3 pt-2">
        <a href="javascript:void(0)" onclick="goBackWithPagination('{{ route('sr.index') }}')"
          class="px-4 py-2 bg-gray-100 rounded hover:bg-gray-200">
          <i class="fas fa-arrow-left mr-2"></i>Batal
        </a>
        <button type="submit"
          :disabled="submitting || !customer || !reff || !tanggal || !isMaterialComplete() || (customer && customer.status === 'batal')"
          class="px-4 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed">
          <template x-if="!submitting">
            <span><i class="fas fa-save mr-2"></i>Simpan</span>
          </template>
          <template x-if="submitting">
            <span><i class="fas fa-spinner fa-spin mr-2"></i>Menyimpan…</span>
          </template>
        </button>
      </div>

      <template x-if="!isMaterialComplete()">
        <div class="bg-amber-50 border border-amber-200 p-4 rounded">
          <div class="flex items-start">
            <i class="fas fa-exclamation-triangle text-amber-600 mr-2 mt-0.5"></i>
            <div class="text-amber-800">
              <p class="font-medium">Perhatian!</p>
              <div class="text-sm mt-1">
                <p>Data material belum lengkap. Pastikan semua field bertanda (*) sudah diisi.</p>
              </div>
            </div>
          </div>
        </div>
      </template>
    </form>

    <!-- Preview Modal -->
    <template x-teleport="body">
      <div x-show="showPreviewModal" x-transition:enter="transition ease-out duration-300"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-[9999] flex items-center justify-center bg-black bg-opacity-75"
        @click="closePreviewModal()" @keydown.escape.window="closePreviewModal()">

        <div class="max-w-5xl w-full max-h-full p-4 flex flex-col items-center" @click.stop>
          <div class="relative inline-block">
            <template x-if="!previewIsPdf">
              <img :src="previewImageSrc" :alt="previewImageLabel"
                class="max-w-full max-h-[80vh] object-contain rounded-lg shadow-2xl">
            </template>
            <template x-if="previewIsPdf">
              <iframe :src="previewPdfSrc" class="w-full rounded-lg shadow-2xl bg-white" style="height: 80vh;"></iframe>
            </template>

            <button type="button" @click="closePreviewModal()"
              class="absolute -top-3 -right-3 w-8 h-8 flex items-center justify-center bg-red-500 text-white rounded-full hover:bg-red-600 transition-all z-10 shadow-lg">
              <i class="fas fa-times text-sm"></i>
            </button>
          </div>

          <div class="text-center mt-4 text-white">
            <p class="text-lg font-medium" x-text="previewImageLabel"></p>
          </div>
        </div>
      </div>
    </template>
  </div>
@endsection

@push('scripts')
  <x-geo-camera />
  <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
  <script>
    if (typeof pdfjsLib !== 'undefined') {
      pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
    }
  </script>
  <script>
    function srCreate() {
      return {
        ...GeoCamera.alpineMixin(),
        photoDefs: @json($photoDefs),

        reff: @json(request('reff_id', old('reff_id_pelanggan', ''))),
        customer: null,
        reffMsg: '',
        tanggal: '',
        notes: '',
        jenisTapping: '',
        noSeriMgrt: '',
        merkBrandMgrt: '',

        material: {
          qty_tapping_saddle: '',
          qty_coupler_20mm: '',
          panjang_pipa_pe_20mm_m: '',
          qty_elbow_90x20: '',
          qty_transition_fitting: '',
          panjang_pondasi_tiang_sr_m: '',
          panjang_pipa_galvanize_3_4_m: '',
          qty_klem_pipa: '',
          qty_ball_valve_3_4: '',
          qty_double_nipple_3_4: '',
          qty_long_elbow_3_4: '',
          qty_regulator_service: '',
          qty_coupling_mgrt: '',
          qty_meter_gas_rumah_tangga: '',
          panjang_casing_1_inch_m: '',
          qty_sealtape: ''
        },

        pickedFiles: {},
        previews: {},
        pdfBlobUrls: {},
        isPdfMap: {},
        uploadStatuses: {},
        dragStates: {},

        submitting: false,

        init() {
          if (this.reff) this.findCustomer();
        },

        applyIsometricMaterials(detail) {
          if (!detail || detail.module !== 'sr' || !detail.materials) return;
          Object.entries(detail.materials).forEach(([key, val]) => {
            if (Object.prototype.hasOwnProperty.call(this.material, key)) {
              this.material[key] = val;
            }
          });
        },

        acceptString(list) {
          return Array.isArray(list) ? list.join(',') : (list || 'image/*');
        },

        isPdf(field) {
          return !!this.isPdfMap[field];
        },

        async generatePdfThumbnail(file, field) {
          try {
            if (typeof pdfjsLib === 'undefined') {
              this.previews[field] = 'pdf-placeholder';
              return;
            }
            const arrayBuffer = await file.arrayBuffer();
            const pdf = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
            const page = await pdf.getPage(1);
            const viewport = page.getViewport({ scale: 1.5 });
            const canvas = document.createElement('canvas');
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            const ctx = canvas.getContext('2d');
            await page.render({ canvasContext: ctx, viewport }).promise;
            this.previews[field] = canvas.toDataURL('image/png');
          } catch (e) {
            console.warn('PDF thumbnail generation failed:', e);
            this.previews[field] = 'pdf-placeholder';
          }
        },

        reffMsgClass() {
          if (!this.reffMsg) return 'text-gray-500';
          return this.customer ? 'text-green-600' : 'text-red-600';
        },

        calculateTotalItems() {
          const itemFields = ['qty_tapping_saddle', 'qty_coupler_20mm', 'qty_elbow_90x20', 'qty_transition_fitting', 'qty_klem_pipa', 'qty_ball_valve_3_4', 'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service', 'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'qty_sealtape'];
          const total = itemFields.reduce((sum, field) => {
            return sum + (Number(this.material[field]) || 0);
          }, 0);
          return total + ' pcs';
        },

        calculateTotalLengths() {
          const lengthFields = ['panjang_pipa_pe_20mm_m', 'panjang_pondasi_tiang_sr_m', 'panjang_pipa_galvanize_3_4_m', 'panjang_casing_1_inch_m'];
          const total = lengthFields.reduce((sum, field) => {
            return sum + (Number(this.material[field]) || 0);
          }, 0);
          return total.toFixed(2) + ' meter';
        },

        isMaterialComplete() {
          const required = Object.keys(this.material);
          for (const field of required) {
            const value = this.material[field];
            if (field.includes('panjang_')) {
              if (value === '' || value === null || Number(value) < 0) return false;
            } else {
              if (value === '' || value === null || Number(value) < 0) return false;
            }
          }
          return true;
        },

        clearPick(field) {
          if (this.pdfBlobUrls[field]) {
            URL.revokeObjectURL(this.pdfBlobUrls[field]);
            delete this.pdfBlobUrls[field];
          }
          this.pickedFiles[field] = null;
          this.previews[field] = null;
          this.isPdfMap[field] = false;
          this.uploadStatuses[field] = '';
          document.getElementById(`inp_${field}`).value = '';
        },

        // Preview modal state
        showPreviewModal: false,
        previewImageSrc: '',
        previewImageLabel: '',
        previewIsPdf: false,
        previewPdfSrc: '',

        previewImage(field) {
          if (this.previews[field] && !this.isPdf(field)) {
            this.previewImageSrc = this.previews[field];
            this.previewImageLabel = this.photoDefs.find(p => p.field === field)?.label || field;
            this.previewIsPdf = false;
            this.showPreviewModal = true;
            document.body.style.overflow = 'hidden';
          }
        },

        closePreviewModal() {
          this.showPreviewModal = false;
          this.previewIsPdf = false;
          this.previewPdfSrc = '';
          document.body.style.overflow = '';
        },

        // Drag & Drop functions
        setDragging(field, state) {
          this.dragStates[field] = state;
        },

        getDragClass(field) {
          if (!this.customer || !this.reff) {
            return 'border-gray-200 bg-gray-50 cursor-not-allowed';
          }

          if (this.dragStates[field]) {
            return 'border-blue-400 bg-blue-50 shadow-lg scale-105';
          }

          if (this.previews[field]) {
            return 'border-green-300 bg-green-50';
          }

          return 'border-gray-300 hover:border-gray-400 cursor-pointer';
        },

        openFileDialog(field) {
          if (!this.customer || !this.reff) return;
          document.getElementById(`inp_${field}`).click();
        },

        handleDrop(event, field) {
          this.setDragging(field, false);

          if (!this.customer || !this.reff) return;

          const files = event.dataTransfer.files;
          if (files.length > 0) {
            this.processFile(files[0], field);
          }
        },

        previewPdf(field) {
          if (this.previews[field]) {
            this.previewImageSrc = this.previews[field];
            this.previewImageLabel = this.photoDefs.find(p => p.field === field)?.label || field;
            this.previewIsPdf = false;
            this.showPreviewModal = true;
            document.body.style.overflow = 'hidden';
          }
        },

        formatFileSize(bytes) {
          if (!bytes || bytes === 0) return '0 Bytes';
          const k = 1024;
          const sizes = ['Bytes', 'KB', 'MB', 'GB'];
          const i = Math.floor(Math.log(bytes) / Math.log(k));
          return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
        },

        getStatusClass(field) {
          const status = this.uploadStatuses[field] || '';
          if (status.includes('✓') || status.includes('berhasil')) {
            return 'text-green-600';
          }
          if (status.includes('✗') || status.includes('gagal')) {
            return 'text-red-600';
          }
          if (status.includes('siap')) {
            return 'text-blue-600';
          }
          return 'text-gray-600';
        },

        handleFileSelect(event, field) {
          const file = event.target.files?.[0];
          if (file) {
            this.processFile(file, field);
          }
        },

        processFile(file, field) {
          // Get accepted types for this field
          const photoDef = this.photoDefs.find(p => p.field === field);
          const acceptedTypes = photoDef?.accept || ['image/*'];

          // Validate file type
          const isValidType = acceptedTypes.some(type => {
            if (type === 'image/*') return file.type.startsWith('image/');
            if (type === 'application/pdf') return file.type === 'application/pdf';
            return file.type === type;
          });

          if (!isValidType) {
            alert(`File type tidak didukung. Hanya menerima: ${acceptedTypes.join(', ')}`);
            return;
          }

          // Validate file size (35MB = 35 * 1024 * 1024)
          const maxSizeBytes = 35 * 1024 * 1024;
          if (file.size > maxSizeBytes) {
            alert('File terlalu besar. Maksimal 35MB.');
            return;
          }

          // Check if customer is selected
          if (!this.customer || !this.reff) {
            alert('Silakan isi Reference ID dan cari customer terlebih dahulu sebelum upload foto.');
            document.getElementById(`inp_${field}`).value = '';
            return;
          }

          this.pickedFiles[field] = file;
          this.isPdfMap[field] = file.type === 'application/pdf';

          // Create preview for images
          if (!this.isPdfMap[field]) {
            const reader = new FileReader();
            reader.onload = (e) => {
              this.previews[field] = e.target.result;
            };
            reader.readAsDataURL(file);
          } else {
            if (this.pdfBlobUrls[field]) URL.revokeObjectURL(this.pdfBlobUrls[field]);
            this.pdfBlobUrls[field] = URL.createObjectURL(file);
            this.generatePdfThumbnail(file, field);
          }

          this.uploadStatuses[field] = 'File siap untuk diupload';
        },

        async findCustomer() {
          this.customer = null;
          this.reffMsg = '';
          const v = (this.reff || '').trim().toUpperCase();
          if (!v) {
            this.reffMsg = 'Masukkan Reference ID terlebih dahulu.';
            return;
          }

          try {
            const url = @json(route('customers.validate-reff', ['reffId' => '___'])).replace('___', encodeURIComponent(v));
            const res = await fetch(url, {
              headers: { 'Accept': 'application/json' }
            });
            const json = await res.json().catch(() => ({}));

            const ok = (json && (json.success === true || json.valid === true || json.exists === true));
            if (res.ok && ok && json.data && json.data.status === 'pending') {
              // Belum divalidasi: SK/SR/Gas In tidak boleh dibuat dulu
              this.customer = null;
              this.reffMsg = 'Pelanggan belum divalidasi. Minta Admin/Super Admin memvalidasi pelanggan ini terlebih dahulu.';
            } else if (res.ok && ok && json.data) {
              this.customer = json.data;
              this.reff = json.data.reff_id_pelanggan || v;
              this.reffMsg = 'Pelanggan ditemukan.';
              window.dispatchEvent(new CustomEvent('isometric-set-reff', {
                detail: { module: 'sr', reffId: this.reff }
              }));
            } else {
              this.customer = null;
              this.reffMsg = 'Pelanggan tidak ditemukan.';
              window.dispatchEvent(new CustomEvent('isometric-set-reff', {
                detail: { module: 'sr', reffId: '' }
              }));
            }
          } catch (e) {
            this.customer = null;
            this.reffMsg = 'Gagal memeriksa Reference ID.';
          }
        },

        onPick(field, e) {
          const file = e.target.files?.[0];
          if (!file) return;

          if (!this.customer || !this.reff) {
            alert('Silakan isi Reference ID dan cari customer terlebih dahulu sebelum upload foto.');
            e.target.value = '';
            return;
          }

          this.pickedFiles[field] = file;
          this.isPdfMap[field] = (file.type === 'application/pdf');

          if (!this.isPdfMap[field]) {
            const reader = new FileReader();
            reader.onload = () => this.previews[field] = reader.result;
            reader.readAsDataURL(file);
          } else {
            if (this.pdfBlobUrls[field]) URL.revokeObjectURL(this.pdfBlobUrls[field]);
            this.pdfBlobUrls[field] = URL.createObjectURL(file);
            this.generatePdfThumbnail(file, field);
          }

          this.uploadStatuses[field] = 'File siap untuk diupload';
        },

        async onSubmit() {
          if (this.submitting) return;
          if (!this.customer || !this.reff || !this.tanggal) {
            alert('Silakan lengkapi data customer dan tanggal pemasangan.');
            return;
          }
          if (this.customer && this.customer.status === 'batal') {
            alert('Customer dengan status "batal" tidak dapat melanjutkan ke modul SR.');
            return;
          }
          if (!this.isMaterialComplete()) {
            alert('Data material belum lengkap. Pastikan semua field bertanda (*) sudah diisi.');
            return;
          }

          this.submitting = true;

          try {
            const formData = new FormData();
            formData.append('_token', document.querySelector('input[name=_token]').value);
            formData.append('reff_id_pelanggan', this.reff);
            formData.append('tanggal_pemasangan', this.tanggal);
            if (this.notes) formData.append('notes', this.notes);
            if (this.jenisTapping) formData.append('jenis_tapping', this.jenisTapping);
            if (this.noSeriMgrt) formData.append('no_seri_mgrt', this.noSeriMgrt);
            if (this.merkBrandMgrt) formData.append('merk_brand_mgrt', this.merkBrandMgrt);

            Object.keys(this.material).forEach(key => {
              const value = this.material[key];
              if (value !== '' && value !== null) {
                formData.append(key, value);
              }
            });

            const response = await fetch(@json(route('sr.store')), {
              method: 'POST',
              headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
              },
              body: formData
            });

            const result = await response.json().catch(() => ({}));

            if (!response.ok || !result.success) {
              let msg = result.message || 'Gagal menyimpan SR';
              if (result.errors) {
                const errorDetails = Object.values(result.errors).flat().join('\n');
                msg += ':\n' + errorDetails;
              }
              throw new Error(msg);
            }

            const srId = result.data?.id;
            if (!srId) {
              throw new Error('SR berhasil dibuat tapi ID tidak ditemukan');
            }

            await this.uploadAllPhotos(srId);

            window.showToast?.('SR berhasil dibuat dan foto diupload!', 'success');
            window.location.href = @json(route('sr.show', ['sr' => '__ID__'])).replace('__ID__', srId);

          } catch (error) {
            console.error('Submit error:', error);
            alert('Gagal menyimpan SR: ' + (error.message || 'Unknown error'));
          } finally {
            this.submitting = false;
          }
        },

        async uploadAllPhotos(srId) {
          const urlTpl = @json(route('sr.photos.upload-draft', ['sr' => '__ID__']));
          const url = urlTpl.replace('__ID__', srId);

          for (const def of this.photoDefs) {
            const file = this.pickedFiles[def.field];
            if (!file) continue;

            const fd = new FormData();
            fd.append('_token', document.querySelector('input[name=_token]').value);
            fd.append('slot_type', def.field);
            fd.append('file', file);

            try {
              // Add timeout handling
              const controller = new AbortController();
              const timeoutId = setTimeout(() => controller.abort(), 120000); // 2 minutes timeout

              const res = await fetch(url, {
                method: 'POST',
                headers: {
                  'Accept': 'application/json',
                  'X-Requested-With': 'XMLHttpRequest'
                },
                body: fd,
                signal: controller.signal
              });

              clearTimeout(timeoutId);

              const j = await res.json().catch(() => ({}));
              if (!res.ok || !(j && (j.success === true || j.photo_id))) {
                throw new Error(j?.message || 'Gagal upload');
              }

              this.uploadStatuses[def.field] = '✓ Uploaded';

            } catch (e) {
              console.error('Upload gagal', def.field, e);
              this.uploadStatuses[def.field] = '✗ Upload gagal';
            }
          }
        }
      }
    }

    // Function to go back with pagination state
    function goBackWithPagination(baseRoute) {
      const storageKey = 'sr_pagination_state';
      const savedState = localStorage.getItem(storageKey);

      if (savedState) {
        try {
          const state = JSON.parse(savedState);
          // Check if state is recent (within 10 minutes)
          if (Date.now() - state.timestamp < 600000) {
            const url = new URL(baseRoute, window.location.origin);

            // Add pagination and search parameters
            if (state.page && state.page !== '1') {
              url.searchParams.set('page', state.page);
            }

            if (state.search) {
              const savedParams = new URLSearchParams(state.search);
              for (const [key, value] of savedParams) {
                if (key !== 'page') {
                  url.searchParams.set(key, value);
                }
              }
            }

            window.location.href = url.href;
            return;
          }
        } catch (e) {
          console.log('Error parsing pagination state:', e);
        }
      }

      // Fallback to base route if no valid state
      window.location.href = baseRoute;
    }

    // Drag & Drop Upload Component
  </script>


  <!-- CSS for Drag & Drop -->
  <style>
    .drag-drop-container {
      background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
    }

    .drag-drop-container:hover:not(.cursor-not-allowed) {
      background: linear-gradient(135deg, #f1f5f9 0%, #e2e8f0 100%);
    }

    .drag-drop-container.border-blue-400 {
      background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }

    .drag-drop-container.border-green-300 {
      background: linear-gradient(135deg, #dcfce7 0%, #bbf7d0 100%);
    }

    .preview-area img {
      transition: transform 0.3s ease;
    }

    .preview-area .group:hover img {
      transform: scale(1.02);
    }

    .drag-drop-container {
      transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
    }
  </style>
@endpush