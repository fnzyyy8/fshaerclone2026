import { computed, nextTick, reactive, ref } from 'vue';
import type {
    BalloonOffset,
    BomItem,
    IsoDirection,
    IsoDrawing,
    IsoNode,
    IsoSegment,
    IsoSpecs,
} from '@/domains/modules/types/form';
import { pdfTabUrl } from '@/shared/utils/pdf-tab';

// State and drawing logic of the SK / SR isometric editor (components/IsometricEditor.vue).
// Moved unchanged from the Alpine component components/isometric-editor.blade.php:
// pipes are drawn in a 30° isometric projection, fittings sit on nodes, and the bill of
// materials (BOM) is counted from the drawing to fill the material form.

const COS30 = 0.8660254;
const SIN30 = 0.5;
const UNIT_PX = 52; // Crisp CAD spacing per unit

// World unit vectors per direction (x = East, y = South, z = Up).
// The four diagonals are 45° offsets in the horizontal plane; they are
// normalised so a 1 m diagonal is drawn as long as a 1 m straight pipe.
const R2 = Math.SQRT1_2;
type Vec3 = [number, number, number];
const DIR_VECTORS: Record<IsoDirection, Vec3> = {
    E: [1, 0, 0],
    W: [-1, 0, 0],
    N: [0, -1, 0],
    S: [0, 1, 0],
    UP: [0, 0, 1],
    DOWN: [0, 0, -1],
    NE: [R2, -R2, 0],
    NW: [-R2, -R2, 0],
    SE: [R2, R2, 0],
    SW: [-R2, R2, 0],
};
const isDiagonalDir = (dir: IsoDirection): boolean => ['NE', 'NW', 'SE', 'SW'].includes(dir);
const dirVector = (dir: string | undefined): Vec3 => DIR_VECTORS[dir as IsoDirection] ?? DIR_VECTORS.E;

// Drawn length (world units, 1 unit = UNIT_PX px) for a pipe of `len` metres.
// True scale between 0.3 m and 2 m so e.g. 500 mm is half of 1000 mm; very
// short pipes keep a readable minimum and longer runs grow along a square-root
// curve (always longer than a shorter pipe, but compact enough for the sheet).
const VISUAL_MIN = 0.3;
const VISUAL_LINEAR_MAX = 2;
const VISUAL_LONG_FACTOR = 0.9;
function visualLength(len: number): number {
    if (len <= VISUAL_MIN) return VISUAL_MIN;
    if (len <= VISUAL_LINEAR_MAX) return len;
    return VISUAL_LINEAR_MAX + Math.sqrt(len - VISUAL_LINEAR_MAX) * VISUAL_LONG_FACTOR;
}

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
interface JointRule {
    field: string;
    every: number;
    perStraightRun: boolean;
    count?: (len: number) => number;
}
const JOINT_RULES: Record<string, JointRule> = {
    sk: { field: 'qty_sockdraft_galvanis_1_2', every: 6, perStraightRun: true },
    sr: { field: 'qty_sealtape', every: 12, perStraightRun: false, count: (len) => (len > 12 ? Math.max(1, Math.floor(len / 12)) : 0) },
};
// Fittings that sit on a straight pipe without cutting it (the run continues through them)
const PASS_THROUGH_FITTINGS = ['qty_klem_pipa_1_2', 'qty_klem_pipa'];

export interface PaletteItem {
    field: string;
    btn: string;
    short: string;
}

const SK_PALETTE: PaletteItem[] = [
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

const SR_PALETTE: PaletteItem[] = [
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

// Official BOM row order (the numbers in the drawing balloons).
const SR_BOM_FIELDS = [
    'qty_tapping_saddle', 'qty_coupler_20mm', 'panjang_pipa_pe_20mm_m',
    'qty_elbow_90x20', 'qty_transition_fitting', 'panjang_pondasi_tiang_sr_m',
    'panjang_pipa_galvanize_3_4_m', 'qty_klem_pipa', 'qty_ball_valve_3_4',
    'qty_double_nipple_3_4', 'qty_long_elbow_3_4', 'qty_regulator_service',
    'qty_coupling_mgrt', 'qty_meter_gas_rumah_tangga', 'panjang_casing_1_inch_m',
    'qty_sealtape',
];
const SK_BOM_FIELDS = [
    'panjang_pipa_gl_medium_m', 'qty_elbow_1_2_galvanis', 'qty_sockdraft_galvanis_1_2',
    'qty_ball_valve_1_2', 'qty_nipel_selang_1_2', 'qty_elbow_reduce_3_4_1_2',
    'qty_long_elbow_3_4_male_female', 'qty_klem_pipa_1_2', 'qty_double_nipple_1_2',
    'qty_seal_tape', 'qty_tee_1_2',
];

// Arrow = how the diagonal appears on screen in the 30° isometric view
export const DIAGONAL_DIRS: { dir: IsoDirection; label: string; arrow: string }[] = [
    { dir: 'NW', label: 'Barat Laut', arrow: '⇡' },
    { dir: 'NE', label: 'Timur Laut', arrow: '⇢' },
    { dir: 'SW', label: 'Barat Daya', arrow: '⇠' },
    { dir: 'SE', label: 'Tenggara', arrow: '⇣' },
];

const esc = (s: unknown): string => String(s ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

const startNode = (): IsoNode => ({ id: 1, x: 0, y: 0, z: 0, sx: 260, sy: 190, fittings: [] });

interface JointMark {
    seg: IsoSegment;
    /** Metres from the segment start. */
    at: number;
    /** Metres along its run. */
    mark: number;
}

interface BalloonSlot {
    holder: Record<string, unknown>;
    prop: 'balloon_off' | 'balloon_offs' | 'joint_offs';
    sub: string | null;
}

interface Link {
    seg: IsoSegment;
    ux: number;
    uy: number;
    dist: number;
    world: number[];
}

export interface IsometricEditorOptions {
    module: string;
    reffId: () => string;
    specs: IsoSpecs;
    drawing: IsoDrawing | null;
    locked: boolean;
    lockReason: string;
    notify: (type: 'success' | 'error' | 'warning', message: string) => void;
    /** The BOM changed (or "Isi Form Material" was pressed): fill the material form. */
    onMaterials: (materials: Record<string, number>, bom: BomItem[]) => void;
}

export function useIsometricEditor(options: IsometricEditorOptions) {
    const module = options.module;
    const jointRule: JointRule = JOINT_RULES[module] ?? JOINT_RULES.sk!;
    const drawing = options.drawing;

    const state = reactive({
        northAngle: Number(drawing?.north_angle ?? 0),
        notes: drawing?.notes ?? '',
        revision: drawing?.revision || '0',
        drawingNumber: drawing?.drawing_number ?? '',
        lineNumber: drawing?.line_number ?? '',
        spoolNumber: drawing?.spool_number || 'SP-001',
        hasSavedDrawing: !!drawing,
        locked: options.locked,
        lockReason: options.lockReason,
        saving: false,

        pipeField: module === 'sr' ? 'panjang_pipa_pe_20mm_m' : 'panjang_pipa_gl_medium_m',
        pipeLength: 1.0 as number | string,
        dimDrag: null as { segId: number; moved: boolean } | null,
        balloonDrag: null as { key: string; start: { x: number; y: number }; origin: BalloonOffset; moved: boolean } | null,

        nodes: [startNode()] as IsoNode[],
        segments: [] as IsoSegment[],
        activeNodeId: 1,
        nextNodeId: 2,
        nextSegId: 1,
        history: [] as string[],

        viewBox: { x: 0, y: 0, w: 520, h: 360 },
        zoom: 1,
        panning: false,
        panStart: { x: 0, y: 0, vx: 0, vy: 0 },
    });

    const svg = ref<SVGSVGElement | null>(null);
    const cadLayer = ref<SVGGElement | null>(null);
    const palette = module === 'sr' ? SR_PALETTE : SK_PALETTE;
    const lockedMessage = (fallback: string): string => state.lockReason || fallback;

    function applyViewBox(): void {
        if (!svg.value) return;
        const vw = (state.viewBox.w / state.zoom).toFixed(1);
        const vh = (state.viewBox.h / state.zoom).toFixed(1);
        svg.value.setAttribute('viewBox', `${state.viewBox.x.toFixed(1)} ${state.viewBox.y.toFixed(1)} ${vw} ${vh}`);
    }

    function zoomBy(delta: number): void {
        const oldZoom = state.zoom;
        const newZoom = Math.max(0.4, Math.min(3.0, +(oldZoom + delta).toFixed(2)));
        if (newZoom === oldZoom) return;
        // Keep center of viewport stationary while zooming
        const oldW = state.viewBox.w / oldZoom;
        const oldH = state.viewBox.h / oldZoom;
        const newW = state.viewBox.w / newZoom;
        const newH = state.viewBox.h / newZoom;
        state.viewBox.x += (oldW - newW) / 2;
        state.viewBox.y += (oldH - newH) / 2;
        state.zoom = newZoom;
        applyViewBox();
    }

    function onWheel(e: WheelEvent): void {
        zoomBy(e.deltaY < 0 ? 0.15 : -0.15);
    }

    /** Isometric symbol icon (inline SVG) for a material field — palette & BOM list. */
    function symbolIcon(field: string, size = 22): string {
        return window.IsoSymbols ? window.IsoSymbols.icon(field, size) : '';
    }

    /** World direction of the flow at a node: along the outgoing pipe, else the incoming one. */
    function flowWorldAt(nodeId: number): Vec3 {
        const seg = state.segments.find((s) => s.from === nodeId) ?? state.segments.find((s) => s.to === nodeId);
        return seg ? dirVector(seg.dir) : DIR_VECTORS.E;
    }

    function getNode(id: number): IsoNode {
        return state.nodes.find((n) => n.id === id) ?? state.nodes[0]!;
    }

    function project(x: number, y: number, z: number): { sx: number; sy: number } {
        // Standard 30° isometric projection:
        // E (+x) -> down-right (+cos30, +sin30)
        // N (-y) -> up-right (+cos30, -sin30)
        // UP (+z) -> straight up (0, -1)
        const sx = 260 + (x - y) * COS30 * UNIT_PX;
        const sy = 190 + (x + y) * SIN30 * UNIT_PX - z * UNIT_PX;
        return { sx: +sx.toFixed(1), sy: +sy.toFixed(1) };
    }

    /**
     * Unit normal used to place a segment's dimension line: vertical pipes
     * dimension to the right, others below. seg.dim_off scales it (signed).
     */
    function dimNormal(dx: number, _dy: number, ux: number, uy: number): { nx: number; ny: number } {
        let nx = -uy;
        let ny = ux;
        if (Math.abs(dx) < 2) {
            nx = 1;
            ny = 0;
        } else if (ny < 0) {
            nx = -nx;
            ny = -ny;
        }
        return { nx, ny };
    }

    /**
     * Hatched offset triangle at the start of a 45° diagonal: legs run along
     * the East-West and North-South iso axes, hypotenuse along the pipe.
     */
    function offsetTriangleMarkup(start: IsoNode, end: IsoNode, dir: IsoDirection): string {
        const v = DIR_VECTORS[dir];
        // ~26 px, but never longer than the pipe's own offset leg (short diagonals)
        const leg = Math.min(0.5, Math.abs(end.x - start.x) * 0.8);
        const sxSign = Math.sign(v[0]);
        const sySign = Math.sign(v[1]);
        const p0 = project(start.x, start.y, start.z);
        const p1 = project(start.x + sxSign * leg, start.y, start.z);
        const p2 = project(start.x + sxSign * leg, start.y + sySign * leg, start.z);
        const lerp = (p: { sx: number; sy: number }, q: { sx: number; sy: number }, t: number): [number, number] => [p.sx + (q.sx - p.sx) * t, p.sy + (q.sy - p.sy) * t];

        let s = `<polyline points="${p0.sx},${p0.sy} ${p1.sx},${p1.sy} ${p2.sx},${p2.sy}" fill="none" stroke="#111827" stroke-width="0.8"/>`;
        for (let i = 1; i <= 5; i++) {
            const t = i / 6;
            const [x1, y1] = lerp(p0, p1, t);
            const [x2, y2] = lerp(p0, p2, t);
            s += `<line x1="${x1.toFixed(1)}" y1="${y1.toFixed(1)}" x2="${x2.toFixed(1)}" y2="${y2.toFixed(1)}" stroke="#111827" stroke-width="0.6"/>`;
        }
        return s;
    }

    /**
     * Where a balloon's drag offset (px) is stored, so it is saved with the drawing:
     *   seg:<segId>                -> segment.balloon_off           (pipe balloon)
     *   node:<nodeId>:<itemNo>     -> node.balloon_offs[itemNo]     (fitting balloons)
     *   joint:<segId>:<metre mark> -> segment.joint_offs[metre mark] (auto joint balloons)
     */
    function balloonOffsetSlot(key: string): BalloonSlot | null {
        const [kind, id, sub] = String(key).split(':');
        if (kind === 'seg') {
            const seg = state.segments.find((s) => s.id === Number(id));
            return seg ? { holder: seg as unknown as Record<string, unknown>, prop: 'balloon_off', sub: null } : null;
        }
        if (kind === 'node') {
            const node = state.nodes.find((n) => n.id === Number(id));
            return node ? { holder: node as unknown as Record<string, unknown>, prop: 'balloon_offs', sub: sub ?? '' } : null;
        }
        if (kind === 'joint') {
            const seg = state.segments.find((s) => s.id === Number(id));
            return seg ? { holder: seg as unknown as Record<string, unknown>, prop: 'joint_offs', sub: sub ?? '' } : null;
        }
        return null;
    }

    function getBalloonOffset(key: string): BalloonOffset {
        const slot = balloonOffsetSlot(key);
        let raw: Partial<BalloonOffset> | undefined;
        if (slot) {
            const value = slot.holder[slot.prop] as BalloonOffset | Record<string, BalloonOffset> | undefined;
            raw = slot.sub === null ? (value as BalloonOffset | undefined) : (value as Record<string, BalloonOffset> | undefined)?.[slot.sub];
        }
        return { dx: Number(raw?.dx) || 0, dy: Number(raw?.dy) || 0 };
    }

    function setBalloonOffset(key: string, off: BalloonOffset): void {
        const slot = balloonOffsetSlot(key);
        if (!slot) return;
        const value = { dx: Math.round(off.dx), dy: Math.round(off.dy) };
        if (slot.sub === null) {
            slot.holder[slot.prop] = value;
        } else {
            slot.holder[slot.prop] = { ...((slot.holder[slot.prop] as Record<string, BalloonOffset> | undefined) ?? {}), [slot.sub]: value };
        }
    }

    /**
     * Straight runs: chains of consecutive segments in the same direction and pipe
     * type, joined at a plain node (2 connections, no fitting except a clamp).
     */
    function straightRuns(): IsoSegment[][] {
        const conn: Record<number, number> = {};
        for (const s of state.segments) {
            conn[s.from] = (conn[s.from] ?? 0) + 1;
            conn[s.to] = (conn[s.to] ?? 0) + 1;
        }
        const continues = (prev: IsoSegment, next: IsoSegment): boolean =>
            prev.to === next.from &&
            prev.dir === next.dir &&
            prev.pipe_field === next.pipe_field &&
            conn[next.from] === 2 &&
            (getNode(next.from).fittings ?? []).every((f) => PASS_THROUGH_FITTINGS.includes(f.field));

        const nextOf = new Map<number, IsoSegment>();
        const hasPrev = new Set<number>();
        for (const s of state.segments) {
            const n = state.segments.find((t) => t !== s && continues(s, t));
            if (n) {
                nextOf.set(s.id, n);
                hasPrev.add(n.id);
            }
        }

        const runs: IsoSegment[][] = [];
        for (const s of state.segments) {
            if (hasPrev.has(s.id)) continue;
            const run = [s];
            let cur = s;
            while (nextOf.has(cur.id) && run.length <= state.segments.length) {
                cur = nextOf.get(cur.id)!;
                run.push(cur);
            }
            runs.push(run);
        }
        return runs;
    }

    /**
     * Automatic joint positions: [{ seg, at (m from the segment start), mark (m along its run) }].
     * SK: every 6 m mark of each straight run. SR: every 12 m of the total length.
     * The BOM quantity is the number of marks, so drawing and BOM always agree.
     */
    function jointMarks(): JointMark[] {
        const marks: JointMark[] = [];
        // insideOnly: a mark that falls exactly on the end of the run (the bend / pipe
        // end) is not a joint, so a straight run of exactly 6 m gets no Sockdraft.
        const place = (run: IsoSegment[], limit: number, insideOnly: boolean): void => {
            const runLen = run.reduce((sum, s) => sum + Number(s.length_m || 0), 0);
            let cum = 0;
            let next = jointRule.every;
            for (const seg of run) {
                const len = Number(seg.length_m || 0);
                if (len <= 0) continue;
                const start = cum;
                cum = +(cum + len).toFixed(4);
                while (marks.length < limit && cum + 1e-9 >= next && (!insideOnly || next < runLen - 1e-6)) {
                    marks.push({ seg, at: +(next - start).toFixed(4), mark: next });
                    next += jointRule.every;
                }
            }
        };

        if (jointRule.perStraightRun) {
            for (const run of straightRuns()) place(run, Infinity, true);
        } else {
            const total = state.segments.reduce((sum, s) => sum + Number(s.length_m || 0), 0);
            place(state.segments, jointRule.count ? jointRule.count(total) : 0, false);
        }
        return marks;
    }

    /** Client (pointer) coordinates -> SVG user coordinates. */
    function clientToSvg(e: PointerEvent): { x: number; y: number } | null {
        const ctm = svg.value?.getScreenCTM();
        if (!ctm) return null;
        const pt = new DOMPoint(e.clientX, e.clientY).matrixTransform(ctm.inverse());
        return { x: pt.x, y: pt.y };
    }

    function getOfficialBomNumbers(): Record<string, number> {
        const map: Record<string, number> = {};
        (module === 'sr' ? SR_BOM_FIELDS : SK_BOM_FIELDS).forEach((f, idx) => {
            map[f] = idx + 1;
        });
        return map;
    }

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
    function buildCadSvgMarkup(interactive = true): string {
        const parts: string[] = [];
        const bomIndex = getOfficialBomNumbers();
        const marks = jointMarks();
        const SYM = window.IsoSymbols;

        // Build adjacency map for weld/tangent dot calculation
        const adj: Record<number, Link[]> = {};
        for (const n of state.nodes) adj[n.id] = [];
        for (const seg of state.segments) {
            const a = getNode(seg.from);
            const b = getNode(seg.to);
            const dx = b.sx - a.sx;
            const dy = b.sy - a.sy;
            const dist = Math.hypot(dx, dy) || 1;
            const w = dirVector(seg.dir);
            adj[seg.from]?.push({ seg, ux: dx / dist, uy: dy / dist, dist, world: w });
            adj[seg.to]?.push({ seg, ux: -dx / dist, uy: -dy / dist, dist, world: [-w[0], -w[1], -w[2]] });
        }

        // Helper: draw filled CAD arrowhead pointing from (x1,y1) -> (x2,y2) at tip (x2,y2)
        const arrowHead = (tipX: number, tipY: number, ux: number, uy: number): string => {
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
        const itemBalloon = (cx: number, cy: number, num: number, leaderToX: number | null = null, leaderToY: number | null = null, dragKey: string | null = null): string => {
            if (dragKey) {
                const off = getBalloonOffset(dragKey);
                cx += off.dx;
                cy += off.dy;
            }
            let s = '';
            if (leaderToX !== null && leaderToY !== null) {
                s += `<line x1="${leaderToX.toFixed(1)}" y1="${leaderToY.toFixed(1)}" x2="${cx.toFixed(1)}" y2="${cy.toFixed(1)}" stroke="#334155" stroke-width="0.65"/>`;
            }
            const draggable = interactive && dragKey;
            const dragging = draggable && state.balloonDrag?.key === dragKey;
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
        for (const seg of state.segments) {
            const a = getNode(seg.from);
            const b = getNode(seg.to);
            const dx = b.sx - a.sx;
            const dy = b.sy - a.sy;
            const dist = Math.hypot(dx, dy) || 1;
            const ux = dx / dist;
            const uy = dy / dist;

            // Base perpendicular for the dimension line; seg.dim_off (signed px,
            // draggable on the canvas) moves it along this normal / to the other side.
            const { nx, ny } = dimNormal(dx, dy, ux, uy);

            const isPe = seg.pipe_field === 'panjang_pipa_pe_20mm_m';
            const pipeColor = isPe ? '#b45309' : '#111827';

            // Main CAD Pipe Centerline
            parts.push(`<line x1="${a.sx}" y1="${a.sy}" x2="${b.sx}" y2="${b.sy}" stroke="${pipeColor}" stroke-width="2.4" stroke-linecap="square"/>`);

            // 45° offset: hatched triangle (ISO 6412 convention) so a diagonal is not
            // mistaken for a straight run — e.g. Barat Laut looks vertical like Naik.
            if (isDiagonalDir(seg.dir)) {
                parts.push(offsetTriangleMarkup(a, b, seg.dir));
            }

            // Dimension Extension Lines & Dimension Line (matching ASME B31.3 reference)
            const dimOff = Number.isFinite(seg.dim_off) ? (seg.dim_off as number) : DIM_OFFSET_DEFAULT;
            const side = dimOff < 0 ? -1 : 1;
            const extStart = 5 * side;
            const extEnd = dimOff + 5 * side;
            const segLen = Number(seg.length_m || 0);

            // Chain dimension: split at every Sockdraft joint inside this pipe so the
            // next piece is measured from 0 again (8 m -> 6000 + 2000; total unchanged).
            const cuts = jointRule.perStraightRun && segLen > 0 ? marks.filter((m) => m.seg === seg && m.at > 1e-6 && m.at < segLen - 1e-6).map((m) => m.at) : [];
            const bounds = [0, ...cuts.sort((p, q) => p - q), segLen || 1];
            const at = (d: number): { x: number; y: number } => {
                const t = segLen > 0 ? d / segLen : d;
                return { x: a.sx + dx * t, y: a.sy + dy * t };
            };

            let angleDeg = (Math.atan2(dy, dx) * 180) / Math.PI;
            if (angleDeg > 90 || angleDeg <= -90) angleDeg += 180;
            const highlight = interactive && state.dimDrag?.segId === seg.id ? ' stroke="#f97316" stroke-width="1"' : '';

            parts.push(`<g${interactive ? ` data-dim-seg="${seg.id}" style="cursor:move;"` : ''}>`);
            // Extension lines at the pipe ends and at every joint
            for (const d of bounds) {
                const p = at(d);
                parts.push(`<line x1="${(p.x + nx * extStart).toFixed(1)}" y1="${(p.y + ny * extStart).toFixed(1)}" x2="${(p.x + nx * extEnd).toFixed(1)}" y2="${(p.y + ny * extEnd).toFixed(1)}" stroke="#475569" stroke-width="0.65"/>`);
            }
            // One dimension line + value (mm) per piece
            for (let i = 0; i < bounds.length - 1; i++) {
                const p = at(bounds[i]!);
                const q = at(bounds[i + 1]!);
                const pax = p.x + nx * dimOff;
                const pay = p.y + ny * dimOff;
                const qbx = q.x + nx * dimOff;
                const qby = q.y + ny * dimOff;
                const pieceMm = Math.round((bounds[i + 1]! - bounds[i]!) * 1000);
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
                const p = at(0);
                const q = at(bounds[bounds.length - 1]!);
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
        for (const n of state.nodes) {
            const links = adj[n.id] ?? [];
            const isCornerOrTee = links.length >= 2;

            const fits = n.fittings ?? [];
            const symDefs = SYM ? fits.map((f) => SYM.forField(f.field)).filter((d): d is NonNullable<typeof d> => !!d) : [];

            // Joint marks on every leg of an elbow / tee / in-line joint: a dot for an
            // electrofused PE joint (ISO 6412-1 permanent junction), a stroke across the
            // pipe for a threaded steel joint. A clamp alone does not cut the pipe.
            const passThroughOnly = fits.length > 0 && fits.every((f) => PASS_THROUGH_FITTINGS.includes(f.field));
            const inset = Math.min(11, ...links.map((l) => l.dist * 0.28));
            if (isCornerOrTee && !passThroughOnly) {
                if (SYM) {
                    const cornerDef = symDefs.find((d) => d.kind === 'corner');
                    const legs = links.map((l) => ({ world: l.world, pipeField: l.seg.pipe_field }));
                    parts.push(SYM.corner(cornerDef ? cornerDef.key : 'elbow_thread', n.sx, n.sy, legs, inset));
                } else {
                    for (const l of links) {
                        parts.push(`<circle cx="${(n.sx + l.ux * inset).toFixed(1)}" cy="${(n.sy + l.uy * inset).toFixed(1)}" r="2.6" fill="#111827"/>`);
                    }
                }
            }

            // Component symbols in the isometric plane of the pipe, oriented with the flow
            if (SYM && symDefs.length > 0) {
                const flow = flowWorldAt(n.id);
                const seen = new Set<string>();
                const inline: typeof symDefs = [];
                for (const d of symDefs) {
                    if (seen.has(d.key)) continue;
                    seen.add(d.key);
                    if (d.kind === 'inline') {
                        inline.push(d);
                    } else if (d.kind === 'end' || d.kind === 'start') {
                        parts.push(SYM.body(d.key, n.sx, n.sy, SYM.plane(flow, d.mode || 'up')));
                    } else if (d.kind === 'corner' && links.length < 2) {
                        // Elbow placed on a pipe end before the next leg exists: show its joint
                        parts.push(SYM.corner(d.key, n.sx, n.sy, links.map((l) => ({ world: l.world, pipeField: l.seg.pipe_field })), 10));
                    }
                }
                // Several in-line items on one node sit side by side along the pipe. On an
                // elbow / tee they move onto the outgoing pipe so they do not cover the joint.
                const p = SYM.plane(flow);
                const outLink = links.find((l) => l.seg.from === n.id);
                const bendsHere = isCornerOrTee && links.some((l) => l !== outLink && Math.abs(l.ux * (outLink?.ux ?? 0) + l.uy * (outLink?.uy ?? 0)) < 0.99);
                const step = 24;
                const base = bendsHere && outLink && outLink.dist > step * inline.length + 16 ? (step * (inline.length + 1)) / 2 : 0;
                inline.forEach((d, i) => {
                    const shift = base + (i - (inline.length - 1) / 2) * step;
                    parts.push(SYM.body(d.key, n.sx + p.u[0] * shift, n.sy + p.u[1] * shift, p));
                });
            }

            // Fitting / Component Item Callout Balloons
            const uniqueFitNos: number[] = [];
            for (const f of fits) {
                const no = bomIndex[f.field];
                if (no && !uniqueFitNos.includes(no)) uniqueFitNos.push(no);
            }
            if (uniqueFitNos.length > 0) {
                // Place balloon(s) neatly offset away from incoming legs
                let ox = 16;
                let oy = -18;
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
                    const off = getBalloonOffset(key);
                    const withLeader = idx === 0 || off.dx !== 0 || off.dy !== 0;
                    parts.push(itemBalloon(bx, by, no, withLeader ? n.sx : null, withLeader ? n.sy : null, key));
                });
            }

            // Start node pipe size callout (e.g. 1/2" NS or 20mm PE)
            if (n.id === 1) {
                const startSize = module === 'sk' ? '1/2" NS' : '20mm PE';
                parts.push(`<line x1="${n.sx}" y1="${n.sy}" x2="${(n.sx - 18).toFixed(1)}" y2="${(n.sy + 10).toFixed(1)}" stroke="#334155" stroke-width="0.65"/>`);
                parts.push(`<text x="${(n.sx - 21).toFixed(1)}" y="${(n.sy + 13).toFixed(1)}" text-anchor="end" font-family="DejaVu Sans, Arial, sans-serif" font-size="8.5" font-weight="bold" fill="#111827">${esc(startSize)}</text>`);
            }

            // Interactive selection handles (only shown on editor canvas, NOT on clean PDF)
            if (interactive) {
                const isActive = n.id === state.activeNodeId;
                parts.push(`<g data-node-id="${n.id}" style="cursor:pointer;">
                        ${isActive ? `<circle cx="${n.sx}" cy="${n.sy}" r="11" fill="#f97316" fill-opacity="0.2" stroke="#f97316" stroke-width="1.4" stroke-dasharray="3 2"/>` : ''}
                        <circle cx="${n.sx}" cy="${n.sy}" r="${isActive ? 5 : 3.8}" fill="${n.id === 1 ? '#16a34a' : isActive ? '#f97316' : '#1e40af'}" stroke="#ffffff" stroke-width="1.3"/>
                        <circle cx="${n.sx}" cy="${n.sy}" r="13" fill="transparent"/>
                    </g>`);
            }
        }

        // 3. Auto joint BOM balloon (SK: Sockdraft [3] at each 6 m mark of a straight run /
        //    SR: Seal Tape [16] every 12 m) pointed directly at each pipe joint
        const sealNo = bomIndex[jointRule.field];
        if (sealNo) {
            for (const m of marks) {
                const seg = m.seg;
                const segLen = Number(seg.length_m || 0);
                if (segLen <= 0) continue;
                const a = getNode(seg.from);
                const b = getNode(seg.to);
                const dx = b.sx - a.sx;
                const dy = b.sy - a.sy;
                const dist = Math.hypot(dx, dy) || 1;
                const { nx, ny } = dimNormal(dx, dy, dx / dist, dy / dist);

                // Joints inside the pipe sit exactly on the dimension split; a mark at the
                // very end of a run is pulled in slightly so it does not hide the elbow.
                const t = Math.max(0.05, Math.min(0.95, m.at / segLen));
                const jx = a.sx + dx * t;
                const jy = a.sy + dy * t;

                if (SYM && jointRule.perStraightRun) {
                    // SK: threaded Sockdraft symbol in the isometric plane of the pipe
                    parts.push(SYM.socketBody(jx, jy, SYM.plane(dirVector(seg.dir))));
                } else {
                    // Crisp joint tick mark + dot right at the pipe joint
                    const tick = 4.5;
                    parts.push(`<line x1="${(jx - nx * tick).toFixed(1)}" y1="${(jy - ny * tick).toFixed(1)}" x2="${(jx + nx * tick).toFixed(1)}" y2="${(jy + ny * tick).toFixed(1)}" stroke="#111827" stroke-width="1.3"/>`);
                    parts.push(`<circle cx="${jx.toFixed(1)}" cy="${jy.toFixed(1)}" r="2.4" fill="#111827"/>`);
                }

                // Leader line + joint BOM balloon on the side away from the dimension line
                const dimSide = Number.isFinite(seg.dim_off) && (seg.dim_off as number) < 0 ? -1 : 1;
                const bx = jx - nx * 24 * dimSide;
                const by = jy - ny * 24 * dimSide;
                parts.push(itemBalloon(bx, by, sealNo, jx, jy, `joint:${seg.id}:${m.mark}`));
            }
        }

        return parts.join('');
    }

    function renderCanvas(): void {
        const layer = cadLayer.value;
        if (!layer) return;
        const markup = buildCadSvgMarkup(true);
        try {
            const doc = new DOMParser().parseFromString(`<svg xmlns="http://www.w3.org/2000/svg">${markup}</svg>`, 'image/svg+xml');
            const children = Array.from(doc.documentElement.childNodes).map((node) => document.importNode(node, true));
            layer.replaceChildren(...children);
        } catch {
            layer.innerHTML = markup;
        }
    }

    function onSvgClick(e: MouseEvent): void {
        const nodeGroup = (e.target as Element | null)?.closest('[data-node-id]');
        if (nodeGroup) {
            const id = Number(nodeGroup.getAttribute('data-node-id'));
            if (id) selectNode(id);
        }
    }

    function pushHistory(): void {
        state.history.push(
            JSON.stringify({
                nodes: state.nodes,
                segments: state.segments,
                activeNodeId: state.activeNodeId,
                nextNodeId: state.nextNodeId,
                nextSegId: state.nextSegId,
            }),
        );
        if (state.history.length > 40) state.history.shift();
    }

    function undo(): void {
        if (state.locked || state.history.length === 0) return;
        const prev = JSON.parse(state.history.pop()!) as { nodes: IsoNode[]; segments: IsoSegment[]; activeNodeId: number; nextNodeId: number; nextSegId: number };
        state.nodes = prev.nodes;
        state.segments = prev.segments;
        state.activeNodeId = prev.activeNodeId;
        state.nextNodeId = prev.nextNodeId;
        state.nextSegId = prev.nextSegId;
        renderCanvas();
        syncToMaterialForm(false);
    }

    function resetCanvas(): void {
        if (state.locked) return;
        if (state.segments.length > 0 && !window.confirm('Reset seluruh gambar isometrik?')) return;
        pushHistory();
        state.nodes = [startNode()];
        state.segments = [];
        state.activeNodeId = 1;
        state.nextNodeId = 2;
        state.nextSegId = 1;
        state.viewBox = { x: 0, y: 0, w: 520, h: 360 };
        state.zoom = 1;
        applyViewBox();
        renderCanvas();
        syncToMaterialForm(false);
    }

    function rotateNorth(): void {
        if (state.locked) return;
        state.northAngle = (state.northAngle + 90) % 360;
    }

    function selectNode(id: number): void {
        if (state.locked) return;
        state.activeNodeId = id;
        renderCanvas();
    }

    function addPipe(dir: IsoDirection): void {
        if (state.locked) {
            options.notify('warning', lockedMessage('Gambar terkunci karena sudah ditandatangani.'));
            return;
        }
        const len = parseFloat(String(state.pipeLength));
        if (!len || len <= 0) {
            options.notify('warning', 'Masukkan panjang pipa lebih dari 0 meter.');
            return;
        }

        pushHistory();
        const from = getNode(state.activeNodeId);

        // Drawn length follows the real length (see visualLength)
        const vec = DIR_VECTORS[dir];
        if (!vec) return;
        const visualStep = visualLength(len);
        const dx = vec[0] * visualStep;
        const dy = vec[1] * visualStep;
        const dz = vec[2] * visualStep;

        // Check connected segments at active node
        const connectedSegs = state.segments.filter((s) => s.from === from.id || s.to === from.id);

        // MERGE straight collinear run (e.g. 1m + 1m in the same direction -> single 2000mm segment)
        if (connectedSegs.length === 1) {
            const prevSeg = connectedSegs[0]!;
            const samePipeType = prevSeg.pipe_field === state.pipeField;
            const noFittingsOnJunction = !(from.fittings && from.fittings.length > 0);
            if (prevSeg.to === from.id && prevSeg.dir === dir && samePipeType && noFittingsOnJunction) {
                const newTotalLen = +(Number(prevSeg.length_m || 0) + len).toFixed(2);
                const prevStart = getNode(prevSeg.from);
                const mergedVisual = visualLength(newTotalLen);

                from.x = +(prevStart.x + vec[0] * mergedVisual).toFixed(3);
                from.y = +(prevStart.y + vec[1] * mergedVisual).toFixed(3);
                from.z = +(prevStart.z + vec[2] * mergedVisual).toFixed(3);
                const mergedProj = project(from.x, from.y, from.z);
                from.sx = mergedProj.sx;
                from.sy = mergedProj.sy;
                prevSeg.length_m = newTotalLen;

                autoFit();
                renderCanvas();
                syncToMaterialForm(false);
                return;
            }
        }

        // Auto-detect direction change on active node -> auto add Elbow 90° (or Tee if branching).
        // A 45° offset (diagonal) bend is also counted as one Elbow 90°; only the drawn direction differs.
        if (connectedSegs.length === 1) {
            const pv = dirVector(connectedSegs[0]!.dir);
            const cross = [pv[1] * vec[2] - pv[2] * vec[1], pv[2] * vec[0] - pv[0] * vec[2], pv[0] * vec[1] - pv[1] * vec[0]];
            const isSameAxis = Math.hypot(...cross) < 1e-6; // parallel or opposite
            if (!isSameAxis) {
                const elbowField = module === 'sk' ? 'qty_elbow_1_2_galvanis' : state.pipeField === 'panjang_pipa_pe_20mm_m' ? 'qty_elbow_90x20' : 'qty_long_elbow_3_4';
                const hasElbow = (from.fittings ?? []).some((f) => f.field === elbowField);
                if (!hasElbow) {
                    from.fittings = [...(from.fittings ?? []), { field: elbowField, short: 'ELB', qty: 1 }];
                }
            }
        } else if (connectedSegs.length >= 2 && module === 'sk') {
            const hasTee = (from.fittings ?? []).some((f) => f.field === 'qty_tee_1_2');
            if (!hasTee) {
                from.fittings = [...(from.fittings ?? []), { field: 'qty_tee_1_2', short: 'TEE', qty: 1 }];
            }
        }

        const nx = +(from.x + dx).toFixed(3);
        const ny = +(from.y + dy).toFixed(3);
        const nz = +(from.z + dz).toFixed(3);
        const proj = project(nx, ny, nz);

        const newNode: IsoNode = { id: state.nextNodeId++, x: nx, y: ny, z: nz, sx: proj.sx, sy: proj.sy, fittings: [] };

        state.nodes.push(newNode);
        state.segments.push({
            id: state.nextSegId++,
            from: from.id,
            to: newNode.id,
            dir,
            length_m: +len.toFixed(2),
            pipe_field: state.pipeField,
        });

        state.activeNodeId = newNode.id;
        autoFit();
        renderCanvas();
        syncToMaterialForm(false);
    }

    function addComponent(comp: PaletteItem): void {
        if (state.locked) {
            options.notify('warning', lockedMessage('Gambar terkunci karena sudah ditandatangani.'));
            return;
        }
        pushHistory();
        const node = getNode(state.activeNodeId);
        node.fittings = [...(node.fittings ?? []), { field: comp.field, short: comp.short, qty: 1 }];
        renderCanvas();
        syncToMaterialForm(false);
    }

    const materialTotals = computed<Record<string, number>>(() => {
        const totals: Record<string, number> = {};
        for (const field of module === 'sr' ? SR_BOM_FIELDS : SK_BOM_FIELDS) {
            totals[field] = 0;
        }

        for (const seg of state.segments) {
            const f = seg.pipe_field || (module === 'sr' ? 'panjang_pipa_pe_20mm_m' : 'panjang_pipa_gl_medium_m');
            totals[f] = +((totals[f] ?? 0) + Number(seg.length_m || 0)).toFixed(2);
        }
        for (const n of state.nodes) {
            for (const fit of n.fittings ?? []) {
                totals[fit.field] = (totals[fit.field] ?? 0) + Number(fit.qty || 1);
            }
        }
        // Otomatis tambahkan fitting sambungan pipa
        // (SK: Sockdraft tiap 6 m garis lurus; SR: Seal Tape tiap 12 m total) — see JOINT_RULES
        const autoJointQty = jointMarks().length;
        if (autoJointQty > 0) {
            totals[jointRule.field] = (totals[jointRule.field] ?? 0) + autoJointQty;
        }
        return totals;
    });

    const bomList = computed<BomItem[]>(() => {
        const matSpecs = options.specs?.materials ?? {};
        const bomNumbers = getOfficialBomNumbers();
        const list: BomItem[] = [];
        for (const [field, qty] of Object.entries(materialTotals.value)) {
            if (qty <= 0) continue;
            const meta = matSpecs[field] ?? { label: field, size: '-', spec: 'ASME B31.3', schedule: '-', unit: 'pcs' };
            list.push({
                no: bomNumbers[field] || list.length + 1,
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
    });

    function autoFit(): void {
        if (!state.nodes.length) return;
        const xs = state.nodes.map((n) => n.sx);
        const ys = state.nodes.map((n) => n.sy);
        const pad = 85;
        const minX = Math.min(...xs) - pad;
        const maxX = Math.max(...xs) + pad;
        const minY = Math.min(...ys) - pad;
        const maxY = Math.max(...ys) + pad;
        const w = Math.max(380, maxX - minX);
        const h = Math.max(260, maxY - minY);
        state.viewBox = { x: Math.round(minX), y: Math.round(minY), w: Math.round(w), h: Math.round(h) };
        state.zoom = 1;
        applyViewBox();
    }

    function capture(e: PointerEvent): void {
        try {
            (e.currentTarget as Element | null)?.setPointerCapture(e.pointerId);
        } catch {
            // Pointer capture is optional.
        }
    }

    function release(e: PointerEvent): void {
        try {
            (e.currentTarget as Element | null)?.releasePointerCapture(e.pointerId);
        } catch {
            // Pointer capture is optional.
        }
    }

    function startPan(e: PointerEvent): void {
        const target = e.target as Element | null;
        if (target?.closest('[data-node-id]')) return;

        // Drag a material balloon [1], [2], ... anywhere; its leader keeps pointing at the material
        const balloonEl = target?.closest('[data-balloon]');
        if (balloonEl && !state.locked) {
            const key = balloonEl.getAttribute('data-balloon') ?? '';
            const p = clientToSvg(e);
            if (p && balloonOffsetSlot(key)) {
                state.balloonDrag = { key, start: p, origin: getBalloonOffset(key), moved: false };
                capture(e);
                renderCanvas();
                return;
            }
        }

        // Drag a dimension line to move it closer/further or to the other side of its pipe
        const dimEl = target?.closest('[data-dim-seg]');
        if (dimEl && !state.locked) {
            const segId = Number(dimEl.getAttribute('data-dim-seg'));
            if (state.segments.some((s) => s.id === segId)) {
                state.dimDrag = { segId, moved: false };
                capture(e);
                renderCanvas();
                return;
            }
        }

        state.panning = true;
        state.panStart = { x: e.clientX, y: e.clientY, vx: state.viewBox.x, vy: state.viewBox.y };
        capture(e);
    }

    function doPan(e: PointerEvent): void {
        if (state.balloonDrag) {
            dragBalloon(e);
            return;
        }
        if (state.dimDrag) {
            dragDimension(e);
            return;
        }
        if (!state.panning) return;
        const rect = svg.value ? svg.value.getBoundingClientRect() : { width: 520, height: 360 };
        const scaleX = state.viewBox.w / state.zoom / (rect.width || 520);
        const scaleY = state.viewBox.h / state.zoom / (rect.height || 360);
        const dx = (e.clientX - state.panStart.x) * scaleX;
        const dy = (e.clientY - state.panStart.y) * scaleY;
        state.viewBox.x = +(state.panStart.vx - dx).toFixed(1);
        state.viewBox.y = +(state.panStart.vy - dy).toFixed(1);
        applyViewBox();
    }

    function dragDimension(e: PointerEvent): void {
        const drag = state.dimDrag!;
        const seg = state.segments.find((s) => s.id === drag.segId);
        const p = clientToSvg(e);
        if (!seg || !p) return;

        const a = getNode(seg.from);
        const b = getNode(seg.to);
        const dx = b.sx - a.sx;
        const dy = b.sy - a.sy;
        const dist = Math.hypot(dx, dy) || 1;
        const { nx, ny } = dimNormal(dx, dy, dx / dist, dy / dist);

        // Signed distance of the pointer from the pipe along the normal
        let off = (p.x - a.sx) * nx + (p.y - a.sy) * ny;
        const mag = Math.min(DIM_OFFSET_MAX, Math.max(DIM_OFFSET_MIN, Math.abs(off)));
        off = Math.round((off < 0 ? -1 : 1) * mag);

        if (off === seg.dim_off) return;
        if (!drag.moved) {
            pushHistory(); // one undo step per drag
            drag.moved = true;
        }
        seg.dim_off = off;
        renderCanvas();
    }

    function dragBalloon(e: PointerEvent): void {
        const p = clientToSvg(e);
        if (!p) return;
        const drag = state.balloonDrag!;
        const dx = drag.origin.dx + (p.x - drag.start.x);
        const dy = drag.origin.dy + (p.y - drag.start.y);
        const cur = getBalloonOffset(drag.key);
        if (Math.round(dx) === cur.dx && Math.round(dy) === cur.dy) return;
        if (!drag.moved) {
            pushHistory(); // one undo step per drag
            drag.moved = true;
        }
        setBalloonOffset(drag.key, { dx, dy });
        renderCanvas();
    }

    function endPan(e: PointerEvent): void {
        if (state.balloonDrag) {
            state.balloonDrag = null;
            release(e);
            renderCanvas();
            return;
        }
        if (state.dimDrag) {
            state.dimDrag = null;
            release(e);
            renderCanvas();
            return;
        }
        if (!state.panning) return;
        state.panning = false;
        release(e);
    }

    function exportCleanSvg(): string {
        const xs = state.nodes.map((n) => n.sx);
        const ys = state.nodes.map((n) => n.sy);
        const pad = 72;
        const minX = Math.round(Math.min(...xs) - pad);
        const maxX = Math.round(Math.max(...xs) + pad);
        const minY = Math.round(Math.min(...ys) - pad);
        const maxY = Math.round(Math.max(...ys) + pad);
        const w = Math.max(460, maxX - minX);
        const h = Math.max(320, maxY - minY);

        const content = buildCadSvgMarkup(false);
        return `<svg xmlns="http://www.w3.org/2000/svg" viewBox="${minX} ${minY} ${w} ${h}" width="${w}" height="${h}">${content}</svg>`;
    }

    function syncToMaterialForm(showNotify = false): void {
        if (state.locked) {
            if (showNotify) options.notify('warning', lockedMessage('Dokumen terkunci karena sudah ditandatangani.'));
            return;
        }
        options.onMaterials({ ...materialTotals.value }, bomList.value);
        if (showNotify) {
            options.notify('success', 'Form material otomatis diperbarui dari gambar isometrik (tetap dapat diedit manual).');
        }
    }

    function pdfUrl(): string {
        return `/isometrics/${encodeURIComponent(options.reffId())}/${encodeURIComponent(module)}/pdf`;
    }

    async function saveDrawing(openPdfAfter = false): Promise<void> {
        const reffId = options.reffId();
        if (state.locked) {
            options.notify('warning', lockedMessage('Gambar terkunci karena sudah ditandatangani.'));
            return;
        }
        if (!reffId) {
            options.notify('warning', 'Pilih Pelanggan (Reff ID) terlebih dahulu sebelum menyimpan isometrik.');
            return;
        }
        if (state.segments.length === 0) {
            options.notify('warning', 'Gambar minimal 1 jalur pipa sebelum menyimpan isometrik.');
            return;
        }

        state.saving = true;
        try {
            const { data } = await window.axios.post<{ success?: boolean; message?: string; preview_url?: string }>(
                `/isometrics/${encodeURIComponent(reffId)}/${encodeURIComponent(module)}`,
                {
                    drawing_number: (state.drawingNumber || '').trim() || null,
                    drawing_json: {
                        nodes: state.nodes,
                        segments: state.segments,
                        line_number: (state.lineNumber || '').trim(),
                        spool_number: (state.spoolNumber || '').trim() || 'SP-001',
                    },
                    svg_markup: exportCleanSvg(),
                    bom_json: bomList.value,
                    north_angle: state.northAngle,
                    revision: state.revision,
                    notes: state.notes || null,
                },
            );
            if (data.success) {
                state.hasSavedDrawing = true;
                options.notify('success', data.message || 'Gambar isometrik berhasil disimpan.');
                if (openPdfAfter && data.preview_url) {
                    window.open(pdfTabUrl(data.preview_url), '_blank');
                }
            } else {
                options.notify('error', data.message || 'Gagal menyimpan gambar isometrik.');
            }
        } catch (error) {
            const message = (error as { response?: { data?: { message?: string } } }).response?.data?.message;
            options.notify('error', message || 'Terjadi kesalahan saat menyimpan isometrik.');
        } finally {
            state.saving = false;
        }
    }

    /** Loads the saved drawing and draws the canvas; call once the SVG is mounted. */
    function init(): void {
        if (drawing && Array.isArray(drawing.nodes) && drawing.nodes.length > 0) {
            state.nodes = drawing.nodes.map((n) => ({ ...n, fittings: n.fittings ?? [] }));
            state.segments = drawing.segments ?? [];
            state.nextNodeId = Math.max(...state.nodes.map((n) => n.id)) + 1;
            state.nextSegId = state.segments.length > 0 ? Math.max(...state.segments.map((s) => s.id)) + 1 : 1;
            state.activeNodeId = state.nodes[state.nodes.length - 1]!.id;
            autoFit();
        }
        void nextTick(() => {
            applyViewBox();
            renderCanvas();
        });
    }

    return {
        state,
        svg,
        cadLayer,
        palette,
        bomList,
        init,
        renderCanvas,
        zoomBy,
        onWheel,
        symbolIcon,
        onSvgClick,
        undo,
        resetCanvas,
        rotateNorth,
        addPipe,
        addComponent,
        autoFit,
        startPan,
        doPan,
        endPan,
        syncToMaterialForm,
        saveDrawing,
        pdfUrl,
    };
}
