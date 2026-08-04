<script setup lang="ts">
import { useCookieConsent } from '@/composables/useCookieConsent';
import { PhCookie } from '@phosphor-icons/vue';

const { showBanner, accept, reject } = useCookieConsent();
</script>

<template>
  <div
    v-if="showBanner"
    class="fixed bottom-0 left-0 right-0 z-[100] bg-white dark:bg-zinc-900 border-t border-border/50 shadow-lg"
  >
    <div class="max-w-7xl mx-auto px-4 py-4 flex flex-col sm:flex-row items-center gap-4">
      <div class="flex items-start gap-3 flex-1">
        <PhCookie class="w-5 h-5 text-primary flex-shrink-0 mt-0.5" weight="fill" />
        <p class="text-sm text-text dark:text-white/90 leading-relaxed">
          Usamos cookies para melhorar sua experiência e entender como a Plataforma é utilizada, conforme nossa
          <a :href="route('policy.show')" target="_blank" class="underline font-medium text-primary hover:text-primary-400">
            Política de Privacidade
          </a>.
        </p>
      </div>
      <div class="flex items-center gap-3 flex-shrink-0">
        <button
          @click="reject"
          class="px-4 py-2 text-sm font-medium text-muted rounded-xl border border-border/50 hover:bg-surface hover:text-text transition-colors"
        >
          Recusar
        </button>
        <button
          @click="accept"
          class="px-5 py-2 text-sm font-semibold text-white rounded-xl bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-lg shadow-primary-500/25"
        >
          Aceitar
        </button>
      </div>
    </div>
  </div>
</template>
