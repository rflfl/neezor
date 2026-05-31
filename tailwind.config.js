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
                primary: {
                    DEFAULT: '#0D6772',
                    50: '#E6F3F4',
                    100: '#CCE7E9',
                    200: '#99CFD3',
                    300: '#66B7BD',
                    400: '#339FA7',
                    500: '#0D6772',
                    600: '#0A525C',
                    700: '#083D45',
                    800: '#05282E',
                    900: '#031418',
                },
                gold: {
                    DEFAULT: '#D0B26A',
                    50: '#F6F0E2',
                    100: '#EDE1C4',
                    200: '#E4D2A7',
                    300: '#E0C990',
                    400: '#D7BE6E',
                    500: '#D0B26A',
                    600: '#B8983E',
                    700: '#8E7330',
                    800: '#644E22',
                    900: '#3A2914',
                },
                coral: {
                    DEFAULT: '#E86B6B',
                    50: '#FDF0F0',
                    100: '#FBD1D1',
                    200: '#F5A5A5',
                    300: '#EF7A7A',
                    400: '#E86B6B',
                    500: '#D45353',
                    600: '#B53F3F',
                    700: '#8E3131',
                    800: '#672222',
                    900: '#3F1414',
                },
                teal: {
                    DEFAULT: '#2DD4BF',
                    50: '#EDFBF7',
                    100: '#D5F5ED',
                    200: '#ABEBD9',
                    300: '#80E1C5',
                    400: '#2DD4BF',
                    500: '#26B8A0',
                    600: '#1E9080',
                    700: '#166860',
                    800: '#0E4040',
                    900: '#061820',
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