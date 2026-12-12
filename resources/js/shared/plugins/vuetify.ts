import 'vuetify/styles/core';
import { createVuetify } from 'vuetify';
import { aliases, mdi } from 'vuetify/iconsets/mdi-svg';
import { en, id } from 'vuetify/locale';

// Vuetify for the Inertia (Vue) pages, registered in inertia.ts.
// Only `vuetify/styles/core` is loaded: Tailwind supplies the utility and colour
// classes, so Vuetify's own (d-flex, pa-2, text-red, ...) would only collide.
// Components are imported on use by vite-plugin-vuetify (autoImport).
// Icons are SVG paths (mdi-svg), so no icon font is needed.

// Every form field is outlined + compact, focuses in the primary colour, and only
// takes room for messages (error, hint) when it has one.
const field = { variant: 'outlined', density: 'compact', color: 'primary', hideDetails: 'auto' } as const;

export const vuetify = createVuetify({
    defaults: {
        VTextField: field,
        VTextarea: field,
        VSelect: field,
        VAutocomplete: field,
        VFileInput: field,
    },
    // Texts stay English by default; the Indonesian messages are there for
    // <v-locale-provider locale="id"> (DatePickerField: month and day names in Indonesian).
    locale: {
        locale: 'en',
        fallback: 'en',
        messages: { en, id },
    },
    icons: {
        defaultSet: 'mdi',
        aliases,
        sets: { mdi },
    },
    theme: {
        defaultTheme: 'light',
        themes: {
            light: {
                colors: {
                    // Same values as --color-primary / --color-secondary in app.css.
                    primary: '#049bd5',
                    secondary: '#1bb379',
                    // Tailwind gray-700: dark text for secondary buttons (e.g. FilterBar Reset).
                    neutral: '#374151',
                },
            },
        },
    },
});
