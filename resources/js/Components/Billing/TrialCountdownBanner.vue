<script setup lang="ts">
import { computed } from 'vue';
import { PhClockClockwise, PhCheckCircle } from '@phosphor-icons/vue';
import { formatDateBR } from '@/lib/format';

const props = defineProps<{
  trialEndsAt: string | null;
}>();

const daysRemaining = computed<number | null>(() => {
  if (!props.trialEndsAt) return null;
  const now = new Date();
  const end = new Date(props.trialEndsAt);
  const diffMs = end.getTime() - now.getTime();
  if (Number.isNaN(diffMs)) return null;
  return Math.max(0, Math.ceil(diffMs / (1000 * 60 * 60 * 24)));
});

const formattedEnd = computed<string | null>(() => {
  if (!props.trialEndsAt) return null;
  return formatDateBR(props.trialEndsAt);
});
</script>

<template>
  <div
    v-if="trialEndsAt"
    class="rounded-2xl border border-emerald-200 dark:border-emerald-800 bg-emerald-50 dark:bg-emerald-900/20 p-4 flex items-start gap-3"
    role="status"
    aria-live="polite"
  >
    <div class="flex-shrink-0 w-9 h-9 rounded-xl bg-emerald-100 dark:bg-emerald-900/40 flex items-center justify-center">
      <PhClockClockwise class="w-5 h-5 text-emerald-700 dark:text-emerald-300" weight="fill" />
    </div>
    <div class="flex-1 min-w-0">
      <p class="text-sm font-semibold text-emerald-800 dark:text-emerald-200">
        <template v-if="daysRemaining !== null && daysRemaining > 0">
          Seu trial termina em
          <strong>{{ daysRemaining }} {{ daysRemaining === 1 ? 'dia' : 'dias' }}</strong>.
        </template>
        <template v-else>
          Seu trial termina hoje.
        </template>
      </p>
      <p v-if="formattedEnd" class="text-sm text-emerald-700 dark:text-emerald-300 mt-0.5">
        Escolha um plano para continuar usando o Neezor após
        <strong>{{ formattedEnd }}</strong>.
      </p>
    </div>
    <PhCheckCircle class="w-5 h-5 text-emerald-500 flex-shrink-0" weight="fill" />
  </div>
</template>
