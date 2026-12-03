@extends('layouts.app')

@section('title', 'Broadcasting')
@section('page-title', 'Broadcasting')

@php
    use App\Models\Broadcast;
    $tz = \App\Http\Controllers\Web\BroadcastController::DISPLAY_TZ;
    $oldRecipients = array_map('intval', old('recipients', []));
@endphp

@section('content')
<div class="space-y-6">

    <x-page-header title="Broadcasting" subtitle="Kirim pesan teks atau gambar yang tampil sebagai popup saat pengguna membuka aplikasi" :hasActions="false" />

    <div class="grid grid-cols-1 xl:grid-cols-5 gap-6">

        {{-- ============ Form buat broadcast ============ --}}
        <form method="POST" action="{{ route('admin.broadcasts.store') }}" enctype="multipart/form-data"
              class="xl:col-span-2 bg-white rounded-xl shadow-sm border border-gray-200 p-5 space-y-5 self-start"
              x-data="broadcastForm({
                  title: @js(old('title', '')),
                  message: @js(old('message', '')),
                  duration: @js(old('duration', '1d')),
                  audience: @js(old('audience', Broadcast::AUDIENCE_ALL)),
                  selected: @js($oldRecipients),
                  users: @js($users->map(fn ($u) => ['id' => $u->id, 'name' => $u->full_name ?: $u->name, 'username' => $u->username])->values()),
              })">
            @csrf

            <h2 class="text-lg font-semibold text-gray-900 flex items-center gap-2">
                <i class="fas fa-bullhorn text-aergas-orange"></i> Broadcast Baru
            </h2>

            @if ($errors->any())
                <div class="bg-red-50 border border-red-200 text-red-700 text-sm rounded-lg px-4 py-3 space-y-1" role="alert">
                    @foreach ($errors->unique() as $error)
                        <div><i class="fas fa-exclamation-circle mr-1"></i>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            {{-- Konten --}}
            <div class="space-y-4">
                <div>
                    <div class="flex items-baseline justify-between mb-1">
                        <label for="bc-title" class="text-sm font-medium text-gray-700">Judul <span class="text-gray-400 font-normal">(opsional)</span></label>
                        <span class="text-xs text-gray-400" x-text="title.length + ' / 150'"></span>
                    </div>
                    <input id="bc-title" name="title" type="text" maxlength="150" x-model="title" placeholder="Contoh: Libur Nasional"
                           class="w-full px-3 py-2 text-sm text-gray-900 placeholder-gray-400 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>

                <div>
                    <div class="flex items-baseline justify-between mb-1">
                        <label for="bc-message" class="text-sm font-medium text-gray-700">Pesan</label>
                        <span class="text-xs text-gray-400" x-text="message.length + ' / 2000'"></span>
                    </div>
                    <textarea id="bc-message" name="message" rows="5" maxlength="2000" x-model="message" placeholder="Tulis pengumuman untuk pengguna..."
                              class="w-full px-3 py-2 text-sm text-gray-900 placeholder-gray-400 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-orange focus:border-transparent resize-y min-h-28"></textarea>
                </div>

                <div>
                    <span class="block text-sm font-medium text-gray-700 mb-1">Gambar <span class="text-gray-400 font-normal">(opsional)</span></span>
                    <input id="bc-image" name="image" type="file" accept="image/jpeg,image/png,image/webp" x-ref="image" @change="previewImage($event)" class="sr-only">

                    <label for="bc-image" x-show="!imagePreview"
                           class="flex flex-col items-center justify-center gap-1 px-4 py-6 border-2 border-dashed border-gray-300 rounded-lg text-center cursor-pointer hover:border-aergas-orange hover:bg-aergas-light-blue/40 transition-colors">
                        <i class="fas fa-image text-2xl text-gray-400"></i>
                        <span class="text-sm font-medium text-gray-700">Klik untuk memilih gambar</span>
                        <span class="text-xs text-gray-500">JPG, PNG, atau WEBP, maks 2 MB</span>
                    </label>

                    <div x-show="imagePreview" x-cloak class="relative rounded-lg border border-gray-200 bg-gray-50 overflow-hidden">
                        <img :src="imagePreview" alt="Pratinjau gambar" class="w-full max-h-48 object-contain">
                        <button type="button" @click="clearImage()" title="Hapus gambar" aria-label="Hapus gambar"
                                class="absolute top-2 right-2 w-8 h-8 inline-flex items-center justify-center rounded-full bg-gray-900/70 text-white hover:bg-gray-900">
                            <i class="fas fa-times text-sm"></i>
                        </button>
                        <p class="px-3 py-1.5 text-xs text-gray-600 border-t border-gray-200 truncate" x-text="imageName"></p>
                    </div>
                </div>

                <p class="text-xs text-gray-500"><i class="fas fa-info-circle mr-1"></i>Isi pesan, gambar, atau keduanya.</p>
            </div>

            {{-- Cara tampil --}}
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 mb-1">Cara tampil</legend>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="radio" name="display_mode" value="{{ Broadcast::MODE_ONCE }}" class="mt-0.5 text-aergas-orange focus:ring-aergas-orange"
                           @checked(old('display_mode', Broadcast::MODE_ONCE) === Broadcast::MODE_ONCE)>
                    <span><span class="font-medium">Sekali per akun</span><br><span class="text-gray-500">Tampil satu kali; setelah ditutup tidak muncul lagi. Dihapus otomatis setelah semua penerima melihatnya.</span></span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="radio" name="display_mode" value="{{ Broadcast::MODE_EVERY_LOGIN }}" class="mt-0.5 text-aergas-orange focus:ring-aergas-orange"
                           @checked(old('display_mode') === Broadcast::MODE_EVERY_LOGIN)>
                    <span><span class="font-medium">Setiap login</span><br><span class="text-gray-500">Tampil lagi setiap kali pengguna login, sampai masa tampil habis.</span></span>
                </label>
            </fieldset>

            {{-- Durasi --}}
            <div class="space-y-2">
                <label for="bc-duration" class="block text-sm font-medium text-gray-700">Lama tampil</label>
                <select id="bc-duration" name="duration" x-model="duration"
                        class="w-full px-3 py-2 text-sm text-gray-900 placeholder-gray-400 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                    @foreach ($durations as $key => $duration)
                        <option value="{{ $key }}">{{ $duration['label'] }}</option>
                    @endforeach
                </select>
                <div x-show="duration === 'custom'" x-cloak>
                    <label for="bc-expires" class="block text-xs text-gray-500 mb-1">Berakhir pada (WIB)</label>
                    <input id="bc-expires" name="expires_at" type="datetime-local" value="{{ old('expires_at') }}" :disabled="duration !== 'custom'"
                           class="w-full px-3 py-2 text-sm text-gray-900 placeholder-gray-400 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                </div>
                <p class="text-xs text-gray-500">Dihitung sejak broadcast dibuat. Setelah berakhir, pesan, gambar, dan riwayat tampilnya dihapus otomatis.</p>
            </div>

            {{-- Penerima --}}
            <fieldset class="space-y-2">
                <legend class="text-sm font-medium text-gray-700 mb-1">Penerima</legend>
                <div class="flex gap-4 text-sm text-gray-700">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="audience" value="{{ Broadcast::AUDIENCE_ALL }}" x-model="audience" class="text-aergas-orange focus:ring-aergas-orange">
                        Semua akun aktif
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="audience" value="{{ Broadcast::AUDIENCE_SELECTED }}" x-model="audience" class="text-aergas-orange focus:ring-aergas-orange">
                        Pilih akun
                    </label>
                </div>

                <div x-show="audience === 'selected'" x-cloak class="border border-gray-200 rounded-lg">
                    <div class="p-2 border-b border-gray-200 flex items-center gap-2">
                        <input type="search" x-model="search" placeholder="Cari nama atau username..."
                               class="flex-1 min-w-0 px-3 py-2 text-sm text-gray-900 placeholder-gray-400 bg-white border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-orange focus:border-transparent">
                        <span class="text-xs text-gray-500 whitespace-nowrap"><span x-text="selected.length"></span> dipilih</span>
                    </div>
                    {{-- Submitted from the selection itself, so accounts hidden by the search filter stay selected. --}}
                    <template x-if="audience === 'selected'">
                        <div>
                            <template x-for="id in selected" :key="id">
                                <input type="hidden" name="recipients[]" :value="id">
                            </template>
                        </div>
                    </template>
                    <div class="max-h-56 overflow-y-auto divide-y divide-gray-100">
                        <template x-for="user in filteredUsers" :key="user.id">
                            <label class="flex items-center gap-2 px-3 py-2 text-sm hover:bg-gray-50 cursor-pointer">
                                <input type="checkbox" :value="user.id" x-model.number="selected"
                                       class="rounded text-aergas-orange focus:ring-aergas-orange">
                                <span class="text-gray-800" x-text="user.name"></span>
                                <span class="text-gray-400 text-xs" x-text="'@' + user.username"></span>
                            </label>
                        </template>
                        <p x-show="filteredUsers.length === 0" class="px-3 py-4 text-sm text-gray-500 text-center">Tidak ada akun yang cocok.</p>
                    </div>
                </div>
            </fieldset>

            <div class="flex flex-col sm:flex-row gap-2">
                <button type="button" @click="openPreview({ title, message, image: imagePreview })" :disabled="!canPreview"
                        title="Lihat tampilan popup tanpa mengirim"
                        class="sm:w-auto w-full inline-flex justify-center items-center gap-2 px-4 py-2.5 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed">
                    <i class="fas fa-eye"></i> Preview
                </button>
                <button type="submit"
                        class="flex-1 inline-flex justify-center items-center gap-2 px-4 py-2.5 text-sm font-medium bg-linear-to-r from-aergas-navy to-aergas-orange text-white rounded-lg hover:shadow-lg transition-all duration-300">
                    <i class="fas fa-paper-plane"></i> Kirim Broadcast
                </button>
            </div>
        </form>

        {{-- ============ Daftar broadcast ============ --}}
        <div class="xl:col-span-3 bg-white rounded-xl shadow-sm border border-gray-200 self-start" x-data>
            <div class="px-5 py-4 border-b border-gray-200 flex items-center justify-between">
                <h2 class="text-lg font-semibold text-gray-900">Broadcast Aktif</h2>
                <span class="text-sm text-gray-500">{{ $broadcasts->count() }} pesan</span>
            </div>

            @forelse ($broadcasts as $broadcast)
                @php
                    $progress = $broadcast->progress;
                    $expired = $broadcast->expires_at->isPast();
                @endphp
                <div class="px-5 py-4 border-b border-gray-100 last:border-b-0 flex gap-4" data-broadcast-row="{{ $broadcast->id }}">
                    @if ($broadcast->image_path)
                        <img src="{{ route('broadcasts.image', $broadcast) }}" alt="" class="w-20 h-20 object-cover rounded-lg border border-gray-200 shrink-0">
                    @endif

                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium text-gray-900">{{ $broadcast->title ?: 'Tanpa judul' }}</span>
                            <span class="text-xs px-2 py-0.5 rounded-full {{ $broadcast->isOnce() ? 'bg-blue-50 text-blue-700' : 'bg-purple-50 text-purple-700' }}">
                                {{ $broadcast->isOnce() ? 'Sekali per akun' : 'Setiap login' }}
                            </span>
                            @if ($expired)
                                <span class="text-xs px-2 py-0.5 rounded-full bg-gray-100 text-gray-600">Berakhir, menunggu dibersihkan</span>
                            @endif
                        </div>

                        @if ($broadcast->message)
                            <p class="text-sm text-gray-600 line-clamp-2 whitespace-pre-line">{{ $broadcast->message }}</p>
                        @endif

                        <div class="text-xs text-gray-500 flex flex-wrap gap-x-4 gap-y-1">
                            <span><i class="fas fa-users mr-1"></i>{{ $broadcast->audience === Broadcast::AUDIENCE_ALL ? 'Semua akun aktif' : $broadcast->recipients_count.' akun dipilih' }}</span>
                            <span><i class="fas fa-eye mr-1"></i>Dilihat {{ $progress['seen'] }} / {{ $progress['target'] }} akun</span>
                            <span><i class="fas fa-clock mr-1"></i>Berakhir {{ $broadcast->expires_at->copy()->setTimezone($tz)->translatedFormat('d M Y H:i') }} WIB</span>
                            <span><i class="fas fa-user mr-1"></i>{{ $broadcast->creator?->full_name ?: $broadcast->creator?->name ?: '-' }}</span>
                        </div>
                    </div>

                    <div class="shrink-0 flex flex-col sm:flex-row gap-1">
                    <button type="button" title="Tampilkan di saya" aria-label="Tampilkan di saya"
                            @click="$dispatch('broadcast-preview', @js(['title' => $broadcast->title, 'message' => $broadcast->message, 'image' => $broadcast->image_path ? route('broadcasts.image', $broadcast) : null]))"
                            class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-gray-600 hover:bg-gray-100">
                        <i class="fas fa-eye"></i>
                    </button>
                    <form method="POST" action="{{ route('admin.broadcasts.destroy', $broadcast) }}"
                          onsubmit="return confirm('Hapus broadcast ini? Pesan, gambar, dan riwayat tampilnya ikut dihapus.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" title="Hapus broadcast" aria-label="Hapus broadcast"
                                class="w-9 h-9 inline-flex items-center justify-center rounded-lg text-red-600 hover:bg-red-50">
                            <i class="fas fa-trash"></i>
                        </button>
                    </form>
                    </div>
                </div>
            @empty
                <div class="px-5 py-12 text-center text-sm text-gray-500">
                    <i class="fas fa-bullhorn text-3xl text-gray-300 mb-3 block"></i>
                    Belum ada broadcast aktif.
                </div>
            @endforelse
        </div>
    </div>

    {{-- Preview: the same card users get, shown only to you; nothing is saved or recorded. --}}
    <div x-data="{ open: false, item: { title: '', message: '', image: null } }" x-show="open" x-cloak
         @broadcast-preview.window="item = $event.detail; open = true" @keydown.escape.window="open = false"
         class="fixed inset-0 z-[70] flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Preview broadcast">
        <div class="absolute inset-0 bg-gray-900/60" @click="open = false"></div>
        <x-broadcast.panel item="item" data-broadcast-preview>
            <span class="mr-auto self-center text-xs text-gray-500"><i class="fas fa-eye mr-1"></i>Preview, hanya tampil di Anda</span>
            <button type="button" @click="open = false"
                    class="px-5 py-2 text-sm font-medium text-white bg-aergas-orange rounded-lg hover:opacity-90">Tutup</button>
        </x-broadcast.panel>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function broadcastForm(initial) {
        return {
            duration: initial.duration,
            audience: initial.audience,
            selected: initial.selected,
            users: initial.users,
            title: initial.title,
            message: initial.message,
            search: '',
            imagePreview: null,
            imageName: '',
            get canPreview() {
                return this.message.trim() !== '' || this.imagePreview !== null;
            },
            openPreview(item) {
                this.$dispatch('broadcast-preview', item);
            },
            clearImage() {
                if (this.imagePreview) URL.revokeObjectURL(this.imagePreview);
                this.imagePreview = null;
                this.imageName = '';
                this.$refs.image.value = '';
            },
            get filteredUsers() {
                const term = this.search.trim().toLowerCase();
                if (!term) return this.users;
                return this.users.filter(u => u.name.toLowerCase().includes(term) || (u.username || '').toLowerCase().includes(term));
            },
            previewImage(event) {
                const file = event.target.files[0];
                if (this.imagePreview) URL.revokeObjectURL(this.imagePreview);
                this.imagePreview = file ? URL.createObjectURL(file) : null;
                this.imageName = file ? file.name : '';
            },
        };
    }
</script>
@endpush
