@props([
    'module' => 'sk', // 'sk' | 'sr'
    'reffId' => '',
    'initialDrawing' => null,
    'asmeSpecs' => null,
    'locked' => false,
    'lockReason' => '',
])

@php
    $module = strtolower($module);
    $specs = $asmeSpecs ?? \App\Models\AppSetting::getIsometricAsmeSpecs();
    $initialJson = $initialDrawing?->drawing_json ?? null;
    $initialNorth = (int) ($initialDrawing?->north_angle ?? 0);
    $initialNotes = (string) ($initialDrawing?->notes ?? '');
    $initialRevision = (string) ($initialDrawing?->revision ?? '0');
    $initialDrawingNumber = (string) ($initialDrawing?->drawing_number ?? '');
    $initialLineNumber = (string) ($initialDrawing?->drawing_json['line_number'] ?? '');
    $initialSpoolNumber = (string) ($initialDrawing?->drawing_json['spool_number'] ?? 'SP-001');
    $hasSavedDrawing = (bool) $initialDrawing;
    $isLocked = (bool) $locked;
    $lockMsg = (string) $lockReason;
@endphp

<div class="bg-white rounded-xl shadow-xs border border-gray-200 overflow-hidden"
     x-data="isometricEditor({
         module: @js($module),
         reffId: @js($reffId),
         initialDrawing: @js($initialJson),
         initialNorth: @js($initialNorth),
         initialNotes: @js($initialNotes),
         initialRevision: @js($initialRevision),
         initialDrawingNumber: @js($initialDrawingNumber),
         initialLineNumber: @js($initialLineNumber),
         initialSpoolNumber: @js($initialSpoolNumber),
         hasSavedDrawing: @js($hasSavedDrawing),
         locked: @js($isLocked),
         lockReason: @js($lockMsg),
         specs: @js($specs)
     })"
     x-init="init()"
     @isometric-set-reff.window="if ($event.detail?.module === module) setReffId($event.detail.reffId)">

    <!-- Header -->
    <div class="px-4 py-3.5 sm:px-6 bg-linear-to-r from-aergas-navy to-slate-800 text-white flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-lg bg-white/15 flex items-center justify-center shrink-0">
                <i class="fas fa-drafting-compass text-aergas-orange text-lg"></i>
            </div>
            <div>
                <h3 class="text-sm sm:text-base font-semibold">
                    Editor Isometrik {{ strtoupper($module) }} — Standar {{ $specs['design_code'] ?? 'ASME B31.3' }}
                </h3>
                <p class="text-[11px] sm:text-xs text-white/80">
                    Gambar jalur pipa terlebih dahulu untuk mengisi form material otomatis (tetap dapat diedit manual).
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="syncToMaterialForm(true)" :disabled="locked"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-aergas-orange hover:bg-aergas-orange-dark text-white rounded-lg transition-colors disabled:opacity-45 disabled:cursor-not-allowed">
                <i class="fas fa-sync-alt"></i>
                <span>Isi Form Material</span>
            </button>

            <button type="button" @click="saveDrawing(false)" :disabled="locked || saving || !reffId"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors disabled:opacity-45 disabled:cursor-not-allowed">
                <i class="fas" :class="locked ? 'fa-lock' : (saving ? 'fa-spinner fa-spin' : 'fa-save')"></i>
                <span x-text="locked ? 'Terkunci (Sudah TTD)' : (saving ? 'Menyimpan...' : 'Simpan Isometrik')"></span>
            </button>

            <button type="button" @click="locked ? window.open(`/isometrics/${encodeURIComponent(reffId)}/${encodeURIComponent(module)}/pdf`, '_blank') : saveDrawing(true)" :disabled="saving || !reffId"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold bg-white/15 hover:bg-white/25 text-white border border-white/25 rounded-lg transition-colors disabled:opacity-45">
                <i class="fas fa-file-pdf"></i>
                <span>Preview PDF</span>
            </button>
        </div>
    </div>

    <div class="p-3 sm:p-5 space-y-4">
        <!-- Lock Banner if already signed -->
        <div x-show="locked" class="p-3 rounded-lg bg-red-50 border border-red-200 text-red-800 text-xs flex items-start gap-2.5">
            <i class="fas fa-lock text-red-600 mt-0.5"></i>
            <div>
                <div class="font-semibold">Gambar Isometrik Terkunci (Read-Only)</div>
                <p class="mt-0.5" x-text="lockReason || 'Dokumen sudah ditandatangani. Hapus/batalkan tanda tangan terlebih dahulu untuk mengedit.'"></p>
            </div>
        </div>
        <!-- Info alert if no reffId yet -->
        <div x-show="!reffId" class="p-2.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs flex items-center gap-2">
            <i class="fas fa-info-circle"></i>
            <span>Anda sudah bisa mulai menggambar sekarang. Pilih <b>Reference ID Pelanggan</b> terlebih dahulu untuk menyimpan & mencetak PDF Isometrik.</span>
        </div>

        <!-- Drawing Metadata Inputs (Line No, Drawing No, Spool No) -->
        <fieldset :disabled="locked" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 p-3 rounded-xl bg-slate-50 border border-slate-200 disabled:opacity-65">
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Line No. <span class="text-slate-400 font-normal">(isi sendiri)</span></label>
                <input type="text" x-model="lineNumber" maxlength="80"
                       placeholder="Contoh: 1/2&quot;-GAS-001"
                       class="w-full px-2.5 py-1.5 text-xs font-medium bg-white border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Drawing No. <span class="text-slate-400 font-normal">(nomor gambar)</span></label>
                <input type="text" x-model="drawingNumber" maxlength="80"
                       placeholder="Contoh: PGAS-GKA001-PKB-ENG-DWG-0001"
                       class="w-full px-2.5 py-1.5 text-xs font-medium bg-white border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100">
            </div>
            <div>
                <label class="block text-[11px] font-semibold text-slate-700 mb-1">Spool No.</label>
                <input type="text" x-model="spoolNumber" maxlength="40"
                       placeholder="SP-001"
                       class="w-full px-2.5 py-1.5 text-xs font-medium bg-white border border-gray-300 rounded-lg focus:ring-2 focus:ring-aergas-orange disabled:bg-gray-100">
            </div>
        </fieldset>

        <!-- Main Responsive Grid: Canvas Left/Top + Controls Right/Bottom -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4">
            <!-- Interactive Isometric SVG Canvas -->
            <div class="lg:col-span-7 flex flex-col">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                    <div class="flex items-center gap-1.5">
                        <button type="button" @click="undo()" :disabled="locked || history.length === 0"
                                class="px-2.5 py-1.5 text-xs bg-gray-100 hover:bg-gray-200 text-gray-700 rounded-md disabled:opacity-40" title="Undo">
                            <i class="fas fa-undo"></i> Undo
                        </button>
                        <button type="button" @click="resetCanvas()" :disabled="locked"
                                class="px-2.5 py-1.5 text-xs bg-red-50 hover:bg-red-100 text-red-700 rounded-md disabled:opacity-40" title="Reset Gambar">
                            <i class="fas fa-trash-alt"></i> Reset
                        </button>
                        <button type="button" @click="rotateNorth()" :disabled="locked"
                                class="px-2.5 py-1.5 text-xs bg-blue-50 hover:bg-blue-100 text-blue-700 rounded-md disabled:opacity-40" title="Putar Arah Utara">
                            <i class="fas fa-compass"></i> Utara <span x-text="northAngle + '°'"></span>
                        </button>
                    </div>
                    <div class="flex items-center gap-1">
                        <button type="button" @click="zoomBy(0.2)"
                                class="w-7 h-7 flex items-center justify-center text-xs bg-gray-100 hover:bg-gray-200 rounded-md" title="Zoom In">
                            <i class="fas fa-search-plus"></i>
                        </button>
                        <button type="button" @click="zoomBy(-0.2)"
                                class="w-7 h-7 flex items-center justify-center text-xs bg-gray-100 hover:bg-gray-200 rounded-md" title="Zoom Out">
                            <i class="fas fa-search-minus"></i>
                        </button>
                        <button type="button" @click="autoFit()"
                                class="px-2 h-7 flex items-center justify-center text-xs bg-gray-100 hover:bg-gray-200 rounded-md" title="Fit Layar">
                            Fit
                        </button>
                    </div>
                </div>

                <!-- SVG Viewport (CAD Isometric Grid) -->
                <div class="relative w-full h-[340px] sm:h-[400px] lg:h-[440px] bg-white border-2 border-slate-800 rounded-lg overflow-hidden select-none touch-none"
                     @pointerdown="startPan($event)"
                     @pointermove="doPan($event)"
                     @pointerup="endPan($event)"
                     @pointercancel="endPan($event)"
                     @wheel.prevent="onWheel($event)">
                    <svg x-ref="isoSvg"
                         class="w-full h-full cursor-grab active:cursor-grabbing"
                         viewBox="0 0 520 360"
                         @click="onSvgClick($event)"
                         xmlns="http://www.w3.org/2000/svg">
                        <defs>
                            <pattern id="isoGrid-{{ $module }}" width="52" height="30" patternUnits="userSpaceOnUse">
                                <path d="M 0 15 L 26 0 L 52 15 L 26 30 Z" fill="none" stroke="#cfe2f3" stroke-width="0.65"/>
                                <path d="M 26 0 L 26 30" fill="none" stroke="#ddebf7" stroke-width="0.5"/>
                                <path d="M 0 0 L 0 30 M 52 0 L 52 30" fill="none" stroke="#ddebf7" stroke-width="0.5"/>
                            </pattern>
                        </defs>
                        <!-- Full isometric grid background -->
                        <rect x="-5000" y="-5000" width="12000" height="12000" fill="url(#isoGrid-{{ $module }})" />

                        <!-- Imperatively rendered CAD SVG layer (avoids Alpine <template> HTML-namespace bug inside <svg>) -->
                        <g x-ref="cadLayer"></g>
                    </svg>

                    <!-- CAD North Arrow Badge (Top-Left, matching engineering sheet) -->
                    <div class="absolute top-2.5 left-2.5 bg-white/95 border border-slate-300 rounded-md px-2 py-1 shadow-xs pointer-events-none">
                        <svg width="44" height="30" viewBox="-26 -18 52 36" xmlns="http://www.w3.org/2000/svg">
                            <g :transform="`rotate(${northAngle})`">
                                <line x1="-22" y1="12" x2="22" y2="-12" stroke="#111827" stroke-width="1"/>
                                <line x1="-22" y1="-12" x2="22" y2="12" stroke="#111827" stroke-width="0.8"/>
                                <ellipse cx="0" cy="0" rx="16" ry="11" fill="#ffffff" stroke="#111827" stroke-width="1.2"/>
                                <text x="0" y="5" text-anchor="middle" font-family="Arial, sans-serif" font-size="14" font-weight="bold" fill="#111827">N</text>
                            </g>
                        </svg>
                    </div>

                    <!-- Helper hint -->
                    <div class="absolute bottom-2 left-2 bg-slate-900/75 text-white text-[10px] px-2.5 py-1 rounded-md pointer-events-none">
                        Tap titik untuk pindah cabang • Geser angka dimensi dan nomor material untuk merapikan • Dimensi dalam mm
                    </div>
                </div>
            </div>

            <!-- Right: Touch-Friendly Controls (Draw Pipe + Fittings + Live BOM) -->
            <div class="lg:col-span-5 space-y-3">
                <!-- Step A: Add Pipe Segment -->
                <fieldset :disabled="locked" class="p-3.5 rounded-xl border border-gray-200 bg-slate-50/70 space-y-3 disabled:opacity-55">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold uppercase tracking-wide text-aergas-navy">1. Tambah Jalur Pipa (30° Iso)</span>
                        <span class="text-[11px] text-gray-600 font-medium">Titik aktif: <b class="text-aergas-orange">#<span x-text="activeNodeId"></span></b></span>
                    </div>

                    <!-- Pipe type selector (SR has PE 20mm + Galv 3/4"; SK has GL 1/2") -->
                    @if($module === 'sr')
                        <div class="grid grid-cols-2 gap-1.5">
                            <button type="button" @click="pipeField = 'panjang_pipa_pe_20mm_m'"
                                    :class="pipeField === 'panjang_pipa_pe_20mm_m' ? 'bg-amber-600 text-white border-amber-600' : 'bg-white text-gray-700 border-gray-300'"
                                    class="px-2.5 py-1.5 text-xs font-semibold rounded-lg border transition-colors">
                                Pipa PE 20mm
                            </button>
                            <button type="button" @click="pipeField = 'panjang_pipa_galvanize_3_4_m'"
                                    :class="pipeField === 'panjang_pipa_galvanize_3_4_m' ? 'bg-slate-800 text-white border-slate-800' : 'bg-white text-gray-700 border-gray-300'"
                                    class="px-2.5 py-1.5 text-xs font-semibold rounded-lg border transition-colors">
                                Pipa Galv. 3/4"
                            </button>
                        </div>
                    @endif

                    <!-- Length input + quick presets -->
                    <div class="flex items-center gap-2">
                        <div class="flex-1">
                            <label class="block text-[11px] font-medium text-gray-600 mb-1">Panjang Pipa (meter)</label>
                            <input type="number" step="0.1" min="0.1" max="100" x-model.number="pipeLength"
                                   class="w-full px-3 py-2 text-sm font-semibold border border-gray-300 rounded-lg bg-white focus:ring-2 focus:ring-aergas-orange">
                        </div>
                        <div class="pt-4 flex flex-wrap gap-1">
                            <template x-for="preset in [0.5, 1, 1.5, 2, 3]" :key="preset">
                                <button type="button" @click="pipeLength = preset"
                                        :class="Number(pipeLength) === preset ? 'bg-aergas-orange text-white border-aergas-orange' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-100'"
                                        class="px-2 py-1.5 text-xs font-medium rounded-md border"
                                        x-text="preset + 'm'"></button>
                            </template>
                        </div>
                    </div>

                    <!-- 6-Axis Isometric Direction Pad -->
                    <div>
                        <label class="block text-[11px] font-medium text-gray-600 mb-1.5">Pilih Arah (langsung menggambar)</label>
                        <div class="grid grid-cols-3 gap-1.5">
                            <button type="button" @click="addPipe('W')"
                                    class="py-2.5 px-2 bg-white hover:bg-aergas-light-blue border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↖</span><span>Barat</span>
                            </button>
                            <button type="button" @click="addPipe('UP')"
                                    class="py-2.5 px-2 bg-blue-50 hover:bg-blue-100 border border-blue-300 rounded-lg text-xs font-semibold text-blue-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↑</span><span>Naik</span>
                            </button>
                            <button type="button" @click="addPipe('N')"
                                    class="py-2.5 px-2 bg-white hover:bg-aergas-light-blue border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↗</span><span>Utara</span>
                            </button>
                            <button type="button" @click="addPipe('S')"
                                    class="py-2.5 px-2 bg-white hover:bg-aergas-light-blue border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↙</span><span>Selatan</span>
                            </button>
                            <button type="button" @click="addPipe('DOWN')"
                                    class="py-2.5 px-2 bg-blue-50 hover:bg-blue-100 border border-blue-300 rounded-lg text-xs font-semibold text-blue-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↓</span><span>Turun</span>
                            </button>
                            <button type="button" @click="addPipe('E')"
                                    class="py-2.5 px-2 bg-white hover:bg-aergas-light-blue border border-gray-300 rounded-lg text-xs font-semibold text-gray-800 flex items-center justify-center gap-1 active:scale-95 transition">
                                <span>↘</span><span>Timur</span>
                            </button>
                        </div>
                    </div>

                    <!-- 45° offset bends in the horizontal plane (drawn with a hatched offset triangle) -->
                    <div>
                        <label class="block text-[11px] font-medium text-gray-600 mb-1.5">
                            Belokan Miring 45° <span class="font-normal text-gray-400">(offset, dihitung 1 Elbow 90°)</span>
                        </label>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                            <template x-for="d in diagonalDirs" :key="d.dir">
                                <button type="button" @click="addPipe(d.dir)"
                                        :aria-label="'Belokan miring ke ' + d.label"
                                        class="min-h-11 py-2 px-2 bg-amber-50 hover:bg-amber-100 border border-amber-300 rounded-lg text-sm sm:text-xs font-semibold text-amber-900 flex items-center justify-center gap-1.5 active:scale-95 transition">
                                    <span class="text-base leading-none" x-text="d.arrow"></span>
                                    <span x-text="d.label"></span>
                                </button>
                            </template>
                        </div>
                    </div>
                </fieldset>

                <!-- Step B: Place Components / Fittings -->
                <fieldset :disabled="locked" class="p-3.5 rounded-xl border border-gray-200 bg-slate-50/70 space-y-2 disabled:opacity-55">
                    <div class="text-xs font-bold uppercase tracking-wide text-aergas-navy">2. Pasang Fitting / Valve di Titik #<span x-text="activeNodeId"></span></div>
                    <div class="flex flex-wrap gap-1.5">
                        <template x-for="comp in componentPalette" :key="comp.field">
                            <button type="button" @click="addComponent(comp)"
                                    :title="'Simbol isometrik: ' + comp.btn"
                                class="inline-flex items-center gap-1 pl-1 pr-2.5 py-1 text-xs font-medium bg-white hover:bg-blue-50 text-gray-800 border border-gray-300 hover:border-blue-400 rounded-lg transition active:scale-95">
                                <span class="inline-flex shrink-0" x-html="symbolIcon(comp.field)"></span>
                                <span x-text="comp.btn"></span>
                            </button>
                        </template>
                    </div>
                </fieldset>

                <!-- Live BOM Preview (ASME B31.3) -->
                <div class="p-3 rounded-xl border border-slate-200 bg-slate-50 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-900">
                            <i class="fas fa-list-ol mr-1 text-aergas-orange"></i>Bill of Materials ({{ $specs['design_code'] ?? 'ASME B31.3' }})
                        </span>
                        <span class="text-[11px] text-slate-600 font-medium" x-text="bomList.length + ' item'"></span>
                    </div>
                    <div class="max-h-36 overflow-y-auto space-y-1 text-xs">
                        <template x-for="item in bomList" :key="item.field">
                            <div class="flex items-center justify-between bg-white px-2.5 py-1 rounded-sm border border-slate-200">
                                <span class="truncate pr-2 text-gray-800">
                                    <span class="inline-flex items-center justify-center w-4 h-4 mr-1 text-[10px] font-bold border border-slate-700 text-slate-900" x-text="item.no"></span>
                                    <span class="inline-flex align-middle mr-1" x-html="symbolIcon(item.field, 20)"></span>
                                    <span x-text="item.label"></span>
                                </span>
                                <span class="font-semibold text-slate-900 whitespace-nowrap" x-text="item.qty + ' ' + item.unit"></span>
                            </div>
                        </template>
                        <div x-show="bomList.length === 0" class="text-center text-gray-500 py-2 text-[11px]">
                            Klik arah pipa di atas untuk mulai menggambar isometrik.
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script src="{{ asset('js/isometric-symbols.js') }}?v={{ @filemtime(public_path('js/isometric-symbols.js')) }}"></script>
<script>
function isometricEditor(cfg) {
    const COS30 = 0.8660254;
    const SIN30 = 0.5;
    const UNIT_PX = 52; // Crisp CAD spacing per unit

    // World unit vectors per direction (x = East, y = South, z = Up).
    // The four diagonals are 45° offsets in the horizontal plane; they are
    // normalised so a 1 m diagonal is drawn as long as a 1 m straight pipe.
    const R2 = Math.SQRT1_2;
    const DIR_VECTORS = {
        E: [1, 0, 0], W: [-1, 0, 0], N: [0, -1, 0], S: [0, 1, 0], UP: [0, 0, 1], DOWN: [0, 0, -1],
        NE: [R2, -R2, 0], NW: [-R2, -R2, 0], SE: [R2, R2, 0], SW: [-R2, R2, 0],
    };
    const isDiagonalDir = (dir) => ['NE', 'NW', 'SE', 'SW'].includes(dir);

    // Drawn length (world units, 1 unit = UNIT_PX px) for a pipe of `len` metres.
    // True scale between 0.3 m and 2 m so e.g. 500 mm is half of 1000 mm; very
    // short pipes keep a readable minimum and longer runs grow along a square-root
    // curve (always longer than a shorter pipe, but compact enough for the sheet).
    const VISUAL_MIN = 0.3;
    const VISUAL_LINEAR_MAX = 2;
    const VISUAL_LONG_FACTOR = 0.9;
    const visualLength = (len) => {
        if (len <= VISUAL_MIN) return VISUAL_MIN;
        if (len <= VISUAL_LINEAR_MAX) return len;
        return VISUAL_LINEAR_MAX + Math.sqrt(len - VISUAL_LINEAR_MAX) * VISUAL_LONG_FACTOR;
    };

    // Default distance (px) of the dimension line from its pipe; users can drag it.
    const DIM_OFFSET_DEFAULT = 24;
    const DIM_OFFSET_MIN = 12;
    const DIM_OFFSET_MAX = 160;

    // Automatic joint fittings.
    // SK: +1 Sockdraft at every 6 m mark INSIDE a straight run (7 m = 1, 12 m = 1,
    //     13 m = 2); a mark that lands on the bend/end of the run is not a joint, so
    //     exactly 6 m = 0. Lengths in different directions are not added together.
    //     The run's dimension restarts at each joint (7 m -> 6000 + 1000).
    // SR: unchanged (Seal Tape per 12 m of total pipe length).
    const JOINT_RULES = {
        sk: { field: 'qty_sockdraft_galvanis_1_2', every: 6, perStraightRun: true },
        sr: { field: 'qty_sealtape', every: 12, perStraightRun: false, count: (len) => (len > 12 ? Math.max(1, Math.floor(len / 12)) : 0) },
    };
    // Fittings that sit on a straight pipe without cutting it (the run continues through them)
    const PASS_THROUGH_FITTINGS = ['qty_klem_pipa_1_2', 'qty_klem_pipa'];

    const SK_PALETTE = [
        { field: 'qty_ball_valve_1_2', btn: 'Ball Valve 1/2"', short: 'BV' },
        { field: 'qty_elbow_1_2_galvanis', btn: 'Elbow 90°', short: 'ELB' },
        { field: 'qty_tee_1_2', btn: 'Tee 1/2"', short: 'TEE' },
        { field: 'qty_sockdraft_galvanis_1_2', btn: 'Sockdraft', short: 'SCK' },
        { field: 'qty_double_nipple_1_2', btn: 'Double Nipple', short: 'DN' },
        { field: 'qty_elbow_reduce_3_4_1_2', btn: 'Elbow Reduce', short: 'ELR' },
        { field: 'qty_long_elbow_3_4_male_female', btn: 'Long Elbow 3/4"', short: 'LE' },
        { field: 'qty_nipel_selang_1_2', btn: 'Nipel Selang', short: 'NS' },
        { field: 'qty_klem_pipa_1_2', btn: 'Klem Pipa', short: 'KLM' },
        { field: 'qty_seal_tape', btn: 'Seal Tape', short: 'ST' },
    ];

    const SR_PALETTE = [
        { field: 'qty_tapping_saddle', btn: 'Tapping Saddle', short: 'TS' },
        { field: 'qty_coupler_20mm', btn: 'Coupler PE', short: 'CPL' },
        { field: 'qty_elbow_90x20', btn: 'Elbow PE 20', short: 'ELP' },
        { field: 'qty_transition_fitting', btn: 'Transition Fit.', short: 'TF' },
        { field: 'qty_ball_valve_3_4', btn: 'Ball Valve 3/4"', short: 'BV' },
        { field: 'qty_regulator_service', btn: 'Regulator', short: 'REG' },
        { field: 'qty_meter_gas_rumah_tangga', btn: 'MGRT', short: 'MGRT' },
        { field: 'qty_coupling_mgrt', btn: 'Coupling MGRT', short: 'CM' },
        { field: 'qty_long_elbow_3_4', btn: 'Long Elbow 3/4"', short: 'LE' },
        { field: 'qty_double_nipple_3_4', btn: 'Double Nipple', short: 'DN' },
        { field: 'qty_klem_pipa', btn: 'Klem Pipa', short: 'KLM' },
        { field: 'qty_sealtape', btn: 'Seal Tape', short: 'ST' },
    ];

    return {
        module: cfg.module || 'sk',
        reffId: cfg.reffId || '',
        specs: cfg.specs || { materials: {} },
        northAngle: Number(cfg.initialNorth || 0),
        notes: cfg.initialNotes || '',
        revision: cfg.initialRevision || '0',
        drawingNumber: cfg.initialDrawingNumber || '',
        lineNumber: cfg.initialLineNumber || '',
        spoolNumber: cfg.initialSpoolNumber || 'SP-001',
        hasSavedDrawing: !!cfg.hasSavedDrawing,
        locked: !!cfg.locked,
        lockReason: cfg.lockReason || '',
        saving: false,

        pipeField: cfg.module === 'sr' ? 'panjang_pipa_pe_20mm_m' : 'panjang_pipa_gl_medium_m',
        pipeLength: 1.0,
        componentPalette: cfg.module === 'sr' ? SR_PALETTE : SK_PALETTE,
        // Arrow = how the diagonal appears on screen in the 30° isometric view
        diagonalDirs: [
            { dir: 'NW', label: 'Barat Laut', arrow: '⇡' },
            { dir: 'NE', label: 'Timur Laut', arrow: '⇢' },
            { dir: 'SW', label: 'Barat Daya', arrow: '⇠' },
            { dir: 'SE', label: 'Tenggara', arrow: '⇣' },
        ],
        dimDrag: null,
        balloonDrag: null,

        nodes: [{ id: 1, x: 0, y: 0, z: 0, sx: 260, sy: 190, fittings: [] }],
        segments: [],
        activeNodeId: 1,
        nextNodeId: 2,
        nextSegId: 1,
        history: [],

        viewBox: { x: 0, y: 0, w: 520, h: 360 },
        zoom: 1,
        panning: false,
        panStart: { x: 0, y: 0, vx: 0, vy: 0 },

        init() {
            if (cfg.initialDrawing && Array.isArray(cfg.initialDrawing.nodes) && cfg.initialDrawing.nodes.length > 0) {
                this.nodes = cfg.initialDrawing.nodes;
                this.segments = cfg.initialDrawing.segments || [];
                this.nextNodeId = Math.max(...this.nodes.map(n => n.id)) + 1;
                this.nextSegId = this.segments.length > 0 ? Math.max(...this.segments.map(s => s.id)) + 1 : 1;
                this.activeNodeId = this.nodes[this.nodes.length - 1].id;
                this.autoFit();
            }
            this.$nextTick(() => {
                this.applyViewBox();
                this.renderCanvas();
            });
        },

        applyViewBox() {
            const svg = this.$refs.isoSvg;
            if (!svg) return;
            const vw = (this.viewBox.w / this.zoom).toFixed(1);
            const vh = (this.viewBox.h / this.zoom).toFixed(1);
            svg.setAttribute('viewBox', `${this.viewBox.x.toFixed(1)} ${this.viewBox.y.toFixed(1)} ${vw} ${vh}`);
        },

        zoomBy(delta) {
            const oldZoom = this.zoom;
            const newZoom = Math.max(0.4, Math.min(3.0, +(oldZoom + delta).toFixed(2)));
            if (newZoom === oldZoom) return;
            // Keep center of viewport stationary while zooming
            const oldW = this.viewBox.w / oldZoom;
            const oldH = this.viewBox.h / oldZoom;
            const newW = this.viewBox.w / newZoom;
            const newH = this.viewBox.h / newZoom;
            this.viewBox.x += (oldW - newW) / 2;
            this.viewBox.y += (oldH - newH) / 2;
            this.zoom = newZoom;
            this.applyViewBox();
        },

        onWheel(e) {
            const delta = e.deltaY < 0 ? 0.15 : -0.15;
            this.zoomBy(delta);
        },

        /** Isometric symbol icon (inline SVG) for a material field — palette & BOM list. */
        symbolIcon(field, size = 22) {
            return window.IsoSymbols ? window.IsoSymbols.icon(field, size) : '';
        },

        /** World direction of the flow at a node: along the outgoing pipe, else the incoming one. */
        flowWorldAt(nodeId) {
            const out = this.segments.find(s => s.from === nodeId);
            const inc = this.segments.find(s => s.to === nodeId);
            const seg = out || inc;
            return seg && DIR_VECTORS[seg.dir] ? DIR_VECTORS[seg.dir] : DIR_VECTORS.E;
        },

        setReffId(newReff) {
            this.reffId = (newReff || '').trim();
        },

        getNode(id) {
            return this.nodes.find(n => n.id === id) || this.nodes[0];
        },

        project(x, y, z) {
            // Standard 30° isometric projection:
            // E (+x) -> down-right (+cos30, +sin30)
            // N (-y) -> up-right (+cos30, -sin30)
            // UP (+z) -> straight up (0, -1)
            const sx = 260 + (x - y) * COS30 * UNIT_PX;
            const sy = 190 + (x + y) * SIN30 * UNIT_PX - z * UNIT_PX;
            return { sx: +sx.toFixed(1), sy: +sy.toFixed(1) };
        },

        /**
         * Unit normal used to place a segment's dimension line: vertical pipes
         * dimension to the right, others below. seg.dim_off scales it (signed).
         */
        dimNormal(dx, dy, ux, uy) {
            let nx = -uy;
            let ny = ux;
            if (Math.abs(dx) < 2) {
                nx = 1; ny = 0;
            } else if (ny < 0) {
                nx = -nx; ny = -ny;
            }
            return { nx, ny };
        },

        /**
         * Hatched offset triangle at the start of a 45° diagonal: legs run along
         * the East-West and North-South iso axes, hypotenuse along the pipe.
         */
        offsetTriangleMarkup(start, end, dir) {
            const v = DIR_VECTORS[dir];
            // ~26 px, but never longer than the pipe's own offset leg (short diagonals)
            const leg = Math.min(0.5, Math.abs(end.x - start.x) * 0.8);
            const sxSign = Math.sign(v[0]);
            const sySign = Math.sign(v[1]);
            const p0 = this.project(start.x, start.y, start.z);
            const p1 = this.project(start.x + sxSign * leg, start.y, start.z);
            const p2 = this.project(start.x + sxSign * leg, start.y + sySign * leg, start.z);
            const lerp = (p, q, t) => [p.sx + (q.sx - p.sx) * t, p.sy + (q.sy - p.sy) * t];

            let s = `<polyline points="${p0.sx},${p0.sy} ${p1.sx},${p1.sy} ${p2.sx},${p2.sy}" fill="none" stroke="#111827" stroke-width="0.8"/>`;
            for (let i = 1; i <= 5; i++) {
                const t = i / 6;
                const [x1, y1] = lerp(p0, p1, t);
                const [x2, y2] = lerp(p0, p2, t);
                s += `<line x1="${x1.toFixed(1)}" y1="${y1.toFixed(1)}" x2="${x2.toFixed(1)}" y2="${y2.toFixed(1)}" stroke="#111827" stroke-width="0.6"/>`;
            }
            return s;
        },

        /**
         * Where a balloon's drag offset (px) is stored, so it is saved with the drawing:
         *   seg:<segId>                -> segment.balloon_off           (pipe balloon)
         *   node:<nodeId>:<itemNo>     -> node.balloon_offs[itemNo]     (fitting balloons)
         *   joint:<segId>:<metre mark> -> segment.joint_offs[metre mark] (auto joint balloons)
         */
        balloonOffsetSlot(key) {
            const [kind, id, sub] = String(key).split(':');
            if (kind === 'seg') {
                const seg = this.segments.find(s => s.id === Number(id));
                return seg ? { holder: seg, prop: 'balloon_off', sub: null } : null;
            }
            if (kind === 'node') {
                const node = this.nodes.find(n => n.id === Number(id));
                return node ? { holder: node, prop: 'balloon_offs', sub } : null;
            }
            if (kind === 'joint') {
                const seg = this.segments.find(s => s.id === Number(id));
                return seg ? { holder: seg, prop: 'joint_offs', sub } : null;
            }
            return null;
        },

        getBalloonOffset(key) {
            const slot = this.balloonOffsetSlot(key);
            const raw = slot ? (slot.sub === null ? slot.holder[slot.prop] : slot.holder[slot.prop]?.[slot.sub]) : null;
            return { dx: Number(raw?.dx) || 0, dy: Number(raw?.dy) || 0 };
        },

        setBalloonOffset(key, off) {
            const slot = this.balloonOffsetSlot(key);
            if (!slot) return;
            const value = { dx: Math.round(off.dx), dy: Math.round(off.dy) };
            if (slot.sub === null) {
                slot.holder[slot.prop] = value;
            } else {
                slot.holder[slot.prop] = { ...(slot.holder[slot.prop] || {}), [slot.sub]: value };
            }
        },

        /**
         * Straight runs: chains of consecutive segments in the same direction and pipe
         * type, joined at a plain node (2 connections, no fitting except a clamp).
         */
        straightRuns() {
            const conn = {};
            for (const s of this.segments) {
                conn[s.from] = (conn[s.from] || 0) + 1;
                conn[s.to] = (conn[s.to] || 0) + 1;
            }
            const continues = (prev, next) => prev.to === next.from
                && prev.dir === next.dir
                && prev.pipe_field === next.pipe_field
                && conn[next.from] === 2
                && (this.getNode(next.from).fittings || []).every(f => PASS_THROUGH_FITTINGS.includes(f.field));

            const nextOf = new Map();
            const hasPrev = new Set();
            for (const s of this.segments) {
                const n = this.segments.find(t => t !== s && continues(s, t));
                if (n) {
                    nextOf.set(s.id, n);
                    hasPrev.add(n.id);
                }
            }

            const runs = [];
            for (const s of this.segments) {
                if (hasPrev.has(s.id)) continue;
                const run = [s];
                let cur = s;
                while (nextOf.has(cur.id) && run.length <= this.segments.length) {
                    cur = nextOf.get(cur.id);
                    run.push(cur);
                }
                runs.push(run);
            }
            return runs;
        },

        /**
         * Automatic joint positions: [{ seg, at (m from the segment start), mark (m along its run) }].
         * SK: every 6 m mark of each straight run. SR: every 12 m of the total length.
         * The BOM quantity is the number of marks, so drawing and BOM always agree.
         */
        jointMarks() {
            const rule = JOINT_RULES[this.module] || JOINT_RULES.sk;
            const marks = [];
            // insideOnly: a mark that falls exactly on the end of the run (the bend / pipe
            // end) is not a joint, so a straight run of exactly 6 m gets no Sockdraft.
            const place = (run, limit, insideOnly) => {
                const runLen = run.reduce((sum, s) => sum + Number(s.length_m || 0), 0);
                let cum = 0;
                let next = rule.every;
                for (const seg of run) {
                    const len = Number(seg.length_m || 0);
                    if (len <= 0) continue;
                    const start = cum;
                    cum = +(cum + len).toFixed(4);
                    while (marks.length < limit && cum + 1e-9 >= next
                        && (!insideOnly || next < runLen - 1e-6)) {
                        marks.push({ seg, at: +(next - start).toFixed(4), mark: next });
                        next += rule.every;
                    }
                }
            };

            if (rule.perStraightRun) {
                for (const run of this.straightRuns()) place(run, Infinity, true);
            } else {
                const total = this.segments.reduce((sum, s) => sum + Number(s.length_m || 0), 0);
                place(this.segments, rule.count(total), false);
            }
            return marks;
        },

        /** Client (pointer) coordinates -> SVG user coordinates. */
        clientToSvg(e) {
            const svg = this.$refs.isoSvg;
            const ctm = svg?.getScreenCTM();
            if (!ctm) return null;
            const pt = new DOMPoint(e.clientX, e.clientY).matrixTransform(ctm.inverse());
            return { x: pt.x, y: pt.y };
        },

        getOfficialBomNumbers() {
            const fields = this.module === 'sr'
                ? [
                    'qty_tapping_saddle', 'qty_coupler_20mm', 'panjang_pipa_pe_20mm_m',
                    'qty_elbow_90x20', 'qty_transition_fitting', 'panjang_pondasi_tiang_sr_m',
                    'panjang_pipa_galvanize_3_4_m', 'qty_klem_pipa', 'qty_ball_valve_3_4',
                    'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service',
                    'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'panjang_casing_1_inch_m',
                    'qty_sealtape'
                ]
                : [
                    'panjang_pipa_gl_medium_m', 'qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2',
                    'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2',
                    'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2',
                    'qty_seal_tape', 'qty_tee_1_2'
                ];
            const map = {};
            fields.forEach((f, idx) => { map[f] = idx + 1; });
            return map;
        },

        /**
         * Core CAD SVG generator shared by BOTH interactive canvas and ASME B31.3 PDF export.
         * Uses authentic ASME B31.3 / ISO 6412-2 drafting conventions:
         * - Thick black pipe centerlines with weld/tangent dots at elbows/tees
         * - Offset dimension lines with extension lines, filled arrowheads & aligned mm values
         * - Square numbered item balloons [1], [2], [10] matching official BOM row numbers
         * - Isometric symbols from public/js/isometric-symbols.js (ISO 6412 / ISO 10628-2 / ISA-5.1),
         *   drawn in the 30° plane of the pipe: valves, regulator, MGRT, couplings, clamps, ...
         *   Joints on elbows / tees: dot = electrofused PE (permanent), stroke = threaded steel.
         */
        buildCadSvgMarkup(interactive = true) {
            const parts = [];
            const bomIndex = this.getOfficialBomNumbers();
            const jointRule = JOINT_RULES[this.module] || JOINT_RULES.sk;
            const jointMarks = this.jointMarks();
            const SYM = window.IsoSymbols;

            const esc = (s) => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

            // Build adjacency map for weld/tangent dot calculation
            const adj = {};
            for (const n of this.nodes) adj[n.id] = [];
            for (const seg of this.segments) {
                const a = this.getNode(seg.from);
                const b = this.getNode(seg.to);
                const dx = b.sx - a.sx;
                const dy = b.sy - a.sy;
                const dist = Math.hypot(dx, dy) || 1;
                const w = DIR_VECTORS[seg.dir] || DIR_VECTORS.E;
                adj[seg.from]?.push({ seg, ux: dx / dist, uy: dy / dist, dist, world: w });
                adj[seg.to]?.push({ seg, ux: -dx / dist, uy: -dy / dist, dist, world: [-w[0], -w[1], -w[2]] });
            }

            // Helper: draw filled CAD arrowhead pointing from (x1,y1) -> (x2,y2) at tip (x2,y2)
            const arrowHead = (tipX, tipY, ux, uy) => {
                const len = 7.5;
                const wid = 2.3;
                const bx = tipX - ux * len;
                const by = tipY - uy * len;
                const px = -uy * wid;
                const py = ux * wid;
                return `<polygon points="${tipX.toFixed(1)},${tipY.toFixed(1)} ${(bx + px).toFixed(1)},${(by + py).toFixed(1)} ${(bx - px).toFixed(1)},${(by - py).toFixed(1)}" fill="#111827"/>`;
            };

            // Helper: square CAD item balloon [N]. With a dragKey the balloon is moved by
            // its saved offset and, on the editor canvas, can be dragged; the leader line
            // keeps pointing at the material.
            const itemBalloon = (cx, cy, num, leaderToX = null, leaderToY = null, dragKey = null) => {
                if (dragKey) {
                    const off = this.getBalloonOffset(dragKey);
                    cx += off.dx;
                    cy += off.dy;
                }
                let s = '';
                if (leaderToX !== null && leaderToY !== null) {
                    s += `<line x1="${leaderToX.toFixed(1)}" y1="${leaderToY.toFixed(1)}" x2="${cx.toFixed(1)}" y2="${cy.toFixed(1)}" stroke="#334155" stroke-width="0.65"/>`;
                }
                const draggable = interactive && dragKey;
                const dragging = draggable && this.balloonDrag?.key === dragKey;
                if (draggable) s += `<g data-balloon="${esc(dragKey)}" style="cursor:move;">`;
                s += `<rect x="${(cx - 7.5).toFixed(1)}" y="${(cy - 7.5).toFixed(1)}" width="15" height="15" fill="#ffffff" stroke="${dragging ? '#f97316' : '#111827'}" stroke-width="${dragging ? 1.4 : 0.9}"/>`;
                s += `<text x="${cx.toFixed(1)}" y="${(cy + 3.2).toFixed(1)}" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#111827">${esc(num)}</text>`;
                if (draggable) {
                    // Larger invisible grab area for fingers
                    s += `<rect x="${(cx - 12).toFixed(1)}" y="${(cy - 12).toFixed(1)}" width="24" height="24" fill="transparent"/></g>`;
                }
                return s;
            };

            // 1. Draw Pipe Segments + Dimension Lines + Pipe Callout Balloons
            for (const seg of this.segments) {
                const a = this.getNode(seg.from);
                const b = this.getNode(seg.to);
                const dx = b.sx - a.sx;
                const dy = b.sy - a.sy;
                const dist = Math.hypot(dx, dy) || 1;
                const ux = dx / dist;
                const uy = dy / dist;

                // Base perpendicular for the dimension line; seg.dim_off (signed px,
                // draggable on the canvas) moves it along this normal / to the other side.
                const { nx, ny } = this.dimNormal(dx, dy, ux, uy);

                const isPe = seg.pipe_field === 'panjang_pipa_pe_20mm_m';
                const pipeColor = isPe ? '#b45309' : '#111827';

                // Main CAD Pipe Centerline
                parts.push(`<line x1="${a.sx}" y1="${a.sy}" x2="${b.sx}" y2="${b.sy}" stroke="${pipeColor}" stroke-width="2.4" stroke-linecap="square"/>`);

                // 45° offset: hatched triangle (ISO 6412 convention) so a diagonal is not
                // mistaken for a straight run — e.g. Barat Laut looks vertical like Naik.
                if (isDiagonalDir(seg.dir)) {
                    parts.push(this.offsetTriangleMarkup(a, b, seg.dir));
                }

                // Dimension Extension Lines & Dimension Line (matching ASME B31.3 reference)
                const dimOff = Number.isFinite(seg.dim_off) ? seg.dim_off : DIM_OFFSET_DEFAULT;
                const side = dimOff < 0 ? -1 : 1;
                const extStart = 5 * side;
                const extEnd = dimOff + 5 * side;
                const segLen = Number(seg.length_m || 0);

                // Chain dimension: split at every Sockdraft joint inside this pipe so the
                // next piece is measured from 0 again (8 m -> 6000 + 2000; total unchanged).
                const cuts = jointRule.perStraightRun && segLen > 0
                    ? jointMarks.filter(m => m.seg === seg && m.at > 1e-6 && m.at < segLen - 1e-6).map(m => m.at)
                    : [];
                const bounds = [0, ...cuts.sort((p, q) => p - q), segLen || 1];
                const at = (d) => {
                    const t = segLen > 0 ? d / segLen : d;
                    return { x: a.sx + dx * t, y: a.sy + dy * t };
                };

                let angleDeg = Math.atan2(dy, dx) * 180 / Math.PI;
                if (angleDeg > 90 || angleDeg <= -90) angleDeg += 180;
                const highlight = interactive && this.dimDrag?.segId === seg.id ? ' stroke="#f97316" stroke-width="1"' : '';

                parts.push(`<g${interactive ? ` data-dim-seg="${seg.id}" style="cursor:move;"` : ''}>`);
                // Extension lines at the pipe ends and at every joint
                for (const d of bounds) {
                    const p = at(d);
                    parts.push(`<line x1="${(p.x + nx * extStart).toFixed(1)}" y1="${(p.y + ny * extStart).toFixed(1)}" x2="${(p.x + nx * extEnd).toFixed(1)}" y2="${(p.y + ny * extEnd).toFixed(1)}" stroke="#475569" stroke-width="0.65"/>`);
                }
                // One dimension line + value (mm) per piece
                for (let i = 0; i < bounds.length - 1; i++) {
                    const p = at(bounds[i]);
                    const q = at(bounds[i + 1]);
                    const pax = p.x + nx * dimOff, pay = p.y + ny * dimOff;
                    const qbx = q.x + nx * dimOff, qby = q.y + ny * dimOff;
                    const pieceMm = Math.round((bounds[i + 1] - bounds[i]) * 1000);
                    parts.push(`<line x1="${pax.toFixed(1)}" y1="${pay.toFixed(1)}" x2="${qbx.toFixed(1)}" y2="${qby.toFixed(1)}" stroke="#111827" stroke-width="0.75"/>`);
                    parts.push(arrowHead(pax, pay, -ux, -uy));
                    parts.push(arrowHead(qbx, qby, ux, uy));
                    parts.push(`<g transform="translate(${((pax + qbx) / 2).toFixed(1)}, ${((pay + qby) / 2).toFixed(1)}) rotate(${angleDeg.toFixed(1)})">
                        <rect x="-17" y="-6.5" width="34" height="12" fill="#ffffff" fill-opacity="0.9"${highlight}/>
                        <text x="0" y="3" text-anchor="middle" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#111827">${pieceMm}</text>
                    </g>`);
                }
                if (interactive) {
                    // Wide transparent hit area so the dimension is easy to grab with a finger
                    const p = at(0), q = at(bounds[bounds.length - 1]);
                    parts.push(`<line x1="${(p.x + nx * dimOff).toFixed(1)}" y1="${(p.y + ny * dimOff).toFixed(1)}" x2="${(q.x + nx * dimOff).toFixed(1)}" y2="${(q.y + ny * dimOff).toFixed(1)}" stroke="transparent" stroke-width="16"/>`);
                }
                parts.push(`</g>`);

                // Pipe Item Callout Balloon [itemNo] on the side opposite the dimension line
                const pipeItemNo = bomIndex[seg.pipe_field];
                if (pipeItemNo) {
                    const pmx = (a.sx + b.sx) / 2;
                    const pmy = (a.sy + b.sy) / 2;
                    const bcx = pmx - nx * 16 * side;
                    const bcy = pmy - ny * 16 * side;
                    parts.push(itemBalloon(bcx, bcy, pipeItemNo, pmx, pmy, `seg:${seg.id}`));
                }
            }

            // 2. Weld / Tangent Dots at Elbows & Tees + CAD Valve / Component Symbols
            for (const n of this.nodes) {
                const links = adj[n.id] || [];
                const isCornerOrTee = links.length >= 2;

                const fits = n.fittings || [];
                const symDefs = SYM ? fits.map(f => SYM.forField(f.field)).filter(Boolean) : [];

                // Joint marks on every leg of an elbow / tee / in-line joint: a dot for an
                // electrofused PE joint (ISO 6412-1 permanent junction), a stroke across the
                // pipe for a threaded steel joint. A clamp alone does not cut the pipe.
                const passThroughOnly = fits.length > 0 && fits.every(f => PASS_THROUGH_FITTINGS.includes(f.field));
                if (isCornerOrTee && !passThroughOnly) {
                    const inset = Math.min(11, ...links.map(l => l.dist * 0.28));
                    if (SYM) {
                        const cornerDef = symDefs.find(d => d.kind === 'corner');
                        const legs = links.map(l => ({ world: l.world, pipeField: l.seg.pipe_field }));
                        parts.push(SYM.corner(cornerDef ? cornerDef.key : 'elbow_thread', n.sx, n.sy, legs, inset));
                    } else {
                        for (const l of links) {
                            parts.push(`<circle cx="${(n.sx + l.ux * inset).toFixed(1)}" cy="${(n.sy + l.uy * inset).toFixed(1)}" r="2.6" fill="#111827"/>`);
                        }
                    }
                }

                // Component symbols in the isometric plane of the pipe, oriented with the flow
                if (SYM && symDefs.length > 0) {
                    const flow = this.flowWorldAt(n.id);
                    const seen = new Set();
                    const inline = [];
                    for (const d of symDefs) {
                        if (seen.has(d.key)) continue;
                        seen.add(d.key);
                        if (d.kind === 'inline') {
                            inline.push(d);
                        } else if (d.kind === 'end' || d.kind === 'start') {
                            parts.push(SYM.body(d.key, n.sx, n.sy, SYM.plane(flow, d.mode || 'up')));
                        } else if (d.kind === 'corner' && links.length < 2) {
                            // Elbow placed on a pipe end before the next leg exists: show its joint
                            parts.push(SYM.corner(d.key, n.sx, n.sy, links.map(l => ({ world: l.world, pipeField: l.seg.pipe_field })), 10));
                        }
                    }
                    // Several in-line items on one node sit side by side along the pipe. On an
                    // elbow / tee they move onto the outgoing pipe so they do not cover the joint.
                    const p = SYM.plane(flow);
                    const outLink = links.find(l => l.seg.from === n.id);
                    const bendsHere = isCornerOrTee && links.some(l => l !== outLink && Math.abs(l.ux * (outLink?.ux ?? 0) + l.uy * (outLink?.uy ?? 0)) < 0.99);
                    const step = 24;
                    const base = bendsHere && outLink && outLink.dist > step * inline.length + 16
                        ? step * (inline.length + 1) / 2
                        : 0;
                    inline.forEach((d, i) => {
                        const shift = base + (i - (inline.length - 1) / 2) * step;
                        parts.push(SYM.body(d.key, n.sx + p.u[0] * shift, n.sy + p.u[1] * shift, p));
                    });
                }

                // Fitting / Component Item Callout Balloons
                const uniqueFitNos = [];
                for (const f of fits) {
                    const no = bomIndex[f.field];
                    if (no && !uniqueFitNos.includes(no)) uniqueFitNos.push(no);
                }
                if (uniqueFitNos.length > 0) {
                    // Place balloon(s) neatly offset away from incoming legs
                    let ox = 16, oy = -18;
                    if (links.length > 0) {
                        const avgUx = links.reduce((s, l) => s + l.ux, 0) / links.length;
                        const avgUy = links.reduce((s, l) => s + l.uy, 0) / links.length;
                        const m = Math.hypot(avgUx, avgUy) || 1;
                        ox = (-avgUx / m) * 22;
                        oy = (-avgUy / m) * 22;
                    }
                    uniqueFitNos.forEach((no, idx) => {
                        const bx = n.sx + ox + idx * 17;
                        const by = n.sy + oy;
                        // Each fitting balloon of a node drags on its own (key node:<id>:<item no>).
                        // Side-by-side balloons share the first leader until one is moved away.
                        const key = `node:${n.id}:${no}`;
                        const off = this.getBalloonOffset(key);
                        const withLeader = idx === 0 || off.dx !== 0 || off.dy !== 0;
                        parts.push(itemBalloon(bx, by, no, withLeader ? n.sx : null, withLeader ? n.sy : null, key));
                    });
                }

                // Start node pipe size callout (e.g. 1/2" NS or 20mm PE)
                if (n.id === 1) {
                    const startSize = this.module === 'sk' ? '1/2" NS' : '20mm PE';
                    parts.push(`<line x1="${n.sx}" y1="${n.sy}" x2="${(n.sx - 18).toFixed(1)}" y2="${(n.sy + 10).toFixed(1)}" stroke="#334155" stroke-width="0.65"/>`);
                    parts.push(`<text x="${(n.sx - 21).toFixed(1)}" y="${(n.sy + 13).toFixed(1)}" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#111827">${esc(startSize)}</text>`);
                }

                // Interactive selection handles (only shown on editor canvas, NOT on clean PDF)
                if (interactive) {
                    const isActive = n.id === this.activeNodeId;
                    parts.push(`<g data-node-id="${n.id}" style="cursor:pointer;">
                        ${isActive ? `<circle cx="${n.sx}" cy="${n.sy}" r="11" fill="#f97316" fill-opacity="0.2" stroke="#f97316" stroke-width="1.4" stroke-dasharray="3 2"/>` : ''}
                        <circle cx="${n.sx}" cy="${n.sy}" r="${isActive ? 5 : 3.8}" fill="${n.id === 1 ? '#16a34a' : (isActive ? '#f97316' : '#1e40af')}" stroke="#ffffff" stroke-width="1.3"/>
                        <circle cx="${n.sx}" cy="${n.sy}" r="13" fill="transparent"/>
                    </g>`);
                }
            }

            // 3. Auto joint BOM balloon (SK: Sockdraft [3] at each 6 m mark of a straight run /
            //    SR: Seal Tape [16] every 12 m) pointed directly at each pipe joint
            const sealNo = bomIndex[jointRule.field];
            if (sealNo) {
                for (const m of jointMarks) {
                    const seg = m.seg;
                    const segLen = Number(seg.length_m || 0);
                    if (segLen <= 0) continue;
                    const a = this.getNode(seg.from);
                    const b = this.getNode(seg.to);
                    const dx = b.sx - a.sx;
                    const dy = b.sy - a.sy;
                    const dist = Math.hypot(dx, dy) || 1;
                    const { nx, ny } = this.dimNormal(dx, dy, dx / dist, dy / dist);

                    // Joints inside the pipe sit exactly on the dimension split; a mark at the
                    // very end of a run is pulled in slightly so it does not hide the elbow.
                    const t = Math.max(0.05, Math.min(0.95, m.at / segLen));
                    const jx = a.sx + dx * t;
                    const jy = a.sy + dy * t;

                    if (SYM && jointRule.perStraightRun) {
                        // SK: threaded Sockdraft symbol in the isometric plane of the pipe
                        parts.push(SYM.socketBody(jx, jy, SYM.plane(DIR_VECTORS[seg.dir] || DIR_VECTORS.E)));
                    } else {
                        // Crisp joint tick mark + dot right at the pipe joint
                        const tick = 4.5;
                        parts.push(`<line x1="${(jx - nx * tick).toFixed(1)}" y1="${(jy - ny * tick).toFixed(1)}" x2="${(jx + nx * tick).toFixed(1)}" y2="${(jy + ny * tick).toFixed(1)}" stroke="#111827" stroke-width="1.3"/>`);
                        parts.push(`<circle cx="${jx.toFixed(1)}" cy="${jy.toFixed(1)}" r="2.4" fill="#111827"/>`);
                    }

                    // Leader line + joint BOM balloon on the side away from the dimension line
                    const dimSide = Number.isFinite(seg.dim_off) && seg.dim_off < 0 ? -1 : 1;
                    const bx = jx - nx * 24 * dimSide;
                    const by = jy - ny * 24 * dimSide;
                    parts.push(itemBalloon(bx, by, sealNo, jx, jy, `joint:${seg.id}:${m.mark}`));
                }
            }

            return parts.join('');
        },

        renderCanvas() {
            const layer = this.$refs.cadLayer;
            if (!layer) return;
            const markup = this.buildCadSvgMarkup(true);
            try {
                const parser = new DOMParser();
                const doc = parser.parseFromString(
                    `<svg xmlns="http://www.w3.org/2000/svg">${markup}</svg>`,
                    'image/svg+xml'
                );
                const children = Array.from(doc.documentElement.childNodes).map(node => document.importNode(node, true));
                layer.replaceChildren(...children);
            } catch (e) {
                layer.innerHTML = markup;
            }
        },

        onSvgClick(e) {
            const nodeGroup = e.target.closest('[data-node-id]');
            if (nodeGroup) {
                const id = Number(nodeGroup.getAttribute('data-node-id'));
                if (id) {
                    this.selectNode(id);
                }
            }
        },

        pushHistory() {
            this.history.push(JSON.stringify({
                nodes: this.nodes,
                segments: this.segments,
                activeNodeId: this.activeNodeId,
                nextNodeId: this.nextNodeId,
                nextSegId: this.nextSegId,
            }));
            if (this.history.length > 40) this.history.shift();
        },

        undo() {
            if (this.locked || this.history.length === 0) return;
            const prev = JSON.parse(this.history.pop());
            this.nodes = prev.nodes;
            this.segments = prev.segments;
            this.activeNodeId = prev.activeNodeId;
            this.nextNodeId = prev.nextNodeId;
            this.nextSegId = prev.nextSegId;
            this.renderCanvas();
            this.syncToMaterialForm(false);
        },

        resetCanvas() {
            if (this.locked) return;
            if (this.segments.length > 0 && !confirm('Reset seluruh gambar isometrik?')) return;
            this.pushHistory();
            this.nodes = [{ id: 1, x: 0, y: 0, z: 0, sx: 260, sy: 190, fittings: [] }];
            this.segments = [];
            this.activeNodeId = 1;
            this.nextNodeId = 2;
            this.nextSegId = 1;
            this.viewBox = { x: 0, y: 0, w: 520, h: 360 };
            this.zoom = 1;
            this.applyViewBox();
            this.renderCanvas();
            this.syncToMaterialForm(false);
        },

        rotateNorth() {
            if (this.locked) return;
            this.northAngle = (this.northAngle + 90) % 360;
        },

        selectNode(id) {
            if (this.locked) return;
            this.activeNodeId = id;
            this.renderCanvas();
        },

        addPipe(dir) {
            if (this.locked) {
                window.showToast?.('warning', this.lockReason || 'Gambar terkunci karena sudah ditandatangani.');
                return;
            }
            const len = parseFloat(this.pipeLength);
            if (!len || len <= 0) {
                window.showToast?.('warning', 'Masukkan panjang pipa lebih dari 0 meter.');
                return;
            }

            this.pushHistory();
            const from = this.getNode(this.activeNodeId);

            // Drawn length follows the real length (see visualLength)
            const vec = DIR_VECTORS[dir];
            if (!vec) return;
            const visualStep = visualLength(len);
            const dx = vec[0] * visualStep, dy = vec[1] * visualStep, dz = vec[2] * visualStep;

            // Check connected segments at active node
            const connectedSegs = this.segments.filter(s => s.from === from.id || s.to === from.id);

            // MERGE straight collinear run (e.g. 1m + 1m in the same direction -> single 2000mm segment)
            if (connectedSegs.length === 1) {
                const prevSeg = connectedSegs[0];
                const samePipeType = prevSeg.pipe_field === this.pipeField;
                const noFittingsOnJunction = !(from.fittings && from.fittings.length > 0);
                if (prevSeg.to === from.id && prevSeg.dir === dir && samePipeType && noFittingsOnJunction) {
                    const newTotalLen = +(Number(prevSeg.length_m || 0) + len).toFixed(2);
                    const prevStart = this.getNode(prevSeg.from);
                    const mergedVisual = visualLength(newTotalLen);
                    const mdx = vec[0] * mergedVisual, mdy = vec[1] * mergedVisual, mdz = vec[2] * mergedVisual;

                    from.x = +(prevStart.x + mdx).toFixed(3);
                    from.y = +(prevStart.y + mdy).toFixed(3);
                    from.z = +(prevStart.z + mdz).toFixed(3);
                    const mergedProj = this.project(from.x, from.y, from.z);
                    from.sx = mergedProj.sx;
                    from.sy = mergedProj.sy;
                    prevSeg.length_m = newTotalLen;

                    this.autoFit();
                    this.renderCanvas();
                    this.syncToMaterialForm(false);
                    return;
                }
            }

            // Auto-detect direction change on active node -> auto add Elbow 90° (or Tee if branching).
            // A 45° offset (diagonal) bend is also counted as one Elbow 90°; only the drawn direction differs.
            if (connectedSegs.length === 1) {
                const prevSeg = connectedSegs[0];
                const pv = DIR_VECTORS[prevSeg.dir] || [0, 0, 0];
                const cross = [
                    pv[1] * vec[2] - pv[2] * vec[1],
                    pv[2] * vec[0] - pv[0] * vec[2],
                    pv[0] * vec[1] - pv[1] * vec[0],
                ];
                const isSameAxis = Math.hypot(...cross) < 1e-6; // parallel or opposite
                if (!isSameAxis) {
                    const elbowField = this.module === 'sk'
                        ? 'qty_elbow_1_2_galvanis'
                        : (this.pipeField === 'panjang_pipa_pe_20mm_m' ? 'qty_elbow_90x20' : 'qty_long_elbow_3_4');
                    const hasElbow = (from.fittings || []).some(f => f.field === elbowField);
                    if (!hasElbow) {
                        from.fittings = [...(from.fittings || []), { field: elbowField, short: 'ELB', qty: 1 }];
                    }
                }
            } else if (connectedSegs.length >= 2 && this.module === 'sk') {
                const hasTee = (from.fittings || []).some(f => f.field === 'qty_tee_1_2');
                if (!hasTee) {
                    from.fittings = [...(from.fittings || []), { field: 'qty_tee_1_2', short: 'TEE', qty: 1 }];
                }
            }

            const nx = +(from.x + dx).toFixed(3);
            const ny = +(from.y + dy).toFixed(3);
            const nz = +(from.z + dz).toFixed(3);
            const proj = this.project(nx, ny, nz);

            const newNode = {
                id: this.nextNodeId++,
                x: nx,
                y: ny,
                z: nz,
                sx: proj.sx,
                sy: proj.sy,
                fittings: []
            };

            this.nodes.push(newNode);
            this.segments.push({
                id: this.nextSegId++,
                from: from.id,
                to: newNode.id,
                dir: dir,
                length_m: +len.toFixed(2),
                pipe_field: this.pipeField
            });

            this.activeNodeId = newNode.id;
            this.autoFit();
            this.renderCanvas();
            this.syncToMaterialForm(false);
        },

        addComponent(comp) {
            if (this.locked) {
                window.showToast?.('warning', this.lockReason || 'Gambar terkunci karena sudah ditandatangani.');
                return;
            }
            this.pushHistory();
            const node = this.getNode(this.activeNodeId);
            node.fittings = [...(node.fittings || []), {
                field: comp.field,
                short: comp.short,
                qty: 1
            }];
            this.renderCanvas();
            this.syncToMaterialForm(false);
        },

        get materialTotals() {
            const allFields = this.module === 'sr'
                ? [
                    'qty_tapping_saddle', 'qty_coupler_20mm', 'panjang_pipa_pe_20mm_m',
                    'qty_elbow_90x20', 'qty_transition_fitting', 'panjang_pondasi_tiang_sr_m',
                    'panjang_pipa_galvanize_3_4_m', 'qty_klem_pipa', 'qty_ball_valve_3_4',
                    'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service',
                    'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'panjang_casing_1_inch_m',
                    'qty_sealtape'
                ]
                : [
                    'panjang_pipa_gl_medium_m', 'qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2',
                    'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2',
                    'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2',
                    'qty_seal_tape', 'qty_tee_1_2'
                ];

            const totals = {};
            for (const field of allFields) {
                totals[field] = 0;
            }

            for (const seg of this.segments) {
                const f = seg.pipe_field || (this.module === 'sr' ? 'panjang_pipa_pe_20mm_m' : 'panjang_pipa_gl_medium_m');
                const segLen = Number(seg.length_m || 0);
                totals[f] = +((totals[f] || 0) + segLen).toFixed(2);
            }
            for (const n of this.nodes) {
                for (const fit of (n.fittings || [])) {
                    totals[fit.field] = (totals[fit.field] || 0) + Number(fit.qty || 1);
                }
            }
            // Otomatis tambahkan fitting sambungan pipa
            // (SK: Sockdraft tiap 6 m garis lurus; SR: Seal Tape tiap 12 m total) — see JOINT_RULES
            const jointRule = JOINT_RULES[this.module] || JOINT_RULES.sk;
            const autoJointQty = this.jointMarks().length;
            if (autoJointQty > 0) {
                totals[jointRule.field] = (totals[jointRule.field] || 0) + autoJointQty;
            }
            return totals;
        },

        get bomList() {
            const totals = this.materialTotals;
            const matSpecs = this.specs?.materials || {};
            const bomNumbers = this.getOfficialBomNumbers();
            const list = [];
            for (const [field, qty] of Object.entries(totals)) {
                if (qty <= 0) continue;
                const meta = matSpecs[field] || { label: field, size: '-', spec: 'ASME B31.3', schedule: '-', unit: 'pcs' };
                list.push({
                    no: bomNumbers[field] || (list.length + 1),
                    field,
                    label: meta.label || field,
                    size: meta.size || '-',
                    spec: meta.spec || 'ASME B31.3',
                    schedule: meta.schedule || '-',
                    qty,
                    unit: meta.unit || 'pcs',
                });
            }
            return list;
        },

        autoFit() {
            if (!this.nodes.length) return;
            const xs = this.nodes.map(n => n.sx);
            const ys = this.nodes.map(n => n.sy);
            const pad = 85;
            const minX = Math.min(...xs) - pad;
            const maxX = Math.max(...xs) + pad;
            const minY = Math.min(...ys) - pad;
            const maxY = Math.max(...ys) + pad;
            const w = Math.max(380, maxX - minX);
            const h = Math.max(260, maxY - minY);
            this.viewBox = { x: Math.round(minX), y: Math.round(minY), w: Math.round(w), h: Math.round(h) };
            this.zoom = 1;
            this.applyViewBox();
        },

        startPan(e) {
            if (e.target.closest('[data-node-id]')) return;

            // Drag a material balloon [1], [2], ... anywhere; its leader keeps pointing at the material
            const balloonEl = e.target.closest('[data-balloon]');
            if (balloonEl && !this.locked) {
                const key = balloonEl.getAttribute('data-balloon');
                const p = this.clientToSvg(e);
                if (p && this.balloonOffsetSlot(key)) {
                    this.balloonDrag = { key, start: p, origin: this.getBalloonOffset(key), moved: false };
                    try { e.currentTarget.setPointerCapture(e.pointerId); } catch (_) {}
                    this.renderCanvas();
                    return;
                }
            }

            // Drag a dimension line to move it closer/further or to the other side of its pipe
            const dimEl = e.target.closest('[data-dim-seg]');
            if (dimEl && !this.locked) {
                const segId = Number(dimEl.getAttribute('data-dim-seg'));
                if (this.segments.some(s => s.id === segId)) {
                    this.dimDrag = { segId, moved: false };
                    try { e.currentTarget.setPointerCapture(e.pointerId); } catch (_) {}
                    this.renderCanvas();
                    return;
                }
            }

            this.panning = true;
            this.panStart = { x: e.clientX, y: e.clientY, vx: this.viewBox.x, vy: this.viewBox.y };
            try { e.currentTarget.setPointerCapture(e.pointerId); } catch (_) {}
        },
        doPan(e) {
            if (this.balloonDrag) {
                this.dragBalloon(e);
                return;
            }
            if (this.dimDrag) {
                this.dragDimension(e);
                return;
            }
            if (!this.panning) return;
            const svg = this.$refs.isoSvg;
            const rect = svg ? svg.getBoundingClientRect() : { width: 520, height: 360 };
            const scaleX = (this.viewBox.w / this.zoom) / (rect.width || 520);
            const scaleY = (this.viewBox.h / this.zoom) / (rect.height || 360);
            const dx = (e.clientX - this.panStart.x) * scaleX;
            const dy = (e.clientY - this.panStart.y) * scaleY;
            this.viewBox.x = +(this.panStart.vx - dx).toFixed(1);
            this.viewBox.y = +(this.panStart.vy - dy).toFixed(1);
            this.applyViewBox();
        },
        dragDimension(e) {
            const seg = this.segments.find(s => s.id === this.dimDrag.segId);
            const p = this.clientToSvg(e);
            if (!seg || !p) return;

            const a = this.getNode(seg.from);
            const b = this.getNode(seg.to);
            const dx = b.sx - a.sx;
            const dy = b.sy - a.sy;
            const dist = Math.hypot(dx, dy) || 1;
            const { nx, ny } = this.dimNormal(dx, dy, dx / dist, dy / dist);

            // Signed distance of the pointer from the pipe along the normal
            let off = (p.x - a.sx) * nx + (p.y - a.sy) * ny;
            const mag = Math.min(DIM_OFFSET_MAX, Math.max(DIM_OFFSET_MIN, Math.abs(off)));
            off = Math.round((off < 0 ? -1 : 1) * mag);

            if (off === seg.dim_off) return;
            if (!this.dimDrag.moved) {
                this.pushHistory(); // one undo step per drag
                this.dimDrag.moved = true;
            }
            seg.dim_off = off;
            this.renderCanvas();
        },

        dragBalloon(e) {
            const p = this.clientToSvg(e);
            if (!p) return;
            const drag = this.balloonDrag;
            const dx = drag.origin.dx + (p.x - drag.start.x);
            const dy = drag.origin.dy + (p.y - drag.start.y);
            const cur = this.getBalloonOffset(drag.key);
            if (Math.round(dx) === cur.dx && Math.round(dy) === cur.dy) return;
            if (!drag.moved) {
                this.pushHistory(); // one undo step per drag
                drag.moved = true;
            }
            this.setBalloonOffset(drag.key, { dx, dy });
            this.renderCanvas();
        },

        endPan(e) {
            if (this.balloonDrag) {
                this.balloonDrag = null;
                try { e?.currentTarget?.releasePointerCapture(e.pointerId); } catch (_) {}
                this.renderCanvas();
                return;
            }
            if (this.dimDrag) {
                this.dimDrag = null;
                try { e?.currentTarget?.releasePointerCapture(e.pointerId); } catch (_) {}
                this.renderCanvas();
                return;
            }
            if (!this.panning) return;
            this.panning = false;
            try { e?.currentTarget?.releasePointerCapture(e.pointerId); } catch (_) {}
        },

        exportCleanSvg() {
            const xs = this.nodes.map(n => n.sx);
            const ys = this.nodes.map(n => n.sy);
            const pad = 72;
            const minX = Math.round(Math.min(...xs) - pad);
            const maxX = Math.round(Math.max(...xs) + pad);
            const minY = Math.round(Math.min(...ys) - pad);
            const maxY = Math.round(Math.max(...ys) + pad);
            const w = Math.max(460, maxX - minX);
            const h = Math.max(320, maxY - minY);

            const content = this.buildCadSvgMarkup(false);
            return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${minX} ${minY} ${w} ${h}" width="${w}" height="${h}">${content}</svg>`;
        },

        syncToMaterialForm(showNotify = false) {
            if (this.locked) {
                if (showNotify) window.showToast?.('warning', this.lockReason || 'Dokumen terkunci karena sudah ditandatangani.');
                return;
            }
            window.dispatchEvent(new CustomEvent('isometric-bom-updated', {
                detail: {
                    module: this.module,
                    materials: this.materialTotals,
                    bom: this.bomList
                }
            }));
            if (showNotify) {
                window.showToast?.('success', 'Form material otomatis diperbarui dari gambar isometrik (tetap dapat diedit manual).');
            }
        },

        async saveDrawing(openPdfAfter = false) {
            if (this.locked) {
                window.showToast?.('warning', this.lockReason || 'Gambar terkunci karena sudah ditandatangani.');
                return;
            }
            if (!this.reffId) {
                window.showToast?.('warning', 'Pilih Pelanggan (Reff ID) terlebih dahulu sebelum menyimpan isometrik.');
                return;
            }
            if (this.segments.length === 0) {
                window.showToast?.('warning', 'Gambar minimal 1 jalur pipa sebelum menyimpan isometrik.');
                return;
            }

            this.saving = true;
            try {
                const csrf = document.querySelector('meta[name=csrf-token]')?.getAttribute('content') || '';
                const res = await fetch(`/isometrics/${encodeURIComponent(this.reffId)}/${encodeURIComponent(this.module)}`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrf,
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: JSON.stringify({
                        drawing_number: (this.drawingNumber || '').trim() || null,
                        drawing_json: {
                            nodes: this.nodes,
                            segments: this.segments,
                            line_number: (this.lineNumber || '').trim(),
                            spool_number: (this.spoolNumber || '').trim() || 'SP-001',
                        },
                        svg_markup: this.exportCleanSvg(),
                        bom_json: this.bomList,
                        north_angle: this.northAngle,
                        revision: this.revision,
                        notes: this.notes || null
                    })
                });
                const json = await res.json();
                if (res.ok && json.success) {
                    this.hasSavedDrawing = true;
                    window.showToast?.('success', json.message || 'Gambar isometrik berhasil disimpan.');
                    if (openPdfAfter && json.preview_url) {
                        window.open(json.preview_url, '_blank');
                    }
                } else {
                    window.showToast?.('error', json.message || 'Gagal menyimpan gambar isometrik.');
                }
            } catch (err) {
                console.error('saveDrawing error:', err);
                window.showToast?.('error', 'Terjadi kesalahan saat menyimpan isometrik.');
            } finally {
                this.saving = false;
            }
        }
    };
}
</script>
@endpush
@endonce
