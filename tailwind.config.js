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
                sans: ['Figtree', ...defaultTheme.fontFamily.sans],
            },
            colors: {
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
        },
    },

    plugins: [forms],
};
