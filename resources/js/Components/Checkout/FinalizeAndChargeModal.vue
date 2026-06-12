<script setup lang="ts">
import { ref, reactive, computed, watch, onMounted, onUnmounted, nextTick } from 'vue';
import {
  PhX,
  PhCurrencyDollar,
  PhWarningCircle,
  PhCheckCircle,
  PhUser,
  PhScissors,
  PhCalendarBlank,
  PhCreditCard,
} from '@phosphor-icons/vue';
import { useApi } from '@/composables/useApi';
import { refresh, recordFailure } from '@/composables/useCashRegisterStatus';
import type { CashRegisterState } from '@/types/cash-register';

interface Appointment {
  id: number;
  customer_id: number;
  professional_id: number;
  service_id: number;
  appointment_date: string;
  service_price: number | string;
  professional_percentage: number | string;
  customer?: { id: number; name: string };
  professional?: { id: number; name: string };
  service?: { id: number; name: string };
}

interface Service {
  id: number;
  name: string;
  price: number | string;
  professional_percentage: number | string;
}

interface Professional {
  id: number;
  name: string;
}

interface Customer {
  id: number;
  name: string;
}

interface DailyServiceEntry {
  id: number;
  appointment_id: number | null;
  customer_id: number;
  professional_id: number;
  service_id: number;
  gross_amount: number | string;
  professional_amount: number | string;
  salon_amount: number | string;
  payment_status: 'paid' | 'pending';
  payment_method: string | null;
  customer?: { id: number; name: string };
  service?: { id: number; name: string };
}

const props = defineProps<{
  appointment: Appointment;
  services: Service[];
  professionals: Professional[];
  customers: Customer[];
  cashRegisterState: CashRegisterState;
}>();

const emit = defineEmits<{
  saved: [entry: DailyServiceEntry];
  close: [];
}>();

const api = useApi();

const form = reactive({
  service_id: props.appointment.service_id as number,
  gross_amount: Number(props.appointment.service_price) as number,
  professional_percentage: Number(props.appointment.professional_percentage) as number,
  payment_status: 'paid' as 'paid' | 'pending',
  payment_method: 'pix' as 'cash' | 'pix' | 'card' | 'mixed',
  notes: '',
});

const errors = ref<Record<string, string[]>>({});
const loading = ref(false);
const savedEntry = ref<DailyServiceEntry | null>(null);
const savingAsPending = ref(false);
const firstFieldRef = ref<HTMLSelectElement | null>(null);

const paymentMethodLabels: Record<string, string> = {
  cash: 'Dinheiro',
  pix: 'PIX',
  card: 'Cartão',
  mixed: 'Misto',
};

function formatCurrency(value: number | string): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value));
}

const professionalAmount = computed(() => {
  return Math.round(form.gross_amount * form.professional_percentage) / 100;
});

const salonAmount = computed(() => {
  return Math.round((form.gross_amount - professionalAmount.value) * 100) / 100;
});

const isPaidBlockedByCash = computed(() => {
  return form.payment_status === 'paid' && props.cashRegisterState.state !== 'open';
});

const canSubmit = computed(() => {
  return !loading.value && !isPaidBlockedByCash.value && form.gross_amount > 0;
});

function recalculateFromService(serviceId: number) {
  const service = props.services.find((s) => s.id === serviceId);
  if (!service) {
    return;
  }
  form.gross_amount = Number(service.price);
  form.professional_percentage = Number(service.professional_percentage);
}

watch(
  () => form.service_id,
  (newId) => {
    if (newId) {
      recalculateFromService(newId);
    }
  },
);

function handleKeydown(e: KeyboardEvent) {
  if (e.key === 'Escape') {
    e.preventDefault();
    emit('close');
  }
}

onMounted(async () => {
  document.addEventListener('keydown', handleKeydown);
  try {
    await refresh();
  } catch {
    // fallback: keeps existing state if refresh fails
  }
  nextTick(() => {
    firstFieldRef.value?.focus();
  });
});

onUnmounted(() => {
  document.removeEventListener('keydown', handleKeydown);
});

function openCashRegister() {
  window.open('/caixa', '_blank');
}

function saveAsPending() {
  form.payment_status = 'pending';
  savingAsPending.value = true;
  submit();
}

async function submit() {
  loading.value = true;
  errors.value = {};
  try {
    const payload = {
      appointment_id: props.appointment.id,
      customer_id: props.appointment.customer_id,
      professional_id: props.appointment.professional_id,
      service_id: form.service_id,
      service_date: props.appointment.appointment_date,
      gross_amount: form.gross_amount,
      professional_percentage: form.professional_percentage,
      payment_status: form.payment_status,
      payment_method: form.payment_method,
      notes: form.notes || null,
    };

    const entry = await api.post<DailyServiceEntry>('/daily-service-entries', payload);
    savedEntry.value = entry;
    savingAsPending.value = false;
    emit('saved', entry);
  } catch (e: any) {
    savingAsPending.value = false;
    if (e?.response?.data?.errors) {
      const errs = { ...e.response.data.errors };
      if (errs.appointment_id) {
        errs._global = errs.appointment_id;
        delete errs.appointment_id;
      }
      errors.value = errs;
    } else if (e?.response?.data?.message) {
      errors.value = { _global: [e.response.data.message] };
    } else {
      errors.value = { _global: ['Não foi possível registrar o lançamento. Tente novamente.'] };
    }
    if (e?.response?.data?.cash_register_state) {
      recordFailure(e.response.data.cash_register_state);
    }
  } finally {
    loading.value = false;
  }
}

function handleClose() {
  emit('close');
}
</script>

<template>
  <div
    v-if="!savedEntry"
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="finalize-charge-title"
  >
    <div class="absolute inset-0 bg-black/50" @click="handleClose"></div>
    <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between mb-6">
        <h3 id="finalize-charge-title" class="text-xl font-semibold text-text dark:text-white flex items-center gap-2">
          <PhCurrencyDollar class="w-6 h-6 text-teal-600" />
          Finalizar e Cobrar
        </h3>
        <button @click="handleClose" class="p-2 text-muted hover:text-text" aria-label="Fechar">
          <PhX class="w-5 h-5" />
        </button>
      </div>

      <div
        v-if="isPaidBlockedByCash"
        class="mb-4 p-3 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-xl"
      >
        <div class="flex items-start gap-2">
          <PhWarningCircle class="w-5 h-5 text-yellow-600 flex-shrink-0 mt-0.5" />
          <div class="flex-1">
            <p class="text-sm text-yellow-800 dark:text-yellow-200">
              Para registrar como Pago, é necessário abrir o caixa.
            </p>
            <div class="flex flex-wrap gap-2 mt-2">
              <button
                type="button"
                @click="openCashRegister"
                class="text-xs px-3 py-1.5 bg-yellow-600 text-white rounded-lg hover:bg-yellow-700 transition-colors"
              >
                Abrir Caixa
              </button>
              <button
                type="button"
                @click="saveAsPending"
                :disabled="loading"
                class="text-xs px-3 py-1.5 border border-yellow-600 text-yellow-700 dark:text-yellow-300 rounded-lg hover:bg-yellow-100 dark:hover:bg-yellow-900/30 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                Salvar como Pendente
              </button>
            </div>
          </div>
        </div>
      </div>

      <form @submit.prevent="submit" class="space-y-4">
        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">
            <span class="flex items-center gap-1">
              <PhUser class="w-4 h-4 text-muted" />
              Cliente
            </span>
          </label>
          <input
            type="text"
            :value="props.appointment.customer?.name || ''"
            disabled
            class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl text-muted"
          />
        </div>

        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">
            <span class="flex items-center gap-1">
              <PhUser class="w-4 h-4 text-muted" />
              Profissional
            </span>
          </label>
          <input
            type="text"
            :value="props.appointment.professional?.name || ''"
            disabled
            class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl text-muted"
          />
        </div>

        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">
            <span class="flex items-center gap-1">
              <PhScissors class="w-4 h-4 text-muted" />
              Serviço *
            </span>
          </label>
          <select
            ref="firstFieldRef"
            v-model="form.service_id"
            required
            class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
          >
            <option v-for="s in props.services" :key="s.id" :value="s.id">
              {{ s.name }} - {{ formatCurrency(s.price) }}
            </option>
          </select>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">
              <span class="flex items-center gap-1">
                <PhCalendarBlank class="w-4 h-4 text-muted" />
                Data
              </span>
            </label>
            <input
              type="date"
              :value="props.appointment.appointment_date"
              disabled
              class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl text-muted"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">
              Valor (R$) *
            </label>
            <input
              v-model.number="form.gross_amount"
              type="number"
              step="0.01"
              min="0"
              required
              class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
            />
          </div>
        </div>

        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">
            % Comissão Profissional *
          </label>
          <input
            v-model.number="form.professional_percentage"
            type="number"
            step="0.01"
            min="0"
            max="100"
            required
            class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
          />
        </div>

        <div class="grid grid-cols-2 gap-4 p-3 bg-secondary/20 dark:bg-zinc-800/50 rounded-xl">
          <div>
            <p class="text-xs text-muted">Parte Profissional</p>
            <p class="text-sm font-semibold text-text dark:text-white">{{ formatCurrency(professionalAmount) }}</p>
          </div>
          <div>
            <p class="text-xs text-muted">Parte Salão</p>
            <p class="text-sm font-semibold text-text dark:text-white">{{ formatCurrency(salonAmount) }}</p>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">
              Status Pagamento *
            </label>
            <select
              v-model="form.payment_status"
              required
              class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
            >
              <option value="pending">Pendente</option>
              <option value="paid">Pago</option>
            </select>
          </div>
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">
              <span class="flex items-center gap-1">
                <PhCreditCard class="w-4 h-4 text-muted" />
                Forma de Pagamento
              </span>
            </label>
            <select
              v-model="form.payment_method"
              class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
            >
              <option value="cash">Dinheiro</option>
              <option value="pix">PIX</option>
              <option value="card">Cartão</option>
              <option value="mixed">Misto</option>
            </select>
          </div>
        </div>

        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">
            Observações
          </label>
          <textarea
            v-model="form.notes"
            rows="2"
            class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
          ></textarea>
        </div>

        <div v-if="Object.keys(errors).length" class="text-sm text-red-600 space-y-1">
          <p v-for="(error, key) in errors" :key="key">
            {{ Array.isArray(error) ? error[0] : error }}
          </p>
        </div>

        <div class="flex justify-end gap-3 pt-4">
          <button
            type="button"
            @click="handleClose"
            class="px-4 py-2 text-muted hover:text-text transition-colors"
          >
            Cancelar
          </button>
          <button
            type="submit"
            :disabled="!canSubmit"
            class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            {{ loading ? 'Salvando...' : 'Confirmar e Lançar' }}
          </button>
        </div>
      </form>
    </div>
  </div>

  <div
    v-else
    class="fixed inset-0 z-50 flex items-center justify-center p-4"
    role="dialog"
    aria-modal="true"
    aria-labelledby="success-title"
  >
    <div class="absolute inset-0 bg-black/50" @click="handleClose"></div>
    <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
      <div class="text-center mb-6">
        <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-green-600/20 flex items-center justify-center">
          <PhCheckCircle class="w-8 h-8 text-green-600" />
        </div>
        <h3 id="success-title" class="text-xl font-semibold text-text dark:text-white mb-2">
          Lançamento gerado com sucesso!
        </h3>
        <div class="mt-4 p-4 bg-secondary/20 dark:bg-zinc-800/50 rounded-xl text-left space-y-2">
          <div class="flex justify-between text-sm">
            <span class="text-muted">Cliente</span>
            <span class="font-medium text-text dark:text-white">{{ savedEntry.customer?.name }}</span>
          </div>
          <div class="flex justify-between text-sm">
            <span class="text-muted">Serviço</span>
            <span class="font-medium text-text dark:text-white">{{ savedEntry.service?.name }}</span>
          </div>
          <div class="flex justify-between text-sm">
            <span class="text-muted">Valor</span>
            <span class="font-semibold text-teal-600">{{ formatCurrency(savedEntry.gross_amount) }}</span>
          </div>
          <div class="flex justify-between text-sm">
            <span class="text-muted">Pagamento</span>
            <span class="font-medium text-text dark:text-white">
              {{ paymentMethodLabels[savedEntry.payment_method || ''] || savedEntry.payment_method }}
            </span>
          </div>
        </div>
      </div>

      <div class="flex flex-col gap-2">
        <button
          type="button"
          disabled
          class="w-full px-4 py-2 border border-border/50 text-muted rounded-xl cursor-not-allowed"
          title="Em breve — Fase 2"
        >
          Reagendar Cliente <span class="text-xs">(em breve)</span>
        </button>
        <button
          type="button"
          @click="handleClose"
          class="w-full px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
        >
          Fechar
        </button>
      </div>
    </div>
  </div>
</template>
