<script setup lang="ts">
import { ref } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AppLayout from '@/layouts/AppLayout.vue';
import AppReconsentBanner from '@/components/AppReconsentBanner.vue';
import { PhWarning, PhCheck } from '@phosphor-icons/vue';

const page = usePage<{
  auth: {
    user: {
      needs_reconsent: boolean;
      reconsent_deadline: string | null;
    };
  };
}>();

const isSubmitting = ref(false);
const showSuccess = ref(false);
const showError = ref(false);

async function acceptTerms() {
  isSubmitting.value = true;
  showError.value = false;
  showSuccess.value = false;

  try {
    await router.post('/api/consent/reconsent', {}, {
      onSuccess: () => {
        showSuccess.value = true;
        setTimeout(() => {
          router.visit('/dashboard');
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
</script>

<template>
  <AppLayout title="Consentimento Necessário">
    <AppReconsentBanner
      :needs_reconsent="page.props.auth.user?.needs_reconsent ?? true"
      :reconsent_deadline="page.props.auth.user?.reconsent_deadline ?? null"
    />

    <div class="max-w-2xl mx-auto">
      <div class="bg-white dark:bg-zinc-900 border border-border/50 rounded-2xl p-8 text-center shadow-sm">
        <div class="w-16 h-16 rounded-full bg-amber-500/20 flex items-center justify-center mx-auto mb-6">
          <PhWarning class="w-8 h-8 text-amber-400" weight="fill" />
        </div>
        <h1 class="text-2xl font-bold text-text dark:text-white mb-3">
          Termos atualizados
        </h1>
        <p class="text-muted leading-relaxed mb-8">
          Nossos Termos de Uso e Política de Privacidade foram atualizados.
          Você precisa aceitar os novos termos para continuar usando o Neezor.
        </p>
        <div class="flex flex-col sm:flex-row items-center justify-center gap-3 mb-8">
          <a
            :href="route('terms.show')"
            target="_blank"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-muted rounded-xl border border-border/50 hover:bg-surface hover:text-text transition-colors"
          >
            Revisar Termos de Uso
          </a>
          <a
            :href="route('policy.show')"
            target="_blank"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-muted rounded-xl border border-border/50 hover:bg-surface hover:text-text transition-colors"
          >
            Ver Política de Privacidade
          </a>
        </div>
        <button
          @click="acceptTerms"
          :disabled="isSubmitting"
          class="inline-flex items-center justify-center gap-2 px-8 py-3 text-base font-semibold text-white rounded-xl bg-gradient-to-r from-primary to-coral hover:from-primary-400 hover:to-coral-400 transition-all shadow-lg shadow-primary-500/25 disabled:opacity-50"
        >
          <PhCheck v-if="showSuccess" class="w-5 h-5" weight="bold" />
          {{ showSuccess ? 'Termos aceitos!' : 'Aceitar Termos e Continuar' }}
        </button>
        <div v-if="showError" class="mt-4 text-sm text-danger">
          Ops! Algo deu errado. Tente novamente.
        </div>
      </div>
    </div>
  </AppLayout>
</template>