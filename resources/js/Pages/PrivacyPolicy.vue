<script setup>
import { Head } from '@inertiajs/vue3';
import AuthenticationCardLogo from '@/Components/AuthenticationCardLogo.vue';
import { useCookieConsent } from '@/composables/useCookieConsent';

defineProps({
    policy: String,
});

const { openPreferences } = useCookieConsent();
</script>

<template>
    <Head title="Privacy Policy" />

    <div class="font-sans text-gray-900 dark:text-white antialiased">
        <div class="pt-4 bg-gray-100 dark:bg-zinc-950">
            <div class="min-h-screen flex flex-col items-center pt-6 sm:pt-0">
                <div>
                    <AuthenticationCardLogo />
                </div>

                <div class="w-full sm:max-w-2xl mt-6 p-6 bg-white dark:bg-zinc-900 shadow-md overflow-hidden sm:rounded-lg prose dark:prose-invert" v-html="policy" />

                <button
                    type="button"
                    @click="openPreferences"
                    class="mt-4 mb-6 text-sm text-primary dark:text-primary-200 underline hover:text-primary-400"
                >
                    Gerenciar preferências de cookies
                </button>
            </div>
        </div>
    </div>
</template>
