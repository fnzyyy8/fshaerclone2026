{{-- Reusable Berita Acara Preview + Signature Modal (2-Step Flow, Mobile-First Responsive) --}}
{{-- Step 1: Preview Dokumen BA (PDF.js fit-to-width) -> Step 2: Tanda Tangan Pelanggan --}}
{{-- Dipanggil dari mana saja via window.openBaSignatureModal({...}) atau window.requireBaSignatureAndRun({...}) --}}
<div id="baSignatureModal"
     class="fixed inset-0 z-[10050] hidden items-center justify-center bg-slate-900/75 backdrop-blur-sm p-0 sm:p-4"
     role="dialog"
     aria-modal="true"
     aria-labelledby="baSigModalTitle">
    <div id="baSigDialogBox"
         class="w-full max-w-4xl h-[100dvh] sm:h-auto sm:max-h-[92dvh] bg-white rounded-none sm:rounded-2xl shadow-2xl border-0 sm:border sm:border-gray-200 overflow-hidden flex flex-col">
        <!-- Header -->
        <div class="px-3.5 py-3 sm:px-5 sm:py-3.5 bg-gradient-to-r from-aergas-navy to-aergas-orange text-white flex items-center justify-between gap-2.5 flex-shrink-0">
            <div class="min-w-0 flex-1">
                <div class="flex items-center gap-2">
                    <i class="fas fa-file-signature text-base sm:text-lg flex-shrink-0"></i>
                    <h3 id="baSigModalTitle" class="text-sm sm:text-lg font-semibold truncate">Preview & Tanda Tangan BA</h3>
                </div>
                <p id="baSigModalSubtitle" class="text-[11px] sm:text-sm text-white/90 truncate mt-0.5"></p>
            </div>
            <button type="button" id="baSigCloseBtn"
                    class="w-9 h-9 rounded-lg bg-white/15 hover:bg-white/25 flex items-center justify-center transition-colors flex-shrink-0"
                    aria-label="Tutup">
                <i class="fas fa-times"></i>
            </button>
        </div>

        <!-- Stepper Bar -->
        <div class="px-3 py-2 sm:px-5 sm:py-2.5 bg-slate-50 border-b border-gray-200 flex items-center justify-between gap-2 flex-shrink-0">
            <div class="flex items-center gap-1.5 sm:gap-3 text-xs sm:text-sm min-w-0">
                <button type="button" id="baSigStep1Pill"
                        class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-semibold transition-colors bg-aergas-navy text-white whitespace-nowrap">
                    <span class="w-4 h-4 sm:w-5 sm:h-5 rounded-full bg-white/20 text-[10px] sm:text-[11px] flex items-center justify-center flex-shrink-0">1</span>
                    <span class="sm:hidden">Preview</span>
                    <span class="hidden sm:inline">Preview Dokumen</span>
                </button>
                <i class="fas fa-chevron-right text-gray-400 text-[10px] sm:text-xs flex-shrink-0"></i>
                <button type="button" id="baSigStep2Pill"
                        class="inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-medium transition-colors bg-gray-200 text-gray-600 whitespace-nowrap">
                    <span class="w-4 h-4 sm:w-5 sm:h-5 rounded-full bg-white/60 text-[10px] sm:text-[11px] flex items-center justify-center flex-shrink-0">2</span>
                    <span class="sm:hidden">Tanda Tangan</span>
                    <span class="hidden sm:inline">Tanda Tangan Pelanggan</span>
                </button>
            </div>

            <a id="baSigOpenTabLink" href="#" target="_blank" rel="noopener"
               class="inline-flex items-center gap-1.5 px-2.5 py-1.5 text-xs font-medium text-aergas-navy bg-white border border-aergas-navy/30 rounded-lg hover:bg-aergas-light-blue transition-colors flex-shrink-0"
               title="Buka PDF di Tab Baru">
                <i class="fas fa-external-link-alt"></i>
                <span class="hidden sm:inline">Buka di Tab Baru</span>
            </a>
        </div>

        <!-- STEP 1: DOCUMENT PREVIEW -->
        <div id="baSigStep1Body" class="p-3 sm:p-5 flex-1 flex flex-col gap-2.5 sm:gap-3 overflow-hidden min-h-0">
            <div class="flex items-start gap-2 p-2.5 sm:p-3 rounded-xl bg-aergas-light-blue border border-aergas-navy/20 text-[11px] sm:text-sm text-slate-700 flex-shrink-0">
                <i class="fas fa-file-pdf text-aergas-navy mt-0.5 flex-shrink-0"></i>
                <div>
                    Pastikan pelanggan memeriksa isi <strong class="text-slate-900" id="baSigPreviewDocName">Berita Acara</strong> di bawah ini sebelum menandatangani.
                </div>
            </div>

            <!-- Responsive PDF Viewer Container (PDF.js canvas pages fit-to-width + iframe fallback) -->
            <div id="baSigPreviewContainer"
                 class="relative flex-1 min-h-0 rounded-xl border border-gray-200 bg-slate-200/80 overflow-y-auto overflow-x-hidden">
                <!-- Loading Overlay -->
                <div id="baSigPreviewLoading"
                     class="absolute inset-0 z-10 flex flex-col items-center justify-center bg-slate-100/95 text-slate-600 gap-2 p-4 text-center">
                    <div class="w-8 h-8 border-4 border-gray-200 border-t-aergas-navy rounded-full animate-spin"></div>
                    <span class="text-xs sm:text-sm font-medium">Memuat preview dokumen Berita Acara...</span>
                </div>

                <!-- PDF.js Canvas Pages -->
                <div id="baSigPdfPages" class="hidden flex-col items-center gap-3 p-2 sm:p-4 w-full"></div>

                <!-- Fallback iframe (hanya tampil jika PDF.js gagal load) -->
                <iframe id="baSigPreviewFrame"
                        title="Preview Dokumen Berita Acara"
                        class="hidden w-full h-full min-h-[340px] sm:min-h-[460px] bg-white"></iframe>
            </div>

            <!-- Confirmation Checkbox -->
            <label class="flex items-start gap-2.5 p-2.5 sm:p-3 rounded-xl bg-emerald-50/70 border border-aergas-orange/30 cursor-pointer select-none flex-shrink-0">
                <input type="checkbox" id="baSigConfirmRead"
                       class="mt-0.5 w-4 h-4 rounded accent-[#049BD5] cursor-pointer flex-shrink-0">
                <span class="text-xs sm:text-sm text-slate-800 leading-snug">
                    Pelanggan telah membaca dan menyetujui isi <strong id="baSigConfirmDocName">Berita Acara ini</strong> untuk ditandatangani.
                </span>
            </label>
        </div>

        <!-- STEP 2: SIGNATURE PAD -->
        <div id="baSigStep2Body" class="hidden p-3.5 sm:p-5 space-y-3.5 sm:space-y-4 overflow-y-auto flex-1 min-h-0">
            <!-- Notice: per-BA signature -->
            <div class="flex items-start gap-2 p-2.5 sm:p-3 rounded-xl bg-aergas-light-blue border border-aergas-navy/20 text-[11px] sm:text-sm text-slate-700">
                <i class="fas fa-info-circle text-aergas-navy mt-0.5 flex-shrink-0"></i>
                <div>
                    Tanda tangan ini berlaku <strong class="text-slate-900">khusus untuk <span id="baSigDocNotice">Berita Acara ini</span></strong>.
                    Setiap Berita Acara wajib ditandatangani secara terpisah oleh pelanggan.
                </div>
            </div>

            <!-- Signer Name -->
            <div>
                <label for="baSigSignerName" class="block text-xs font-semibold uppercase tracking-wide text-gray-600 mb-1.5">
                    Nama Penandatangan (Pelanggan)
                </label>
                <input type="text" id="baSigSignerName"
                       class="w-full px-3.5 py-2.5 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-aergas-navy focus:border-aergas-navy"
                       placeholder="Nama lengkap pelanggan">
            </div>

            <!-- Canvas Area -->
            <div>
                <div class="flex items-center justify-between gap-2 mb-1.5">
                    <span class="text-xs font-semibold uppercase tracking-wide text-gray-600">
                        Area Tanda Tangan <span class="text-red-500">*</span>
                    </span>
                    <div class="flex items-center gap-1.5">
                        <button type="button" id="baSigUndoBtn"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition-colors">
                            <i class="fas fa-undo"></i> Undo
                        </button>
                        <button type="button" id="baSigClearBtn"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-medium text-red-600 bg-red-50 hover:bg-red-100 rounded-lg transition-colors">
                            <i class="fas fa-eraser"></i> Hapus
                        </button>
                    </div>
                </div>

                <div class="relative rounded-xl border-2 border-dashed border-gray-300 bg-white overflow-hidden touch-none select-none">
                    <canvas id="baSigCanvas" class="block w-full h-52 sm:h-64 cursor-crosshair"></canvas>
                    <div id="baSigPlaceholder"
                         class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-gray-400 px-4 text-center">
                        <i class="fas fa-pen-nib text-2xl mb-1.5 opacity-60"></i>
                        <span class="text-xs sm:text-sm">Bubuhkan tanda tangan pelanggan di sini</span>
                    </div>
                    <!-- Baseline guide -->
                    <div class="pointer-events-none absolute bottom-6 left-6 right-6 sm:left-8 sm:right-8 border-b border-gray-200"></div>
                </div>
            </div>

            <!-- Inline error -->
            <div id="baSigError" class="hidden p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs sm:text-sm"></div>
        </div>

        <!-- Footer (Mobile-First: stacked CTA on top, secondary actions below; Desktop: horizontal row) -->
        <div class="px-3.5 pt-3 pb-[max(0.875rem,env(safe-area-inset-bottom))] sm:px-5 sm:py-3.5 bg-gray-50 border-t border-gray-200 flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-2 flex-shrink-0">
            <div class="grid grid-cols-2 sm:flex sm:items-center gap-2 w-full sm:w-auto">
                <button type="button" id="baSigBackBtn"
                        class="hidden inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 sm:py-2 text-xs sm:text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-100 transition-colors">
                    <i class="fas fa-arrow-left"></i>
                    <span>Dokumen</span>
                </button>
                <button type="button" id="baSigCancelBtn"
                        class="col-span-2 sm:col-span-1 inline-flex items-center justify-center px-4 py-2.5 sm:py-2 text-xs sm:text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-100 transition-colors">
                    Batal
                </button>
            </div>
            <div class="flex items-center gap-2 w-full sm:w-auto">
                <button type="button" id="baSigNextBtn" disabled
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 sm:py-2 text-sm font-semibold text-white bg-gradient-to-r from-aergas-navy to-aergas-orange rounded-xl hover:shadow-md transition-all disabled:opacity-45 disabled:cursor-not-allowed">
                    <span>Lanjut ke Tanda Tangan</span>
                    <i class="fas fa-arrow-right"></i>
                </button>
                <button type="button" id="baSigSaveBtn"
                        class="hidden w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 sm:py-2 text-sm font-semibold text-white bg-gradient-to-r from-aergas-navy to-aergas-orange rounded-xl hover:shadow-md transition-all disabled:opacity-60">
                    <i class="fas fa-check"></i>
                    <span id="baSigSaveText">Simpan Tanda Tangan</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('baSignatureModal');
    if (!modal) return;

    const dialogBox = document.getElementById('baSigDialogBox');
    const canvas = document.getElementById('baSigCanvas');
    const ctx = canvas.getContext('2d');
    const placeholder = document.getElementById('baSigPlaceholder');
    const signerInput = document.getElementById('baSigSignerName');
    const titleEl = document.getElementById('baSigModalTitle');
    const subtitleEl = document.getElementById('baSigModalSubtitle');
    const noticeEl = document.getElementById('baSigDocNotice');
    const previewDocNameEl = document.getElementById('baSigPreviewDocName');
    const confirmDocNameEl = document.getElementById('baSigConfirmDocName');
    const confirmReadCheckbox = document.getElementById('baSigConfirmRead');
    const previewContainer = document.getElementById('baSigPreviewContainer');
    const pdfPagesEl = document.getElementById('baSigPdfPages');
    const previewFrame = document.getElementById('baSigPreviewFrame');
    const previewLoading = document.getElementById('baSigPreviewLoading');
    const openTabLink = document.getElementById('baSigOpenTabLink');

    const step1Pill = document.getElementById('baSigStep1Pill');
    const step2Pill = document.getElementById('baSigStep2Pill');
    const step1Body = document.getElementById('baSigStep1Body');
    const step2Body = document.getElementById('baSigStep2Body');

    const errorEl = document.getElementById('baSigError');
    const nextBtn = document.getElementById('baSigNextBtn');
    const backBtn = document.getElementById('baSigBackBtn');
    const saveBtn = document.getElementById('baSigSaveBtn');
    const saveText = document.getElementById('baSigSaveText');
    const clearBtn = document.getElementById('baSigClearBtn');
    const undoBtn = document.getElementById('baSigUndoBtn');
    const closeBtn = document.getElementById('baSigCloseBtn');
    const cancelBtn = document.getElementById('baSigCancelBtn');

    let pdfJsPromise = null;
    function loadPdfJs() {
        if (window.pdfjsLib) return Promise.resolve(window.pdfjsLib);
        if (pdfJsPromise) return pdfJsPromise;
        pdfJsPromise = new Promise((resolve, reject) => {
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
        return pdfJsPromise;
    }

    let state = {
        step: 1,
        reffId: '',
        baType: '',
        baLabel: '',
        signerRole: 'pelanggan',
        previewUrl: '',
        renderToken: 0,
        onSigned: null,
        drawing: false,
        dpr: Math.max(window.devicePixelRatio || 1, 1),
        canvasCssWidth: 0,
        canvasCssHeight: 0,
        strokes: [],
        currentStroke: []
    };

    function setStep(step) {
        state.step = step;
        const isStep1 = step === 1;

        step1Body.classList.toggle('hidden', !isStep1);
        step2Body.classList.toggle('hidden', isStep1);

        nextBtn.classList.toggle('hidden', !isStep1);
        backBtn.classList.toggle('hidden', isStep1);
        saveBtn.classList.toggle('hidden', isStep1);

        // Pada mobile, Batal full-width (col-span-2) saat Step 1, atau 1 kolom berdampingan dengan Dokumen saat Step 2
        cancelBtn.classList.toggle('col-span-2', isStep1);
        cancelBtn.classList.toggle('col-span-1', !isStep1);

        dialogBox.classList.toggle('max-w-4xl', isStep1);
        dialogBox.classList.toggle('max-w-xl', !isStep1);

        if (isStep1) {
            step1Pill.className = 'inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-semibold transition-colors bg-aergas-navy text-white whitespace-nowrap';
            step2Pill.className = 'inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-medium transition-colors bg-gray-200 text-gray-600 whitespace-nowrap';
        } else {
            step1Pill.className = 'inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-semibold transition-colors bg-aergas-orange/15 text-aergas-orange-dark whitespace-nowrap';
            step2Pill.className = 'inline-flex items-center gap-1.5 px-2.5 sm:px-3 py-1 rounded-full font-semibold transition-colors bg-aergas-navy text-white whitespace-nowrap';
            requestAnimationFrame(() => resizeCanvas());
        }
    }

    async function renderPdfPreview(url) {
        const myToken = ++state.renderToken;
        previewLoading.classList.remove('hidden');
        pdfPagesEl.innerHTML = '';
        pdfPagesEl.classList.add('hidden');
        pdfPagesEl.classList.remove('flex');
        previewFrame.classList.add('hidden');
        previewFrame.src = 'about:blank';

        try {
            const [pdfjsLib, response] = await Promise.all([
                loadPdfJs(),
                fetch(url, { credentials: 'same-origin' })
            ]);

            if (myToken !== state.renderToken) return;
            if (!response.ok) throw new Error('HTTP ' + response.status);

            const arrayBuffer = await response.arrayBuffer();
            if (myToken !== state.renderToken) return;

            const pdfDoc = await pdfjsLib.getDocument({ data: arrayBuffer }).promise;
            if (myToken !== state.renderToken) return;

            const containerWidth = Math.max(previewContainer.clientWidth - 16, 260);
            const dpr = Math.min(Math.max(window.devicePixelRatio || 1, 1), 2);

            for (let pageNum = 1; pageNum <= pdfDoc.numPages; pageNum++) {
                const page = await pdfDoc.getPage(pageNum);
                if (myToken !== state.renderToken) return;

                const baseViewport = page.getViewport({ scale: 1 });
                const fitScale = containerWidth / baseViewport.width;
                const renderViewport = page.getViewport({ scale: fitScale * dpr });

                const pageCanvas = document.createElement('canvas');
                pageCanvas.width = Math.round(renderViewport.width);
                pageCanvas.height = Math.round(renderViewport.height);
                pageCanvas.className = 'w-full h-auto bg-white rounded-lg shadow-sm border border-gray-200 block';

                const pageCtx = pageCanvas.getContext('2d');
                await page.render({ canvasContext: pageCtx, viewport: renderViewport }).promise;

                if (myToken !== state.renderToken) return;
                pdfPagesEl.appendChild(pageCanvas);
            }

            pdfPagesEl.classList.remove('hidden');
            pdfPagesEl.classList.add('flex');
            previewContainer.scrollTop = 0;
            previewLoading.classList.add('hidden');
        } catch (err) {
            if (myToken !== state.renderToken) return;
            // Fallback ke iframe bila PDF.js tidak tersedia
            previewFrame.classList.remove('hidden');
            previewFrame.src = url;
        }
    }

    function resizeCanvas() {
        const rect = canvas.getBoundingClientRect();
        if (!rect.width || !rect.height) return;

        const dpr = Math.max(window.devicePixelRatio || 1, 1);
        const targetW = Math.round(rect.width * dpr);
        const targetH = Math.round(rect.height * dpr);

        if (canvas.width === targetW && canvas.height === targetH && state.dpr === dpr) {
            return;
        }

        if (state.canvasCssWidth > 0 && state.canvasCssHeight > 0 && state.strokes.length > 0) {
            const rx = rect.width / state.canvasCssWidth;
            const ry = rect.height / state.canvasCssHeight;
            for (const stroke of state.strokes) {
                for (const pt of stroke) {
                    pt.x *= rx;
                    pt.y *= ry;
                }
            }
        }

        state.dpr = dpr;
        state.canvasCssWidth = rect.width;
        state.canvasCssHeight = rect.height;

        canvas.width = targetW;
        canvas.height = targetH;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        redrawStrokes();
    }

    function redrawStrokes() {
        const w = state.canvasCssWidth || canvas.getBoundingClientRect().width;
        const h = state.canvasCssHeight || canvas.getBoundingClientRect().height;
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
                    const midX = (prev.x + curr.x) / 2;
                    const midY = (prev.y + curr.y) / 2;
                    ctx.quadraticCurveTo(prev.x, prev.y, midX, midY);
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
        const scaleX = state.canvasCssWidth ? (state.canvasCssWidth / rect.width) : 1;
        const scaleY = state.canvasCssHeight ? (state.canvasCssHeight / rect.height) : 1;
        return {
            x: (e.clientX - rect.left) * scaleX,
            y: (e.clientY - rect.top) * scaleY
        };
    }

    /**
     * Export tanda tangan dengan auto-crop & padding simetris sehingga hasil TTD
     * selalu terpusat (center) saat dipasang di dokumen PDF BA.
     */
    function exportCenteredSignatureDataUrl() {
        let minX = Infinity, minY = Infinity, maxX = -Infinity, maxY = -Infinity;
        for (const stroke of state.strokes) {
            for (const pt of stroke) {
                if (pt.x < minX) minX = pt.x;
                if (pt.y < minY) minY = pt.y;
                if (pt.x > maxX) maxX = pt.x;
                if (pt.y > maxY) maxY = pt.y;
            }
        }

        if (!isFinite(minX) || !isFinite(minY)) {
            return canvas.toDataURL('image/png');
        }

        const pad = 16;
        const cropX = Math.max(0, Math.floor((minX - pad) * state.dpr));
        const cropY = Math.max(0, Math.floor((minY - pad) * state.dpr));
        const cropRight = Math.min(canvas.width, Math.ceil((maxX + pad) * state.dpr));
        const cropBottom = Math.min(canvas.height, Math.ceil((maxY + pad) * state.dpr));
        const cropW = Math.max(1, cropRight - cropX);
        const cropH = Math.max(1, cropBottom - cropY);

        const out = document.createElement('canvas');
        out.width = cropW;
        out.height = cropH;
        const outCtx = out.getContext('2d');
        outCtx.drawImage(canvas, cropX, cropY, cropW, cropH, 0, 0, cropW, cropH);

        return out.toDataURL('image/png');
    }

    if (typeof ResizeObserver !== 'undefined') {
        const ro = new ResizeObserver(() => {
            if (!modal.classList.contains('hidden') && state.step === 2) {
                resizeCanvas();
            }
        });
        ro.observe(canvas);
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
        redrawStrokes();
    });

    canvas.addEventListener('pointermove', (e) => {
        if (!state.drawing) return;
        e.preventDefault();
        state.currentStroke.push(getPoint(e));
        redrawStrokes();
    });

    function endStroke(e) {
        if (!state.drawing) return;
        state.drawing = false;
        state.currentStroke = [];
        try {
            if (e && e.pointerId !== undefined) {
                canvas.releasePointerCapture(e.pointerId);
            }
        } catch (_) {}
    }

    canvas.addEventListener('pointerup', endStroke);
    canvas.addEventListener('pointercancel', endStroke);
    window.addEventListener('resize', () => {
        if (!modal.classList.contains('hidden') && state.step === 2) {
            resizeCanvas();
        }
    });

    previewFrame.addEventListener('load', () => {
        previewLoading.classList.add('hidden');
    });

    confirmReadCheckbox.addEventListener('change', () => {
        nextBtn.disabled = !confirmReadCheckbox.checked;
    });

    nextBtn.addEventListener('click', () => {
        if (!confirmReadCheckbox.checked) return;
        setStep(2);
    });

    backBtn.addEventListener('click', () => setStep(1));
    step1Pill.addEventListener('click', () => setStep(1));
    step2Pill.addEventListener('click', () => {
        if (confirmReadCheckbox.checked) setStep(2);
    });

    function showError(msg) {
        errorEl.textContent = msg;
        errorEl.classList.remove('hidden');
    }

    function hideError() {
        errorEl.textContent = '';
        errorEl.classList.add('hidden');
    }

    function clearCanvas() {
        state.strokes = [];
        state.currentStroke = [];
        redrawStrokes();
        hideError();
    }

    function closeModal() {
        state.renderToken++;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        document.body.style.overflow = '';
        previewFrame.src = 'about:blank';
        pdfPagesEl.innerHTML = '';
    }

    clearBtn.addEventListener('click', clearCanvas);
    undoBtn.addEventListener('click', () => {
        state.strokes.pop();
        redrawStrokes();
    });
    closeBtn.addEventListener('click', closeModal);
    cancelBtn.addEventListener('click', closeModal);
    modal.addEventListener('click', (e) => {
        if (e.target === modal) closeModal();
    });

    saveBtn.addEventListener('click', async () => {
        if (state.strokes.length === 0) {
            showError('Silakan bubuhkan tanda tangan pelanggan terlebih dahulu.');
            return;
        }

        const dataUrl = exportCenteredSignatureDataUrl();
        const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

        saveBtn.disabled = true;
        saveText.textContent = 'Menyimpan...';
        hideError();

        try {
            const url = `/signatures/${encodeURIComponent(state.reffId)}/${encodeURIComponent(state.baType)}`;
            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    signature: dataUrl,
                    signer_name: signerInput.value.trim(),
                    signer_role: state.signerRole
                })
            });

            const json = await res.json();
            if (!res.ok || !json.success) {
                showError(json.message || 'Gagal menyimpan tanda tangan.');
                return;
            }

            if (typeof window.showToast === 'function') {
                window.showToast('success', json.message || 'Tanda tangan berhasil disimpan.');
            }

            window.dispatchEvent(new CustomEvent('ba-signature-updated', {
                detail: {
                    reffId: state.reffId,
                    baType: state.baType,
                    data: json.data
                }
            }));

            // Tampilkan bullet Tugas Anda secara langsung jika BA ini butuh tanda tangan petugas
            if (['ba_sk', 'ba_sr', 'ba_mgrt'].includes(state.baType)) {
                document.querySelectorAll('[data-tasks-bullet]').forEach(el => el.classList.remove('hidden'));
            }

            const callback = state.onSigned;
            closeModal();

            if (typeof callback === 'function') {
                callback(json.data);
            }
        } catch (err) {
            showError('Terjadi kesalahan jaringan saat menyimpan tanda tangan.');
        } finally {
            saveBtn.disabled = false;
            saveText.textContent = 'Simpan Tanda Tangan';
        }
    });

    window.openBaSignatureModal = function (opts = {}) {
        state.reffId = opts.reffId || '';
        state.baType = opts.baType || '';
        state.baLabel = opts.baLabel || state.baType.toUpperCase();
        state.signerRole = opts.signerRole || 'pelanggan';
        state.onSigned = typeof opts.onSigned === 'function' ? opts.onSigned : null;
        state.previewUrl = opts.previewUrl || `/signatures/${encodeURIComponent(state.reffId)}/${encodeURIComponent(state.baType)}/preview`;

        titleEl.textContent = `${state.baLabel}`;
        subtitleEl.textContent = `Reff ID: ${state.reffId}` + (opts.customerName ? ` • ${opts.customerName}` : '');
        noticeEl.textContent = state.baLabel;
        previewDocNameEl.textContent = state.baLabel;
        confirmDocNameEl.textContent = state.baLabel;
        signerInput.value = opts.customerName || '';

        confirmReadCheckbox.checked = false;
        nextBtn.disabled = true;

        const cacheBustUrl = state.previewUrl + (state.previewUrl.includes('?') ? '&' : '?') + 't=' + Date.now();
        openTabLink.href = cacheBustUrl;

        clearCanvas();
        setStep(1);

        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.body.style.overflow = 'hidden';

        requestAnimationFrame(() => renderPdfPreview(cacheBustUrl));
    };

    window.requireBaSignatureAndRun = async function (opts = {}) {
        const { reffId, baType, baLabel, customerName, previewUrl, actionUrl, openInNewTab = true, onReady } = opts;
        if (!reffId || !baType) return;

        const runAction = () => {
            if (typeof onReady === 'function') {
                onReady();
            } else if (actionUrl) {
                if (openInNewTab) {
                    window.open(actionUrl, '_blank');
                } else {
                    window.location.href = actionUrl;
                }
            }
        };

        try {
            const res = await fetch(`/signatures/${encodeURIComponent(reffId)}/${encodeURIComponent(baType)}`, {
                headers: { 'Accept': 'application/json' }
            });
            const json = await res.json();
            if (res.ok && json.success && json.data) {
                if (json.data.signed) {
                    runAction();
                    return;
                }
                if (json.data.can_preview_and_sign === false) {
                    if (typeof window.showToast === 'function') {
                        window.showToast('warning', json.data.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.');
                    } else {
                        alert(json.data.blocked_reason || 'Belum masuk ke prosesnya atau detail material belum diisi.');
                    }
                    return;
                }
            }
        } catch (_) {
            // fallback ke modal preview + tanda tangan jika gagal cek
        }

        if (typeof window.showToast === 'function') {
            window.showToast('warning', `Silakan preview dan tandatangani ${baLabel || baType} terlebih dahulu.`);
        }

        window.openBaSignatureModal({
            reffId,
            baType,
            baLabel,
            customerName,
            previewUrl,
            onSigned: () => runAction()
        });
    };
})();
</script>
