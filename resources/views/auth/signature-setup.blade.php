@extends('layouts.app')

@section('title', 'Tambah Tanda Tangan - JARS System')

@section('content')
<div class="max-w-2xl mx-auto px-4 sm:px-6 py-6 sm:py-10">
    <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-5 sm:p-8">
        <div class="flex items-start gap-4 mb-6">
            <div class="flex h-12 w-12 flex-shrink-0 items-center justify-center rounded-lg bg-aergas-navy/10 text-aergas-navy">
                <i class="fas fa-signature text-xl" aria-hidden="true"></i>
            </div>
            <div class="min-w-0 flex-1">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 tracking-tight">
                    Tambahkan Tanda Tangan Anda
                </h1>
                <p class="mt-1 text-sm text-slate-600 leading-relaxed">
                    Halo, <span class="font-semibold text-slate-800">{{ $user->full_name ?: $user->name }}</span>.
                    Akun Anda belum memiliki tanda tangan. Silakan buat atau upload tanda tangan terlebih dahulu sebelum masuk ke halaman modul.
                </p>
            </div>
        </div>

        <!-- Mode Tabs -->
        <div class="inline-flex p-1 bg-slate-100 rounded-xl mb-5 w-full sm:w-auto" role="tablist" aria-label="Metode tanda tangan">
            <button type="button" id="setupSigTabDrawBtn" role="tab" aria-selected="true"
                    class="flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all">
                <i class="fas fa-pen-nib" aria-hidden="true"></i>
                <span>Gambar Tanda Tangan</span>
            </button>
            <button type="button" id="setupSigTabUploadBtn" role="tab" aria-selected="false"
                    class="flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-slate-600 hover:text-slate-900 transition-all">
                <i class="fas fa-upload" aria-hidden="true"></i>
                <span>Upload Gambar</span>
            </button>
        </div>

        <!-- Tab 1: Draw Canvas -->
        <div id="setupSigDrawPanel" class="space-y-4">
            <div class="flex items-center justify-between gap-2">
                <span class="text-xs font-semibold uppercase tracking-wide text-slate-600">Kanvas Tanda Tangan</span>
                <div class="flex items-center gap-2">
                    <button type="button" id="setupSigUndoBtn"
                            class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        <i class="fas fa-undo" aria-hidden="true"></i>
                        <span>Undo</span>
                    </button>
                    <button type="button" id="setupSigClearBtn"
                            class="min-h-[38px] inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium text-red-700 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                        <i class="fas fa-eraser" aria-hidden="true"></i>
                        <span>Bersihkan</span>
                    </button>
                </div>
            </div>

            <div class="relative rounded-xl border-2 border-dashed border-slate-300 bg-white overflow-hidden touch-none select-none">
                <canvas id="setupSigCanvas" class="block w-full h-56 sm:h-60 cursor-crosshair"></canvas>
                <div id="setupSigPlaceholder"
                     class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-slate-400 px-4 text-center">
                    <i class="fas fa-pen-fancy text-2xl mb-1.5 opacity-60" aria-hidden="true"></i>
                    <span class="text-xs sm:text-sm">Gambar tanda tangan Anda di area ini</span>
                </div>
                <div class="pointer-events-none absolute bottom-6 left-6 right-6 border-b border-slate-200"></div>
            </div>

            <div class="flex flex-col gap-2.5 pt-1">
                <button type="button" id="setupSigSaveDrawBtn"
                        class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-aergas-navy hover:bg-aergas-navy-dark text-white text-sm font-semibold rounded-lg transition-colors disabled:opacity-60">
                    <i class="fas fa-save" aria-hidden="true"></i>
                    <span>Simpan &amp; Lanjutkan ke Modul</span>
                </button>
                <form method="POST" action="{{ route('signature.setup.skip') }}">
                    @csrf
                    <button type="submit"
                            class="w-full min-h-[44px] inline-flex items-center justify-center px-6 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        Nanti dulu
                    </button>
                </form>
            </div>
        </div>

        <!-- Tab 2: Upload File -->
        <div id="setupSigUploadPanel" class="hidden space-y-4">
            <label for="setupSigFileInput"
                   id="setupSigDropzone"
                   class="flex flex-col items-center justify-center w-full h-48 px-4 border-2 border-dashed border-slate-300 rounded-xl bg-slate-50/60 hover:bg-aergas-light-blue/40 hover:border-aergas-navy cursor-pointer transition-colors text-center">
                <div id="setupSigUploadPrompt" class="flex flex-col items-center">
                    <i class="fas fa-cloud-upload-alt text-3xl text-aergas-navy mb-2" aria-hidden="true"></i>
                    <p class="text-sm font-medium text-slate-700">Klik untuk pilih file atau seret gambar ke sini</p>
                    <p class="text-xs text-slate-500 mt-1">Format PNG, JPG, JPEG, WEBP (Maksimal 2MB)</p>
                </div>
                <div id="setupSigUploadPreviewWrap" class="hidden flex-col items-center gap-2 max-h-40">
                    <img id="setupSigUploadPreview" src="" alt="Preview tanda tangan" class="max-h-32 max-w-full object-contain rounded">
                    <span id="setupSigUploadFilename" class="text-xs font-medium text-slate-600 truncate max-w-xs"></span>
                </div>
                <input id="setupSigFileInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden">
            </label>

            <label class="flex items-start gap-2.5 p-3 rounded-lg bg-slate-50 border border-slate-200 cursor-pointer select-none">
                <input type="checkbox" id="setupSigRemoveBg" checked
                       class="mt-0.5 w-4 h-4 rounded accent-[#049BD5] cursor-pointer flex-shrink-0">
                <span class="text-xs text-slate-700 leading-relaxed">
                    <strong class="text-slate-900">Hapus latar belakang putih otomatis</strong> (disarankan untuk foto/scan tanda tangan di kertas putih agar hasilnya transparan dan rapi di dokumen PDF).
                </span>
            </label>

            <div class="flex flex-col gap-2.5 pt-1">
                <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                    <button type="button" id="setupSigResetUploadBtn"
                            class="hidden min-h-[44px] inline-flex items-center justify-center gap-1.5 px-4 py-2 text-xs sm:text-sm font-medium text-slate-700 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        <i class="fas fa-times" aria-hidden="true"></i>
                        <span>Ganti File</span>
                    </button>
                    <button type="button" id="setupSigSaveUploadBtn"
                            class="w-full flex-1 min-h-[44px] inline-flex items-center justify-center gap-2 px-6 py-2.5 bg-aergas-navy hover:bg-aergas-navy-dark text-white text-sm font-semibold rounded-lg transition-colors disabled:opacity-60">
                        <i class="fas fa-upload" aria-hidden="true"></i>
                        <span>Upload &amp; Lanjutkan ke Modul</span>
                    </button>
                </div>
                <form method="POST" action="{{ route('signature.setup.skip') }}">
                    @csrf
                    <button type="submit"
                            class="w-full min-h-[44px] inline-flex items-center justify-center px-6 py-2.5 text-sm font-medium text-slate-600 hover:text-slate-900 bg-slate-100 hover:bg-slate-200 rounded-lg transition-colors">
                        Nanti dulu
                    </button>
                </form>
            </div>
        </div>

        <!-- Inline Error -->
        <div id="setupSigError" class="hidden mt-4 p-3 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm" role="alert"></div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const canvas = document.getElementById('setupSigCanvas');
    if (!canvas) return;

    const ctx = canvas.getContext('2d');
    const placeholder = document.getElementById('setupSigPlaceholder');
    const tabDrawBtn = document.getElementById('setupSigTabDrawBtn');
    const tabUploadBtn = document.getElementById('setupSigTabUploadBtn');
    const drawPanel = document.getElementById('setupSigDrawPanel');
    const uploadPanel = document.getElementById('setupSigUploadPanel');
    const undoBtn = document.getElementById('setupSigUndoBtn');
    const clearBtn = document.getElementById('setupSigClearBtn');
    const saveDrawBtn = document.getElementById('setupSigSaveDrawBtn');

    const fileInput = document.getElementById('setupSigFileInput');
    const dropzone = document.getElementById('setupSigDropzone');
    const uploadPrompt = document.getElementById('setupSigUploadPrompt');
    const uploadPreviewWrap = document.getElementById('setupSigUploadPreviewWrap');
    const uploadPreviewImg = document.getElementById('setupSigUploadPreview');
    const uploadFilename = document.getElementById('setupSigUploadFilename');
    const removeBgCheckbox = document.getElementById('setupSigRemoveBg');
    const resetUploadBtn = document.getElementById('setupSigResetUploadBtn');
    const saveUploadBtn = document.getElementById('setupSigSaveUploadBtn');
    const errorBox = document.getElementById('setupSigError');

    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const storeUrl = @json(route('profile.signature.store'));
    const nextUrl = @json($nextUrl);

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

        tabDrawBtn.setAttribute('aria-selected', isDraw ? 'true' : 'false');
        tabUploadBtn.setAttribute('aria-selected', !isDraw ? 'true' : 'false');

        tabDrawBtn.className = isDraw
            ? 'flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all'
            : 'flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-slate-600 hover:text-slate-900 transition-all';

        tabUploadBtn.className = !isDraw
            ? 'flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-semibold rounded-lg bg-white text-aergas-navy shadow-sm transition-all'
            : 'flex-1 sm:flex-initial min-h-[44px] inline-flex items-center justify-center gap-2 px-4 py-2 text-xs sm:text-sm font-medium rounded-lg text-slate-600 hover:text-slate-900 transition-all';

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

    function handleSuccessRedirect(message) {
        if (typeof window.showToast === 'function') {
            window.showToast('success', message || 'Tanda tangan berhasil disimpan.');
        } else if (typeof window.showSuccessToast === 'function') {
            window.showSuccessToast(message || 'Tanda tangan berhasil disimpan.');
        }
        window.location.href = nextUrl;
    }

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
                },
                body: JSON.stringify({
                    mode: 'draw',
                    signature: exportCroppedPng(),
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                showError(data.message || 'Gagal menyimpan tanda tangan.');
                saveDrawBtn.disabled = false;
                saveDrawBtn.innerHTML = origHtml;
                return;
            }
            handleSuccessRedirect('Tanda tangan berhasil disimpan. Mengarahkan ke halaman modul...');
        } catch (err) {
            showError('Terjadi kesalahan jaringan saat menyimpan tanda tangan.');
            saveDrawBtn.disabled = false;
            saveDrawBtn.innerHTML = origHtml;
        }
    });

    function setSelectedFile(file) {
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
        uploadFilename.textContent = file.name;
        const reader = new FileReader();
        reader.onload = (ev) => {
            uploadPreviewImg.src = ev.target.result;
            uploadPrompt.classList.add('hidden');
            uploadPreviewWrap.classList.remove('hidden');
            uploadPreviewWrap.classList.add('flex');
            resetUploadBtn.classList.remove('hidden');
        };
        reader.readAsDataURL(file);
    }

    function resetSelectedFile() {
        state.selectedFile = null;
        fileInput.value = '';
        uploadPreviewImg.src = '';
        uploadFilename.textContent = '';
        uploadPrompt.classList.remove('hidden');
        uploadPreviewWrap.classList.add('hidden');
        uploadPreviewWrap.classList.remove('flex');
        resetUploadBtn.classList.add('hidden');
        hideError();
    }

    fileInput.addEventListener('change', (e) => setSelectedFile(e.target.files[0]));
    resetUploadBtn.addEventListener('click', resetSelectedFile);

    dropzone.addEventListener('dragover', (e) => {
        e.preventDefault();
        dropzone.classList.add('border-aergas-navy', 'bg-aergas-light-blue/40');
    });
    dropzone.addEventListener('dragleave', () => {
        dropzone.classList.remove('border-aergas-navy', 'bg-aergas-light-blue/40');
    });
    dropzone.addEventListener('drop', (e) => {
        e.preventDefault();
        dropzone.classList.remove('border-aergas-navy', 'bg-aergas-light-blue/40');
        if (e.dataTransfer.files && e.dataTransfer.files[0]) {
            setSelectedFile(e.dataTransfer.files[0]);
        }
    });

    saveUploadBtn.addEventListener('click', async () => {
        if (!state.selectedFile) {
            showError('Silakan pilih file gambar tanda tangan terlebih dahulu.');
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
                },
                body: fd,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || !data.success) {
                showError(data.message || 'Gagal mengupload tanda tangan.');
                saveUploadBtn.disabled = false;
                saveUploadBtn.innerHTML = origHtml;
                return;
            }
            handleSuccessRedirect('Tanda tangan berhasil diupload. Mengarahkan ke halaman modul...');
        } catch (err) {
            showError('Terjadi kesalahan jaringan saat mengupload tanda tangan.');
            saveUploadBtn.disabled = false;
            saveUploadBtn.innerHTML = origHtml;
        }
    });

    requestAnimationFrame(() => resizeCanvas());
})();
</script>
@endpush
