<script setup lang="ts">
import { PhX } from '@phosphor-icons/vue';

defineProps<{
  message: string;
  testId: string;
}>();

const emit = defineEmits<{
  (e: 'dismiss'): void;
}>();
</script>

<template>
  <div
    v-if="message"
    class="p-3 rounded-xl bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-sm text-red-700 dark:text-red-300 flex items-start justify-between gap-2"
    role="alert"
    aria-live="polite"
    :data-testid="testId"
  >
    <span>{{ message }}</span>
    <button
      type="button"
      @click="emit('dismiss')"
      class="p-1 -m-1 text-red-700 dark:text-red-300 hover:text-red-900 dark:hover:text-red-100 transition-colors"
      aria-label="Fechar"
    >
      <PhX class="w-4 h-4" />
    </button>
  </div>
</template>
