<script setup lang="ts">
import { ref, reactive, onMounted, computed } from 'vue';
import { PhArrowUp, PhArrowDown, PhMinus, PhPlus, PhX, PhPencil, PhTrash, PhWallet } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';
import { useCashRegisterStatus, refresh, recordFailure } from '@/composables/useCashRegisterStatus';
import CashRegisterStatusBanner from '@/Components/CashRegisterStatusBanner.vue';

const props = defineProps<{
  type: string;
}>();

const api = useApi();
const { state } = useCashRegisterStatus();

const transactions = ref([]);
const cashRegister = ref<any>(null);
const showModal = ref(false);
const editingTransaction = ref(null);

const initialState = {
  cash_register_id: '',
  type: '',
  payment_method: 'cash',
  amount: 0,
  description: '',
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

const typeConfig: Record<string, { label: string; color: string; icon: any; apiType: string }> = {
  entrada: { label: 'Entradas', color: 'text-green-600', icon: PhArrowUp, apiType: 'income' },
  saida: { label: 'Saídas', color: 'text-red-600', icon: PhArrowDown, apiType: 'expense' },
  sangria: { label: 'Sangrias', color: 'text-orange-600', icon: PhMinus, apiType: 'withdrawal' },
  suprimento: { label: 'Suprimentos', color: 'text-blue-600', icon: PhPlus, apiType: 'supply' },
};

const config = computed(() => typeConfig[props.type] || typeConfig.entrada);

const paymentMethodLabels: Record<string, string> = {
  cash: 'Dinheiro',
  pix: 'PIX',
  card: 'Cartão',
  mixed: 'Misto',
};

onMounted(() => {
  fetchCashRegister();
  fetchTransactions();
});

async function fetchCashRegister() {
  try {
    await refresh();
    cashRegister.value = state.value.state === 'open' || state.value.state === 'stale'
      ? state.value.register
      : null;
    if (state.value.state === 'open' && state.value.register) {
      form.cash_register_id = state.value.register.id;
    }
  } catch (e) {
    console.error('Erro ao buscar caixa:', e);
  }
}

async function fetchTransactions() {
  try {
    const data = await api.get(`/cash-transactions?type=${config.value.apiType}`);
    transactions.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar transações:', e);
  }
}

function openModal(transaction = null) {
  if (transaction) {
    editingTransaction.value = transaction;
    form.cash_register_id = transaction.cash_register_id;
    form.type = transaction.type;
    form.payment_method = transaction.payment_method || 'cash';
    form.amount = transaction.amount;
    form.description = transaction.description;
  } else {
    editingTransaction.value = null;
    Object.assign(form, initialState);
    errors.value = {};
    form.type = config.value.apiType;
    form.payment_method = 'cash';
    if (cashRegister.value?.id) {
      form.cash_register_id = cashRegister.value.id;
    }
  }
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingTransaction.value = null;
  Object.assign(form, initialState);
  errors.value = {};
}

async function saveTransaction() {
  loading.value = true;
  errors.value = {};
  try {
    if (editingTransaction.value) {
      await api.put(`/cash-transactions/${editingTransaction.value.id}`, { ...form });
    } else {
      await api.post('/cash-transactions', { ...form });
    }
    closeModal();
    fetchTransactions();
    fetchCashRegister();
  } catch (e: any) {
    errors.value = e.response?.data?.errors || {};
    if (e.response?.data?.cash_register_state) {
      recordFailure(e.response.data.cash_register_state);
    }
    console.error('Erro ao salvar transação:', e);
  } finally {
    loading.value = false;
  }
}

async function deleteTransaction(transaction: any) {
  if (confirm(`Tem certeza que deseja excluir a transação de ${formatCurrency(transaction.amount)}?`)) {
    loading.value = true;
    try {
      await api.delete(`/cash-transactions/${transaction.id}`);
      fetchTransactions();
      fetchCashRegister();
    } catch (e: any) {
      if (e.response?.data?.cash_register_state) {
        recordFailure(e.response.data.cash_register_state);
      }
      console.error('Erro ao excluir transação:', e);
    } finally {
      loading.value = false;
    }
  }
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value || 0);
}

function formatDate(dateStr: string) {
  return new Date(dateStr).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

const totalAmount = computed(() => {
  return transactions.value.reduce((sum: number, t: any) => sum + (parseFloat(t.amount) || 0), 0);
});
</script>

<template>
  <AppLayout :title="config.label">
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div class="flex items-center gap-3">
          <component :is="config.icon" class="w-8 h-8" :class="config.color" />
          <div>
            <h2 class="text-2xl font-bold text-text dark:text-white">{{ config.label }}</h2>
            <p class="text-muted">Gerencie as {{ config.label.toLowerCase() }} do caixa</p>
          </div>
        </div>
        <span v-if="state.value.state !== 'open'" class="cursor-help" :title="'Caixa fechado. Abra o caixa para registrar transações.'">
          <button
            @click="openModal()"
            disabled
            class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl opacity-50 cursor-not-allowed"
          >
            <PhPlus class="w-5 h-5" />
            Nova {{ config.label.slice(0, -1) }}
          </button>
        </span>
        <button
          v-else
          @click="openModal()"
          class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
        >
          <PhPlus class="w-5 h-5" />
          Nova {{ config.label.slice(0, -1) }}
        </button>
      </div>

      <CashRegisterStatusBanner />

      <!-- Cash Register Status -->
      <div v-if="!cashRegister" class="bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-2xl p-4 flex items-center gap-3">
        <span class="w-3 h-3 rounded-full bg-yellow-600"></span>
        <p class="text-sm text-yellow-800 dark:text-yellow-200">
          Caixa fechado. Abra o caixa para registrar transações.
        </p>
      </div>
      <div v-else class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 rounded-2xl p-4 flex items-center gap-3">
        <span class="w-3 h-3 rounded-full bg-green-600 animate-pulse"></span>
        <p class="text-sm text-green-800 dark:text-green-200">
          Caixa aberto. Transações serão vinculadas automaticamente.
        </p>
      </div>

      <!-- Total -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
        <p class="text-sm text-muted mb-1">Total de {{ config.label }}</p>
        <p class="text-3xl font-bold" :class="config.color">{{ formatCurrency(totalAmount) }}</p>
      </div>

      <!-- Transactions List -->
      <div class="space-y-3">
        <div
          v-for="transaction in transactions"
          :key="transaction.id"
          class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50"
        >
          <div class="flex items-start justify-between">
            <div class="flex items-start gap-4">
              <div class="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center">
                <component :is="config.icon" class="w-6 h-6 text-primary" />
              </div>
              <div>
                <h3 class="font-semibold text-text dark:text-white">{{ transaction.description }}</h3>
                <div class="flex flex-wrap items-center gap-3 mt-1 text-sm text-muted">
                  <span>{{ formatDate(transaction.created_at) }}</span>
                  <span v-if="transaction.payment_method" class="text-xs bg-secondary/50 px-2 py-0.5 rounded-full">
                    {{ paymentMethodLabels[transaction.payment_method] }}
                  </span>
                </div>
              </div>
            </div>
            <div class="flex items-center gap-2">
              <span class="font-semibold text-lg" :class="config.color">{{ formatCurrency(transaction.amount) }}</span>
              <button @click="openModal(transaction)" class="p-2 text-muted hover:text-teal-600 transition-colors">
                <PhPencil class="w-4 h-4" />
              </button>
              <button @click="deleteTransaction(transaction)" :disabled="loading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                <PhTrash class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>

        <div v-if="transactions.length === 0" class="text-center py-12 text-muted">
          <PhWallet class="w-12 h-12 mx-auto mb-4 opacity-50" />
          <p>Nenhuma transação encontrada</p>
        </div>
      </div>

      <!-- Modal -->
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingTransaction ? 'Editar' : 'Nova' }} {{ config.label.slice(0, -1) }}
            </h3>
            <button @click="closeModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveTransaction" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Descrição *</label>
              <input v-model="form.description" type="text" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor (R$) *</label>
                <input v-model="form.amount" type="number" step="0.01" min="0.01" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Forma de Pagamento</label>
                <select v-model="form.payment_method" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
                  <option value="cash">Dinheiro</option>
                  <option value="pix">PIX</option>
                  <option value="card">Cartão</option>
                  <option value="mixed">Misto</option>
                </select>
              </div>
            </div>
            <div v-if="Object.keys(errors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in errors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                {{ editingTransaction ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
