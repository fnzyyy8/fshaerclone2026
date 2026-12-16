import { readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import vuetify from 'vite-plugin-vuetify';

// Set by docker-compose.yml when the Vite dev server runs inside the
// jars-app container. Only affects `vite` (dev); `vite build` ignores it.
const inDocker = process.env.VITE_DOCKER_DEV === 'true';

// Dev server only. Laravel has no index.html, so Vite found dependencies one page at a time and,
// each time, re-bundled them and reloaded the whole page: the white screen on changing pages.
// Scan every source file up front, and pre-bundle every Vuetify component (vite-plugin-vuetify
// adds those imports while transforming, so the scan cannot see them).
const vuetifyComponents = readdirSync('node_modules/vuetify/lib/components', { withFileTypes: true })
    .filter((entry) => entry.isDirectory())
    .map((entry) => `vuetify/components/${entry.name}`);

export default defineConfig({
    plugins: [
        vue({
            template: {
                // Leave absolute URLs such as /assets/JARS_ICON.png pointing at public/
                // instead of importing them as modules (Laravel Vite docs, "Vue").
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        // Imports the Vuetify components used in templates (Inertia pages only).
        vuetify({ autoImport: true }),
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts', 'resources/js/pdfjs.ts', 'resources/js/inertia.ts'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    optimizeDeps: {
        entries: ['resources/js/**/*.{ts,vue}'],
        include: ['vuetify', 'vuetify/directives', ...vuetifyComponents],
    },
    server: inDocker
        ? {
              host: '0.0.0.0',
              port: 5173,
              strictPort: true,
              // URL the browser on the host uses to load assets and connect HMR.
              origin: 'http://localhost:5173',
              hmr: { host: 'localhost', port: 5173 },
              cors: { origin: /^https?:\/\/(localhost|127\.0\.0\.1)(:\d+)?$/ },
              // File events from a Windows bind mount do not reach the
              // container, so poll instead. Skip heavy folders.
              watch: {
                  usePolling: true,
                  interval: 500,
                  ignored: ['**/vendor/**', '**/storage/**', '**/public/build/**', '**/.git/**'],
              },
          }
        : undefined,
});
