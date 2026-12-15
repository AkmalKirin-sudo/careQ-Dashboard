import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';

/** @type {import('tailwindcss').Config} */
export default {
    darkMode: 'class',
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.js',
    ],

    theme: {
        extend: {
            fontFamily: {
                sans: ['"Plus Jakarta Sans"', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // CareQ design-system tokens (DESIGN.md §15.2)
                canvas: 'var(--surface-subtle)',
                brand: {
                    DEFAULT: 'var(--teal-500)',
                    700: 'var(--teal-700)',
                    300: 'var(--teal-300)',
                    50: 'var(--teal-50)',
                },
                ink: {
                    DEFAULT: 'var(--ink-900)',
                    800: 'var(--ink-800)',
                    600: 'var(--slate-600)',
                    500: 'var(--slate-500)',
                    400: 'var(--slate-400)',
                },
                state: {
                    scheduled: { bg: '#E8F4FD', fg: '#1D6FA5', accent: '#4A9EE5' },
                    waiting: { bg: '#E3F8F2', fg: '#0F766E', accent: '#2AB3A6' },
                    engaged: { bg: '#18212D', fg: '#FFFFFF', accent: '#34D399' },
                    completed: { bg: '#F1F5F9', fg: '#475569', accent: '#94A3B8' },
                    missed: { bg: '#FDECEB', fg: '#B91C1C', accent: '#F87171' },
                },
                walkin: {
                    bg: '#EEF2FF',
                    text: '#4338CA',
                },
                hairline: '#E2ECEB',
                // Legacy careq scale kept so untouched pages stay styled
                careq: {
                    50: '#f6f6f6',
                    100: '#c7ffd8',
                    200: '#98ded9',
                    300: '#a9e6e2',
                    400: '#7cc7c1',
                    500: '#5fb3ac',
                    600: '#4a9e97',
                    700: '#2a3189',
                    800: '#1d2482',
                    900: '#161d6f',
                    950: '#101555',
                },
            },
            borderRadius: {
                card: '20px',
                wrap: '24px',
                shell: '32px',
            },
            boxShadow: {
                card: 'var(--shadow-card)',
                float: 'var(--shadow-float)',
                hero: 'var(--shadow-hero)',
                xs: 'var(--shadow-xs)',
            },
        },
    },

    plugins: [forms],
};
