import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                'primary': '#049BD5',
                'secondary': '#1BB379',
                'aergas-navy': '#049BD5',
                'aergas-navy-dark': '#0381B3',
                'aergas-orange': '#1BB379',
                'aergas-orange-dark': '#159665',
                'aergas-light-blue': '#eef8fc',
            },
        },
    },

    plugins: [forms],
};
