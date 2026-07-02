<script setup lang="ts">
import { computed } from 'vue';

const props = defineProps<{
  label: string;
  used: number;
  cap: number | null;
}>();

const percentage = computed<number>(() => {
  if (props.cap === null || props.cap === 0) return 0;
  if (props.cap <= 0) return 0;
  return Math.min(100, Math.round((props.used / props.cap) * 100));
});

const color = computed<'green' | 'yellow' | 'red' | 'gray'>(() => {
  if (props.cap === null || props.cap === 0) return 'gray';
  if (percentage.value >= 100) return 'red';
  if (percentage.value >= 80) return 'yellow';
  return 'green';
});

const trackClass = computed<string>(() => {
  switch (color.value) {
    case 'green':
      return 'bg-emerald-100 dark:bg-emerald-900/20';
    case 'yellow':
      return 'bg-amber-100 dark:bg-amber-900/20';
    case 'red':
      return 'bg-rose-100 dark:bg-rose-900/20';
    default:
      return 'bg-zinc-100 dark:bg-zinc-800';
  }
});

const fillClass = computed<string>(() => {
  switch (color.value) {
    case 'green':
      return 'bg-emerald-500';
    case 'yellow':
      return 'bg-amber-500';
    case 'red':
      return 'bg-rose-500';
    default:
      return 'bg-zinc-300';
  }
});

const display = computed<string>(() => {
  if (props.cap === null || props.cap === 0) {
    return `${props.used.toLocaleString('pt-BR')} / ∞`;
  }
  return `${props.used.toLocaleString('pt-BR')} / ${props.cap.toLocaleString('pt-BR')}`;
});
</script>

<template>
  <div>
    <div class="flex items-center justify-between mb-1.5">
      <span class="text-sm font-medium text-text dark:text-zinc-200">{{ label }}</span>
      <span class="text-sm tabular-nums text-muted">{{ display }}</span>
    </div>
    <div
      role="progressbar"
      :aria-valuenow="used"
      :aria-valuemin="0"
      :aria-valuemax="cap ?? 0"
      :aria-label="`${label} usados`"
      :class="['h-2 w-full rounded-full overflow-hidden', trackClass]"
    >
      <div
        :class="['h-full rounded-full transition-all', fillClass]"
        :style="{ width: cap === null || cap === 0 ? '6%' : `${percentage}%` }"
      />
    </div>
    <p class="sr-only">{{ label }}: {{ used }} de {{ cap ?? 'ilimitado' }}</p>
  </div>
</template>
