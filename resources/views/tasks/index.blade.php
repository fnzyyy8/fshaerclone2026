@extends('layouts.app')

@section('title', 'Tugas Anda - Tanda Tangan Dokumen')
@section('page-title', 'Tugas Anda')

@section('content')
<div class="max-w-6xl mx-auto space-y-6"
     x-data="userTasksApp({
         tasks: @js($tasks),
         hasSignature: @js($user->hasSignature()),
         canCancelSignature: @js($user->isAdminLike()),
         signatureUrl: @js($user->getSignatureImageUrl()),
         profileSignatureUrl: @js(route('auth.me') . '#signature-section'),
         signUrl: @js(route('tasks.sign')),
         userName: @js($user->full_name ?: $user->name)
     })"
     x-init="init()">

    <!-- Header & Signature Status Card -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 p-5 sm:p-6">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="flex items-start gap-3.5">
                <div class="w-12 h-12 rounded-xl bg-gradient-to-br from-aergas-navy to-aergas-orange text-white flex items-center justify-center flex-shrink-0 shadow-sm">
                    <i class="fas fa-file-signature text-xl"></i>
                </div>
                <div>
                    <h2 class="text-lg sm:text-xl font-bold text-gray-900">Penandatanganan Dokumen Berita Acara</h2>
                    <p class="text-xs sm:text-sm text-gray-600 mt-0.5">
                        Daftar dokumen fungsi <strong>Dibuat oleh</strong> dan <strong>Pelaksana Tugas</strong> yang tanda tangan pelanggannya Anda ajukan.
                        Hanya Anda yang dapat menandatangani dokumen di daftar ini.
                    </p>
                </div>
            </div>

            <!-- Active Signature Mini-Card -->
            <div class="flex items-center gap-3 p-3 rounded-xl border flex-shrink-0"
                 :class="hasSignature ? 'bg-emerald-50/50 border-emerald-200' : 'bg-amber-50 border-amber-200'">
                <template x-if="hasSignature && signatureUrl">
                    <div class="flex items-center gap-3">
                        <div class="w-24 h-12 bg-white rounded-lg border border-gray-200 flex items-center justify-center p-1 overflow-hidden">
                            <img :src="signatureUrl" alt="Tanda Tangan Anda" class="max-h-10 max-w-full object-contain">
                        </div>
                        <div class="text-xs">
                            <div class="font-semibold text-emerald-800 flex items-center gap-1">
                                <i class="fas fa-check-circle"></i>
                                Tanda Tangan Siap
                            </div>
                            <a :href="profileSignatureUrl" class="text-aergas-navy hover:underline font-medium inline-block mt-0.5">
                                Ubah di My Profile
                            </a>
                        </div>
                    </div>
                </template>
                <template x-if="!hasSignature">
                    <div class="flex items-center gap-3">
                        <i class="fas fa-exclamation-triangle text-amber-600 text-lg"></i>
                        <div class="text-xs">
                            <div class="font-semibold text-amber-900">Tanda tangan belum diatur</div>
                            <a :href="profileSignatureUrl"
                               class="inline-flex items-center gap-1 mt-1 px-2.5 py-1 bg-aergas-navy text-white rounded-lg font-semibold hover:bg-aergas-navy-dark transition-colors">
                                <i class="fas fa-pen-nib"></i>
                                Atur di My Profile
                            </a>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <!-- Warning Banner if user has pending tasks but no signature -->
    <template x-if="!hasSignature && pendingTasks.length > 0">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900">
            <div class="flex items-start gap-2.5 text-sm">
                <i class="fas fa-info-circle text-amber-600 mt-0.5 flex-shrink-0"></i>
                <div>
                    Anda memiliki <strong x-text="pendingTasks.length"></strong> dokumen menunggu tanda tangan.
                    Silakan buat atau upload tanda tangan Anda di <strong>My Profile</strong> terlebih dahulu agar dapat menandatangani dokumen secara otomatis.
                </div>
            </div>
            <a :href="profileSignatureUrl"
               class="inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-aergas-navy hover:bg-aergas-navy-dark rounded-lg transition-colors flex-shrink-0">
                <i class="fas fa-user-edit"></i>
                Buka My Profile
            </a>
        </div>
    </template>

    <!-- Main Panel -->
    <div class="bg-white rounded-xl shadow-sm border border-gray-200 overflow-hidden">
        <!-- Tabs + Filters -->
        <div class="p-4 sm:p-5 border-b border-gray-200 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <!-- Status Tabs -->
            <div class="inline-flex p-1 bg-gray-100 rounded-xl self-start">
                <button type="button"
                        @click="activeTab = 'pending'"
                        class="inline-flex items-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg transition-all"
                        :class="activeTab === 'pending' ? 'bg-white text-aergas-navy shadow-sm' : 'text-gray-600 hover:text-gray-900'">
                    <i class="fas fa-clock"></i>
                    <span>Belum Ditandatangani</span>
                    <span class="px-2 py-0.5 text-xs rounded-full"
                          :class="pendingTasks.length > 0 ? 'bg-red-100 text-red-700' : 'bg-gray-200 text-gray-600'"
                          x-text="pendingTasks.length"></span>
                </button>
                <button type="button"
                        @click="activeTab = 'signed'"
                        class="inline-flex items-center gap-2 px-3.5 py-2 text-xs sm:text-sm font-semibold rounded-lg transition-all"
                        :class="activeTab === 'signed' ? 'bg-white text-aergas-navy shadow-sm' : 'text-gray-600 hover:text-gray-900'">
                    <i class="fas fa-check-double"></i>
                    <span>Sudah Ditandatangani</span>
                    <span class="px-2 py-0.5 text-xs rounded-full bg-emerald-100 text-emerald-700"
                          x-text="signedTasks.length"></span>
                </button>
            </div>

            <!-- Search & Type Filter -->
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                <select x-model="filterType" class="text-xs sm:text-sm">
                    <option value="">Semua Jenis BA</option>
                    <option value="ba_sk">BA SK (Pelaksana Tugas)</option>
                    <option value="ba_sr">BA SR (Pelaksana Tugas)</option>
                    <option value="ba_mgrt">BA MGRT (Dibuat oleh)</option>
                </select>
                <div class="relative">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
                    <input type="text"
                           x-model="search"
                           placeholder="Cari Reff ID / Nama pelanggan..."
                           class="w-full sm:w-60 pl-9 pr-3 py-2 text-xs sm:text-sm border border-gray-300 rounded-lg focus:outline-none focus:ring-2 focus:ring-aergas-navy focus:border-aergas-navy">
                </div>
            </div>
        </div>

        <!-- Sticky Bulk Action Toolbar (only in Pending tab when there are pending items) -->
        <template x-if="activeTab === 'pending' && pendingTasks.length > 0">
            <div class="px-4 sm:px-5 py-3.5 bg-aergas-light-blue/70 border-b border-aergas-navy/15 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-3">
                    <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                        <input type="checkbox"
                               :checked="allFilteredPendingSelected"
                               @change="toggleSelectAll($event.target.checked)"
                               class="w-4 h-4 rounded accent-[#049BD5] cursor-pointer">
                        <span class="text-xs sm:text-sm font-semibold text-gray-800">
                            Pilih Semua (<span x-text="selectedIds.length"></span>/<span x-text="pendingTasks.length"></span>)
                        </span>
                    </label>
                    <span class="text-xs text-gray-600 hidden md:inline">
                        • Hapus centang pada dokumen yang belum ingin Anda tandatangani dulu.
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button"
                            @click="signSelected()"
                            :disabled="!hasSignature || selectedIds.length === 0 || signing"
                            class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 text-xs sm:text-sm font-semibold text-white bg-gradient-to-r from-aergas-navy to-aergas-orange rounded-xl hover:shadow-md transition-all disabled:opacity-50 disabled:cursor-not-allowed">
                        <i class="fas" :class="signing ? 'fa-spinner fa-spin' : 'fa-signature'"></i>
                        <span x-text="signButtonLabel"></span>
                    </button>
                </div>
            </div>
        </template>

        <!-- Document List -->
        <div class="divide-y divide-gray-100">
            <template x-if="filteredTasks.length === 0">
                <div class="p-10 sm:p-14 text-center">
                    <div class="w-16 h-16 mx-auto rounded-full flex items-center justify-center mb-3"
                         :class="activeTab === 'pending' ? 'bg-emerald-50 text-emerald-500' : 'bg-gray-100 text-gray-400'">
                        <i class="fas text-2xl" :class="activeTab === 'pending' ? 'fa-check-circle' : 'fa-folder-open'"></i>
                    </div>
                    <h3 class="text-base font-semibold text-gray-900"
                        x-text="activeTab === 'pending' ? 'Semua Dokumen Sudah Ditandatangani' : 'Belum Ada Riwayat Dokumen'"></h3>
                    <p class="text-xs sm:text-sm text-gray-500 mt-1 max-w-md mx-auto"
                       x-text="activeTab === 'pending'
                           ? 'Tidak ada dokumen Berita Acara yang menunggu tanda tangan Anda saat ini.'
                           : 'Dokumen yang telah Anda tandatangani sebagai Dibuat oleh / Pelaksana Tugas akan tampil di sini.'"></p>
                </div>
            </template>

            <template x-for="task in filteredTasks" :key="task.id">
                <div class="p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center gap-4 transition-colors"
                     :class="!task.officer_signed && isSelected(task.id) ? 'bg-sky-50/40 hover:bg-sky-50/70' : 'hover:bg-gray-50/70'">
                    <!-- Checkbox (only for pending) -->
                    <div class="flex items-start gap-3 flex-1 min-w-0">
                        <template x-if="!task.officer_signed">
                            <input type="checkbox"
                                   :checked="isSelected(task.id)"
                                   @change="toggleItem(task.id, $event.target.checked)"
                                   class="mt-1 w-4 h-4 rounded accent-[#049BD5] cursor-pointer flex-shrink-0"
                                   :aria-label="'Pilih ' + task.ba_short_label + ' ' + task.nama_pelanggan">
                        </template>
                        <template x-if="task.officer_signed">
                            <div class="mt-0.5 w-6 h-6 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center flex-shrink-0">
                                <i class="fas fa-check text-xs"></i>
                            </div>
                        </template>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-aergas-navy/10 text-aergas-navy"
                                      x-text="task.ba_short_label"></span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-semibold"
                                      :class="task.function_label === 'Dibuat oleh' ? 'bg-purple-100 text-purple-800' : 'bg-teal-100 text-teal-800'">
                                    <i class="fas fa-user-tag text-[10px]"></i>
                                    <span x-text="task.function_label"></span>
                                </span>
                                <span class="text-xs font-mono text-gray-500" x-text="'Reff: ' + task.reff_id_pelanggan"></span>
                            </div>

                            <div class="mt-1.5 flex flex-wrap items-baseline gap-x-2 gap-y-0.5">
                                <h3 class="text-sm sm:text-base font-semibold text-gray-900 truncate" x-text="task.nama_pelanggan"></h3>
                                <span class="text-xs text-gray-500 truncate" x-text="task.ba_label"></span>
                            </div>

                            <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-gray-500">
                                <span>
                                    <i class="fas fa-map-marker-alt mr-1 text-gray-400"></i>
                                    <span x-text="task.alamat + (task.kelurahan && task.kelurahan !== '-' ? ', ' + task.kelurahan : '')"></span>
                                </span>
                                <span>
                                    <i class="fas fa-user-check mr-1 text-emerald-500"></i>
                                    TTD Pelanggan: <strong class="text-gray-700" x-text="task.customer_signed_at_formatted || '-'"></strong>
                                </span>
                                <template x-if="task.officer_signed">
                                    <span class="text-emerald-700 font-medium">
                                        <i class="fas fa-signature mr-1"></i>
                                        Ditandatangani: <span x-text="task.officer_signed_at_formatted"></span>
                                    </span>
                                </template>
                            </div>
                        </div>
                    </div>

                    <!-- Actions -->
                    <div class="flex flex-wrap items-center justify-end gap-2 flex-shrink-0 pl-7 sm:pl-0">
                        <template x-if="canCancelSignature && task.officer_signed">
                            <button type="button"
                                    @click="revokeOfficerSign(task)"
                                    :disabled="revokingId === task.id"
                                    class="inline-flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-red-600 bg-white border border-red-200 rounded-lg hover:bg-red-50 transition-colors disabled:opacity-50">
                                <i class="fas" :class="revokingId === task.id ? 'fa-spinner fa-spin' : 'fa-ban'"></i>
                                <span>Batalkan TTD</span>
                            </button>
                        </template>
                        <button type="button"
                                @click="openPreview(task)"
                                class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-aergas-navy bg-white border border-aergas-navy/30 rounded-lg hover:bg-aergas-light-blue transition-colors">
                            <i class="fas fa-eye"></i>
                            <span>Preview Dokumen</span>
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

    <!-- Document Preview Modal (PDF.js fit-to-width + iframe fallback) -->
    <div x-show="previewModalOpen"
         x-cloak
         class="fixed inset-0 z-[10050] flex items-center justify-center bg-slate-900/75 backdrop-blur-sm p-0 sm:p-4"
         @keydown.escape.window="closePreview()"
         @click.self="closePreview()">
        <div class="w-full max-w-4xl h-[100dvh] sm:h-[90dvh] bg-white rounded-none sm:rounded-2xl shadow-2xl overflow-hidden flex flex-col">
            <!-- Modal Header -->
            <div class="px-4 py-3 sm:px-5 sm:py-3.5 bg-gradient-to-r from-aergas-navy to-aergas-orange text-white flex items-center justify-between gap-3 flex-shrink-0">
                <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-file-pdf"></i>
                        <h3 class="text-sm sm:text-base font-semibold truncate"
                            x-text="previewTask ? (previewTask.ba_label + ' — ' + previewTask.nama_pelanggan) : 'Preview Dokumen'"></h3>
                    </div>
                    <p class="text-xs text-white/90 truncate mt-0.5"
                       x-text="previewTask ? ('Reff ID: ' + previewTask.reff_id_pelanggan + ' • Fungsi: ' + previewTask.function_label) : ''"></p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    <a :href="previewUrl"
                       target="_blank"
                       rel="noopener"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium bg-white/15 hover:bg-white/25 text-white rounded-lg transition-colors">
                        <i class="fas fa-external-link-alt"></i>
                        <span class="hidden sm:inline">Tab Baru</span>
                    </a>
                    <button type="button"
                            @click="closePreview()"
                            class="w-9 h-9 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center transition-colors"
                            aria-label="Tutup">
                        <i class="fas fa-times"></i>
                    </button>
                </div>
            </div>

            <!-- Modal Body (PDF Viewer) -->
            <div id="taskPreviewContainer"
                 class="relative flex-1 min-h-0 bg-slate-200/80 overflow-y-auto overflow-x-hidden">
                <div x-show="previewLoading"
                     class="absolute inset-0 z-10 flex flex-col items-center justify-center bg-slate-100/95 text-slate-600 gap-2 p-4 text-center">
                    <div class="w-8 h-8 border-4 border-gray-200 border-t-aergas-navy rounded-full animate-spin"></div>
                    <span class="text-xs sm:text-sm font-medium">Memuat preview dokumen...</span>
                </div>
                <div id="taskPdfPages" class="hidden flex-col items-center gap-3 p-2 sm:p-4 w-full"></div>
                <iframe id="taskPreviewFrame"
                        title="Preview Dokumen Berita Acara"
                        class="hidden w-full h-full min-h-[420px] bg-white"></iframe>
            </div>

            <!-- Modal Footer -->
            <div class="px-4 py-3 sm:px-5 bg-gray-50 border-t border-gray-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 flex-shrink-0">
                <template x-if="previewTask && !previewTask.officer_signed">
                    <label class="inline-flex items-center gap-2 text-xs sm:text-sm text-gray-700 cursor-pointer select-none">
                        <input type="checkbox"
                               :checked="isSelected(previewTask.id)"
                               @change="toggleItem(previewTask.id, $event.target.checked)"
                               class="w-4 h-4 rounded accent-[#049BD5] cursor-pointer">
                        <span>Sertakan dokumen ini saat tanda tangan otomatis</span>
                    </label>
                </template>
                <template x-if="previewTask && previewTask.officer_signed">
                    <div class="text-xs sm:text-sm text-emerald-700 font-medium flex items-center gap-1.5">
                        <i class="fas fa-check-circle"></i>
                        <span>Sudah ditandatangani pada <span x-text="previewTask.officer_signed_at_formatted"></span></span>
                    </div>
                </template>

                <div class="flex items-center justify-end gap-2">
                    <button type="button"
                            @click="closePreview()"
                            class="px-4 py-2 text-xs sm:text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-100 transition-colors">
                        Tutup
                    </button>
                    <template x-if="previewTask && !previewTask.officer_signed">
                        <button type="button"
                                @click="signSingle(previewTask.id)"
                                :disabled="!hasSignature || signing"
                                class="inline-flex items-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-semibold text-white bg-gradient-to-r from-aergas-navy to-aergas-orange rounded-lg hover:shadow transition-all disabled:opacity-50">
                            <i class="fas" :class="signing ? 'fa-spinner fa-spin' : 'fa-signature'"></i>
                            <span>Tandatangani Dokumen Ini</span>
                        </button>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let taskPdfJsPromise = null;
function loadTaskPdfJs() {
    if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
    if (taskPdfJsPromise) return taskPdfJsPromise;
    taskPdfJsPromise = new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js';
        script.async = true;
        script.onload = () => {
            if (window.pdfjsLib) {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc =
                    'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
                resolve(window.pdfjsLib);
            } else {
                reject(new Error('pdfjsLib unavailable'));
            }
        };
        script.onerror = () => reject(new Error('Failed to load PDF.js'));
        document.head.appendChild(script);
    });
    return taskPdfJsPromise;
}

function userTasksApp(config) {
    return {
        tasks: config.tasks || [],
        hasSignature: Boolean(config.hasSignature),
        canCancelSignature: Boolean(config.canCancelSignature),
        signatureUrl: config.signatureUrl || null,
        profileSignatureUrl: config.profileSignatureUrl,
        signUrl: config.signUrl,
        userName: config.userName,

        activeTab: 'pending',
        filterType: '',
        search: '',
        selectedIds: [],
        signing: false,
        revokingId: null,

        previewModalOpen: false,
        previewTask: null,
        previewUrl: '',
        previewLoading: false,
        renderToken: 0,

        init() {
            // Pilih semua dokumen pending secara default agar 1 klik langsung menandatangani semuanya
            this.selectedIds = this.pendingTasks.map(t => t.id);
        },

        get pendingTasks() {
            return this.tasks.filter(t => !t.officer_signed);
        },

        get signedTasks() {
            return this.tasks.filter(t => t.officer_signed);
        },

        get filteredTasks() {
            const list = this.activeTab === 'pending' ? this.pendingTasks : this.signedTasks;
            const q = this.search.trim().toLowerCase();
            return list.filter(t => {
                if (this.filterType && t.ba_type !== this.filterType) return false;
                if (!q) return true;
                return (t.reff_id_pelanggan || '').toLowerCase().includes(q)
                    || (t.nama_pelanggan || '').toLowerCase().includes(q)
                    || (t.ba_short_label || '').toLowerCase().includes(q)
                    || (t.function_label || '').toLowerCase().includes(q);
            });
        },

        get allFilteredPendingSelected() {
            const pending = this.filteredTasks.filter(t => !t.officer_signed);
            if (pending.length === 0) return false;
            return pending.every(t => this.selectedIds.includes(t.id));
        },

        get signButtonLabel() {
            if (this.signing) return 'Menandatangani...';
            const total = this.pendingTasks.length;
            const count = this.selectedIds.length;
            if (count === 0) return 'Pilih Dokumen untuk Ditandatangani';
            if (count === total) return `Tanda Tangani Semua (${count} Dokumen)`;
            return `Tanda Tangani Terpilih (${count} dari ${total})`;
        },

        isSelected(id) {
            return this.selectedIds.includes(id);
        },

        toggleItem(id, checked) {
            if (checked) {
                if (!this.selectedIds.includes(id)) this.selectedIds.push(id);
            } else {
                this.selectedIds = this.selectedIds.filter(i => i !== id);
            }
        },

        toggleSelectAll(checked) {
            const visibleIds = this.filteredTasks.filter(t => !t.officer_signed).map(t => t.id);
            if (checked) {
                const set = new Set([...this.selectedIds, ...visibleIds]);
                this.selectedIds = Array.from(set);
            } else {
                const removeSet = new Set(visibleIds);
                this.selectedIds = this.selectedIds.filter(id => !removeSet.has(id));
            }
        },

        updateSidebarBullets(pendingCount) {
            document.querySelectorAll('[data-tasks-bullet]').forEach(el => {
                if (pendingCount > 0) {
                    el.classList.remove('hidden');
                } else {
                    el.classList.add('hidden');
                }
            });
        },

        async performSign(ids) {
            if (!this.hasSignature) {
                window.showToast?.('warning', 'Silakan atur tanda tangan Anda di My Profile terlebih dahulu.');
                return;
            }
            if (!ids || ids.length === 0) {
                window.showToast?.('warning', 'Pilih minimal satu dokumen untuk ditandatangani.');
                return;
            }

            const label = ids.length === 1
                ? '1 dokumen yang dipilih'
                : `${ids.length} dokumen yang dipilih`;

            const confirmed = typeof window.showConfirm === 'function'
                ? await window.showConfirm({
                    title: 'Konfirmasi Tanda Tangan',
                    text: `Bubuhkan tanda tangan Anda (${this.userName}) pada ${label}?`,
                    confirmText: 'Ya, Tandatangani',
                    cancelText: 'Batal',
                })
                : confirm(`Bubuhkan tanda tangan Anda pada ${label}?`);

            if (!confirmed) return;

            this.signing = true;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(this.signUrl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({ items: ids }),
                });

                const json = await res.json();
                if (!res.ok || !json.success) {
                    window.showToast?.('error', json.message || 'Gagal menandatangani dokumen.');
                    return;
                }

                this.tasks = json.tasks || [];
                this.selectedIds = this.pendingTasks.map(t => t.id);
                this.updateSidebarBullets(json.pending_count ?? this.pendingTasks.length);

                window.showToast?.('success', json.message || 'Dokumen berhasil ditandatangani.');

                if (this.previewModalOpen && this.previewTask) {
                    const refreshed = this.tasks.find(t => t.id === this.previewTask.id);
                    if (refreshed) {
                        this.previewTask = refreshed;
                        this.loadPreviewPdf(refreshed);
                    }
                }
            } catch (err) {
                window.showToast?.('error', 'Terjadi kesalahan jaringan saat menandatangani dokumen.');
            } finally {
                this.signing = false;
            }
        },

        signSelected() {
            this.performSign([...this.selectedIds]);
        },

        signSingle(id) {
            this.performSign([id]);
        },

        async revokeOfficerSign(task) {
            if (!this.canCancelSignature || !task) return;

            const confirmed = typeof window.showConfirm === 'function'
                ? await window.showConfirm({
                    title: `Batalkan TTD ${task.function_label}?`,
                    text: `Tanda tangan ${task.function_label} untuk ${task.ba_short_label} (${task.nama_pelanggan}) akan dibatalkan dan kembali ke daftar Belum Ditandatangani.`,
                    confirmText: 'Ya, Batalkan',
                    cancelText: 'Tutup',
                })
                : confirm(`Batalkan tanda tangan ${task.function_label} untuk ${task.ba_short_label}?`);

            if (!confirmed) return;

            this.revokingId = task.id;
            try {
                const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
                const res = await fetch(`/tugas-anda/${encodeURIComponent(task.reff_id_pelanggan)}/${encodeURIComponent(task.ba_type)}`, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });
                const json = await res.json();
                if (!res.ok || !json.success) {
                    window.showToast?.('error', json.message || 'Gagal membatalkan tanda tangan.');
                    return;
                }

                this.tasks = json.tasks || [];
                this.selectedIds = this.pendingTasks.map(t => t.id);
                this.updateSidebarBullets(json.pending_count ?? this.pendingTasks.length);
                window.showToast?.('success', json.message || 'Tanda tangan berhasil dibatalkan.');
            } catch (err) {
                window.showToast?.('error', 'Terjadi kesalahan jaringan saat membatalkan tanda tangan.');
            } finally {
                this.revokingId = null;
            }
        },

        openPreview(task) {
            this.previewTask = task;
            this.previewModalOpen = true;
            document.body.style.overflow = 'hidden';
            this.$nextTick(() => this.loadPreviewPdf(task));
        },

        closePreview() {
            this.renderToken++;
            this.previewModalOpen = false;
            document.body.style.overflow = '';
            const frame = document.getElementById('taskPreviewFrame');
            const pages = document.getElementById('taskPdfPages');
            if (frame) frame.src = 'about:blank';
            if (pages) pages.innerHTML = '';
        },

        async loadPreviewPdf(task) {
            const myToken = ++this.renderToken;
            const url = task.preview_url + (task.preview_url.includes('?') ? '&' : '?') + 't=' + Date.now();
            this.previewUrl = url;
            this.previewLoading = true;

            const container = document.getElementById('taskPreviewContainer');
            const pagesEl = document.getElementById('taskPdfPages');
            const frame = document.getElementById('taskPreviewFrame');

            pagesEl.innerHTML = '';
            pagesEl.classList.add('hidden');
            pagesEl.classList.remove('flex');
            frame.classList.add('hidden');
            frame.src = 'about:blank';

            try {
                const [pdfjsLib, response] = await Promise.all([
                    loadTaskPdfJs(),
                    fetch(url, { credentials: 'same-origin' }),
                ]);
                if (myToken !== this.renderToken) return;
                if (!response.ok) throw new Error('HTTP ' + response.status);

                const buf = await response.arrayBuffer();
                if (myToken !== this.renderToken) return;

                const pdfDoc = await pdfjsLib.getDocument({ data: buf }).promise;
                if (myToken !== this.renderToken) return;

                const containerWidth = Math.max((container?.clientWidth || 720) - 24, 260);
                const dpr = Math.min(Math.max(window.devicePixelRatio || 1, 1), 2);

                for (let pageNum = 1; pageNum <= pdfDoc.numPages; pageNum++) {
                    const page = await pdfDoc.getPage(pageNum);
                    if (myToken !== this.renderToken) return;

                    const baseVp = page.getViewport({ scale: 1 });
                    const fitScale = containerWidth / baseVp.width;
                    const renderVp = page.getViewport({ scale: fitScale * dpr });

                    const canvas = document.createElement('canvas');
                    canvas.width = Math.round(renderVp.width);
                    canvas.height = Math.round(renderVp.height);
                    canvas.className = 'w-full h-auto bg-white rounded-lg shadow-sm border border-gray-200 block';

                    await page.render({ canvasContext: canvas.getContext('2d'), viewport: renderVp }).promise;
                    if (myToken !== this.renderToken) return;
                    pagesEl.appendChild(canvas);
                }

                pagesEl.classList.remove('hidden');
                pagesEl.classList.add('flex');
                if (container) container.scrollTop = 0;
                this.previewLoading = false;
            } catch (err) {
                if (myToken !== this.renderToken) return;
                frame.classList.remove('hidden');
                frame.onload = () => { this.previewLoading = false; };
                frame.src = url;
            }
        },
    };
}
</script>
@endsection
