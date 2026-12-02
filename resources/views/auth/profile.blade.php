@extends('layouts.app')

@section('title', 'My Profile')
@section('page-title', 'My Profile')

@section('content')
<div class="max-w-4xl mx-auto space-y-6">
    <!-- Profile Header -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex items-center space-x-6">
            <div class="w-20 h-20 bg-gradient-to-br from-aergas-navy to-aergas-orange rounded-full flex items-center justify-center text-white text-2xl font-bold shadow-lg">
                {{ substr($user->name, 0, 1) }}
            </div>
            <div class="flex-1">
                <h1 class="text-2xl font-bold text-gray-900">{{ $user->full_name ?: $user->name }}</h1>
                <p class="text-gray-600">{{ $user->username }}</p>
                <div class="flex flex-wrap gap-2 mt-2">
                    @foreach($user->getAllActiveRoles() as $role)
                        <span class="px-3 py-1 bg-aergas-orange/10 text-aergas-orange text-xs font-medium rounded-full border border-aergas-orange/20">
                            {{ ucfirst(str_replace('_', ' ', $role)) }}
                        </span>
                    @endforeach
                </div>
            </div>
            <div class="text-right">
                <p class="text-sm text-gray-500">Last Login</p>
                <p class="text-sm font-medium text-gray-900">
                    {{ $user->last_login ? $user->last_login->format('M d, Y - H:i') : 'Never' }}
                </p>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Profile Information -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <div class="flex items-center justify-between mb-6">
                <h2 class="text-lg font-semibold text-gray-900">Profile Information</h2>
                <button type="button"
                        onclick="toggleEditMode()"
                        class="px-4 py-2 bg-aergas-orange text-white text-sm font-medium rounded-lg hover:bg-aergas-orange/90 transition-colors">
                    <i class="fas fa-edit mr-2"></i>
                    Edit Profile
                </button>
            </div>

            <form id="profileForm" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Full Name</label>
                    <input type="text"
                           name="full_name"
                           id="full_name"
                           value="{{ $user->full_name ?: $user->name }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent transition-all"
                           disabled>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Username</label>
                    <input type="text"
                           value="{{ $user->username }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg bg-gray-50 text-gray-500"
                           disabled readonly>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Email</label>
                    <input type="email"
                           name="email"
                           id="email"
                           value="{{ $user->email }}"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent transition-all"
                           disabled>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Account Status</label>
                    <div class="flex items-center">
                        <span class="px-3 py-1 {{ $user->is_active ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }} text-sm font-medium rounded-full">
                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                        </span>
                    </div>
                </div>

                <div id="editButtons" class="hidden pt-4 border-t border-gray-200">
                    <div class="flex space-x-3">
                        <button type="submit"
                                class="px-4 py-2 bg-aergas-orange text-white text-sm font-medium rounded-lg hover:bg-aergas-orange/90 transition-colors">
                            <i class="fas fa-save mr-2"></i>
                            Save Changes
                        </button>
                        <button type="button"
                                onclick="cancelEdit()"
                                class="px-4 py-2 bg-gray-300 text-gray-700 text-sm font-medium rounded-lg hover:bg-gray-400 transition-colors">
                            <i class="fas fa-times mr-2"></i>
                            Cancel
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Change Password -->
        <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-6">Change Password</h2>

            <form id="passwordForm" class="space-y-4">
                @csrf

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Current Password</label>
                    <input type="password"
                           name="current_password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent transition-all"
                           required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">New Password</label>
                    <input type="password"
                           name="new_password"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent transition-all"
                           required>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-2">Confirm New Password</label>
                    <input type="password"
                           name="new_password_confirmation"
                           class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange focus:border-transparent transition-all"
                           required>
                </div>

                <div class="pt-4">
                    <button type="submit"
                            class="w-full px-4 py-2 bg-aergas-navy text-white text-sm font-medium rounded-lg hover:bg-aergas-navy/90 transition-colors">
                        <i class="fas fa-key mr-2"></i>
                        Change Password
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Personal Signature Module -->
    <div id="signature-section" class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-6">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg bg-gradient-to-br from-aergas-navy to-aergas-orange text-white flex items-center justify-center flex-shrink-0">
                    <i class="fas fa-signature text-lg"></i>
                </div>
                <div>
                    <h2 class="text-lg font-semibold text-gray-900">Tanda Tangan Saya</h2>
                    <p class="text-xs sm:text-sm text-gray-500">Digunakan otomatis untuk menandatangani dokumen Berita Acara (Dibuat oleh &amp; Pelaksana Tugas) di menu Tugas Anda.</p>
                </div>
            </div>
            <span id="userSigStatusBadge"
                  class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold self-start sm:self-auto {{ $user->hasSignature() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' }}">
                <i class="fas {{ $user->hasSignature() ? 'fa-check-circle' : 'fa-exclamation-circle' }}"></i>
                <span>{{ $user->hasSignature() ? 'Tersimpan' : 'Belum Diatur' }}</span>
            </span>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Current Saved Signature Preview -->
            <div class="lg:col-span-5 flex flex-col justify-between rounded-xl border border-gray-200 bg-gray-50/70 p-4">
                <div>
                    <div class="flex items-center justify-between mb-3">
                        <span class="text-xs font-semibold uppercase tracking-wide text-gray-600">Tanda Tangan Aktif</span>
                        <span id="userSigUpdatedAt" class="text-xs text-gray-500">
                            {{ $user->signature_updated_at ? 'Diperbarui ' . $user->signature_updated_at->format('d/m/Y H:i') : '' }}
                        </span>
                    </div>

                    <div id="userSigPreviewBox"
                         class="h-44 rounded-lg border border-gray-200 bg-white flex items-center justify-center p-4 overflow-hidden">
                        @if($user->hasSignature())
                            <img id="userSigPreviewImg"
                                 src="{{ $user->getSignatureImageUrl() }}"
                                 alt="Tanda Tangan {{ $user->full_name ?: $user->name }}"
                                 class="max-h-36 max-w-full object-contain">
                        @else
                            <div id="userSigEmptyState" class="text-center text-gray-400">
                                <i class="fas fa-pen-nib text-3xl mb-2 opacity-50"></i>
                                <p class="text-xs sm:text-sm font-medium text-gray-500">Belum ada tanda tangan</p>
                                <p class="text-xs text-gray-400 mt-0.5">Buat baru atau upload gambar tanda tangan di samping.</p>
                            </div>
                        @endif
                    </div>
                </div>

                <div class="mt-4 pt-3 border-t border-gray-200 flex items-center justify-between gap-2">
                    <div class="text-xs text-gray-500 truncate">
                        Atas nama: <strong class="text-gray-800">{{ $user->full_name ?: $user->name }}</strong>
                    </div>
                    <button type="button"
                            id="userSigDeleteBtn"
                            class="{{ $user->hasSignature() ? '' : 'hidden' }} inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-600 bg-white border border-red-200 rounded-lg hover:bg-red-50 transition-colors flex-shrink-0">
                        <i class="fas fa-trash-alt"></i>
                        Hapus
                    </button>
                </div>
            </div>

            <!-- Draw or Upload Signature -->
            <div class="lg:col-span-7">
                <!-- Mode Tabs -->
                <div class="inline-flex p-1 bg-gray-100 rounded-xl mb-4 w-full sm:w-auto">
                    <button type="button" id="sigTabDrawBtn"
                            class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all">
                        <i class="fas fa-pen-nib"></i>
                        Buat Tanda Tangan Baru
                    </button>
                    <button type="button" id="sigTabUploadBtn"
                            class="flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-gray-600 hover:text-gray-900 transition-all">
                        <i class="fas fa-upload"></i>
                        Upload Tanda Tangan
                    </button>
                </div>

                <!-- Tab 1: Draw Canvas -->
                <div id="sigDrawPanel" class="space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold uppercase tracking-wide text-gray-600">Kanvas Tanda Tangan</span>
                        <div class="flex items-center gap-1.5">
                            <button type="button" id="profileSigUndoBtn"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                                <i class="fas fa-undo"></i> Undo
                            </button>
                            <button type="button" id="profileSigClearBtn"
                                    class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                                <i class="fas fa-eraser"></i> Bersihkan
                            </button>
                        </div>
                    </div>

                    <div class="relative rounded-xl border-2 border-dashed border-gray-300 bg-white overflow-hidden touch-none select-none">
                        <canvas id="profileSigCanvas" class="block w-full h-48 cursor-crosshair"></canvas>
                        <div id="profileSigPlaceholder"
                             class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-gray-400 px-4 text-center">
                            <i class="fas fa-pen-fancy text-2xl mb-1.5 opacity-60"></i>
                            <span class="text-xs sm:text-sm">Gambar tanda tangan Anda di area ini</span>
                        </div>
                        <div class="pointer-events-none absolute bottom-5 left-6 right-6 border-b border-gray-200"></div>
                    </div>

                    <div class="flex justify-end">
                        <button type="button" id="profileSigSaveDrawBtn"
                                class="inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-aergas-navy to-aergas-orange text-white text-sm font-semibold rounded-lg hover:shadow-md transition-all disabled:opacity-60">
                            <i class="fas fa-save"></i>
                            <span>Simpan Tanda Tangan</span>
                        </button>
                    </div>
                </div>

                <!-- Tab 2: Upload File -->
                <div id="sigUploadPanel" class="hidden space-y-3">
                    <label for="profileSigFileInput"
                           id="profileSigDropzone"
                           class="flex flex-col items-center justify-center w-full h-44 px-4 border-2 border-dashed border-gray-300 rounded-xl bg-gray-50/50 hover:bg-aergas-light-blue/40 hover:border-aergas-navy cursor-pointer transition-colors text-center">
                        <div id="profileSigUploadPrompt" class="flex flex-col items-center">
                            <i class="fas fa-cloud-upload-alt text-3xl text-aergas-navy mb-2"></i>
                            <p class="text-sm font-medium text-gray-700">Klik untuk pilih file atau seret gambar ke sini</p>
                            <p class="text-xs text-gray-500 mt-1">Format PNG, JPG, JPEG, WEBP (Maksimal 2MB)</p>
                        </div>
                        <div id="profileSigUploadPreviewWrap" class="hidden flex-col items-center gap-2 max-h-36">
                            <img id="profileSigUploadPreview" src="" alt="Preview Upload" class="max-h-28 max-w-full object-contain rounded">
                            <span id="profileSigUploadFilename" class="text-xs font-medium text-gray-600 truncate max-w-xs"></span>
                        </div>
                        <input id="profileSigFileInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden">
                    </label>

                    <label class="flex items-start gap-2.5 p-3 rounded-lg bg-gray-50 border border-gray-200 cursor-pointer select-none">
                        <input type="checkbox" id="profileSigRemoveBg" checked
                               class="mt-0.5 w-4 h-4 rounded accent-[#049BD5] cursor-pointer flex-shrink-0">
                        <span class="text-xs text-gray-700 leading-relaxed">
                            <strong class="text-gray-900">Hapus latar belakang putih otomatis</strong> — disarankan untuk foto/scan tanda tangan di kertas putih agar hasilnya transparan dan rapi di dokumen PDF.
                        </span>
                    </label>

                    <div class="flex items-center justify-between gap-2">
                        <button type="button" id="profileSigResetUploadBtn"
                                class="hidden inline-flex items-center gap-1.5 px-3 py-2 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                            <i class="fas fa-times"></i> Ganti File
                        </button>
                        <button type="button" id="profileSigSaveUploadBtn"
                                class="ml-auto inline-flex items-center gap-2 px-5 py-2.5 bg-gradient-to-r from-aergas-navy to-aergas-orange text-white text-sm font-semibold rounded-lg hover:shadow-md transition-all disabled:opacity-60">
                            <i class="fas fa-upload"></i>
                            <span>Upload &amp; Simpan</span>
                        </button>
                    </div>
                </div>

                <!-- Inline error -->
                <div id="profileSigError" class="hidden mt-3 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm"></div>
            </div>
        </div>
    </div>

    <!-- Account Information -->
    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-6">
        <h2 class="text-lg font-semibold text-gray-900 mb-6">Account Information</h2>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            <div>
                <p class="text-sm font-medium text-gray-500">Member Since</p>
                <p class="text-lg text-gray-900">{{ $user->created_at->format('M d, Y') }}</p>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-500">Last Login</p>
                <p class="text-lg text-gray-900">
                    {{ $user->last_login ? $user->last_login->diffForHumans() : 'Never' }}
                </p>
            </div>
            <div>
                <p class="text-sm font-medium text-gray-500">Active Roles</p>
                <p class="text-lg text-gray-900">{{ count($user->getAllActiveRoles()) }}</p>
            </div>
        </div>
    </div>
</div>

<script>
let isEditMode = false;
let originalValues = {};

function toggleEditMode() {
    isEditMode = !isEditMode;
    const inputs = document.querySelectorAll('#profileForm input[name]');
    const editButtons = document.getElementById('editButtons');

    if (isEditMode) {
        // Store original values
        inputs.forEach(input => {
            if (!input.readOnly) {
                originalValues[input.name] = input.value;
                input.disabled = false;
            }
        });
        editButtons.classList.remove('hidden');
    } else {
        inputs.forEach(input => {
            if (!input.readOnly) {
                input.disabled = true;
            }
        });
        editButtons.classList.add('hidden');
    }
}

function cancelEdit() {
    // Restore original values
    Object.keys(originalValues).forEach(name => {
        const input = document.querySelector(`#profileForm input[name="${name}"]`);
        if (input) {
            input.value = originalValues[name];
        }
    });

    toggleEditMode();
}

// Profile form submission
document.getElementById('profileForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());

    try {
        const response = await fetch('{{ route("profile.update") }}', {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json'
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (result.success) {
            showToast('success', result.message);
            toggleEditMode();
            // Update the header name if changed
            if (data.full_name) {
                document.querySelector('h1').textContent = data.full_name;
            }
        } else {
            showToast('error', result.message || 'Failed to update profile');
        }
    } catch (error) {
        console.error('Profile update error:', error);
        showToast('error', 'Network error occurred');
    }
});

// Password form submission
document.getElementById('passwordForm').addEventListener('submit', async function(e) {
    e.preventDefault();

    const formData = new FormData(this);
    const data = Object.fromEntries(formData.entries());

    try {
        const response = await fetch('{{ route("password.change") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                'Accept': 'application/json'
            },
            body: JSON.stringify(data)
        });

        const result = await response.json();

        if (result.success) {
            showToast('success', result.message);
            this.reset();
        } else {
            showToast('error', result.message || 'Failed to change password');
        }
    } catch (error) {
        console.error('Password change error:', error);
        showToast('error', 'Network error occurred');
    }
});

function showToast(type, message) {
    // Use the global toast function if available
    if (typeof window.showToast === 'function') {
        window.showToast(type, message);
    } else {
        alert(message);
    }
}

// =========================================================================
// Personal Signature Module (Draw & Upload)
// =========================================================================
(function () {
    const canvas = document.getElementById('profileSigCanvas');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    const placeholder = document.getElementById('profileSigPlaceholder');
    const tabDrawBtn = document.getElementById('sigTabDrawBtn');
    const tabUploadBtn = document.getElementById('sigTabUploadBtn');
    const drawPanel = document.getElementById('sigDrawPanel');
    const uploadPanel = document.getElementById('sigUploadPanel');
    const undoBtn = document.getElementById('profileSigUndoBtn');
    const clearBtn = document.getElementById('profileSigClearBtn');
    const saveDrawBtn = document.getElementById('profileSigSaveDrawBtn');

    const fileInput = document.getElementById('profileSigFileInput');
    const dropzone = document.getElementById('profileSigDropzone');
    const uploadPrompt = document.getElementById('profileSigUploadPrompt');
    const uploadPreviewWrap = document.getElementById('profileSigUploadPreviewWrap');
    const uploadPreviewImg = document.getElementById('profileSigUploadPreview');
    const uploadFilename = document.getElementById('profileSigUploadFilename');
    const removeBgCheckbox = document.getElementById('profileSigRemoveBg');
    const resetUploadBtn = document.getElementById('profileSigResetUploadBtn');
    const saveUploadBtn = document.getElementById('profileSigSaveUploadBtn');

    const errorBox = document.getElementById('profileSigError');
    const previewBox = document.getElementById('userSigPreviewBox');
    const statusBadge = document.getElementById('userSigStatusBadge');
    const updatedAtEl = document.getElementById('userSigUpdatedAt');
    const deleteBtn = document.getElementById('userSigDeleteBtn');

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const storeUrl = '{{ route("profile.signature.store") }}';
    const deleteUrl = '{{ route("profile.signature.destroy") }}';

    const state = {
        mode: 'draw',
        drawing: false,
        dpr: Math.max(window.devicePixelRatio || 1, 1),
        cssW: 0,
        cssH: 0,
        strokes: [],
        currentStroke: [],
        selectedFile: null,
    };

    function showError(msg) {
        errorBox.textContent = msg;
        errorBox.classList.remove('hidden');
    }

    function hideError() {
        errorBox.textContent = '';
        errorBox.classList.add('hidden');
    }

    function switchTab(mode) {
        state.mode = mode;
        hideError();
        const isDraw = mode === 'draw';

        drawPanel.classList.toggle('hidden', !isDraw);
        uploadPanel.classList.toggle('hidden', isDraw);

        tabDrawBtn.className = isDraw
            ? 'flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all'
            : 'flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-gray-600 hover:text-gray-900 transition-all';

        tabUploadBtn.className = !isDraw
            ? 'flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all'
            : 'flex-1 sm:flex-initial inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-gray-600 hover:text-gray-900 transition-all';

        if (isDraw) {
            requestAnimationFrame(() => resizeCanvas());
        }
    }

    tabDrawBtn.addEventListener('click', () => switchTab('draw'));
    tabUploadBtn.addEventListener('click', () => switchTab('upload'));

    function resizeCanvas() {
        const rect = canvas.getBoundingClientRect();
        if (!rect.width || !rect.height) return;

        const dpr = Math.max(window.devicePixelRatio || 1, 1);
        const targetW = Math.round(rect.width * dpr);
        const targetH = Math.round(rect.height * dpr);

        if (canvas.width === targetW && canvas.height === targetH && state.dpr === dpr) {
            return;
        }

        if (state.cssW > 0 && state.cssH > 0 && state.strokes.length > 0) {
            const rx = rect.width / state.cssW;
            const ry = rect.height / state.cssH;
            for (const stroke of state.strokes) {
                for (const pt of stroke) {
                    pt.x *= rx;
                    pt.y *= ry;
                }
            }
        }

        state.dpr = dpr;
        state.cssW = rect.width;
        state.cssH = rect.height;
        canvas.width = targetW;
        canvas.height = targetH;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        redraw();
    }

    function redraw() {
        const w = state.cssW || canvas.getBoundingClientRect().width;
        const h = state.cssH || canvas.getBoundingClientRect().height;
        ctx.setTransform(state.dpr, 0, 0, state.dpr, 0, 0);
        ctx.clearRect(0, 0, w, h);
        ctx.lineCap = 'round';
        ctx.lineJoin = 'round';
        ctx.strokeStyle = '#0f172a';
        ctx.lineWidth = 2.6;

        for (const stroke of state.strokes) {
            if (!stroke.length) continue;
            ctx.beginPath();
            if (stroke.length === 1) {
                ctx.arc(stroke[0].x, stroke[0].y, 1.3, 0, Math.PI * 2);
                ctx.fillStyle = '#0f172a';
                ctx.fill();
            } else {
                ctx.moveTo(stroke[0].x, stroke[0].y);
                for (let i = 1; i < stroke.length; i++) {
                    const prev = stroke[i - 1];
                    const curr = stroke[i];
                    ctx.quadraticCurveTo(prev.x, prev.y, (prev.x + curr.x) / 2, (prev.y + curr.y) / 2);
                }
                const last = stroke[stroke.length - 1];
                ctx.lineTo(last.x, last.y);
                ctx.stroke();
            }
        }

        placeholder.classList.toggle('hidden', state.strokes.length > 0);
    }

    function getPoint(e) {
        const rect = canvas.getBoundingClientRect();
        const scaleX = state.cssW ? (state.cssW / rect.width) : 1;
        const scaleY = state.cssH ? (state.cssH / rect.height) : 1;
        return {
            x: (e.clientX - rect.left) * scaleX,
            y: (e.clientY - rect.top) * scaleY,
        };
    }

    function exportCroppedPng() {
        let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        for (const stroke of state.strokes) {
            for (const pt of stroke) {
                if (pt.x < minX) minX = pt.x;
                if (pt.y < minY) minY = pt.y;
                if (pt.x > maxX) maxX = pt.x;
                if (pt.y > maxY) maxY = pt.y;
            }
        }
        if (!isFinite(minX)) return canvas.toDataURL('image/png');

        const pad = 16;
        const cx = Math.max(0, Math.floor((minX - pad) * state.dpr));
        const cy = Math.max(0, Math.floor((minY - pad) * state.dpr));
        const cr = Math.min(canvas.width, Math.ceil((maxX + pad) * state.dpr));
        const cb = Math.min(canvas.height, Math.ceil((maxY + pad) * state.dpr));
        const cw = Math.max(1, cr - cx);
        const ch = Math.max(1, cb - cy);

        const out = document.createElement('canvas');
        out.width = cw;
        out.height = ch;
        out.getContext('2d').drawImage(canvas, cx, cy, cw, ch, 0, 0, cw, ch);
        return out.toDataURL('image/png');
    }

    canvas.addEventListener('pointerdown', (e) => {
        if (e.button !== 0 && e.pointerType === 'mouse') return;
        e.preventDefault();
        resizeCanvas();
        canvas.setPointerCapture(e.pointerId);
        state.drawing = true;
        state.currentStroke = [getPoint(e)];
        state.strokes.push(state.currentStroke);
        hideError();
        redraw();
    });

    canvas.addEventListener('pointermove', (e) => {
        if (!state.drawing) return;
        e.preventDefault();
        state.currentStroke.push(getPoint(e));
        redraw();
    });

    function endStroke(e) {
        if (!state.drawing) return;
        state.drawing = false;
        state.currentStroke = [];
        try {
            if (e && e.pointerId !== undefined) canvas.releasePointerCapture(e.pointerId);
        } catch (_) {}
    }

    canvas.addEventListener('pointerup', endStroke);
    canvas.addEventListener('pointercancel', endStroke);
    window.addEventListener('resize', () => {
        if (state.mode === 'draw') resizeCanvas();
    });

    if (typeof ResizeObserver !== 'undefined') {
        new ResizeObserver(() => {
            if (state.mode === 'draw') resizeCanvas();
        }).observe(canvas);
    }

    undoBtn.addEventListener('click', () => {
        state.strokes.pop();
        redraw();
    });

    clearBtn.addEventListener('click', () => {
        state.strokes = [];
        state.currentStroke = [];
        redraw();
        hideError();
    });

    function updateActivePreview(data) {
        if (data && data.has_signature && data.image_url) {
            previewBox.innerHTML = `<img id="userSigPreviewImg" src="${data.image_url}" alt="Tanda Tangan" class="max-h-36 max-w-full object-contain">`;
            statusBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold self-start sm:self-auto bg-emerald-50 text-emerald-700 border border-emerald-200';
            statusBadge.innerHTML = '<i class="fas fa-check-circle"></i><span>Tersimpan</span>';
            updatedAtEl.textContent = data.updated_at ? 'Diperbarui ' + data.updated_at : '';
            deleteBtn.classList.remove('hidden');
        } else {
            previewBox.innerHTML = `
                <div id="userSigEmptyState" class="text-center text-gray-400">
                    <i class="fas fa-pen-nib text-3xl mb-2 opacity-50"></i>
                    <p class="text-xs sm:text-sm font-medium text-gray-500">Belum ada tanda tangan</p>
                    <p class="text-xs text-gray-400 mt-0.5">Buat baru atau upload gambar tanda tangan di samping.</p>
                </div>`;
            statusBadge.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-xs font-semibold self-start sm:self-auto bg-amber-50 text-amber-700 border border-amber-200';
            statusBadge.innerHTML = '<i class="fas fa-exclamation-circle"></i><span>Belum Diatur</span>';
            updatedAtEl.textContent = '';
            deleteBtn.classList.add('hidden');
        }
    }

    // Save drawn signature
    saveDrawBtn.addEventListener('click', async () => {
        if (state.strokes.length === 0) {
            showError('Silakan gambar tanda tangan Anda pada kanvas terlebih dahulu.');
            return;
        }

        hideError();
        saveDrawBtn.disabled = true;
        const origHtml = saveDrawBtn.innerHTML;
        saveDrawBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Menyimpan...</span>';

        try {
            const res = await fetch(storeUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    mode: 'draw',
                    signature: exportCroppedPng(),
                }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                showError(json.message || 'Gagal menyimpan tanda tangan.');
                return;
            }
            updateActivePreview(json.data);
            state.strokes = [];
            redraw();
            showToast('success', json.message || 'Tanda tangan berhasil disimpan.');
        } catch (err) {
            showError('Terjadi kesalahan jaringan saat menyimpan tanda tangan.');
        } finally {
            saveDrawBtn.disabled = false;
            saveDrawBtn.innerHTML = origHtml;
        }
    });

    // File selection & drag-drop
    function handleSelectedFile(file) {
        hideError();
        if (!file) return;
        const allowed = ['image/png', 'image/jpeg', 'image/webp'];
        if (!allowed.includes(file.type)) {
            showError('Format file harus PNG, JPG, JPEG, atau WEBP.');
            return;
        }
        if (file.size > 2 * 1024 * 1024) {
            showError('Ukuran file maksimal 2MB.');
            return;
        }
        state.selectedFile = file;
        const reader = new FileReader();
        reader.onload = (ev) => {
            uploadPreviewImg.src = ev.target.result;
            uploadFilename.textContent = file.name;
            uploadPrompt.classList.add('hidden');
            uploadPreviewWrap.classList.remove('hidden');
            uploadPreviewWrap.classList.add('flex');
            resetUploadBtn.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    }

    function resetUploadSelection() {
        state.selectedFile = null;
        fileInput.value = '';
        uploadPreviewImg.src = '';
        uploadFilename.textContent = '';
        uploadPrompt.classList.remove('hidden');
        uploadPreviewWrap.classList.add('hidden');
        uploadPreviewWrap.classList.remove('flex');
        resetUploadBtn.classList.add('hidden');
    }

    fileInput.addEventListener('change', (e) => {
        if (e.target.files && e.target.files[0]) {
            handleSelectedFile(e.target.files[0]);
        }
    });

    dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('border-aergas-navy', 'bg-aergas-light-blue/50');
    });
    dropzone.addEventListener('dragleave', () => {
        dropzone.classList.remove('border-aergas-navy', 'bg-aergas-light-blue/50');
    });
    dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('border-aergas-navy', 'bg-aergas-light-blue/50');
        if (e.dataTransfer.files && e.dataTransfer.files[0]) {
            handleSelectedFile(e.dataTransfer.files[0]);
        }
    });

    resetUploadBtn.addEventListener('click', () => {
        resetUploadSelection();
        hideError();
    });

    saveUploadBtn.addEventListener('click', async () => {
        if (!state.selectedFile) {
            showError('Pilih file gambar tanda tangan terlebih dahulu.');
            return;
        }

        hideError();
        saveUploadBtn.disabled = true;
        const origHtml = saveUploadBtn.innerHTML;
        saveUploadBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i><span>Mengupload...</span>';

        try {
            const fd = new FormData();
            fd.append('mode', 'upload');
            fd.append('signature_file', state.selectedFile);
            fd.append('remove_white_bg', removeBgCheckbox.checked ? '1' : '0');

            const res = await fetch(storeUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: fd,
            });
            const json = await res.json();
            if (!res.ok || !json.success) {
                showError(json.message || 'Gagal mengupload tanda tangan.');
                return;
            }
            updateActivePreview(json.data);
            resetUploadSelection();
            showToast('success', json.message || 'Tanda tangan berhasil diupload.');
        } catch (err) {
            showError('Terjadi kesalahan jaringan saat mengupload tanda tangan.');
        } finally {
            saveUploadBtn.disabled = false;
            saveUploadBtn.innerHTML = origHtml;
        }
    });

    // Delete saved signature
    deleteBtn.addEventListener('click', async () => {
        const confirmed = typeof window.showConfirm === 'function'
            ? await window.showConfirm({
                title: 'Hapus Tanda Tangan?',
                text: 'Tanda tangan tersimpan di profil Anda akan dihapus. Dokumen yang sudah ditandatangani sebelumnya tidak terpengaruh.',
                confirmText: 'Ya, Hapus',
                cancelText: 'Batal',
            })
            : confirm('Hapus tanda tangan tersimpan di profil Anda?');

        if (!confirmed) return;

        deleteBtn.disabled = true;
        try {
            const res = await fetch(deleteUrl, {
                method: 'DELETE',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
            const json = await res.json();
            if (res.ok && json.success) {
                updateActivePreview({ has_signature: false });
                showToast('success', json.message || 'Tanda tangan dihapus.');
            } else {
                showToast('error', json.message || 'Gagal menghapus tanda tangan.');
            }
        } catch (err) {
            showToast('error', 'Terjadi kesalahan jaringan.');
        } finally {
            deleteBtn.disabled = false;
        }
    });

    requestAnimationFrame(() => resizeCanvas());
})();
</script>
@endsection