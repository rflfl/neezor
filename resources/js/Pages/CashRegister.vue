<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PhWallet, PhPlus, PhX, PhCurrencyCircleDollar, PhArrowUp, PhArrowDown, PhMinus, PhTrendUp } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';
import { useCashRegisterStatus, refresh, applyOpenChange, recordFailure } from '@/composables/useCashRegisterStatus';
import { formatBRL } from '@/lib/format';
import CloseCashRegisterModal from '@/Components/CashRegister/CloseCashRegisterModal.vue';
import CashRegisterStaleResolutionCard from '@/Components/CashRegister/CashRegisterStaleResolutionCard.vue';

const api = useApi();
const { state } = useCashRegisterStatus();

const page = usePage();

const openerName = computed(() => {
  if (state.value.state !== 'stale' || !state.value.register) return '';
  const register = state.value.register;
  const openerId = typeof register.opened_by === 'object' ? register.opened_by.id : register.opened_by;
  if (openerId === page.props.auth.user.id) {
    return page.props.auth.user.name;
  }
  if (typeof register.opened_by === 'object') {
    return register.opened_by.name;
  }
  return `Usuário #${openerId}`;
});

const cashRegister = ref<any>(null);
const showOpenModal = ref(false);
const showCloseModal = ref(false);
const entries = ref([]);
const transactions = ref([]);
const loadError = ref('');

const initialState = {
  opening_amount: 0,
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

onMounted(() => {
  fetchOpenCashRegister();
});

async function fetchOpenCashRegister() {
  try {
    await refresh();
    if (state.value.state === 'open' && state.value.register) {
      const data = await api.get(`/cash-registers/${state.value.register.id}`);
      cashRegister.value = data;
      entries.value = data.daily_service_entries || [];
      await fetchTransactions(state.value.register.id);
    } else {
      cashRegister.value = null;
      entries.value = [];
      transactions.value = [];
    }
    loadError.value = '';
  } catch (e) {
    console.error('Erro ao buscar caixa:', e);
    loadError.value = 'Não foi possível carregar o caixa. Tente recarregar a página.';
  }
}

async function fetchTransactions(cashRegisterId: number) {
  try {
    const data = await api.get(`/cash-transactions?cash_register_id=${cashRegisterId}`);
    transactions.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar transações:', e);
    loadError.value = 'Não foi possível carregar as transações. Tente recarregar a página.';
  }
}

async function openCashRegister() {
  loading.value = true;
  errors.value = {};
  try {
    const response = await api.post('/cash-registers', { opening_amount: form.opening_amount });
    showOpenModal.value = false;
    Object.assign(form, initialState);
    errors.value = {};
    loadError.value = '';
    applyOpenChange({ state: 'open', register: response });
    await fetchOpenCashRegister();
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    }
    if (e.response?.data?.cash_register_state) {
      recordFailure(e.response.data.cash_register_state);
    }
    console.error('Erro ao abrir caixa:', e);
    if (e.response?.status !== 422) {
      loadError.value = 'Não foi possível abrir o caixa. Tente novamente.';
    }
  } finally {
    loading.value = false;
  }
}

function onStaleCloseClick() {
  showCloseModal.value = true;
}

function formatCurrency(value: number) {
  return formatBRL(value || 0);
}

const expectedAmount = computed(() => parseFloat(cashRegister.value?.expected_amount || 0));
const totalExpected = computed(() => parseFloat(cashRegister.value?.opening_amount || 0) + expectedAmount.value);
const isRegisterLoading = computed(
  () => state.value.state === 'open'
    && cashRegister.value === null
    && !loadError.value,
);

const entriesByMethod = computed(() => {
  const map: Record<string, number> = {};
  for (const entry of entries.value) {
    const method = entry.payment_method || 'outros';
    map[method] = (map[method] || 0) + (parseFloat(entry.gross_amount) || 0);
  }
  return map;
});

const transactionsByType = computed(() => {
  const result = { income: 0, expense: 0, withdrawal: 0, supply: 0 };
  for (const t of transactions.value) {
    result[t.type] = (result[t.type] || 0) + (parseFloat(t.amount) || 0);
  }
  return result;
});

const transactionTypeLabels: Record<string, { label: string; color: string; icon: any }> = {
  income: { label: 'Entradas', color: 'text-green-600', icon: PhArrowUp },
  expense: { label: 'Saídas', color: 'text-red-600', icon: PhArrowDown },
  withdrawal: { label: 'Sangrias', color: 'text-orange-600', icon: PhMinus },
  supply: { label: 'Suprimentos', color: 'text-blue-600', icon: PhTrendUp },
};
</script>

<template>
  <AppLayout title="Caixa">
    <div
      v-if="loadError"
      role="alert"
      aria-live="assertive"
      class="mb-4 flex items-center gap-3 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"
    >
      <span class="flex-1">{{ loadError }}</span>
      <button
        type="button"
        class="rounded-md bg-red-100 px-3 py-1 text-xs font-medium text-red-900 hover:bg-red-200"
        @click="loadError = ''"
      >
        Dispensar
      </button>
    </div>
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Caixa</h2>
          <p class="text-muted">Gerencie o caixa do dia</p>
        </div>
        <div class="flex gap-2">
          <span v-if="state.state !== 'open'" class="cursor-help" :title="state.state === 'closed' ? 'Abra o caixa antes de poder fechá-lo.' : 'Feche o caixa em aberto antes de abrir um novo.'">
            <button
              disabled
              class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 text-white rounded-xl opacity-50 cursor-not-allowed"
            >
              <PhX class="w-5 h-5" />
              Fechar Caixa
            </button>
          </span>
          <button
            v-else
            @click="showCloseModal = true"
            class="inline-flex items-center gap-2 px-4 py-2 bg-red-600 text-white rounded-xl hover:bg-red-700 transition-colors"
          >
            <PhX class="w-5 h-5" />
            Fechar Caixa
          </button>
        </div>
      </div>

      <!-- Stale Cash Register -->
      <div v-if="state.state === 'stale'">
        <CashRegisterStaleResolutionCard
          :register="state.register"
          :opener-name="openerName"
          @close="onStaleCloseClick"
        />
      </div>

      <!-- Closed Cash Register -->
      <div v-else-if="state.state === 'closed'" class="bg-white dark:bg-zinc-900 rounded-2xl p-8 border border-border/50 text-center">
        <PhWallet class="w-16 h-16 mx-auto mb-4 text-muted opacity-50" />
        <h3 class="text-xl font-semibold text-text dark:text-white mb-2">Nenhum caixa aberto</h3>
        <p class="text-muted mb-6">Abra o caixa para começar o dia</p>
        <button @click="showOpenModal = true" class="inline-flex items-center gap-2 px-6 py-3 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
          <PhPlus class="w-5 h-5" />
          Abrir Caixa
        </button>
      </div>

      <!-- Open Cash Register Info -->
      <div v-else-if="state.state === 'open'" class="space-y-4">
        <template v-if="loadError">
          <div
            role="alert"
            aria-live="assertive"
            class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 text-center"
          >
            <p class="text-sm text-muted">
              Não foi possível carregar os dados do caixa. Tente recarregar a página.
            </p>
          </div>
        </template>
        <template v-else-if="isRegisterLoading">
          <div
            role="status"
            aria-live="polite"
            aria-busy="true"
            class="space-y-4"
          >
            <div class="sr-only">Carregando dados do caixa</div>
            <!-- Skeleton Totals Cards -->
            <div class="grid md:grid-cols-3 gap-4">
              <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
                <div class="h-4 w-20 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse mb-2"></div>
                <div class="h-8 w-32 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
              </div>
              <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
                <div class="h-4 w-20 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse mb-2"></div>
                <div class="h-8 w-32 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
              </div>
              <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
                <div class="h-4 w-28 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse mb-2"></div>
                <div class="h-8 w-32 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></div>
              </div>
            </div>

            <!-- Skeleton Status Badge -->
            <div class="flex items-center gap-2">
              <span class="w-3 h-3 rounded-full bg-zinc-300 dark:bg-zinc-700 animate-pulse"></span>
              <span class="h-4 w-48 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse"></span>
            </div>
          </div>
        </template>
        <template v-else>
          <!-- Mobile Transaction Buttons -->
          <div class="lg:hidden grid grid-cols-2 gap-2">
            <a href="/caixa/transacoes/entrada" class="flex items-center justify-center gap-2 px-3 py-2 bg-green-600 text-white rounded-xl text-sm hover:bg-green-700 transition-colors">
              <PhArrowUp class="w-4 h-4" />
              + Entrada
            </a>
            <a href="/caixa/transacoes/saida" class="flex items-center justify-center gap-2 px-3 py-2 bg-red-600 text-white rounded-xl text-sm hover:bg-red-700 transition-colors">
              <PhArrowDown class="w-4 h-4" />
              + Saída
            </a>
            <a href="/caixa/transacoes/sangria" class="flex items-center justify-center gap-2 px-3 py-2 bg-orange-600 text-white rounded-xl text-sm hover:bg-orange-700 transition-colors">
              <PhMinus class="w-4 h-4" />
              + Sangria
            </a>
            <a href="/caixa/transacoes/suprimento" class="flex items-center justify-center gap-2 px-3 py-2 bg-blue-600 text-white rounded-xl text-sm hover:bg-blue-700 transition-colors">
              <PhTrendUp class="w-4 h-4" />
              + Suprimento
            </a>
          </div>

          <!-- Totals Cards -->
          <div class="grid md:grid-cols-3 gap-4">
            <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
              <p class="text-sm text-muted mb-1">Abertura</p>
              <p class="text-2xl font-bold text-text dark:text-white">{{ formatCurrency(cashRegister.opening_amount) }}</p>
            </div>
            <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
              <p class="text-sm text-muted mb-1">Recebido</p>
              <p class="text-2xl font-bold text-green-600">{{ formatCurrency(cashRegister.expected_amount) }}</p>
            </div>
            <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
              <p class="text-sm text-muted mb-1">Total Esperado</p>
              <p class="text-2xl font-bold text-teal-600">{{ formatCurrency(totalExpected) }}</p>
            </div>
          </div>

          <!-- Status Badge -->
          <div class="flex items-center gap-2">
            <span class="w-3 h-3 rounded-full bg-green-600 animate-pulse"></span>
            <span class="text-sm text-muted">Caixa aberto desde {{ cashRegister.open_time }}</span>
          </div>

          <!-- Transactions Summary -->
          <div v-if="transactions.length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
            <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Transações do Caixa</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
              <div v-for="(amount, type) in transactionsByType" :key="type" class="p-4 bg-secondary/30 rounded-xl text-center">
                <p class="text-xs text-muted">{{ transactionTypeLabels[type]?.label || type }}</p>
                <p class="font-semibold text-lg" :class="transactionTypeLabels[type]?.color || 'text-text'">{{ formatCurrency(amount) }}</p>
              </div>
            </div>
          </div>

          <!-- Entries -->
          <div v-if="entries.length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
            <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Lançamentos no Caixa</h3>
            <div class="space-y-3">
              <div v-for="entry in entries" :key="entry.id" class="flex items-center justify-between py-2 border-b border-border/30 last:border-0">
                <div>
                  <p class="font-medium text-text dark:text-white">{{ entry.customer?.name }}</p>
                  <p class="text-xs text-muted">{{ entry.service?.name }} - {{ entry.professional?.name }}</p>
                </div>
                <span class="font-semibold text-teal-600">{{ formatCurrency(entry.gross_amount) }}</span>
              </div>
            </div>
          </div>

          <!-- Summary by method -->
          <div v-if="Object.keys(entriesByMethod).length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
            <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Resumo por Forma de Pagamento</h3>
            <div class="grid grid-cols-2 md:grid-cols-4 gap-4">
              <div v-for="(amount, method) in entriesByMethod" :key="method" class="p-4 bg-secondary/30 rounded-xl text-center">
                <p class="text-xs text-muted uppercase">{{ method }}</p>
                <p class="font-semibold text-text dark:text-white">{{ formatCurrency(amount) }}</p>
              </div>
            </div>
          </div>
        </template>
      </div>

      <!-- Open Modal -->
      <div v-if="showOpenModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="showOpenModal = false"></div>
        <div class="relative w-full max-w-sm bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <h3 class="text-xl font-semibold text-text dark:text-white mb-6">Abrir Caixa</h3>
          <form @submit.prevent="openCashRegister" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor Inicial (R$)</label>
              <input v-model="form.opening_amount" type="number" step="0.01" min="0" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div v-if="errors.opening_amount" class="text-sm text-red-600">{{ errors.opening_amount?.[0] }}</div>
            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="showOpenModal = false" class="px-4 py-2 text-muted hover:text-text">Cancelar</button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700">Abrir</button>
            </div>
          </form>
        </div>
      </div>

    </div>

    <CloseCashRegisterModal
      v-if="showCloseModal && state.register"
      :register="state.register"
      :is-stale="state.state === 'stale'"
      @close="showCloseModal = false"
    />
  </AppLayout>
</template>
