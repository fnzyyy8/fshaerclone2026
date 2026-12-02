@extends('layouts.app')

@section('title', 'Edit SK - JARS')

@section('content')
  @php
    $cfgSlots = (array) (config('aergas_photos.modules.SK.slots') ?? []);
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
  @endphp

  <div class="space-y-6" x-data="skEdit()" x-init="init()"
       @isometric-bom-updated.window="applyIsometricMaterials($event.detail)">
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-800">Edit SK</h1>
        <p class="text-gray-600 mt-1">Reff ID: <b>{{ $sk->reff_id_pelanggan }}</b></p>
      </div>
      <div class="flex gap-2">
        <a href="{{ route('sk.show', $sk->id) }}"
          class="px-4 py-2 bg-gray-100 text-gray-700 rounded hover:bg-gray-200">Detail</a>
        <a href="javascript:void(0)" onclick="goBackWithPagination('{{ route('sk.index') }}')"
          class="px-4 py-2 bg-gray-100 text-gray-700 rounded hover:bg-gray-200">Kembali</a>
      </div>
    </div>

    <div class="bg-white rounded-xl card-shadow border border-gray-100 p-4 sm:p-5">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div class="flex flex-col">
          <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1.5 flex items-center gap-1.5">
            <i class="fas fa-user-edit text-aergas-orange text-[11px]"></i>
            <span>Created By</span>
          </label>
          <select x-model="createdBy" @if(!empty($materialEditLock['locked'])) disabled @endif
            class="h-10 w-full px-3 rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-800 focus:ring-2 focus:ring-aergas-orange focus:border-aergas-orange disabled:bg-gray-100 disabled:text-gray-500 transition-colors">
            <option value="">Pilih User</option>
            @foreach(\App\Models\User::orderBy('name')->get() as $user)
              <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="flex flex-col">
          <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1.5 flex items-center gap-1.5">
            <i class="fas fa-calendar-alt text-blue-500 text-[11px]"></i>
            <span>Tanggal Instalasi</span>
          </label>
          <div class="h-10 px-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center text-sm font-semibold text-gray-800">
            {{ $sk->tanggal_instalasi ? $sk->tanggal_instalasi->format('d/m/Y') : '-' }}
          </div>
        </div>

        <div class="flex flex-col sm:col-span-2 lg:col-span-1">
          <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1.5 flex items-center gap-1.5">
            <i class="fas fa-flag text-emerald-500 text-[11px]"></i>
            <span>Status</span>
          </label>
          <div class="h-10 px-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center">
            @php $st = (string) ($sk->module_status ?? $sk->status ?? 'draft'); @endphp
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border
                  @class([
                    'bg-slate-100 text-slate-700 border-slate-300' => $st === 'draft',
                    'bg-blue-50 text-blue-700 border-blue-200' => in_array($st, ['ready_for_tracer', 'tracer_review', 'ai_validation'], true),
                    'bg-yellow-50 text-yellow-700 border-yellow-200' => $st === 'scheduled',
                    'bg-purple-50 text-purple-700 border-purple-200' => in_array($st, ['tracer_approved', 'cgp_review'], true),
                    'bg-amber-50 text-amber-700 border-amber-200' => $st === 'cgp_approved',
                    'bg-red-50 text-red-700 border-red-200' => str_contains($st, 'rejected'),
                    'bg-emerald-50 text-emerald-700 border-emerald-200' => $st === 'completed',
                  ])
                ">{{ strtoupper(str_replace('_', ' ', $st)) }}</span>
          </div>
        </div>
      </div>
    </div>

    <x-isometric-editor
      module="sk"
      :reff-id="$sk->reff_id_pelanggan"
      :initial-drawing="$isometricDrawing ?? null"
      :locked="$isoEditLock['locked'] ?? false"
      :lock-reason="$isoEditLock['message'] ?? ''" />

    <form @submit.prevent="updateMaterial" class="bg-white rounded-xl card-shadow p-6 space-y-4">
      <div class="flex flex-wrap items-center gap-3">
        <i class="fas fa-clipboard-list text-orange-600"></i>
        <h2 class="font-semibold text-gray-800">Edit Material SK</h2>
        @if(!empty($materialEditLock['locked']))
          <div class="px-3 py-1 bg-red-100 text-red-700 rounded-full text-xs font-semibold">
            <i class="fas fa-lock mr-1"></i>Terkunci (Sudah TTD)
          </div>
        @else
          <div class="px-3 py-1 bg-orange-100 text-orange-700 rounded-full text-xs font-medium">
            Otomatis dari Isometrik (Dapat Diedit)
          </div>
        @endif
      </div>

      @if(!empty($materialEditLock['locked']))
        <div class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-xs flex items-start gap-2.5">
          <i class="fas fa-lock text-red-600 mt-0.5"></i>
          <div>
            <div class="font-semibold">Update Material SK Terkunci</div>
            <p class="mt-0.5">{{ $materialEditLock['message'] }}</p>
          </div>
        </div>
      @endif

      @php
        $materialLabels = [
          'panjang_pipa_gl_medium_m' => 'Panjang Pipa 1/2" GL Medium (meter)',
          'qty_elbow_1_2_galvanis' => 'Elbow 1/2" Galvanis (Pcs)',
          'qty_sockdraft_galvanis_1_2' => 'SockDraft Galvanis Dia 1/2" (Pcs)',
          'qty_ball_valve_1_2' => 'Ball Valve 1/2" (Pcs)',
          'qty_nipel_selang_1_2' => 'Nipel Selang 1/2" (Pcs)',
          'qty_elbow_reduce_3_4_1_2' => 'Elbow Reduce 3/4" x 1/2" (Pcs)',
          'qty_long_elbow_3_4_male_female' => 'Long Elbow 3/4" Male Female (Pcs)',
          'qty_klem_pipa_1_2' => 'Klem Pipa 1/2" (Pcs)',
          'qty_double_nipple_1_2' => 'Double Nipple 1/2" (Pcs)',
          'qty_seal_tape' => 'Seal Tape (Pcs)',
          'qty_tee_1_2' => 'Tee 1/2" (Pcs)',
        ];
      @endphp

      <fieldset @if(!empty($materialEditLock['locked'])) disabled @endif class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4 disabled:opacity-65">
        <div class="lg:col-span-3 mb-4">
          <label class="block text-sm font-medium text-gray-700 mb-1">
            Tanggal Instalasi <span class="text-red-500">*</span>
          </label>
          <input type="date" x-model="material.tanggal_instalasi"
            class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" required>
        </div>

        <div class="lg:col-span-3">
          <label class="block text-sm font-medium text-gray-700 mb-1">
            {{ $materialLabels['panjang_pipa_gl_medium_m'] }} <span class="text-red-500">*</span>
          </label>
          <input type="number" x-model="material.panjang_pipa_gl_medium_m" step="0.01" min="0" max="1000"
            class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="0.00" required>
        </div>

        @foreach(['qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2', 'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2', 'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2', 'qty_seal_tape'] as $field)
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">
              {{ $materialLabels[$field] }} <span class="text-red-500">*</span>
            </label>
            <input type="number" x-model="material.{{ $field }}" min="0" max="100"
              class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="0" required>
          </div>
        @endforeach

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">
            {{ $materialLabels['qty_tee_1_2'] }}
          </label>
          <input type="number" x-model="material.qty_tee_1_2" min="0" max="100"
            class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="0">
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">
            Jumlah Tungku Kompor <span class="text-gray-400 font-normal">(opsional)</span>
          </label>
          <input type="number" x-model="material.jumlah_tungku" min="1" max="10"
            class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" placeholder="contoh: 2">
          <p class="text-xs text-gray-500 mt-1">Dicetak di tabel Kebutuhan Konversi Peralatan Gas pada BA SK.</p>
        </div>
      </fieldset>

      <div class="flex justify-end gap-3 pt-4">
        <button type="submit" :disabled="updating || materialLocked || !isMaterialComplete()"
          class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
          <span x-show="!updating"><i class="fas" :class="materialLocked ? 'fa-lock mr-2' : 'fa-save mr-2'"></i><span x-text="materialLocked ? 'Terkunci (Sudah TTD)' : 'Update Material'"></span></span>
          <span x-show="updating"><i class="fas fa-spinner fa-spin mr-2"></i>Updating...</span>
        </button>
      </div>

      <div class="bg-orange-50 border border-orange-200 p-3 rounded text-sm">
        <div class="flex items-start">
          <i class="fas fa-info-circle text-orange-600 mr-2 mt-0.5"></i>
          <div>
            <p class="font-medium text-orange-800 mb-1">Catatan Material:</p>
            <ul class="text-orange-700 space-y-1">
              <li>• Semua field bertanda (*) merah wajib diisi</li>
              <li>• Field Tee 1/2" bersifat opsional</li>
              <li>• Material harus sesuai dengan gambar isometrik SK</li>
              <li>• Hanya bisa edit saat status DRAFT</li>
            </ul>
          </div>
        </div>
      </div>
    </form>

    <div class="bg-white rounded-xl card-shadow p-6 space-y-4">
      <div class="flex items-center gap-3">
        <i class="fas fa-camera text-purple-600"></i>
        <h2 class="font-semibold text-gray-800">Upload / Re-upload Foto</h2>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
        @foreach ($photoDefs as $ph)
          <div class="border rounded-lg p-4" x-data="slotUploader('{{ $ph['field'] }}')">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ $ph['label'] }}</label>

            <template x-if="!preview">
              @include('components.existing-photo', ['photo' => $sk->photoApprovals->firstWhere('photo_field_name', $ph['field']), 'label' => $ph['label']])
            </template>
            <template x-if="preview">
              <div class="relative">
                <img :src="preview" class="h-32 w-full object-cover rounded">
                <template x-if="isPdf">
                  <span class="absolute bottom-2 left-2 bg-red-600 text-white text-xs px-2 py-1 rounded shadow z-10">
                    <i class="fas fa-file-pdf mr-1"></i>PDF
                  </span>
                </template>
                <button type="button" @click.stop="openPreview()"
                  class="absolute top-1 right-1 bg-blue-500 text-white p-1 rounded text-xs hover:bg-blue-600"
                  title="Preview">
                  <i class="fas fa-eye"></i>
                </button>
              </div>
            </template>

            <div class="flex items-center gap-2 mt-3">
              <input class="hidden" type="file" :id="`file_${@js($ph['field'])}`"
                accept="{{ implode(',', (array) $ph['accept']) }}" @change="onPick($event)">
              <label :for="`file_${@js($ph['field'])}`"
                class="px-3 py-2 bg-gray-100 hover:bg-gray-200 rounded cursor-pointer text-sm">
                <i class="fas fa-folder-open mr-1"></i>Pilih
              </label>

              @if (preg_match('/\bfoto\b/i', $ph['label']) && !preg_match('/\bscan\b/i', $ph['label']))
                <button type="button" @click="takePhoto(@js($ph['label']))" :disabled="uploading"
                  class="px-3 py-2 bg-purple-600 text-white rounded hover:bg-purple-700 disabled:opacity-50 text-sm">
                  <i class="fas fa-camera mr-1"></i>Kamera
                </button>
              @endif

              <button type="button" @click="clearPick" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 rounded text-sm">
                <i class="fas fa-trash mr-1"></i>Hapus
              </button>

              <button type="button" @click="upload" :disabled="!file || uploading"
                class="px-3 py-2 bg-blue-600 text-white rounded hover:bg-blue-700 disabled:opacity-50 text-sm">
                <span x-show="!uploading"><i class="fas fa-upload mr-1"></i>Upload</span>
                <span x-show="uploading"><i class="fas fa-spinner fa-spin mr-1"></i>Uploading…</span>
              </button>
            </div>

            <div class="text-xs mt-2" :class="statusMsg?.includes('✓') ? 'text-green-600' :
                                  statusMsg?.includes('✗') ? 'text-red-600' : 'text-gray-500'" x-text="statusMsg"></div>
          </div>
        @endforeach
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

    <!-- Preview Modal -->
    <template x-teleport="body">
      <div x-show="$store.previewModal.show" x-transition:enter="transition ease-out duration-200"
        x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
        x-transition:leave="transition ease-in duration-200" x-transition:leave-start="opacity-100"
        x-transition:leave-end="opacity-0"
        class="fixed inset-0 z-[9999] flex items-center justify-center bg-black bg-opacity-75"
        @click="$store.previewModal.close()" @keydown.escape.window="$store.previewModal.close()">

        <div class="max-w-5xl w-full max-h-full p-4 flex flex-col items-center" @click.stop>
          <div class="relative inline-block">
            <img :src="$store.previewModal.src" :alt="$store.previewModal.label"
              class="max-w-full max-h-[80vh] object-contain rounded-lg shadow-2xl">

            <button type="button" @click="$store.previewModal.close()"
              class="absolute -top-3 -right-3 w-8 h-8 flex items-center justify-center bg-red-500 text-white rounded-full hover:bg-red-600 transition-all z-10 shadow-lg">
              <i class="fas fa-times text-sm"></i>
            </button>
          </div>

          <div class="text-center mt-4 text-white">
            <p class="text-lg font-medium" x-text="$store.previewModal.label"></p>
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
    // Preview modal store
    document.addEventListener('alpine:init', () => {
      Alpine.store('previewModal', {
        show: false,
        src: '',
        label: '',
        open(src, label) {
          this.src = src;
          this.label = label;
          this.show = true;
          document.body.style.overflow = 'hidden';
        },
        close() {
          this.show = false;
          document.body.style.overflow = '';
        }
      });
    });
    function skEdit() {
      return {
        createdBy: @json($sk->created_by ?? ''),
        material: {
          tanggal_instalasi: @json($sk->tanggal_instalasi ? $sk->tanggal_instalasi->format('Y-m-d') : ''),
          panjang_pipa_gl_medium_m: @json($sk->panjang_pipa_gl_medium_m ?? ''),
          qty_elbow_1_2_galvanis: @json($sk->qty_elbow_1_2_galvanis ?? ''),
          qty_sockdraft_galvanis_1_2: @json($sk->qty_sockdraft_galvanis_1_2 ?? ''),
          qty_ball_valve_1_2: @json($sk->qty_ball_valve_1_2 ?? ''),
          qty_nipel_selang_1_2: @json($sk->qty_nipel_selang_1_2 ?? ''),
          qty_elbow_reduce_3_4_1_2: @json($sk->qty_elbow_reduce_3_4_1_2 ?? ''),
          qty_long_elbow_3_4_male_female: @json($sk->qty_long_elbow_3_4_male_female ?? ''),
          qty_klem_pipa_1_2: @json($sk->qty_klem_pipa_1_2 ?? ''),
          qty_double_nipple_1_2: @json($sk->qty_double_nipple_1_2 ?? ''),
          qty_seal_tape: @json($sk->qty_seal_tape ?? ''),
          qty_tee_1_2: @json($sk->qty_tee_1_2 ?? ''),
          jumlah_tungku: @json($sk->jumlah_tungku ?? '')
        },
        updating: false,
        materialLocked: @json(!empty($materialEditLock['locked'])),

        init() { },

        applyIsometricMaterials(detail) {
          if (this.materialLocked) return;
          if (!detail || detail.module !== 'sk' || !detail.materials) return;
          Object.entries(detail.materials).forEach(([key, val]) => {
            if (Object.prototype.hasOwnProperty.call(this.material, key)) {
              this.material[key] = val;
            }
          });
        },

        calculateTotalFitting() {
          const values = Object.values(this.material);
          const total = values.reduce((sum, val) => {
            const num = Number(val) || 0;
            return sum + num;
          }, 0);
          return total - (Number(this.material.panjang_pipa_gl_medium_m) || 0);
        },

        isMaterialComplete() {
          const required = [
            'panjang_pipa_gl_medium_m',
            'qty_elbow_1_2_galvanis',
            'qty_sockdraft_galvanis_1_2',
            'qty_ball_valve_1_2',
            'qty_nipel_selang_1_2',
            'qty_elbow_reduce_3_4_1_2',
            'qty_long_elbow_3_4_male_female',
            'qty_klem_pipa_1_2',
            'qty_double_nipple_1_2',
            'qty_seal_tape'
          ];

          for (const field of required) {
            const value = this.material[field];
            if (field === 'panjang_pipa_gl_medium_m') {
              if (!value || Number(value) <= 0) return false;
            } else {
              if (value === '' || value === null || Number(value) < 0) return false;
            }
          }
          return true;
        },

        async updateMaterial() {
          if (this.updating || !this.isMaterialComplete()) return;

          this.updating = true;

          try {
            const formData = new FormData();
            formData.append('_token', @json(csrf_token()));
            formData.append('_method', 'PUT');

            Object.keys(this.material).forEach(key => {
              const value = this.material[key];
              if (value !== '' && value !== null) {
                formData.append(key, value);
              } else if (['qty_tee_1_2', 'jumlah_tungku'].includes(key)) {
                // Optional fields: send empty so a cleared value is saved as empty
                formData.append(key, '');
              }
            });
            if (this.createdBy) formData.append('created_by', this.createdBy);

            const response = await fetch(@json(route('sk.update', $sk->id)), {
              method: 'POST',
              headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
              },
              body: formData
            });

            const result = await response.json().catch(() => ({}));

            if (!response.ok || !result.success) {
              throw new Error(result.message || 'Gagal update material');
            }

            window.showToast?.('Material berhasil diupdate!', 'success');

          } catch (error) {
            console.error('Update error:', error);
            window.showToast?.(error.message || 'Gagal update material', 'error');
          } finally {
            this.updating = false;
          }
        }
      }
    }

    function slotUploader(slot) {
      return {
        // Take a watermarked photo (GeoCamera) and treat it like a picked file
        async takePhoto(label) {
          const file = await GeoCamera.capture({ title: label, fileBase: slot });
          if (file) this.onPick({ target: { files: [file] } });
        },

        file: null,
        preview: null,
        isPdf: false,
        pdfBlobUrl: null,
        uploading: false,
        statusMsg: '',

        onPick(e) {
          const f = e.target.files?.[0];
          if (!f) return;

          this.file = f;
          this.isPdf = (f.type === 'application/pdf');
          this.statusMsg = '';

          if (!this.isPdf) {
            const r = new FileReader();
            r.onload = () => this.preview = r.result;
            r.readAsDataURL(f);
          } else {
            if (this.pdfBlobUrl) URL.revokeObjectURL(this.pdfBlobUrl);
            this.pdfBlobUrl = URL.createObjectURL(f);
            this.generatePdfThumbnail(f);
          }

          this.statusMsg = 'File siap untuk diupload';
        },

        async generatePdfThumbnail(file) {
          try {
            if (typeof pdfjsLib === 'undefined') {
              this.preview = 'pdf-placeholder';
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
            this.preview = canvas.toDataURL('image/png');
          } catch (e) {
            console.warn('PDF thumbnail generation failed:', e);
            this.preview = 'pdf-placeholder';
          }
        },

        openPreview() {
          if (this.preview) {
            Alpine.store('previewModal').open(this.preview, slot);
          }
        },

        clearPick() {
          if (this.pdfBlobUrl) {
            URL.revokeObjectURL(this.pdfBlobUrl);
            this.pdfBlobUrl = null;
          }
          this.file = null;
          this.preview = null;
          this.isPdf = false;
          this.statusMsg = '';
          document.getElementById(`file_${slot}`).value = '';
        },

        async upload() {
          if (!this.file) {
            console.error('No file selected for upload');
            return;
          }

          this.uploading = true;

          try {
            const url = @json(route('sk.photos.upload-draft', ['sk' => $sk->id]));
            const fd = new FormData();
            fd.append('_token', @json(csrf_token()));
            fd.append('slot_type', slot);
            fd.append('file', this.file);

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

            this.statusMsg = '✓ Upload berhasil';
            window.showToast?.('Upload berhasil tersimpan sebagai draft.', 'success');

          } catch (e) {
            console.error(e);
            this.statusMsg = '✗ Upload gagal';
            window.showToast?.(e.message || 'Upload gagal', 'error');
          } finally {
            this.uploading = false;
          }
        }
      }
    }

    // Function to go back with pagination state
    function goBackWithPagination(baseRoute) {
      const storageKey = 'sk_pagination_state';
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
  </script>
@endpush