@extends('layouts.app')

@section('title', 'Edit Gas In - JARS')

@section('content')
  @php
    $cfgSlots = (array) (config('aergas_photos.modules.GAS_IN.slots') ?? []);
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
        ['field' => 'foto_bubble_test', 'label' => 'Foto Bubble Test (Uji Kebocoran)', 'accept' => ['image/*']],
        ['field' => 'foto_regulator', 'label' => 'Foto Regulator Service', 'accept' => ['image/*']],
        ['field' => 'foto_kompor_menyala', 'label' => 'Foto Kompor Menyala', 'accept' => ['image/*']],
      ];
    }
  @endphp

  <div class="space-y-6" x-data="gasInEdit()" x-init="init()">
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-3xl font-bold text-gray-800">Edit Gas In</h1>
        <p class="text-gray-600 mt-1">Reff ID: <b>{{ $gasIn->reff_id_pelanggan }}</b></p>
      </div>
      <div class="flex gap-2">
        <a href="{{ route('gas-in.show', $gasIn->id) }}"
          class="px-4 py-2 bg-gray-100 text-gray-700 rounded hover:bg-gray-200">Detail</a>
        <a href="javascript:void(0)" onclick="goBackWithPagination('{{ route('gas-in.index') }}')"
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
          <select x-model="createdBy"
            class="h-10 w-full px-3 rounded-lg border border-gray-300 bg-white text-sm font-medium text-gray-800 focus:ring-2 focus:ring-aergas-orange focus:border-aergas-orange transition-colors">
            <option value="">Pilih User</option>
            @foreach(\App\Models\User::orderBy('name')->get() as $user)
              <option value="{{ $user->id }}">{{ $user->name }}</option>
            @endforeach
          </select>
        </div>

        <div class="flex flex-col">
          <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1.5 flex items-center gap-1.5">
            <i class="fas fa-calendar-alt text-blue-500 text-[11px]"></i>
            <span>Tanggal Gas In</span>
          </label>
          <div class="h-10 px-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center text-sm font-semibold text-gray-800">
            {{ $gasIn->tanggal_gas_in ? $gasIn->tanggal_gas_in->format('d/m/Y') : '-' }}
          </div>
        </div>

        <div class="flex flex-col sm:col-span-2 lg:col-span-1">
          <label class="text-xs font-semibold uppercase tracking-wide text-gray-500 mb-1.5 flex items-center gap-1.5">
            <i class="fas fa-flag text-emerald-500 text-[11px]"></i>
            <span>Status</span>
          </label>
          <div class="h-10 px-3 rounded-lg bg-slate-50 border border-slate-200 flex items-center">
            @php $st = (string) ($gasIn->module_status ?? $gasIn->status ?? 'draft'); @endphp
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

    <form @submit.prevent="updateInfo" class="bg-white rounded-xl card-shadow p-6 space-y-4">
      <div class="flex items-center gap-3">
        <i class="fas fa-gas-pump text-green-600"></i>
        <h2 class="font-semibold text-gray-800">Edit Informasi Gas In</h2>
      </div>

      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Tanggal Gas In <span
              class="text-red-500">*</span></label>
          <input type="date" x-model="tanggalGasIn"
            class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500" required>
        </div>
        <div class="md:col-span-2">
          <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
          <textarea x-model="notes" rows="3" class="w-full px-3 py-2 border rounded focus:ring-2 focus:ring-blue-500"
            placeholder="Catatan Gas In atau keterangan (opsional)"></textarea>
        </div>
      </div>

      <div class="flex justify-end gap-3 pt-4">
        <button type="submit" :disabled="updating"
          class="px-4 py-2 bg-green-600 text-white rounded hover:bg-green-700 disabled:opacity-50 disabled:cursor-not-allowed">
          <span x-show="!updating"><i class="fas fa-save mr-2"></i>Update Info</span>
          <span x-show="updating"><i class="fas fa-spinner fa-spin mr-2"></i>Updating...</span>
        </button>
      </div>

      <div class="bg-orange-50 border border-orange-200 p-3 rounded text-sm">
        <div class="flex items-start">
          <i class="fas fa-info-circle text-orange-600 mr-2 mt-0.5"></i>
          <div>
            <p class="font-medium text-orange-800 mb-1">Catatan:</p>
            <ul class="text-orange-700 space-y-1">
              <li>• Hanya bisa edit saat status DRAFT</li>
              <li>• Tanggal Gas In wajib diisi</li>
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

      <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        @foreach ($photoDefs as $ph)
          <div class="border rounded-lg p-4" x-data="slotUploader('{{ $ph['field'] }}')">
            <label class="block text-sm font-medium text-gray-700 mb-2">{{ $ph['label'] }}</label>

            <template x-if="!preview">
              @include('components.existing-photo', ['photo' => $gasIn->photoApprovals->firstWhere('photo_field_name', $ph['field']), 'label' => $ph['label']])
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
              <li>• Format: JPG/PNG/WEBP untuk foto, PDF untuk Berita Acara</li>
              <li>• Maksimal 35 MB per file</li>
              <li>• Foto akan disimpan sebagai draft dan dianalisa AI saat proses approval</li>
              <li>• Pastikan objek yang diperlukan terlihat jelas dalam foto</li>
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
    function gasInEdit() {
      return {
        createdBy: @json($gasIn->created_by ?? ''),
        tanggalGasIn: @json($gasIn->tanggal_gas_in ? $gasIn->tanggal_gas_in->format('Y-m-d') : ''),
        notes: @json($gasIn->notes ?? ''),
        updating: false,

        init() { },

        async updateInfo() {
          if (this.updating) return;

          this.updating = true;

          try {
            const formData = new FormData();
            formData.append('_token', @json(csrf_token()));
            formData.append('_method', 'PUT');

            if (this.createdBy) formData.append('created_by', this.createdBy);
            if (this.tanggalGasIn) formData.append('tanggal_gas_in', this.tanggalGasIn);
            if (this.notes) formData.append('notes', this.notes);

            const response = await fetch(@json(route('gas-in.update', $gasIn->id)), {
              method: 'POST',
              headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
              },
              body: formData
            });

            const result = await response.json().catch(() => ({}));

            if (!response.ok || !result.success) {
              throw new Error(result.message || 'Gagal update informasi');
            }

            window.showToast?.('Informasi Gas In berhasil diupdate!', 'success');

          } catch (error) {
            console.error('Update error:', error);
            window.showToast?.(error.message || 'Gagal update informasi', 'error');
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
          if (!this.file) return;
          this.uploading = true;

          try {
            const url = @json(route('gas-in.photos.upload-draft', ['gasIn' => $gasIn->id]));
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

            this.statusMsg = '✓ Upload berhasil tersimpan sebagai draft';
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
  </script>
@endpush