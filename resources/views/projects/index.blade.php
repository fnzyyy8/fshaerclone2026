@extends('layouts.app')

@section('title', 'Manajemen Proyek - JARS')
@section('page-title', 'Manajemen Proyek')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-gray-900">Manajemen Proyek</h1>
            <p class="text-sm text-gray-600 mt-1">Kelola daftar proyek, SPK, periode pelaksanaan, dan cakupan wilayah.</p>
        </div>

        <a href="{{ route('projects.create') }}"
           class="inline-flex items-center justify-center gap-2 px-4 py-2.5 text-sm font-semibold text-white bg-linear-to-r from-aergas-navy to-aergas-orange rounded-lg hover:shadow-md transition-all">
            <i class="fas fa-plus"></i>
            <span>Tambah Proyek</span>
        </a>
    </div>

    @if(session('success'))
        <div class="p-4 rounded-xl bg-green-50 border border-green-200 text-green-800 text-sm flex items-center gap-2">
            <i class="fas fa-check-circle text-green-600"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="p-4 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm flex items-center gap-2">
            <i class="fas fa-exclamation-circle text-red-600"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- Search & Filter -->
    <form method="GET" action="{{ route('projects.index') }}" class="bg-white rounded-xl shadow-xs border border-gray-200 p-4">
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div class="md:col-span-2">
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari nama proyek, kode unik, nomor SPK, atau wilayah..."
                       class="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
            </div>
            <div>
                <select name="status" class="w-full px-3.5 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
            </div>
            <div class="flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 text-sm font-medium bg-aergas-navy text-white rounded-lg hover:bg-aergas-navy-dark transition-colors">
                    <i class="fas fa-search mr-1"></i> Cari
                </button>
                @if(request()->hasAny(['search', 'status']))
                    <a href="{{ route('projects.index') }}" class="px-3 py-2 text-sm font-medium bg-gray-100 text-gray-700 rounded-lg hover:bg-gray-200">
                        Reset
                    </a>
                @endif
            </div>
        </div>
    </form>

    <!-- Table -->
    <div class="bg-white rounded-xl shadow-xs border border-gray-200 overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Proyek</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">SPK &amp; Periode</th>
                        <th class="px-4 py-3 text-left text-xs font-semibold text-gray-500 uppercase">Cakupan Wilayah</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Data</th>
                        <th class="px-4 py-3 text-center text-xs font-semibold text-gray-500 uppercase">Status</th>
                        <th class="px-4 py-3 text-right text-xs font-semibold text-gray-500 uppercase">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white">
                    @forelse($projects as $project)
                        @php $summary = $project->region_summary; @endphp
                        <tr class="hover:bg-gray-50/70">
                            <td class="px-4 py-3.5 align-top">
                                <div class="font-semibold text-gray-900">{{ $project->nama_proyek }}</div>
                                <div class="mt-0.5 inline-flex items-center px-2 py-0.5 rounded-sm text-xs font-mono font-medium bg-aergas-light-blue text-aergas-navy">
                                    {{ $project->kode_proyek }}
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top">
                                @if($project->spks->count() > 0)
                                    <div class="space-y-1.5">
                                        @foreach($project->spks as $spk)
                                            <div class="text-xs border-l-2 border-aergas-orange pl-2">
                                                <div class="font-semibold text-gray-800">
                                                    {{ $spk->judul_spk }}
                                                    @if($spk->nomor_spk)
                                                        <span class="font-normal text-gray-600">— {{ $spk->nomor_spk }}</span>
                                                    @endif
                                                </div>
                                                @if($spk->keterangan)
                                                    <div class="text-[11px] text-gray-500">{{ $spk->keterangan }}</div>
                                                @endif
                                                @if($spk->hasFile())
                                                    <a href="{{ route('projects.spk.item', [$project, $spk]) }}" target="_blank" rel="noopener"
                                                       class="inline-flex items-center gap-1 text-[11px] text-aergas-orange hover:underline">
                                                        <i class="fas fa-file-pdf"></i>
                                                        <span>Lihat File</span>
                                                    </a>
                                                @endif
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="font-medium text-gray-800">{{ $project->nomor_spk ?: '-' }}</div>
                                    @if($project->hasSpkFile())
                                        <a href="{{ route('projects.spk', $project) }}" target="_blank" rel="noopener"
                                           class="inline-flex items-center gap-1 text-xs text-aergas-orange hover:underline mt-0.5">
                                            <i class="fas fa-file-pdf"></i>
                                            <span>Lihat File SPK</span>
                                        </a>
                                    @endif
                                @endif
                                <div class="text-xs text-gray-500 mt-1.5">
                                    <i class="fas fa-calendar-alt mr-1"></i>
                                    {{ $project->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $project->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top max-w-xs">
                                <div class="text-xs text-gray-700 space-y-1">
                                    @if(count($summary['provinsi']) > 0)
                                        <div><span class="font-semibold text-gray-500">Prov:</span> {{ implode(', ', $summary['provinsi']) }}</div>
                                    @endif
                                    @if(count($summary['kota_kabupaten']) > 0)
                                        <div><span class="font-semibold text-gray-500">Kota/Kab:</span> {{ implode(', ', $summary['kota_kabupaten']) }}</div>
                                    @endif
                                    <div class="flex flex-wrap gap-1 pt-0.5">
                                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-blue-700 text-[11px] font-medium">
                                            {{ count($summary['kecamatan']) }} Kec
                                        </span>
                                        <span class="px-2 py-0.5 rounded-full bg-indigo-50 text-indigo-700 text-[11px] font-medium">
                                            {{ count($summary['kelurahan']) }} Kel
                                        </span>
                                        @if($project->has_padukuhan_detail)
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-medium">
                                                {{ count($summary['padukuhan']) }} Padukuhan/Desa
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top text-center">
                                <div class="text-xs text-gray-600 space-y-0.5">
                                    <div><span class="font-semibold text-gray-900">{{ $project->users_count }}</span> Akun</div>
                                    <div><span class="font-semibold text-gray-900">{{ $project->customers_count }}</span> Pelanggan</div>
                                    <div><span class="font-semibold text-gray-900">{{ $project->jalur_clusters_count }}</span> Cluster</div>
                                </div>
                            </td>
                            <td class="px-4 py-3.5 align-top text-center">
                                @if($project->is_active)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-800">Aktif</span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-gray-100 text-gray-600">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-4 py-3.5 align-top text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('projects.edit', $project) }}"
                                       class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-blue-700 bg-blue-50 hover:bg-blue-100 rounded-lg transition-colors">
                                        <i class="fas fa-edit"></i> Edit
                                    </a>
                                    <form method="POST" action="{{ route('projects.destroy', $project) }}"
                                          onsubmit="return confirm('Hapus proyek {{ addslashes($project->nama_proyek) }}? Data pelanggan tidak akan terhapus namun tidak terikat ke proyek ini lagi.');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit"
                                                class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                                            <i class="fas fa-trash"></i> Hapus
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-12 text-center text-gray-500">
                                <i class="fas fa-project-diagram text-3xl text-gray-300 mb-2"></i>
                                <p class="font-medium text-gray-700">Belum ada data proyek</p>
                                <p class="text-xs text-gray-500 mt-1">Klik "Tambah Proyek" untuk membuat proyek baru.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($projects->hasPages())
            <div class="px-4 py-3 border-t border-gray-200">
                {{ $projects->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
