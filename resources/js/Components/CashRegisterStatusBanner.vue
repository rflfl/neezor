<script setup lang="ts">
import { ref, computed } from 'vue';
import { PhCheckCircle, PhXCircle, PhWarning } from '@phosphor-icons/vue';
import { useCashRegisterStatus } from '@/composables/useCashRegisterStatus';
import CloseCashRegisterModal from '@/Components/CashRegister/CloseCashRegisterModal.vue';
import { formatDateBR, formatTimeBR } from '@/lib/format';

const { state } = useCashRegisterStatus();

const openBanner = computed(() => state.value.state === 'open');
const closedBanner = computed(() => state.value.state === 'closed');
const staleBanner = computed(() => state.value.state === 'stale');

const staleLabel = computed(() => {
  if (state.value.state !== 'stale') return '';
  const r = state.value.register;
  const date = formatDateBR(`${r.open_date}T${r.open_time || '00:00:00'}`);
  const time = formatTimeBR(r.open_time);
  return `Existe um caixa em aberto de ${date} às ${time}. Feche-o para iniciar um novo dia.`;
});

const showModal = ref(false);

function openCloseModal() {
  showModal.value = true;
}

function handleModalClose() {
  showModal.value = false;
}
</script>

<template>
  <div role="status" aria-live="polite">
    <div
      v-if="openBanner"
      class="flex items-center gap-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
    >
      <PhCheckCircle class="h-5 w-5 flex-shrink-0 text-green-500" weight="fill" />
      <span>Caixa aberto. Transações serão vinculadas automaticamente.</span>
    </div>

    <div
      v-if="closedBanner"
      class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm text-zinc-800"
    >
      <PhXCircle class="h-5 w-5 flex-shrink-0 text-zinc-400" weight="fill" />
      <span>Caixa fechado. Abra o caixa para registrar pagamentos.</span>
      <a
        :href="route('cash-register')"
        class="ml-auto whitespace-nowrap font-medium text-zinc-600 underline hover:text-zinc-900"
      >
        Ir para o caixa
      </a>
    </div>

    <div
      v-if="staleBanner"
      class="flex items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
    >
      <PhWarning class="h-5 w-5 flex-shrink-0 text-amber-500" weight="fill" />
      <span class="flex-1">{{ staleLabel }}</span>
      <button
        class="ml-auto whitespace-nowrap rounded-md bg-amber-100 px-3 py-1.5 text-sm font-medium text-amber-900 hover:bg-amber-200"
        @click="openCloseModal"
      >
        Fechar Caixa
      </button>
    </div>
  </div>

  <CloseCashRegisterModal
    v-if="showModal && state.value.state === 'stale'"
    :register="state.value.register"
    :is-stale="true"
    @close="handleModalClose"
  />
</template>
