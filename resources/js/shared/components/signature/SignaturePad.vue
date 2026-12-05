<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

// Draw-a-signature canvas (pointer events, so mouse, pen and touch all work).
// Strokes are kept as points, so the drawing survives a resize and can be
// undone. toDataUrl() returns a PNG cropped to the ink.
//   <SignaturePad ref="pad" /> ... pad.value.toDataUrl()

type Point = { x: number; y: number };

const props = withDefaults(defineProps<{ placeholder?: string; heightClass?: string }>(), {
    placeholder: 'Gambar tanda tangan Anda di area ini',
    heightClass: 'h-48',
});

const emit = defineEmits<{ change: [empty: boolean] }>();

const canvas = ref<HTMLCanvasElement | null>(null);
const strokes = ref<Point[][]>([]);
const isEmpty = computed(() => strokes.value.length === 0);

let size = { w: 0, h: 0, dpr: 1 };
let current: Point[] | null = null;
let observer: ResizeObserver | null = null;

function context(): CanvasRenderingContext2D | null {
    return canvas.value?.getContext('2d') ?? null;
}

function redraw(): void {
    const ctx = context();
    if (!ctx) return;
    ctx.setTransform(size.dpr, 0, 0, size.dpr, 0, 0);
    ctx.clearRect(0, 0, size.w, size.h);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = ctx.fillStyle = '#0f172a';
    ctx.lineWidth = 2.6;

    for (const stroke of strokes.value) {
        const [first] = stroke;
        if (!first) continue;
        ctx.beginPath();
        if (stroke.length === 1) {
            ctx.arc(first.x, first.y, 1.3, 0, Math.PI * 2);
            ctx.fill();
            continue;
        }
        ctx.moveTo(first.x, first.y);
        for (let i = 1; i < stroke.length; i++) {
            const prev = stroke[i - 1]!;
            const point = stroke[i]!;
            ctx.quadraticCurveTo(prev.x, prev.y, (prev.x + point.x) / 2, (prev.y + point.y) / 2);
        }
        const last = stroke[stroke.length - 1]!;
        ctx.lineTo(last.x, last.y);
        ctx.stroke();
    }
}

// Match the canvas pixels to its CSS size; scale saved strokes to the new size.
function resize(): void {
    const el = canvas.value;
    const rect = el?.getBoundingClientRect();
    if (!el || !rect?.width || !rect.height) return;
    const dpr = Math.max(window.devicePixelRatio || 1, 1);
    if (el.width === Math.round(rect.width * dpr) && el.height === Math.round(rect.height * dpr)) return;

    if (size.w && size.h) {
        const rx = rect.width / size.w;
        const ry = rect.height / size.h;
        strokes.value.forEach((s) => s.forEach((p) => ((p.x *= rx), (p.y *= ry))));
    }
    size = { w: rect.width, h: rect.height, dpr };
    el.width = Math.round(rect.width * dpr);
    el.height = Math.round(rect.height * dpr);
    redraw();
}

function point(event: PointerEvent): Point {
    const rect = canvas.value!.getBoundingClientRect();
    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
}

function start(event: PointerEvent): void {
    if (event.pointerType === 'mouse' && event.button !== 0) return;
    resize();
    canvas.value?.setPointerCapture(event.pointerId);
    current = [point(event)];
    strokes.value.push(current);
    redraw();
    emit('change', false);
}

function move(event: PointerEvent): void {
    if (!current) return;
    current.push(point(event));
    redraw();
}

function end(event: PointerEvent): void {
    if (!current) return;
    current = null;
    if (canvas.value?.hasPointerCapture(event.pointerId)) canvas.value.releasePointerCapture(event.pointerId);
}

function undo(): void {
    strokes.value.pop();
    redraw();
    emit('change', isEmpty.value);
}

function clear(): void {
    strokes.value = [];
    redraw();
    emit('change', true);
}

/** PNG data URL cropped to the drawn ink plus a small margin. */
function toDataUrl(): string {
    const el = canvas.value!;
    const points = strokes.value.flat();
    if (points.length === 0) return el.toDataURL('image/png');

    const pad = 16;
    const xs = points.map((p) => p.x);
    const ys = points.map((p) => p.y);
    const left = Math.max(0, Math.floor((Math.min(...xs) - pad) * size.dpr));
    const top = Math.max(0, Math.floor((Math.min(...ys) - pad) * size.dpr));
    const width = Math.max(1, Math.min(el.width, Math.ceil((Math.max(...xs) + pad) * size.dpr)) - left);
    const height = Math.max(1, Math.min(el.height, Math.ceil((Math.max(...ys) + pad) * size.dpr)) - top);

    const out = document.createElement('canvas');
    out.width = width;
    out.height = height;
    out.getContext('2d')?.drawImage(el, left, top, width, height, 0, 0, width, height);
    return out.toDataURL('image/png');
}

onMounted(() => {
    requestAnimationFrame(resize);
    observer = new ResizeObserver(resize);
    if (canvas.value) observer.observe(canvas.value);
});

onBeforeUnmount(() => observer?.disconnect());

defineExpose({ isEmpty, undo, clear, toDataUrl });
</script>

<template>
    <div class="relative touch-none overflow-hidden rounded-xl border-2 border-dashed border-gray-300 bg-white select-none">
        <canvas
            ref="canvas"
            class="block w-full cursor-crosshair"
            :class="props.heightClass"
            @pointerdown.prevent="start"
            @pointermove.prevent="move"
            @pointerup="end"
            @pointercancel="end"
        ></canvas>
        <div v-if="isEmpty" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center px-4 text-center text-gray-400">
            <i class="fas fa-pen-fancy mb-1.5 text-2xl opacity-60"></i>
            <span class="text-xs sm:text-sm">{{ placeholder }}</span>
        </div>
        <div class="pointer-events-none absolute right-6 bottom-5 left-6 border-b border-gray-200"></div>
    </div>
</template>
