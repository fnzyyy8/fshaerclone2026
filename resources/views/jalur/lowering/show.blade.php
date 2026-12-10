@extends('layouts.app')

@section('title', 'Detail Lowering - JARS')

@section('content')
  <div class="space-y-6" x-data="loweringShow()" x-init="init()">
    <!-- Header -->
    @php
      $canEditLowering = in_array($lowering->status_laporan, ['draft', 'revisi_tracer', 'revisi_cgp']);
    @endphp
    <x-page-header
      title="Detail Lowering"
      :back-url="route('jalur.lowering.index')"
      :has-actions="$canEditLowering">
      <x-slot:subtitleSlot>
        Line: <b class="text-gray-800">{{ $lowering->lineNumber->line_number }}</b>@if($lowering->lineNumber->nama_jalan) - {{ $lowering->lineNumber->nama_jalan }}@endif
      </x-slot:subtitleSlot>

      <x-slot:actions>
        @if($canEditLowering)
          <a href="{{ route('jalur.lowering.edit', $lowering) }}"
            class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium bg-blue-100 text-blue-700 rounded-lg hover:bg-blue-200 transition-colors">
            <i class="fas fa-edit"></i>
            <span>Edit</span>
          </a>
        @endif
      </x-slot:actions>

      <x-slot:mobileActions>
        @if($canEditLowering)
          <a href="{{ route('jalur.lowering.edit', $lowering) }}"
            class="w-full flex items-center gap-3 px-4 py-2.5 text-sm text-gray-700 hover:bg-gray-100" role="menuitem">
            <i class="fas fa-edit w-4 text-blue-600"></i>
            <span>Edit Lowering</span>
          </a>
        @endif
      </x-slot:mobileActions>
    </x-page-header>

    <!-- Status & Metadata Card -->
    <div class="bg-white rounded-xl card-shadow p-6">
      <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
        <div>
          <div class="text-xs text-gray-500">Status Laporan</div>
          <div class="mt-1">
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
              @if($lowering->status_laporan === 'draft') bg-gray-100 text-gray-800
              @elseif($lowering->status_laporan === 'acc_tracer') bg-yellow-100 text-yellow-800  
              @elseif($lowering->status_laporan === 'acc_cgp') bg-green-100 text-green-800
              @elseif(in_array($lowering->status_laporan, ['revisi_tracer', 'revisi_cgp'])) bg-red-100 text-red-800
              @endif">
              {{ $lowering->status_label }}
            </span>
          </div>
        </div>
        <div>
          <div class="text-xs text-gray-500">Created By</div>
          @if($lowering->createdBy)
            <div class="flex items-center mt-1">
              <div class="w-6 h-6 bg-green-100 rounded-full flex items-center justify-center mr-2">
                <span class="text-xs font-medium text-green-600">
                  {{ strtoupper(substr($lowering->createdBy->name, 0, 1)) }}
                </span>
              </div>
              <span class="font-medium">{{ $lowering->createdBy->name }}</span>
            </div>
          @else
            <div class="text-gray-400">-</div>
          @endif
        </div>
        <div>
          <div class="text-xs text-gray-500">Tanggal Jalur</div>
          <div class="font-medium">{{ $lowering->tanggal_jalur->format('d/m/Y') }}</div>
        </div>
        <div>
          <div class="text-xs text-gray-500">Dibuat</div>
          <div class="font-medium">{{ $lowering->created_at->format('d/m/Y H:i') }}</div>
        </div>
      </div>
    </div>

    <!-- Line Number & Cluster Info -->
    <div class="bg-white rounded-xl card-shadow p-6">
      <div class="flex items-center gap-3 mb-4">
        <i class="fas fa-route text-blue-600"></i>
        <h2 class="font-semibold text-gray-800">Informasi Jalur</h2>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div>
          <div class="text-xs text-gray-500 uppercase tracking-wider">Line Number</div>
          <div class="text-xl font-bold text-blue-600 mt-1">{{ $lowering->lineNumber->line_number }}</div>
          <div class="text-sm text-gray-600">{{ $lowering->lineNumber->cluster->nama_cluster }}</div>
        </div>
        <div>
          <div class="text-xs text-gray-500 uppercase tracking-wider">Tipe Bongkaran</div>
          <div class="font-semibold text-gray-900 mt-1">{{ $lowering->tipe_bongkaran }}</div>
          <div class="text-sm text-gray-600">
            @if($lowering->tipe_material)
              Material: {{ $lowering->tipe_material }}
            @else
              {{ $lowering->nama_jalan ?? '-' }}
            @endif
          </div>
        </div>
        <div>
          <div class="text-xs text-gray-500 uppercase tracking-wider">Diameter Pipa</div>
          <div class="font-semibold text-gray-900 mt-1">{{ $lowering->lineNumber->diameter }}mm</div>
          <div class="text-sm text-gray-600">{{ $lowering->lineNumber->status_line }}</div>
        </div>
      </div>
    </div>

    <!-- Progress Data -->
    <div class="bg-white rounded-xl card-shadow p-6">
      <div class="flex items-center gap-3 mb-6">
        <i class="fas fa-chart-line text-green-600"></i>
        <h2 class="font-semibold text-gray-800">Data Progress Lowering</h2>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="text-center p-4 bg-blue-50 rounded-lg">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Panjang Lowering</div>
          <div class="text-3xl font-bold text-blue-600">{{ number_format($lowering->penggelaran, 1) }}</div>
          <div class="text-sm text-blue-700">meter</div>
        </div>
        <div class="text-center p-4 bg-green-50 rounded-lg">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">
            @if(in_array($lowering->tipe_bongkaran, ['Manual Boring', 'Manual Boring - PK']))
              Pekerjaan Manual Boring
            @else
              Bongkaran
            @endif
          </div>
          <div class="text-3xl font-bold text-green-600">{{ number_format($lowering->bongkaran, 1) }}</div>
          <div class="text-sm text-green-700">meter</div>
        </div>
        <div class="text-center p-4 bg-purple-50 rounded-lg">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Kedalaman Lowering</div>
          <div class="text-3xl font-bold text-purple-600">{{ $lowering->kedalaman_lowering }}</div>
          <div class="text-sm text-purple-700">cm</div>
        </div>
      </div>
    </div>

    <!-- Aksesoris (if applicable) -->
    @if($lowering->aksesoris_marker_tape || $lowering->aksesoris_concrete_slab || $lowering->aksesoris_cassing)
      <div class="bg-white rounded-xl card-shadow p-6">
        <div class="flex items-center gap-3 mb-4">
          <i class="fas fa-tools text-orange-600"></i>
          <h2 class="font-semibold text-gray-800">Aksesoris</h2>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
          @if($lowering->aksesoris_marker_tape)
            <div class="flex items-center p-4 bg-yellow-50 rounded-lg">
              <i class="fas fa-tape text-yellow-600 text-xl mr-3"></i>
              <div>
                <div class="font-semibold text-gray-900">Marker Tape</div>
                <div class="text-sm text-gray-600">{{ number_format($lowering->marker_tape_quantity, 1) }} meter</div>
              </div>
            </div>
          @endif
          @if($lowering->aksesoris_concrete_slab)
            <div class="flex items-center p-4 bg-gray-50 rounded-lg">
              <i class="fas fa-th-large text-gray-600 text-xl mr-3"></i>
              <div>
                <div class="font-semibold text-gray-900">Concrete Slab</div>
                <div class="text-sm text-gray-600">{{ $lowering->concrete_slab_quantity }} pcs</div>
              </div>
            </div>
          @endif
          @if($lowering->aksesoris_cassing && $lowering->cassing_quantity)
            <div class="flex items-center p-4 bg-green-50 rounded-lg">
              <i class="fas fa-grip-lines-vertical text-green-600 text-xl mr-3"></i>
              <div>
                <div class="font-semibold text-gray-900">Cassing</div>
                <div class="text-sm text-gray-600">
                  {{ number_format($lowering->cassing_quantity, 1) }} meter
                  @if($lowering->cassing_type)
                    - {{ str_replace('_', ' ', ucfirst($lowering->cassing_type)) }}
                  @endif
                </div>
              </div>
            </div>
          @endif
        </div>
      </div>
    @endif

    <!-- Keterangan -->
    @if($lowering->keterangan)
      <div class="bg-white rounded-xl card-shadow p-6">
        <div class="flex items-center gap-3 mb-4">
          <i class="fas fa-sticky-note text-indigo-600"></i>
          <h2 class="font-semibold text-gray-800">Keterangan</h2>
        </div>
        <div class="p-4 bg-gray-50 rounded-lg">
          <p class="text-gray-700">{{ $lowering->keterangan }}</p>
        </div>
      </div>
    @endif

    <!-- Evidence Photos -->
    <div class="bg-white rounded-xl card-shadow p-6">
      <div class="flex items-center gap-3 mb-6">
        <i class="fas fa-images text-purple-600"></i>
        <h2 class="font-semibold text-gray-800">Dokumentasi Foto</h2>
      </div>

      @if($lowering->photoApprovals && $lowering->photoApprovals->count() > 0)
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          @foreach($lowering->photoApprovals as $photo)
            <div class="border border-gray-200 rounded-lg overflow-hidden">
              <!-- Photo -->
              <div class="aspect-w-4 aspect-h-3 bg-gray-100">
                @if($photo->photo_url && !empty(trim($photo->photo_url)))
                  @php
                    $imageUrl = $photo->photo_url;
                    $isPdf = str_ends_with(Str::lower($imageUrl), '.pdf');

                    // Local storage files
                    if (!str_contains($imageUrl, 'http') && !str_starts_with($imageUrl, 'JALUR_LOWERING/') && !str_starts_with($imageUrl, 'aergas/')) {
                      $cleanPath = str_replace('/storage/', '', $imageUrl);
                      // Remove leading slash if present
                      $cleanPath = ltrim($cleanPath, '/');

                      if (Storage::disk('public')->exists($cleanPath)) {
                        $imageUrl = asset('storage/' . $cleanPath);
                      } elseif (file_exists(public_path($imageUrl))) {
                        // Try direct public path if absolute path is stored
                        $imageUrl = asset($imageUrl);
                      }
                    }
                    // Legacy internal paths ...
                    elseif (str_starts_with($imageUrl, 'JALUR_LOWERING/') || str_starts_with($imageUrl, 'aergas/')) {
                      $imageUrl = null;
                    }
                  @endphp

                  @if($imageUrl && !$isPdf)
                    <img src="{{ $imageUrl }}" class="w-full h-48 object-cover cursor-pointer hover:opacity-90 transition-opacity"
                      alt="Evidence foto" loading="lazy" onerror="showImageUnavailable(this)"
                      onclick="openImageModal('{{ $imageUrl }}', '{{ str_replace('foto_evidence_', '', $photo->photo_field_name) }}')">
                  @elseif($isPdf)
                    <div class="w-full h-48 flex flex-col items-center justify-center bg-gray-50 cursor-pointer hover:bg-gray-100"
                      onclick="window.open('{{ $photo->photo_url }}', '_blank')">
                      <i class="fas fa-file-pdf text-red-500 text-4xl mb-3"></i>
                      <div class="text-sm text-gray-600 text-center font-medium">PDF Document</div>
                      <div class="text-xs text-blue-600 mt-1">Klik untuk membuka</div>
                    </div>
                  @else
                    {{-- Show placeholder for internal paths or unavailable images --}}
                    @php
                      $fileName = basename($photo->photo_url);
                    @endphp

                      {{-- General unavailable image placeholder --}}
                      <div
                        class="w-full h-48 bg-linear-to-br from-gray-50 to-gray-100 flex flex-col items-center justify-center p-4">
                        <i class="fas fa-image text-gray-400 text-3xl mb-3"></i>
                        <span class="text-gray-700 font-medium mb-1">Foto Evidence</span>
                        <span class="text-xs text-gray-600 mb-2 text-center break-all">{{ $fileName }}</span>
                        <div class="text-xs text-gray-500">File tidak dapat dimuat</div>
                      </div>
                  @endif
                @else
                  <div class="w-full h-48 flex items-center justify-center bg-gray-50">
                    <div class="text-center text-gray-400">
                      <i class="fas fa-camera text-3xl mb-2"></i>
                      <p class="text-sm">Belum ada foto</p>
                    </div>
                  </div>
                @endif
              </div>

              <!-- Photo Info -->
              <div class="p-4">
                <h3 class="font-medium text-gray-900 mb-2">{{ str_replace('foto_evidence_', '', $photo->photo_field_name) }}
                </h3>

                <div class="flex items-center justify-between text-xs">
                  <span class="px-2 py-1 rounded
                        @if(str_ends_with($photo->photo_status ?? '', '_pending')) bg-yellow-100 text-yellow-800
                        @elseif(str_ends_with($photo->photo_status ?? '', '_approved')) bg-green-100 text-green-800
                        @elseif(str_ends_with($photo->photo_status ?? '', '_rejected')) bg-red-100 text-red-800
                        @endif">
                    {{ ucfirst(str_replace('_', ' ', $photo->photo_status)) }}
                  </span>
                  <span class="text-gray-500">
                    {{ $photo->created_at ? $photo->created_at->format('d/m H:i') : '-' }}
                  </span>
                </div>
              </div>
            </div>
          @endforeach
        </div>

      @else
        <div class="text-center py-8">
          <i class="fas fa-camera text-gray-300 text-4xl mb-3"></i>
          <p class="text-gray-500 text-sm mb-4">Belum ada foto yang diupload</p>
        </div>
      @endif
    </div>

    <!-- Line Number Progress Summary -->
    <div class="bg-white rounded-xl card-shadow p-6">
      <div class="flex items-center gap-3 mb-6">
        <i class="fas fa-chart-bar text-teal-600"></i>
        <h2 class="font-semibold text-gray-800">Progress Line Number</h2>
      </div>
      <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <div class="text-center">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Estimasi Panjang</div>
          <div class="text-2xl font-bold text-gray-900">{{ number_format($lowering->lineNumber->estimasi_panjang, 1) }}
          </div>
          <div class="text-sm text-gray-600">meter</div>
        </div>
        <div class="text-center">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Total Penggelaran</div>
          <div class="text-2xl font-bold text-blue-600">{{ number_format($lowering->lineNumber->total_penggelaran, 1) }}
          </div>
          <div class="text-sm text-blue-700">meter</div>
        </div>
        <div class="text-center">
          <div class="text-xs text-gray-500 uppercase tracking-wider mb-2">Progress</div>
          <div class="text-2xl font-bold text-green-600">
            {{ number_format($lowering->lineNumber->getProgressPercentage(), 1) }}%</div>
          <div class="w-full bg-gray-200 rounded-full h-2 mt-2">
            <div class="bg-green-600 h-2 rounded-full transition-all duration-300"
              style="width: {{ min(100, $lowering->lineNumber->getProgressPercentage()) }}%"></div>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Image Modal -->
  <div id="imageModal" class="fixed inset-0 bg-black/90 hidden items-center justify-center p-4"
    style="z-index: 9999;" onclick="closeImageModal(event)">
    <div class="photo-modal-controls">
      <button onclick="zoomIn(event)" title="Zoom In (+)">
        <i class="fas fa-search-plus"></i>
      </button>
      <button onclick="zoomOut(event)" title="Zoom Out (-)">
        <i class="fas fa-search-minus"></i>
      </button>
      <button onclick="resetZoom(event)" title="Reset (0)">
        <i class="fas fa-compress"></i>
      </button>
      <button onclick="closeImageModal(event)" title="Close (Esc)">
        <i class="fas fa-times"></i>
      </button>
    </div>
    <div class="relative flex items-center justify-center" style="width: 90vw; height: 90vh;"
      onclick="event.stopPropagation()">
      <img id="modalImage" src="" alt="" class="max-w-full max-h-full object-contain rounded-sm" style="cursor: zoom-in;">
      <div id="modalTitle"
        class="absolute bottom-4 left-4 right-4 text-white text-center text-lg font-medium bg-black/50 rounded-sm p-2">
      </div>
    </div>
  </div>
  <style>
    #imageModal img.zoom-transition {
      transition: transform 0.2s ease-out;
    }

    #imageModal img.zoomed {
      max-width: none;
      max-height: none;
      cursor: grab;
    }

    #imageModal img.zoomed:active {
      cursor: grabbing;
    }

    .photo-modal-controls {
      position: absolute;
      top: 20px;
      right: 20px;
      z-index: 10000;
      display: flex;
      gap: 10px;
    }

    .photo-modal-controls button {
      background: rgba(255, 255, 255, 0.9);
      border: none;
      width: 40px;
      height: 40px;
      border-radius: 50%;
      cursor: pointer;
      display: flex;
      align-items: center;
      justify-content: center;
      transition: all 0.2s;
      font-size: 18px;
      color: #333;
    }

    .photo-modal-controls button:hover {
      background: rgba(255, 255, 255, 1);
      transform: scale(1.1);
    }
  </style>

  <script>
    // Photo modal zoom state
    let zoomLevel = 1;
    let isDragging = false;
    let startX, startY, translateX = 0, translateY = 0;

    function openImageModal(imageUrl, title) {
      const modal = document.getElementById('imageModal');
      const img = document.getElementById('modalImage');
      const modalTitle = document.getElementById('modalTitle');

      console.log('Opening modal with URL:', imageUrl);

      // Show loading state
      modalTitle.textContent = 'Loading...';
      modal.classList.remove('hidden');
      modal.classList.add('flex');
      document.body.style.overflow = 'hidden';

      // Reset zoom
      zoomLevel = 1;
      translateX = 0;
      translateY = 0;
      img.classList.remove('zoomed');
      img.style.transform = 'translate(0, 0) scale(1)';

      // Load image with error handling
      img.onerror = function () {
        console.error('Failed to load image:', imageUrl);
        showImageError(img, modalTitle, imageUrl);
      };

      img.onload = function () {
        console.log('Image loaded successfully');
        modalTitle.textContent = title;
      };

      // Set image source
      img.src = imageUrl;
    }

    function showImageError(img, modalTitle, originalUrl) {
      modalTitle.innerHTML = '⚠️ Tidak dapat memuat foto. <a href="' + originalUrl + '" target="_blank" class="underline text-blue-400 hover:text-blue-300">Buka di tab baru</a>';
      img.style.display = 'none';

      setTimeout(() => {
        img.style.display = 'block';
      }, 100);
    }

    function closeImageModal(event) {
      if (event) event.stopPropagation();
      const modal = document.getElementById('imageModal');
      modal.classList.add('hidden');
      modal.classList.remove('flex');
      document.body.style.overflow = 'auto';

      // Reset state
      zoomLevel = 1;
      translateX = 0;
      translateY = 0;
      isDragging = false;

      console.log('Modal closed');
    }

    // Zoom functions
    function zoomIn(event) {
      event.stopPropagation();
      zoomLevel = Math.min(zoomLevel + 0.5, 5);
      updateImageTransform(true);
      updateZoomClass();
    }

    function zoomOut(event) {
      event.stopPropagation();
      zoomLevel = Math.max(zoomLevel - 0.5, 1);
      if (zoomLevel === 1) {
        translateX = 0;
        translateY = 0;
      }
      updateImageTransform(true);
      updateZoomClass();
    }

    function resetZoom(event) {
      event.stopPropagation();
      zoomLevel = 1;
      translateX = 0;
      translateY = 0;
      updateImageTransform(true);
      updateZoomClass();
    }

    function updateImageTransform(withTransition = false) {
      const img = document.getElementById('modalImage');

      if (withTransition) {
        img.classList.add('zoom-transition');
        setTimeout(() => {
          img.classList.remove('zoom-transition');
        }, 200);
      }

      img.style.transform = `translate(${translateX}px, ${translateY}px) scale(${zoomLevel})`;
    }

    function updateZoomClass() {
      const img = document.getElementById('modalImage');
      if (zoomLevel > 1) {
        img.classList.add('zoomed');
      } else {
        img.classList.remove('zoomed');
      }
    }

    // Image dragging and zoom event listeners
    document.addEventListener('DOMContentLoaded', function () {
      const modal = document.getElementById('imageModal');
      const img = document.getElementById('modalImage');

      if (!modal || !img) return;

      modal.addEventListener('click', function (e) {
        if (e.target === modal) {
          closeImageModal();
        }
      });

      img.addEventListener('click', function (e) {
        e.stopPropagation();
      });

      modal.addEventListener('wheel', function (e) {
        const isVisible = !modal.classList.contains('hidden');
        if (isVisible) {
          e.preventDefault();

          const oldZoom = zoomLevel;

          if (e.deltaY < 0) {
            zoomLevel = Math.min(zoomLevel + 0.2, 5);
          } else {
            zoomLevel = Math.max(zoomLevel - 0.2, 1);
          }

          if (zoomLevel === 1) {
            translateX = 0;
            translateY = 0;
          } else if (oldZoom !== zoomLevel) {
            const rect = modal.getBoundingClientRect();
            const cursorX = e.clientX - rect.left - rect.width / 2;
            const cursorY = e.clientY - rect.top - rect.height / 2;

            const zoomRatio = zoomLevel / oldZoom;
            translateX = cursorX + (translateX - cursorX) * zoomRatio;
            translateY = cursorY + (translateY - cursorY) * zoomRatio;
          }

          updateImageTransform(true);
          updateZoomClass();
        }
      });

      img.addEventListener('mousedown', function (e) {
        if (zoomLevel > 1) {
          isDragging = true;
          startX = e.clientX - translateX;
          startY = e.clientY - translateY;
          e.preventDefault();
        }
      });

      document.addEventListener('mousemove', function (e) {
        if (isDragging && zoomLevel > 1) {
          translateX = e.clientX - startX;
          translateY = e.clientY - startY;
          updateImageTransform();
        }
      });

      document.addEventListener('mouseup', function () {
        isDragging = false;
      });

      document.addEventListener('keydown', function (e) {
        const isVisible = !modal.classList.contains('hidden');
        if (isVisible) {
          if (e.key === 'Escape') {
            closeImageModal();
          } else if (e.key === '+' || e.key === '=') {
            zoomIn(e);
          } else if (e.key === '-') {
            zoomOut(e);
          } else if (e.key === '0') {
            resetZoom(e);
          }
        }
      });
    });

    // Fallback URLs for JALUR_LOWERING internal paths
    function tryFallbackUrls(imgElement) {
      const fallbackUrls = JSON.parse(imgElement.dataset.fallbackUrls || '[]');
      const filename = imgElement.dataset.filename;
      let currentIndex = parseInt(imgElement.dataset.currentIndex || '0');

      currentIndex++;

      if (currentIndex < fallbackUrls.length) {
        imgElement.dataset.currentIndex = currentIndex;
        imgElement.src = fallbackUrls[currentIndex];
        return;
      }

      // All fallback URLs failed, show placeholder
      imgElement.parentElement.innerHTML = `
          <div class="w-full h-48 bg-linear-to-br from-gray-50 to-gray-100 flex flex-col items-center justify-center p-4">
              <i class="fas fa-image text-gray-400 text-3xl mb-3"></i>
              <span class="text-gray-700 font-medium mb-1">Foto Evidence</span>
              <span class="text-xs text-gray-600 mb-2 text-center break-all">${filename}</span>
              <div class="text-xs text-gray-500">File tidak ditemukan di local storage</div>
          </div>
      `;
    }

    function showImageUnavailable(imgElement) {
        imgElement.parentElement.innerHTML = '<div class="flex flex-col items-center justify-center h-48 text-red-400"><i class="fas fa-exclamation-triangle text-2xl"></i><p class="text-xs mt-2">Image unavailable</p></div>';
    }

    function loweringShow() {
      return {
        init() { }
      }
    }

  </script>
@endsection