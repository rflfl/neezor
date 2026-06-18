<script setup lang="ts">
import { PhWarning } from '@phosphor-icons/vue';
import { formatBRL, formatDateBR, formatTimeBR } from '@/lib/format';
import type { CashRegister } from '@/types/cash-register';

defineProps<{
  register: CashRegister;
  openerName: string;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();
</script>

<template>
  <div class="mx-auto max-w-lg bg-white p-8 dark:bg-zinc-900 rounded-2xl border border-border/50">
    <div class="flex items-start gap-3">
      <div class="flex h-10 w-10 items-center justify-center rounded-full bg-amber-100 dark:bg-amber-900/30 flex-shrink-0">
        <PhWarning class="h-5 w-5 text-amber-600 dark:text-amber-400" weight="fill" />
      </div>
      <div class="min-w-0 flex-1">
        <h3 class="text-lg font-semibold text-text dark:text-white">
          Caixa pendente
        </h3>
        <p class="mt-1 text-sm text-muted">
          O caixa do dia <strong>{{ formatDateBR(register.open_date) }}</strong> às <strong>{{ formatTimeBR(register.open_time) }}</strong> ainda está aberto. Feche-o para abrir um novo caixa.
        </p>
      </div>
    </div>

    <div class="mt-6 grid grid-cols-2 gap-4">
      <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
        <p class="text-xs font-medium uppercase tracking-wider text-muted">Abertura</p>
        <p class="mt-1 text-lg font-bold text-text dark:text-white">{{ formatBRL(register.opening_amount) }}</p>
      </div>
      <div class="rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
        <p class="text-xs font-medium uppercase tracking-wider text-muted">Esperado</p>
        <p class="mt-1 text-lg font-bold text-text dark:text-white">{{ formatBRL(register.expected_amount) }}</p>
      </div>
    </div>

    <div class="mt-4 rounded-xl bg-zinc-50 p-4 dark:bg-zinc-800/50">
      <p class="text-xs font-medium uppercase tracking-wider text-muted">Operador</p>
      <p class="mt-1 text-base font-medium text-text dark:text-white">{{ openerName }}</p>
    </div>

    <button
      class="mt-6 inline-flex w-full items-center justify-center gap-2 rounded-xl bg-red-600 px-6 py-3 text-sm font-semibold text-white transition-colors hover:bg-red-700"
      @click="emit('close')"
    >
      Fechar Caixa
    </button>
  </div>
</template>
