@extends('layouts.app')

@section('title', 'Upload PILOT Sheet - JARS')

@section('content')
<div class="space-y-6">

  <div class="flex items-center gap-4">
    <a href="{{ route('pilot-comparison.index') }}" class="text-gray-600 hover:text-gray-800">
      <i class="fas fa-arrow-left mr-2"></i>Kembali
    </a>
    <div>
      <h1 class="text-3xl font-bold text-gray-800">Upload PILOT Sheet</h1>
      <p class="text-gray-600 mt-1">Upload file Excel/CSV untuk membandingkan dengan database</p>
    </div>
  </div>

  @if(session('error'))
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-sm relative" role="alert">
      <div class="flex items-start justify-between">
        <div class="flex-1">
          <span class="block sm:inline">{{ session('error') }}</span>
        </div>
      </div>
    </div>
  @endif

  @if ($errors->any())
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded-sm relative">
      <ul class="list-disc list-inside">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="bg-white rounded-xl card-shadow p-6">
    <div>
      <h3 class="text-lg font-semibold text-gray-800 mb-4">Upload File PILOT</h3>
      <form id="uploadForm" action="{{ route('pilot-comparison.preview') }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="space-y-6">
          {{-- File Upload --}}
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-2">
              File PILOT (Excel/CSV) <span class="text-red-500">*</span>
            </label>
            <input type="file" name="pilot_file" accept=".xlsx,.xls,.csv" required
                   class="block w-full text-sm text-gray-500
                          file:mr-4 file:py-2 file:px-4
                          file:rounded-sm file:border-0
                          file:text-sm file:font-semibold
                          file:bg-blue-50 file:text-blue-700
                          hover:file:bg-blue-100">
            <p class="mt-1 text-sm text-gray-500">Format: .xlsx, .xls, atau .csv (Max 10MB)</p>
          </div>

          {{-- Required Columns Info --}}
          <div class="bg-blue-50 border border-blue-200 rounded-lg p-4">
            <h3 class="font-semibold text-blue-800 mb-2">
              <i class="fas fa-info-circle mr-2"></i>Format File yang Diperlukan
            </h3>
            <p class="text-sm text-blue-700 mb-2">File Excel/CSV harus memiliki kolom-kolom berikut:</p>
            <ul class="list-disc list-inside text-sm text-blue-700 space-y-1">
              <li><strong>reff_id_pelanggan</strong> atau <strong>reff_id</strong> - ID Pelanggan (wajib)</li>
              <li><strong>nama_pelanggan</strong> atau <strong>nama</strong> - Nama Pelanggan</li>
              <li><strong>alamat</strong> - Alamat</li>
              <li><strong>tanggal_sk</strong> - Tanggal Instalasi SK</li>
              <li><strong>tanggal_sr</strong> - Tanggal Pemasangan SR</li>
              <li><strong>tanggal_gas_in</strong> atau <strong>tanggal_gasin</strong> - Tanggal GAS IN</li>
              <li><strong>status_sk</strong> - Status SK (opsional)</li>
              <li><strong>status_sr</strong> - Status SR (opsional)</li>
              <li><strong>status_gas_in</strong> atau <strong>status_gasin</strong> - Status GAS IN (opsional)</li>
            </ul>
            <p class="text-sm text-blue-600 mt-3">
              <i class="fas fa-lightbulb mr-1"></i>
              <strong>Tips:</strong> Pastikan header kolom sesuai dengan yang disebutkan di atas (tidak case-sensitive).
            </p>
          </div>

          {{-- Example Table --}}
          <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
            <h3 class="font-semibold text-gray-800 mb-3">Contoh Format File:</h3>
            <div class="overflow-x-auto">
              <table class="min-w-full divide-y divide-gray-300 text-xs">
                <thead class="bg-gray-200">
                  <tr>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">reff_id_pelanggan</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">nama_pelanggan</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">alamat</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">tanggal_sk</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">tanggal_sr</th>
                    <th class="px-3 py-2 text-left font-semibold text-gray-700">tanggal_gas_in</th>
                  </tr>
                </thead>
                <tbody class="bg-white divide-y divide-gray-200">
                  <tr>
                    <td class="px-3 py-2">123456</td>
                    <td class="px-3 py-2">John Doe</td>
                    <td class="px-3 py-2">Jl. Example No. 1</td>
                    <td class="px-3 py-2">2025-01-15</td>
                    <td class="px-3 py-2">2025-01-20</td>
                    <td class="px-3 py-2">2025-01-25</td>
                  </tr>
                  <tr>
                    <td class="px-3 py-2">00123457</td>
                    <td class="px-3 py-2">Jane Smith</td>
                    <td class="px-3 py-2">Jl. Example No. 2</td>
                    <td class="px-3 py-2">2025-01-16</td>
                    <td class="px-3 py-2">2025-01-21</td>
                    <td class="px-3 py-2">2025-01-26</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>

          {{-- Actions --}}
          <div class="flex gap-3">
            <button type="submit" formaction="{{ route('pilot-comparison.preview') }}" class="px-6 py-2 bg-green-600 text-white rounded-sm hover:bg-green-700">
              <i class="fas fa-eye mr-2"></i>Preview Data
            </button>
            <button type="submit" formaction="{{ route('pilot-comparison.store') }}" class="px-6 py-2 bg-blue-600 text-white rounded-sm hover:bg-blue-700">
              <i class="fas fa-upload mr-2"></i>Langsung Upload & Bandingkan
            </button>
            <a href="{{ route('pilot-comparison.index') }}" class="px-6 py-2 bg-gray-200 text-gray-700 rounded-sm hover:bg-gray-300">
              Batal
            </a>
          </div>
        </div>
      </form>
    </div>

  </div>

</div>

@endsection
