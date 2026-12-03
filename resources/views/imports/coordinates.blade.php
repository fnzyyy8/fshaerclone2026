@extends('layouts.app')

@section('title', 'Import Koordinat Pelanggan')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">
  <h1 class="text-2xl font-bold">Import Koordinat Pelanggan</h1>

  <div class="flex items-center gap-3">
    <a href="{{ route('imports.coordinates.template') }}" class="px-3 py-2 bg-gray-100 rounded-sm">Download Template</a>
  </div>

  <form method="POST" action="{{ route('imports.coordinates.import') }}" enctype="multipart/form-data" class="space-y-4">
    @csrf
    <div>
      <label class="block text-sm font-medium mb-1">File (.xlsx/.csv)</label>
      <input type="file" name="file" accept=".xlsx,.csv" class="border rounded-sm px-3 py-2 w-full" required>
    </div>
    <div>
      <label class="block text-sm font-medium mb-1">Mode</label>
      <select name="mode" class="border rounded-sm px-3 py-2 w-full">
        <option value="dry-run" selected>Dry-run</option>
        <option value="commit">Commit</option>
      </select>
    </div>
    <div class="flex items-center gap-2">
      <input type="checkbox" id="save_report" name="save_report" value="1" class="rounded-sm">
      <label for="save_report">Simpan report JSON</label>
    </div>
    <button class="px-4 py-2 bg-blue-600 text-white rounded-sm">Proses</button>
  </form>

  @if (session('coordinate_import_results'))
    @php($r = session('coordinate_import_results'))
    <div class="p-4 bg-green-50 rounded-sm">
      <h2 class="font-semibold mb-2">Hasil Import Koordinat</h2>
      <div>Berhasil: <b>{{ $r['success'] }}</b></div>
      <div>Diperbarui: <b>{{ $r['updated'] }}</b></div>
      <div>Tidak ditemukan: <b>{{ $r['not_found'] }}</b></div>
      <div>Gagal: <b>{{ count($r['failed']) }}</b></div>
      @if (!empty($r['report_path']))
        <div class="mt-2">
          <a class="px-3 py-1 bg-gray-100 rounded-sm" href="{{ route('imports.report.download', ['path' => $r['report_path']]) }}">Download Report</a>
        </div>
      @endif
    </div>
  @endif
</div>
@endsection