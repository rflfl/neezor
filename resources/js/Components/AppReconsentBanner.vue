<script setup lang="ts">
import { ref, computed } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import { PhWarning, PhX, PhCheck } from '@phosphor-icons/vue';

const props = defineProps<{
  needs_reconsent: boolean;
  reconsent_deadline: string | null;
}>();

const showBanner = computed(() => props.needs_reconsent);

const isExpired = computed(() => {
  if (!props.reconsent_deadline) return false;
  return new Date() > new Date(props.reconsent_deadline);
});

const isBlocking = computed(() => showBanner.value && isExpired.value);

const isSubmitting = ref(false);
const showError = ref(false);
const showSuccess = ref(false);

async function acceptTerms() {
  isSubmitting.value = true;
  showError.value = false;
  showSuccess.value = false;

  try {
    await router.post('/api/consent/reconsent', {}, {
      onSuccess: () => {
        showSuccess.value = true;
        setTimeout(() => {
          router.reload();
        }, 1000);
      },
      onError: () => {
        showError.value = true;
        isSubmitting.value = false;
      },
    });
  } catch {
    showError.value = true;
    isSubmitting.value = false;
  }
}

function dismissBanner() {
  showBanner.value = false;
}
</script>

<template>
  <div v-if="showBanner" class="relative">
    <!-- Grace period banner -->
    <div
      v-if="!isBlocking"
      class="fixed top-0 left-0 right-0 z-[100] bg-amber-500/95 backdrop-blur-sm border-b border-amber-600/30 shadow-lg"
    >
      <div class="max-w-7xl mx-auto px-4 py-3 flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
          <PhWarning class="w-5 h-5 text-amber-900 flex-shrink-0" weight="fill" />
          <p class="text-sm text-amber-900 font-medium">
            Atualizamos nossos Termos de Uso e Política de Privacidade.
            <a
              :href="route('terms.show')"
              target="_blank"
              class="underline font-semibold hover:text-amber-950"
            >
              Revisar mudanças
            </a>
          </p>
        </div>
        <div class="flex items-center gap-3">
          <button
            @click="acceptTerms"
            :disabled="isSubmitting"
            class="inline-flex items-center gap-2 px-4 py-1.5 text-sm font-semibold text-amber-900 bg-white rounded-lg hover:bg-amber-50 transition-colors disabled:opacity-50"
          >
            <PhCheck v-if="showSuccess" class="w-4 h-4" weight="bold" />
            {{ showSuccess ? 'Aceito!' : 'Aceitar' }}
          </button>
          <button
            @click="dismissBanner"
            class="p-1 text-amber-900/70 hover:text-amber-900 transition-colors"
          >
            <PhX class="w-4 h-4" />
          </button>
        </div>
      </div>
      <div v-if="showError" class="px-4 pb-3 text-sm text-red-800">
        Ops! Algo deu errado. Tente novamente.
      </div>
    </div>

    <!-- Blocking overlay -->
    <div
      v-if="isBlocking"
      class="fixed inset-0 z-[200] bg-slate-950/95 backdrop-blur-xl flex items-center justify-center p-6"
    >
      <div class="max-w-lg w-full bg-slate-900 border border-white/10 rounded-2xl p-8 text-center shadow-2xl">
        <div class="w-16 h-16 rounded-full bg-amber-500/20 flex items-center justify-center mx-auto mb-6">
          <PhWarning class="w-8 h-8 text-amber-400" weight="fill" />
        </div>
        <h2 class="text-2xl font-bold text-white mb-3">
          Termos atualizados
        </h2>
        <p class="text-slate-400 mb-6 leading-relaxed">
          Nossos Termos de Uso e Política de Privacidade foram atualizados.
          Você precisa aceitar os novos termos para continuar usando o Neezor.
        </p>
        <div class="flex flex-col sm:flex-row items-center justify-center gap-3 mb-8">
          <a
            :href="route('terms.show')"
            target="_blank"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-slate-300 rounded-xl border border-white/10 hover:bg-white/5 transition-colors"
          >
            Revisar Termos
          </a>
          <a
            :href="route('policy.show')"
            target="_blank"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-slate-300 rounded-xl border border-white/10 hover:bg-white/5 transition-colors"
          >
            Ver Política de Privacidade
          </a>
        </div>
        <button
          @click="acceptTerms"
          :disabled="isSubmitting"
          class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-8 py-3 text-base font-semibold text-white rounded-xl bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-lg shadow-primary-500/25 disabled:opacity-50"
        >
          <PhCheck v-if="showSuccess" class="w-5 h-5" weight="bold" />
          {{ showSuccess ? 'Termos aceitos!' : 'Aceitar Termos' }}
        </button>
        <div v-if="showError" class="mt-4 text-sm text-red-400">
          Ops! Algo deu errado. Tente novamente.
        </div>
      </div>
    </div>
  </div>
</template>