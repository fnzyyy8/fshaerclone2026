import {createInertiaApp} from '@inertiajs/vue3';
import {configureEcho} from '@laravel/echo-vue';
import {createApp, h, type DefineComponent} from 'vue';
import AppLayout from '@/shared/layouts/AppLayout.vue';
import {interceptInternalLinks} from '@/shared/navigation/interceptLinks';
import {vuetify} from '@/shared/plugins/vuetify';
import './bootstrap';

// Entry for Inertia (Vue) pages, loaded by resources/views/app.blade.php.
// Blade pages keep using app.ts (Alpine); the two entries never share a page.
//
// Pages live per domain: Inertia::render('customers/Index') resolves to
// resources/js/domains/customers/pages/Index.vue.

type PageModule = { default: DefineComponent };

// Each page becomes its own chunk, loaded only when visited.
const pages = import.meta.glob<PageModule>('./domains/*/pages/**/*.vue');

function pagePath(name: string): string {
    const [domain, ...rest] = name.split('/');
    return `./domains/${domain}/pages/${rest.join('/')}.vue`;
}

// Realtime via Laravel Reverb. Skipped when the build has no Reverb key, so pages
// keep working where Reverb is not deployed yet (no reconnect loop in the console).
if (import.meta.env.VITE_REVERB_APP_KEY) {
    configureEcho({
        broadcaster: 'reverb',
    });
}

interceptInternalLinks();

createInertiaApp({
    title: (title) => (title ? `${title} | JARS` : 'JARS | Jargas'),
    resolve: async (name) => {
        const page = pages[pagePath(name)];
        if (!page) {
            throw new Error(`Inertia page not found: ${name} (${pagePath(name)})`);
        }
        return (await page()).default;
    },

    // Every page gets AppLayout unless it sets its own `layout`.
    // Pages in domains/auth are for guests: no sidebar or header
    layout: (name) => (name.startsWith('auth/') ? null : AppLayout),
    setup({el, App, props, plugin}) {
        createApp({render: () => h(App, props)})
            .use(plugin)
            .use(vuetify)
            .mount(el);
    },
    progress: {
        color: '#049bd5',
    },
});
