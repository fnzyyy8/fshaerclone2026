<script setup lang="ts">
import { mdiAlertOutline, mdiInformationOutline, mdiLockOutline } from '@mdi/js';
import { onBeforeUnmount, ref, watch } from 'vue';
import { loadPdfjs } from '@/shared/utils/pdfjs-loader';

// Shows every page of the PDF at `src` as canvases fitted to the width of the
// box (sharp on mobile, unlike an <iframe>). Falls back to an <iframe> when
// pdf.js cannot render it. When the server refuses with a JSON message (e.g. the BA
// template is not uploaded yet) that message is shown as a warning instead. Placeholders
// the server could not fill (X-Document-Empty-Fields, e.g. a Berita Acara) are listed
// above the pages as a reminder.
// A new `src` (or `reloadKey`) renders again.

const props = withDefaults(defineProps<{ src: string | null; reloadKey?: number }>(), { reloadKey: 0 });

const container = ref<HTMLDivElement | null>(null);
const pages = ref<HTMLDivElement | null>(null);
const loading = ref(false);
const fallbackUrl = ref<string | null>(null);
const warning = ref<string | null>(null);
const emptyFields = ref<string[]>([]);
/** When the document was frozen after all signatures (X-Document-Frozen-At). */
const frozenAt = ref<string | null>(null);

let token = 0;

function clear(): void {
    fallbackUrl.value = null;
    warning.value = null;
    emptyFields.value = [];
    frozenAt.value = null;
    pages.value?.replaceChildren();
}

async function render(src: string): Promise<void> {
    const mine = ++token;
    const url = `${src}${src.includes('?') ? '&' : '?'}t=${Date.now()}`;
    clear();
    loading.value = true;

    try {
        const [pdfjs, response] = await Promise.all([
            loadPdfjs(),
            // JSON first so a refusal comes back as { message } instead of a redirect.
            fetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json, application/pdf' } }),
        ]);
        if (!response.ok && response.headers.get('content-type')?.includes('json')) {
            const body = (await response.json().catch(() => ({}))) as { message?: string };
            if (mine !== token) return;
            warning.value = body.message || 'Dokumen belum bisa ditampilkan.';
            loading.value = false;
            return;
        }
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        emptyFields.value = parseEmptyFields(response.headers.get('X-Document-Empty-Fields'));
        frozenAt.value = response.headers.get('X-Document-Frozen-At');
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

/** e.g. calon_pelanggan.email -> {{calon_pelanggan.email}} */
function placeholder(field: string): string {
    return `{{${field}}}`;
}

function formatFrozenAt(iso: string): string {
    return new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

function parseEmptyFields(header: string | null): string[] {
    try {
        const list: unknown = header ? JSON.parse(decodeURIComponent(header)) : [];
        return Array.isArray(list) ? list.map(String) : [];
    } catch {
        return [];
    }
}

watch(
    () => [props.src, props.reloadKey] as const,
    ([src]) => (src ? render(src) : (token++, clear())),
    { immediate: true, flush: 'post' },
);

onBeforeUnmount(() => token++);

defineExpose({ url: fallbackUrl, warning });
</script>

<template>
    <div ref="container" class="relative min-h-48 flex-1 overflow-x-hidden overflow-y-auto bg-slate-200/80">
        <div v-if="loading" class="absolute inset-0 z-10 flex flex-col items-center justify-center gap-2 bg-slate-100/95 p-4 text-center text-slate-600">
            <div class="h-8 w-8 animate-spin rounded-full border-4 border-gray-200 border-t-aergas-navy"></div>
            <span class="text-xs font-medium sm:text-sm">Memuat preview dokumen...</span>
        </div>
        <div v-if="warning" class="flex h-full min-h-48 items-center justify-center p-4 sm:p-8">
            <v-alert type="warning" variant="tonal" :icon="mdiAlertOutline" title="Dokumen belum bisa dibuka" class="max-w-xl bg-white" role="alert">
                {{ warning }}
            </v-alert>
        </div>
        <v-alert
            v-if="frozenAt && !loading && !warning"
            type="success"
            variant="tonal"
            density="compact"
            :icon="mdiLockOutline"
            class="sticky top-0 z-[5] m-2 bg-white text-xs sm:m-4 sm:text-sm"
        >
            Dokumen final, dikunci {{ formatFrozenAt(frozenAt) }} saat tanda tangan lengkap. Template atau data yang berubah tidak
            mengubahnya; batalkan tanda tangan untuk membuat ulang.
        </v-alert>
        <v-alert
            v-else-if="emptyFields.length && !loading && !warning"
            type="info"
            variant="tonal"
            density="compact"
            :icon="mdiInformationOutline"
            class="sticky top-0 z-[5] m-2 bg-white text-xs sm:m-4 sm:text-sm"
        >
            Data berikut masih kosong, jadi di dokumen tertulis &ldquo;-&rdquo;:
            <span v-for="(field, index) in emptyFields" :key="field"
                ><code class="rounded bg-white/70 px-1" v-text="placeholder(field)"></code>{{ index < emptyFields.length - 1 ? ', ' : '' }}</span
            >. Lengkapi datanya agar ikut tercetak.
        </v-alert>
        <div v-show="!fallbackUrl && !warning" ref="pages" class="flex w-full flex-col items-center gap-3 p-2 sm:p-4"></div>
        <iframe v-if="fallbackUrl" :src="fallbackUrl" title="Preview Dokumen" class="h-full min-h-[420px] w-full bg-white" @load="loading = false"></iframe>
    </div>
</template>
