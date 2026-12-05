<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue';
import { loadPdfjs } from '@/shared/utils/pdfjs-loader';

// Shows every page of the PDF at `src` as canvases fitted to the width of the
// box (sharp on mobile, unlike an <iframe>). Falls back to an <iframe> when
// pdf.js cannot render it. A new `src` (or `reloadKey`) renders again.

const props = withDefaults(defineProps<{ src: string | null; reloadKey?: number }>(), { reloadKey: 0 });

const container = ref<HTMLDivElement | null>(null);
const pages = ref<HTMLDivElement | null>(null);
const loading = ref(false);
const fallbackUrl = ref<string | null>(null);

let token = 0;

function clear(): void {
    fallbackUrl.value = null;
    pages.value?.replaceChildren();
}

async function render(src: string): Promise<void> {
    const mine = ++token;
    const url = `${src}${src.includes('?') ? '&' : '?'}t=${Date.now()}`;
    clear();
    loading.value = true;

    try {
        const [pdfjs, response] = await Promise.all([loadPdfjs(), fetch(url, { credentials: 'same-origin' })]);
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const data = new Uint8Array(await response.arrayBuffer());
        if (mine !== token) return;

        const task = pdfjs.getDocument({ data });
        const pdf = await task.promise;
        const width = Math.max((container.value?.clientWidth ?? 720) - 24, 260);
        const dpr = Math.min(Math.max(window.devicePixelRatio || 1, 1), 2);

        for (let number = 1; number <= pdf.numPages; number++) {
            const page = await pdf.getPage(number);
            if (mine !== token) return void task.destroy();
            const viewport = page.getViewport({ scale: (width / page.getViewport({ scale: 1 }).width) * dpr });
            const canvas = document.createElement('canvas');
            canvas.width = Math.round(viewport.width);
            canvas.height = Math.round(viewport.height);
            canvas.className = 'block h-auto w-full rounded-lg border border-gray-200 bg-white shadow-xs';
            await page.render({ canvas, viewport }).promise;
            if (mine !== token) return void task.destroy();
            pages.value?.appendChild(canvas);
        }
        await task.destroy();
        if (container.value) container.value.scrollTop = 0;
        loading.value = false;
    } catch {
        if (mine !== token) return;
        // Let the browser's own viewer try; loading ends when the frame loads.
        fallbackUrl.value = url;
    }
}

watch(
    () => [props.src, props.reloadKey] as const,
    ([src]) => (src ? render(src) : (token++, clear())),
    { immediate: true, flush: 'post' },
);

onBeforeUnmount(() => token++);

defineExpose({ url: fallbackUrl });
</script>

<template>
    <div ref="container" class="relative min-h-0 flex-1 overflow-x-hidden overflow-y-auto bg-slate-200/80">
        <div v-if="loading" class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-slate-100/95 p-4 text-center text-slate-600">
            <div class="h-8 w-8 animate-spin rounded-full border-4 border-gray-200 border-t-aergas-navy"></div>
            <span class="text-xs font-medium sm:text-sm">Memuat preview dokumen...</span>
        </div>
        <div v-show="!fallbackUrl" ref="pages" class="flex w-full flex-col items-center gap-3 p-2 sm:p-4"></div>
        <iframe v-if="fallbackUrl" :src="fallbackUrl" title="Preview Dokumen" class="h-full min-h-[420px] w-full bg-white" @load="loading = false"></iframe>
    </div>
</template>
