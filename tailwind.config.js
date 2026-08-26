import defaultTheme from 'tailwindcss/defaultTheme';
import forms from '@tailwindcss/forms';
import typography from '@tailwindcss/typography';

/** @type {import('tailwindcss').Config} */
export default {
    content: [
        './vendor/laravel/framework/src/Illuminate/Pagination/resources/views/*.blade.php',
        './vendor/laravel/jetstream/**/*.blade.php',
        './storage/framework/views/*.php',
        './resources/views/**/*.blade.php',
        './resources/js/**/*.vue',
    ],

    darkMode: 'class',

    theme: {
        extend: {
            fontFamily: {
                sans: ['Inter Tight', 'Inter', ...defaultTheme.fontFamily.sans],
            },
            colors: {
                // Brand palette (landing page rebrand, see docs/technical/LANDING_REBRAND.md).
                // Anchor hex values are the real colors shipped in Welcome.vue's <style scoped>
                // block; the 50-900 scale for each is HSL-lightness-interpolated between those
                // anchors (script in .specs/features/dashboard-rebrand/tasks.md, T01) — not
                // hand-picked. `coral` and the old `rebrand.*` placeholder namespace are retired.
                primary: {
                    DEFAULT: '#40937F',
                    50: '#EAF3F4',
                    100: '#E3EDE9',
                    200: '#BAD7CC',
                    300: '#8EC3B2',
                    400: '#60B29B',
                    500: '#40937F',
                    600: '#2A6B5D',
                    700: '#163F38',
                    800: '#123832',
                    900: '#0C2622',
                },
                gold: {
                    DEFAULT: '#D9A441',
                    50: '#F6E7B8',
                    100: '#F4E1AA',
                    200: '#EED48F',
                    300: '#E8C574',
                    400: '#E1B55A',
                    500: '#D9A441',
                    600: '#D1982E',
                    700: '#B8862C',
                    800: '#A07529',
                    900: '#886426',
                },
                teal: {
                    DEFAULT: '#2F8F78',
                    50: '#E6F3F0',
                    100: '#D0E9E4',
                    200: '#A3D8CB',
                    300: '#73C8B4',
                    400: '#43BA9E',
                    500: '#2F8F78',
                    600: '#238779',
                    700: '#187E79',
                    800: '#0F6E73',
                    900: '#085866',
                },
                secondary: '#F3F0EC',
                accent: '#D19900',
                success: '#437A22',
                warning: '#964219',
                danger: '#A12C7B',
                surface: '#F9F8F5',
                text: '#28251D',
                muted: '#7A7974',
                border: '#D4D1CA',
            },
            animation: {
                'fade-in': 'fadeIn 0.5s ease-out',
                'slide-up': 'slideUp 0.5s ease-out',
                'slide-in-left': 'slideInLeft 0.5s ease-out',
                'slide-in-right': 'slideInRight 0.5s ease-out',
                'scale-in': 'scaleIn 0.3s ease-out',
                'pulse-slow': 'pulse 3s cubic-bezier(0.4, 0, 0.6, 1) infinite',
            },
            keyframes: {
                fadeIn: {
                    '0%': { opacity: '0' },
                    '100%': { opacity: '1' },
                },
                slideUp: {
                    '0%': { opacity: '0', transform: 'translateY(20px)' },
                    '100%': { opacity: '1', transform: 'translateY(0)' },
                },
                slideInLeft: {
                    '0%': { opacity: '0', transform: 'translateX(-20px)' },
                    '100%': { opacity: '1', transform: 'translateX(0)' },
                },
                slideInRight: {
                    '0%': { opacity: '0', transform: 'translateX(20px)' },
                    '100%': { opacity: '1', transform: 'translateX(0)' },
                },
                scaleIn: {
                    '0%': { opacity: '0', transform: 'scale(0.95)' },
                    '100%': { opacity: '1', transform: 'scale(1)' },
                },
            },
        },
    },

    plugins: [forms, typography],
};