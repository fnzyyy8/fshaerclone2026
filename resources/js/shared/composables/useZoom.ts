import { computed, ref } from 'vue';

// Zoom + drag-to-pan for the photo viewer. Same limits as the Blade viewers
// (sk/show, approvals): 1×–5×, buttons step 0.5, mouse wheel steps 0.2.

const MIN = 1;
const MAX = 5;
const BUTTON_STEP = 0.5;
const WHEEL_STEP = 0.2;

export function useZoom() {
    const scale = ref(MIN);
    const x = ref(0);
    const y = ref(0);
    const dragging = ref(false);

    let startX = 0;
    let startY = 0;

    const isZoomed = computed(() => scale.value > MIN);

    const transform = computed(
        () => `translate(calc(-50% + ${x.value}px), calc(-50% + ${y.value}px)) scale(${scale.value})`,
    );

    function setScale(value: number): void {
        scale.value = Math.min(Math.max(value, MIN), MAX);
        if (scale.value === MIN) {
            x.value = 0;
            y.value = 0;
        }
    }

    const zoomIn = () => setScale(scale.value + BUTTON_STEP);
    const zoomOut = () => setScale(scale.value - BUTTON_STEP);
    const reset = () => setScale(MIN);

    function onWheel(event: WheelEvent): void {
        setScale(scale.value + (event.deltaY < 0 ? WHEEL_STEP : -WHEEL_STEP));
    }

    function onPointerDown(event: PointerEvent): void {
        if (!isZoomed.value) {
            return;
        }
        dragging.value = true;
        startX = event.clientX - x.value;
        startY = event.clientY - y.value;
        (event.currentTarget as HTMLElement | null)?.setPointerCapture(event.pointerId);
    }

    function onPointerMove(event: PointerEvent): void {
        if (!dragging.value) {
            return;
        }
        x.value = event.clientX - startX;
        y.value = event.clientY - startY;
    }

    function onPointerUp(): void {
        dragging.value = false;
    }

    return {
        scale,
        isZoomed,
        dragging,
        transform,
        zoomIn,
        zoomOut,
        reset,
        onWheel,
        onPointerDown,
        onPointerMove,
        onPointerUp,
    };
}
