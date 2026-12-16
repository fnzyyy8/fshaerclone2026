/**
 * GeoCamera — reusable camera module with a burned-in watermark.
 *
 * Each captured photo gets a watermark containing:
 *   - the full name of the logged-in worker
 *   - GPS coordinates (with accuracy)
 *   - day, date, month, year and time (WIB)
 *   - the photo slot label
 *
 * Usage:
 *   1. Load once per page via the Blade component <x-geo-camera />.
 *   2. In an Alpine data object, spread the mixin:  ...GeoCamera.alpineMixin()
 *      The host component must provide processFile(file, field), and may
 *      provide `customer` / `reff` (used as an "is the form ready" guard).
 *   3. In the slot markup, include the partial geo-camera-button, which
 *      shows the button only for slots whose label contains "Foto"
 *      (never for "Scan ..." slots).
 *
 * Standalone use:  const file = await GeoCamera.capture({ title, fileBase });
 * Plain photo (no watermark, no GPS needed): GeoCamera.capture({ title, fileBase, stamp: false });
 */
(function (global) {
  'use strict';

  const TZ = 'Asia/Jakarta';
  const MAX_DIMENSION = 2560;
  const JPEG_QUALITY = 0.9;

  const state = {
    workerName: '',
  };

  function configure(opts) {
    Object.assign(state, opts || {});
  }

  /** True for slots that are photos ("Foto ...") and not scans ("Scan ..."). */
  function isPhotoSlot(label) {
    const text = String(label || '');
    return /\bfoto\b/i.test(text) && !/\bscan\b/i.test(text);
  }

  // ---------------------------------------------------------------------------
  // Formatting helpers
  // ---------------------------------------------------------------------------

  function formatDateTime(date) {
    const day = new Intl.DateTimeFormat('id-ID', { timeZone: TZ, weekday: 'long' }).format(date);
    const dmy = new Intl.DateTimeFormat('id-ID', {
      timeZone: TZ, day: '2-digit', month: 'long', year: 'numeric',
    }).format(date);
    const time = new Intl.DateTimeFormat('id-ID', {
      timeZone: TZ, hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(date).replace(/\./g, ':');
    return `${day}, ${dmy} ${time} WIB`;
  }

  function fileStamp(date) {
    const parts = new Intl.DateTimeFormat('en-GB', {
      timeZone: TZ, year: 'numeric', month: '2-digit', day: '2-digit',
      hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).formatToParts(date).reduce((acc, p) => { acc[p.type] = p.value; return acc; }, {});
    return `${parts.year}${parts.month}${parts.day}_${parts.hour}${parts.minute}${parts.second}`;
  }

  function formatCoords(pos) {
    if (!pos) return 'Lokasi tidak tersedia';
    const { latitude, longitude, accuracy } = pos.coords;
    const acc = Number.isFinite(accuracy) ? ` (±${Math.round(accuracy)} m)` : '';
    return `${latitude.toFixed(6)}, ${longitude.toFixed(6)}${acc}`;
  }

  function watermarkLines(meta) {
    return [
      `Nama     : ${meta.workerName || '-'}`,
      `Koordinat: ${formatCoords(meta.position)}`,
      `Tanggal  : ${formatDateTime(meta.date)}`,
      meta.title ? `Foto     : ${meta.title}` : null,
    ].filter(Boolean);
  }

  function escapeHtml(s) {
    return String(s).replace(/[&<>"']/g, (c) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
  }

  // ---------------------------------------------------------------------------
  // Canvas rendering
  // ---------------------------------------------------------------------------

  /** Draws `source` (video or image) scaled into a canvas and burns in the watermark (none when meta is null). */
  function renderWatermarked(source, srcWidth, srcHeight, meta) {
    const scale = Math.min(1, MAX_DIMENSION / Math.max(srcWidth, srcHeight));
    const w = Math.round(srcWidth * scale);
    const h = Math.round(srcHeight * scale);

    const canvas = document.createElement('canvas');
    canvas.width = w;
    canvas.height = h;
    const ctx = canvas.getContext('2d');
    ctx.drawImage(source, 0, 0, w, h);
    if (!meta) return canvas;

    const lines = watermarkLines(meta);
    const fontSize = Math.max(14, Math.round(Math.min(w, h) * 0.032));
    const lineHeight = Math.round(fontSize * 1.35);
    const pad = Math.round(fontSize * 0.8);
    const boxHeight = lines.length * lineHeight + pad * 2;

    // Semi-transparent band at the bottom keeps the text readable on any photo.
    ctx.fillStyle = 'rgba(0, 0, 0, 0.55)';
    ctx.fillRect(0, h - boxHeight, w, boxHeight);

    ctx.font = `600 ${fontSize}px "Courier New", ui-monospace, monospace`;
    ctx.textBaseline = 'top';
    ctx.fillStyle = '#ffffff';
    ctx.shadowColor = 'rgba(0, 0, 0, 0.8)';
    ctx.shadowBlur = Math.round(fontSize * 0.2);

    const maxTextWidth = w - pad * 2;
    lines.forEach((line, i) => {
      ctx.fillText(line, pad, h - boxHeight + pad + i * lineHeight, maxTextWidth);
    });

    return canvas;
  }

  function canvasToFile(canvas, fileBase, date) {
    return new Promise((resolve, reject) => {
      canvas.toBlob((blob) => {
        if (!blob) return reject(new Error('Gagal memproses foto.'));
        const name = `${fileBase || 'foto'}_${fileStamp(date)}.jpg`;
        resolve(new File([blob], name, { type: 'image/jpeg', lastModified: date.getTime() }));
      }, 'image/jpeg', JPEG_QUALITY);
    });
  }

  // ---------------------------------------------------------------------------
  // Modal UI
  // ---------------------------------------------------------------------------

  function buildModal(title) {
    const root = document.createElement('div');
    root.className = 'fixed inset-0 z-[9999] bg-black flex flex-col';
    root.setAttribute('role', 'dialog');
    root.setAttribute('aria-modal', 'true');
    root.innerHTML = `
      <div class="flex items-center justify-between px-4 py-3 text-white bg-black/80">
        <div class="min-w-0">
          <p class="text-xs text-gray-300">Ambil foto dengan kamera</p>
          <p class="font-semibold truncate">${escapeHtml(title || 'Foto')}</p>
        </div>
        <button type="button" data-gc="close" class="p-2 text-xl leading-none" aria-label="Tutup">
          <i class="fas fa-times"></i>
        </button>
      </div>

      <div class="relative flex-1 overflow-hidden bg-black">
        <video data-gc="video" class="absolute inset-0 w-full h-full object-contain" autoplay playsinline muted></video>
        <img data-gc="preview" class="absolute inset-0 w-full h-full object-contain hidden" alt="Hasil foto">
        <div data-gc="overlay" class="absolute left-0 right-0 bottom-0 bg-black/55 text-white font-mono text-[11px] sm:text-sm leading-snug px-3 py-2 whitespace-pre-wrap"></div>
        <div data-gc="message" class="absolute top-3 left-3 right-3 hidden rounded bg-red-600/90 text-white text-sm px-3 py-2"></div>
      </div>

      <div class="bg-black/90 px-4 py-4">
        <div data-gc="live-controls" class="flex items-center justify-between max-w-md mx-auto">
          <button type="button" data-gc="cancel" class="px-4 py-2 text-white text-sm">Batal</button>
          <button type="button" data-gc="shutter" disabled
            class="w-16 h-16 rounded-full border-4 border-white bg-white/20 disabled:opacity-40 disabled:cursor-not-allowed"
            aria-label="Ambil foto"></button>
          <button type="button" data-gc="flip" class="px-4 py-2 text-white text-lg" aria-label="Ganti kamera">
            <i class="fas fa-sync-alt"></i>
          </button>
        </div>
        <div data-gc="review-controls" class="hidden flex items-center justify-between max-w-md mx-auto gap-3">
          <button type="button" data-gc="retake" class="flex-1 px-4 py-3 rounded-lg bg-gray-700 text-white text-sm">
            <i class="fas fa-redo mr-2"></i>Ulangi
          </button>
          <button type="button" data-gc="use" class="flex-1 px-4 py-3 rounded-lg bg-green-600 text-white text-sm font-semibold">
            <i class="fas fa-check mr-2"></i>Gunakan Foto
          </button>
        </div>
      </div>`;
    const q = (k) => root.querySelector(`[data-gc="${k}"]`);
    return {
      root,
      video: q('video'), preview: q('preview'), overlay: q('overlay'), message: q('message'),
      shutter: q('shutter'), flip: q('flip'), cancel: q('cancel'), close: q('close'),
      retake: q('retake'), use: q('use'),
      live: q('live-controls'), review: q('review-controls'),
    };
  }

  // ---------------------------------------------------------------------------
  // Capture flows
  // ---------------------------------------------------------------------------

  /**
   * Opens the camera and resolves with a watermarked JPEG File,
   * or null when the user cancels.
   */
  function capture(options) {
    const opts = Object.assign({ title: '', fileBase: 'foto', stamp: true }, options || {});
    const hasCamera = !!(navigator.mediaDevices && navigator.mediaDevices.getUserMedia) && global.isSecureContext;
    return hasCamera ? captureWithStream(opts) : captureWithFileInput(opts);
  }

  function captureWithStream(opts) {
    return new Promise((resolve) => {
      const ui = buildModal(opts.title);
      document.body.appendChild(ui.root);
      const prevOverflow = document.body.style.overflow;
      document.body.style.overflow = 'hidden';

      let stream = null;
      let facingMode = 'environment';
      let position = null;
      let geoError = null;
      let watchId = null;
      let clockTimer = null;
      let capturedFile = null;
      let previewUrl = null;
      let finished = false;

      const showMessage = (text) => {
        ui.message.textContent = text || '';
        ui.message.classList.toggle('hidden', !text);
      };

      const refreshOverlay = () => {
        if (capturedFile) return;
        if (!opts.stamp) {
          ui.overlay.classList.add('hidden');
          ui.shutter.disabled = !stream;
          return;
        }
        ui.overlay.textContent = watermarkLines({
          workerName: state.workerName, position, date: new Date(), title: opts.title,
        }).join('\n');
        const ready = !!stream && !!position;
        ui.shutter.disabled = !ready;
        if (geoError) showMessage(geoError);
        else if (!position) showMessage('Menunggu titik koordinat GPS… pastikan lokasi (GPS) aktif.');
        else showMessage('');
      };

      const stopStream = () => {
        if (stream) stream.getTracks().forEach((t) => t.stop());
        stream = null;
      };

      const startStream = async () => {
        stopStream();
        try {
          stream = await navigator.mediaDevices.getUserMedia({
            video: { facingMode: { ideal: facingMode }, width: { ideal: 1920 }, height: { ideal: 1080 } },
            audio: false,
          });
          ui.video.srcObject = stream;
          await ui.video.play().catch(() => {});
        } catch (err) {
          geoError = null;
          showMessage('Kamera tidak dapat dibuka. Izinkan akses kamera di browser, lalu coba lagi.');
          ui.shutter.disabled = true;
          return;
        }
        refreshOverlay();
      };

      const startGeo = () => {
        if (!('geolocation' in navigator)) {
          geoError = 'Perangkat tidak mendukung GPS. Foto tidak dapat diberi koordinat.';
          refreshOverlay();
          return;
        }
        watchId = navigator.geolocation.watchPosition(
          (pos) => { position = pos; geoError = null; refreshOverlay(); },
          (err) => {
            geoError = err.code === err.PERMISSION_DENIED
              ? 'Akses lokasi ditolak. Izinkan lokasi di browser agar foto mendapat titik koordinat.'
              : 'Titik koordinat belum didapat. Pastikan GPS aktif lalu tunggu sebentar.';
            refreshOverlay();
          },
          { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 }
        );
      };

      const finish = (file) => {
        if (finished) return;
        finished = true;
        stopStream();
        if (watchId !== null) navigator.geolocation.clearWatch(watchId);
        clearInterval(clockTimer);
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        document.removeEventListener('keydown', onKey);
        document.body.style.overflow = prevOverflow;
        ui.root.remove();
        resolve(file || null);
      };

      const onKey = (e) => { if (e.key === 'Escape') finish(null); };

      ui.shutter.addEventListener('click', async () => {
        if (!stream || (opts.stamp && !position) || !ui.video.videoWidth) return;
        const date = new Date();
        const canvas = renderWatermarked(ui.video, ui.video.videoWidth, ui.video.videoHeight, opts.stamp ? {
          workerName: state.workerName, position, date, title: opts.title,
        } : null);
        try {
          capturedFile = await canvasToFile(canvas, opts.fileBase, date);
        } catch (err) {
          showMessage(err.message);
          return;
        }
        previewUrl = URL.createObjectURL(capturedFile);
        ui.preview.src = previewUrl;
        ui.preview.classList.remove('hidden');
        ui.video.classList.add('hidden');
        ui.overlay.classList.add('hidden');
        ui.live.classList.add('hidden');
        ui.review.classList.remove('hidden');
        showMessage('');
      });

      ui.retake.addEventListener('click', () => {
        capturedFile = null;
        if (previewUrl) URL.revokeObjectURL(previewUrl);
        previewUrl = null;
        ui.preview.classList.add('hidden');
        ui.video.classList.remove('hidden');
        if (opts.stamp) ui.overlay.classList.remove('hidden');
        ui.review.classList.add('hidden');
        ui.live.classList.remove('hidden');
        refreshOverlay();
      });

      ui.use.addEventListener('click', () => finish(capturedFile));
      ui.cancel.addEventListener('click', () => finish(null));
      ui.close.addEventListener('click', () => finish(null));
      ui.flip.addEventListener('click', () => {
        facingMode = facingMode === 'environment' ? 'user' : 'environment';
        startStream();
      });
      document.addEventListener('keydown', onKey);

      clockTimer = setInterval(refreshOverlay, 1000);
      refreshOverlay();
      if (opts.stamp) startGeo();
      startStream();
    });
  }

  /**
   * Fallback for browsers without getUserMedia: use the native camera picker,
   * then watermark the returned image.
   */
  function captureWithFileInput(opts) {
    return new Promise((resolve) => {
      const input = document.createElement('input');
      input.type = 'file';
      input.accept = 'image/*';
      input.setAttribute('capture', 'environment');
      input.style.display = 'none';
      document.body.appendChild(input);

      const positionPromise = new Promise((res) => {
        if (!opts.stamp || !('geolocation' in navigator)) return res(null);
        navigator.geolocation.getCurrentPosition(res, () => res(null),
          { enableHighAccuracy: true, maximumAge: 10000, timeout: 30000 });
      });

      input.addEventListener('change', async () => {
        const file = input.files && input.files[0];
        input.remove();
        if (!file) return resolve(null);
        const position = await positionPromise;
        if (opts.stamp && !position) {
          alert('Titik koordinat tidak didapat. Aktifkan GPS dan izinkan akses lokasi, lalu ambil foto lagi.');
          return resolve(null);
        }
        const url = URL.createObjectURL(file);
        const img = new Image();
        img.onload = async () => {
          const date = new Date();
          const canvas = renderWatermarked(img, img.naturalWidth, img.naturalHeight, opts.stamp ? {
            workerName: state.workerName, position, date, title: opts.title,
          } : null);
          URL.revokeObjectURL(url);
          try {
            resolve(await canvasToFile(canvas, opts.fileBase, date));
          } catch (err) {
            alert(err.message);
            resolve(null);
          }
        };
        img.onerror = () => { URL.revokeObjectURL(url); alert('Gagal membaca foto.'); resolve(null); };
        img.src = url;
      }, { once: true });

      input.click();
    });
  }

  // ---------------------------------------------------------------------------
  // Alpine integration
  // ---------------------------------------------------------------------------

  /**
   * Methods to spread into an Alpine component that has photoDefs-style slots
   * ({ field, label }) and a processFile(file, field) method.
   */
  function alpineMixin() {
    return {
      cameraBusy: false,

      isCameraSlot(ph) {
        return isPhotoSlot(ph && ph.label);
      },

      async openCamera(ph) {
        if ('customer' in this && 'reff' in this && (!this.customer || !this.reff)) {
          alert('Silakan isi Reference ID dan cari customer terlebih dahulu sebelum mengambil foto.');
          return;
        }
        if (this.cameraBusy) return;
        this.cameraBusy = true;
        try {
          const file = await capture({ title: ph.label, fileBase: ph.field });
          if (file) this.processFile(file, ph.field);
        } finally {
          this.cameraBusy = false;
        }
      },
    };
  }

  global.GeoCamera = { configure, capture, isPhotoSlot, alpineMixin };
})(window);
