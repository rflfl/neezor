<script setup lang="ts">
import { ref, computed } from 'vue';
import { useApi } from '@/composables/useApi';
import { applyOpenChange, recordFailure } from '@/composables/useCashRegisterStatus';
import { formatBRL, formatDateBR } from '@/lib/format';
import type { CashRegister } from '@/types/cash-register';
import DialogModal from '@/Components/DialogModal.vue';
import InputError from '@/Components/InputError.vue';

const props = defineProps<{
  register: CashRegister;
  isStale: boolean;
}>();

const emit = defineEmits<{
  (e: 'close'): void;
}>();

const api = useApi();

const closingAmount = ref<number | null>(null);
const closingNote = ref('');
const noteError = ref('');
const apiError = ref('');
const isSubmitting = ref(false);
const controller = ref<AbortController | null>(null);

const noteLabel = computed(() =>
  props.isStale ? 'Justificativa (obrigatória)' : 'Observações (opcional)',
);

async function submit() {
  if (props.isStale && closingNote.value.trim().length < 5) {
    noteError.value = 'A justificativa deve ter pelo menos 5 caracteres.';
    return;
  }

  isSubmitting.value = true;
  apiError.value = '';
  noteError.value = '';

  controller.value = new AbortController();
  const timeout = setTimeout(() => controller.value?.abort(), 15_000);

  try {
    await api.put(
      `/cash-registers/${props.register.id}`,
      {
        closing_amount: closingAmount.value,
        closing_note: closingNote.value.trim() || null,
      },
      { signal: controller.value.signal },
    );
    clearTimeout(timeout);
    applyOpenChange({ state: 'closed' });
    emit('close');
  } catch (e: any) {
    clearTimeout(timeout);
    if (e?.response?.status === 422) {
      const data = e.response.data;
      if (data?.cash_register_state) {
        recordFailure(data.cash_register_state);
      }
      if (data?.errors?.closing_note) {
        noteError.value = data.errors.closing_note[0];
      } else if (data?.message) {
        apiError.value = data.message;
      }
    } else if (e?.response?.status === 403) {
      apiError.value = 'Você não tem permissão para fechar este caixa.';
    } else {
      apiError.value = 'Ocorreu um erro ao fechar o caixa. Tente novamente.';
    }
  } finally {
    controller.value = null;
    isSubmitting.value = false;
  }
}

function cancel() {
  controller.value?.abort();
  emit('close');
}
</script>

<template>
  <DialogModal :show="true" max-width="md" :closeable="!isSubmitting" @close="cancel">
    <template #title>
      Fechar Caixa
    </template>
    <template #content>
      <p
        v-if="isStale"
        class="mb-3 rounded-md bg-amber-50 p-2 text-sm text-amber-800"
      >
        Caixa de {{ formatDateBR(register.open_date, { withYear: false }) }} — justificativa obrigatória.
      </p>
      <p class="mb-3 text-sm text-gray-600">
        Saldo esperado: <strong>{{ formatBRL(register.expected_amount) }}</strong>
      </p>
      <label class="block text-sm font-medium text-gray-700 mb-1">
        Valor Contado (R$)
      </label>
      <input
        v-model.number="closingAmount"
        type="number"
        step="0.01"
        min="0"
        required
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:ring-1 focus:ring-primary"
        :disabled="isSubmitting"
      />
      <label class="mt-3 block text-sm font-medium text-gray-700 mb-1">
        {{ noteLabel }}
      </label>
      <textarea
        v-model="closingNote"
        rows="3"
        :maxlength="500"
        :placeholder="isStale ? 'Descreva o motivo do fechamento...' : 'Observações (opcional)'"
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:ring-1 focus:ring-primary"
        :disabled="isSubmitting"
      />
      <InputError v-if="noteError" :message="noteError" class="mt-1" />
      <p v-if="apiError" class="mt-1 text-sm text-red-600">{{ apiError }}</p>
    </template>
    <template #footer>
      <button
        class="rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300"
        :disabled="isSubmitting"
        @click="cancel"
      >
        Cancelar
      </button>
      <button
        class="ml-3 rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
        :disabled="isSubmitting"
        @click="submit"
      >
        {{ isSubmitting ? 'Fechando…' : 'Confirmar Fechamento' }}
      </button>
    </template>
  </DialogModal>
</template>
