<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { PhWarning, PhX } from '@phosphor-icons/vue';
import { applyOpenChange } from '@/composables/useCashRegisterStatus';
import { useApi } from '@/composables/useApi';
import DialogModal from '@/Components/DialogModal.vue';
import InputError from '@/Components/InputError.vue';
import type { CashRegister } from '@/types/cash-register';

const api = useApi();

const staleRegisters = ref<CashRegister[]>([]);
const loading = ref(true);

const showModal = ref(false);
const reason = ref('');
const reasonError = ref('');
const apiError = ref('');
const isSubmitting = ref(false);
const completedCount = ref(0);
const totalCount = ref(0);
const currentController = ref<AbortController | null>(null);

async function fetchStale() {
  loading.value = true;
  try {
    staleRegisters.value = await api.get<CashRegister[]>('/cash-registers/stale');
  } catch {
    staleRegisters.value = [];
  } finally {
    loading.value = false;
  }
}

onMounted(fetchStale);

const hasStale = computed(() => staleRegisters.value.length > 0);

function formatDate(dateStr: string): string {
  return new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(new Date(dateStr + 'T00:00:00'));
}

function formatCurrency(value: number): string {
  return new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
  }).format(value);
}

function openModal() {
  showModal.value = true;
  reason.value = '';
  reasonError.value = '';
  apiError.value = '';
  completedCount.value = 0;
  totalCount.value = staleRegisters.value.length;
}

function closeModal() {
  currentController.value?.abort();
  currentController.value = null;
  showModal.value = false;
  reason.value = '';
  reasonError.value = '';
  apiError.value = '';
  isSubmitting.value = false;
}

function validateReason(): boolean {
  if (reason.value.trim().length < 5) {
    reasonError.value = 'A justificativa deve ter pelo menos 5 caracteres.';
    return false;
  }
  reasonError.value = '';
  return true;
}

async function confirmCloseAll() {
  if (!validateReason()) return;

  isSubmitting.value = true;
  apiError.value = '';

  const controller = new AbortController();
  currentController.value = controller;
  const timeout = setTimeout(() => controller.abort(), 15_000);

  try {
    for (const register of staleRegisters.value) {
      try {
        await api.put(
          `/cash-registers/${register.id}/close-stale`,
          { reason: reason.value.trim() },
          { signal: controller.signal },
        );
        completedCount.value++;
        applyOpenChange({ state: 'closed' });
      } catch (e: any) {
        if (e?.name === 'CanceledError' || e?.code === 'ERR_CANCELED') {
          apiError.value = 'Operação cancelada por timeout.';
        } else if (e?.response?.status === 422) {
          const data = e.response.data;
          if (data?.errors?.reason) {
            reasonError.value = data.errors.reason[0];
          } else if (data?.message) {
            apiError.value = data.message;
          }
        } else if (e?.response?.status === 403) {
          apiError.value = 'Você não tem permissão para fechar este caixa.';
        } else {
          apiError.value = 'Ocorreu um erro ao fechar o caixa. Tente novamente.';
        }
        clearTimeout(timeout);
        isSubmitting.value = false;
        return;
      }
    }

    await fetchStale();
    clearTimeout(timeout);
    isSubmitting.value = false;
    showModal.value = false;
  } finally {
    clearTimeout(timeout);
    currentController.value = null;
  }
}

const progressText = computed(() => {
  if (totalCount.value === 0) return '';
  return `Fechando ${completedCount.value} de ${totalCount.value}…`;
});
</script>

<template>
  <div role="status" aria-live="polite">
    <div
      v-if="hasStale"
      class="flex items-start gap-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      <PhWarning class="mt-0.5 h-5 w-5 flex-shrink-0 text-red-500" weight="fill" />
      <div class="flex-1">
        <p class="font-medium">
          {{ staleRegisters.length === 1 ? '1 caixa antigo encontrado em aberto' : `${staleRegisters.length} caixas antigos encontrados em aberto` }}
        </p>
        <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs text-red-700">
          <li v-for="r in staleRegisters" :key="r.id">
            {{ formatDate(r.open_date) }} às {{ (r.open_time || '--').substring(0, 5) }}
            — Saldo esperado: {{ formatCurrency(r.expected_amount) }}
          </li>
        </ul>
      </div>
      <button
        class="ml-auto mt-0.5 whitespace-nowrap rounded-md bg-red-100 px-3 py-1.5 text-sm font-medium text-red-900 hover:bg-red-200"
        @click="openModal"
      >
        Fechar todos com uma justificativa
      </button>
    </div>
  </div>

  <DialogModal :show="showModal" max-width="md" :closeable="!isSubmitting" @close="closeModal">
    <template #title>
      Fechar caixas antigos em aberto
    </template>
    <template #content>
      <p class="mb-3 text-sm text-gray-600">
        Informe uma justificativa única para fechar os
        {{ staleRegisters.length }} caixas listados acima.
      </p>
      <textarea
        v-model="reason"
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:ring-1 focus:ring-primary"
        rows="3"
        placeholder="Descreva o motivo do fechamento..."
        :maxlength="500"
        :disabled="isSubmitting"
      ></textarea>
      <InputError v-if="reasonError" :message="reasonError" class="mt-1" />
      <p v-if="apiError" class="mt-1 text-sm text-red-600">{{ apiError }}</p>
      <p v-if="isSubmitting" class="mt-2 text-sm text-amber-600 font-medium">
        {{ progressText }}
      </p>
    </template>
    <template #footer>
      <button
        class="rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300"
        @click="closeModal"
      >
        Cancelar
      </button>
      <button
        class="ml-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
        :disabled="isSubmitting"
        @click="confirmCloseAll"
      >
        {{ isSubmitting ? 'Fechando…' : 'Confirmar Fechamento' }}
      </button>
    </template>
  </DialogModal>
</template>
