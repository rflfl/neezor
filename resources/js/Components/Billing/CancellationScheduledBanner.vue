<script setup lang="ts">
import { computed } from 'vue';
import { PhWarningCircle, PhArrowUUpLeft } from '@phosphor-icons/vue';
import { formatDateBR } from '@/lib/format';

const props = defineProps<{
  deadline: string | null;
  reversing: boolean;
}>();

const emit = defineEmits<{
  reverse: [];
}>();

const daysRemaining = computed<number | null>(() => {
  if (!props.deadline) return null;
  const now = new Date();
  const end = new Date(props.deadline);
  const diffMs = end.getTime() - now.getTime();
  if (Number.isNaN(diffMs)) return null;
  return Math.max(0, Math.ceil(diffMs / (1000 * 60 * 60 * 24)));
});

const formattedDeadline = computed<string | null>(() => {
  if (!props.deadline) return null;
  return formatDateBR(props.deadline);
});

function handleReverse() {
  if (props.reversing) return;
  emit('reverse');
}
</script>

<template>
  <div
    v-if="deadline"
    class="rounded-2xl border border-rose-200 dark:border-rose-800 bg-rose-50 dark:bg-rose-900/20 p-4 flex items-start gap-3"
    role="status"
    aria-live="polite"
  >
    <div class="flex-shrink-0 w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-900/40 flex items-center justify-center">
      <PhWarningCircle class="w-5 h-5 text-rose-700 dark:text-rose-300" weight="fill" />
    </div>
    <div class="flex-1 min-w-0">
      <p class="text-sm font-semibold text-rose-800 dark:text-rose-200">
        <template v-if="daysRemaining !== null && daysRemaining > 0">
          Sua assinatura será cancelada em
          <strong>{{ daysRemaining }} {{ daysRemaining === 1 ? 'dia' : 'dias' }}</strong>.
        </template>
        <template v-else>
          Sua assinatura será cancelada hoje.
        </template>
      </p>
      <p v-if="formattedDeadline" class="text-sm text-rose-700 dark:text-rose-300 mt-0.5">
        Após <strong>{{ formattedDeadline }}</strong> seu acesso será bloqueado. Você pode reverter até esta data.
      </p>
    </div>
    <button
      type="button"
      :disabled="reversing"
      class="inline-flex items-center gap-1.5 px-3 py-1.5 text-sm font-medium bg-rose-600 text-white rounded-lg hover:bg-rose-700 transition-colors disabled:opacity-50"
      @click="handleReverse"
    >
      <PhArrowUUpLeft class="w-4 h-4" weight="bold" />
      <span>{{ reversing ? 'Revertendo...' : 'Reverter' }}</span>
    </button>
  </div>
</template>
