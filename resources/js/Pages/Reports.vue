<script setup lang="ts">
import { ref, computed, onMounted, reactive, watch, nextTick, shallowRef, onBeforeUnmount } from 'vue';
import { PhChartLine, PhCalendar, PhCurrencyCircleDollar, PhUsers, PhScissors, PhWallet, PhFunnel, PhReceipt, PhPlus, PhX, PhTrash, PhCreditCard, PhArrowUp, PhArrowDown, PhMinus, PhFilePdf, PhTrophy, PhCaretDown, PhCaretRight, PhScales } from '@phosphor-icons/vue';
import { router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import MultiSelect from '@/Components/MultiSelect.vue';
import { firstError } from '@/lib/utils';
import { PAYMENT_METHODS, PAYMENT_METHOD_LABELS } from '@/lib/paymentMethod';
import { useApi, localDateStr } from '@/composables/useApi';

const api = useApi();

const startDate = ref('');
const endDate = ref('');
const report = ref<any>(null);
const reportLoading = ref(false);
const expenseLoading = ref(false);
const pdfExporting = ref(false);
const activeTab = ref<'resumo' | 'despesas' | 'pagamentos' | 'transacoes' | 'conferencia' | 'desempenho'>('resumo');
const professionalsPerformance = ref<any[]>([]);
const professionalsPerformanceLoading = ref(false);
const expandedProfessionalId = ref<number | null>(null);
const expenses = ref<any[]>([]);
const showExpenseModal = ref(false);
const editingExpense = ref<any>(null);

const transactions = ref<any[]>([]);
const transactionLoading = ref(false);
const showTransactionModal = ref(false);
const transactionErrors = ref<Record<string, string[]>>({});

type TransactionType = 'income' | 'expense' | 'withdrawal' | 'supply';

const transactionTypeConfig: Record<TransactionType, { label: string; singular: string; color: string; icon: any }> = {
  income: { label: 'Entradas', singular: 'Entrada', color: 'text-green-600', icon: PhArrowUp },
  expense: { label: 'Saídas', singular: 'Saída', color: 'text-red-600', icon: PhArrowDown },
  withdrawal: { label: 'Sangrias', singular: 'Sangria', color: 'text-orange-600', icon: PhMinus },
  supply: { label: 'Suprimentos', singular: 'Suprimento', color: 'text-blue-600', icon: PhPlus },
};

const transactionInitialState = {
  type: 'income' as TransactionType,
  payment_method: 'cash',
  amount: 0,
  description: '',
};
const transactionForm = reactive({ ...transactionInitialState });

const reconciliations = ref<any[]>([]);
const reconciliationLoading = ref(false);
const reconciliationErrors = ref<Record<string, string[]>>({});
const reconciliationForm = reactive({
  start_date: '',
  end_date: '',
  counted_amount: 0,
  note: '',
});

const expenseInitialState = {
  expense_date: localDateStr(),
  category_ids: [] as number[],
  description: '',
  amount: 0,
};
const expenseForm = reactive({ ...expenseInitialState });
const errors = ref<Record<string, string[]>>({});

const expenseCategoryOptions = ref<{id: number; name: string}[]>([]);
const expenseCategoryFilterIds = ref<number[]>([]);

watch(expenseCategoryFilterIds, () => {
  fetchExpenses();
});

const paymentsChart = shallowRef<any>(null);

const onPaymentsChartResize = () => {
  paymentsChart.value?.render();
};

watch([activeTab, () => report.value?.payment_methods], async ([tab, methods]) => {
  if (paymentsChart.value) {
    window.removeEventListener('resize', onPaymentsChartResize);
    paymentsChart.value.destroy();
    paymentsChart.value = null;
  }

  if (tab === 'pagamentos' && methods && methods.length > 0) {
    await nextTick();
    const el = document.getElementById('payments-donut');
    if (!el) return;

    const ApexCharts = (window as any).ApexCharts;
    if (!ApexCharts) return;

    paymentsChart.value = new ApexCharts(el, {
      chart: { type: 'donut', height: 320, fontFamily: 'Inter, sans-serif' },
      series: methods.map((m: any) => m.total),
      labels: methods.map((m: any) => m.label),
      colors: ['#0d9488', '#f59e0b', '#ef4444', '#8b5cf6', '#6b7280'],
      legend: { position: 'bottom', labels: { colors: '#7A7974' } },
      plotOptions: {
        pie: {
          donut: {
            size: '70%',
            labels: {
              show: true,
              total: {
                show: true,
                label: 'Total',
                formatter: () => 'R$ ' + methods.reduce((s: number, m: any) => s + m.total, 0).toLocaleString('pt-BR', { minimumFractionDigits: 2 }),
              },
            },
          },
        },
      },
      dataLabels: { enabled: false },
      stroke: { width: 0 },
      tooltip: {
        y: {
          formatter: (val: number, { seriesIndex }: any) => {
            const m = methods[seriesIndex];
            return `${m.label} — R$ ${m.total.toLocaleString('pt-BR', { minimumFractionDigits: 2 })} — ${m.percentage}%`;
          },
        },
      },
    });
    paymentsChart.value.render();
    window.addEventListener('resize', onPaymentsChartResize);
  }
});

onBeforeUnmount(() => {
  window.removeEventListener('resize', onPaymentsChartResize);
  if (paymentsChart.value) {
    paymentsChart.value.destroy();
    paymentsChart.value = null;
  }
});

function goToMethodEntries(method: string) {
  const params = new URLSearchParams({
    payment_method: method,
    start_date: startDate.value,
    end_date: endDate.value,
  });
  router.visit(`/lancamentos?${params.toString()}`);
}

onMounted(() => {
  const today = new Date();
  const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
  startDate.value = localDateStr(firstDay);
  endDate.value = localDateStr(today);
  reconciliationForm.start_date = startDate.value;
  reconciliationForm.end_date = endDate.value;
  fetchReport();
  fetchExpenses();
  fetchExpenseCategoryOptions();
  fetchTransactions();
  fetchProfessionalsPerformance();
  fetchReconciliations();
});

async function fetchReport() {
  reportLoading.value = true;
  try {
    const data = await api.get(`/reports?start_date=${startDate.value}&end_date=${endDate.value}`);
    report.value = data;
  } catch (e) {
    console.error('Erro ao carregar relatório:', e);
  } finally {
    reportLoading.value = false;
  }
}

async function exportPdf() {
  pdfExporting.value = true;
  try {
    const response = await fetch(`/api/reports/pdf?start_date=${startDate.value}&end_date=${endDate.value}`, {
      headers: {
        'Accept': 'application/pdf',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    if (!response.ok) {
      throw new Error(`Export failed with status ${response.status}`);
    }

    const blob = await response.blob();
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `relatorio-${startDate.value}_${endDate.value}.pdf`;
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
  } catch (error) {
    console.error('Erro ao exportar PDF:', error);
  } finally {
    pdfExporting.value = false;
  }
}

async function fetchProfessionalsPerformance() {
  professionalsPerformanceLoading.value = true;
  try {
    const data = await api.get(`/reports/professionals-performance?start_date=${startDate.value}&end_date=${endDate.value}`);
    professionalsPerformance.value = data || [];
  } catch (e) {
    console.error('Erro ao carregar desempenho de profissionais:', e);
  } finally {
    professionalsPerformanceLoading.value = false;
  }
}

function toggleProfessionalExpand(id: number) {
  expandedProfessionalId.value = expandedProfessionalId.value === id ? null : id;
}

async function fetchExpenses() {
  try {
    const params = new URLSearchParams();
    params.set('start_date', startDate.value);
    params.set('end_date', endDate.value);
    if (expenseCategoryFilterIds.value.length) {
      params.set('category_ids', expenseCategoryFilterIds.value.join(','));
    }
    const data = await api.get(`/monthly-expenses?${params.toString()}`);
    expenses.value = data.data || [];
  } catch (e) {
    console.error('Erro ao carregar despesas:', e);
  }
}

async function fetchExpenseCategoryOptions() {
  try {
    expenseCategoryOptions.value = await api.get('/expense-categories/list/all');
  } catch (e) {
    console.error('Erro ao buscar opcoes de categorias:', e);
  }
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value || 0);
}

async function fetchTransactions() {
  try {
    const params = new URLSearchParams();
    params.set('start_date', startDate.value);
    params.set('end_date', endDate.value);
    const data = await api.get(`/cash-transactions?${params.toString()}`);
    transactions.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar transações:', e);
  }
}

function openTransactionModal(type: TransactionType) {
  Object.assign(transactionForm, transactionInitialState);
  transactionForm.type = type;
  transactionErrors.value = {};
  showTransactionModal.value = true;
}

function closeTransactionModal() {
  showTransactionModal.value = false;
  Object.assign(transactionForm, transactionInitialState);
  transactionErrors.value = {};
}

async function saveTransaction() {
  transactionLoading.value = true;
  transactionErrors.value = {};
  try {
    await api.post('/cash-transactions', { ...transactionForm });
    closeTransactionModal();
    fetchTransactions();
    fetchReport();
  } catch (e: any) {
    transactionErrors.value = e.response?.data?.errors || {};
    console.error('Erro ao salvar transação:', e);
  } finally {
    transactionLoading.value = false;
  }
}

async function deleteTransaction(transaction: any) {
  if (confirm(`Tem certeza que deseja excluir a transação de ${formatCurrency(transaction.amount)}?`)) {
    transactionLoading.value = true;
    try {
      await api.delete(`/cash-transactions/${transaction.id}`);
      fetchTransactions();
      fetchReport();
    } catch (e: any) {
      console.error('Erro ao excluir transação:', e);
    } finally {
      transactionLoading.value = false;
    }
  }
}

function formatDateTime(dateStr: string) {
  return new Date(dateStr).toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

async function fetchReconciliations() {
  try {
    const data = await api.get('/cash-reconciliations');
    reconciliations.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar conferências:', e);
  }
}

async function saveReconciliation() {
  reconciliationLoading.value = true;
  reconciliationErrors.value = {};
  try {
    await api.post('/cash-reconciliations', { ...reconciliationForm });
    reconciliationForm.counted_amount = 0;
    reconciliationForm.note = '';
    fetchReconciliations();
  } catch (e: any) {
    reconciliationErrors.value = e.response?.data?.errors || {};
    console.error('Erro ao salvar conferência:', e);
  } finally {
    reconciliationLoading.value = false;
  }
}

function openExpenseModal(expense = null) {
  if (expense) {
    editingExpense.value = expense;
    expenseForm.expense_date = expense.expense_date;
    expenseForm.category_ids = expense.categories?.map((c: any) => c.id) || [];
    expenseForm.description = expense.description;
    expenseForm.amount = expense.amount;
  } else {
    editingExpense.value = null;
    Object.assign(expenseForm, expenseInitialState);
    errors.value = {};
  }
  showExpenseModal.value = true;
}

function closeExpenseModal() {
  showExpenseModal.value = false;
  editingExpense.value = null;
  Object.assign(expenseForm, expenseInitialState);
  errors.value = {};
}

async function saveExpense() {
  expenseLoading.value = true;
  errors.value = {};
  try {
    if (editingExpense.value) {
      await api.put(`/monthly-expenses/${editingExpense.value.id}`, { ...expenseForm });
    } else {
      await api.post('/monthly-expenses', { ...expenseForm });
    }
    closeExpenseModal();
    fetchExpenses();
    fetchReport();
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    }
    console.error('Erro ao salvar despesa:', e);
  } finally {
    expenseLoading.value = false;
  }
}

async function deleteExpense(expense: any) {
  if (confirm(`Tem certeza que deseja excluir a despesa "${expense.description}"?`)) {
    expenseLoading.value = true;
    try {
      await api.delete(`/monthly-expenses/${expense.id}`);
      fetchExpenses();
      fetchReport();
    } catch (e: any) {
      console.error('Erro ao excluir despesa:', e);
    } finally {
      expenseLoading.value = false;
    }
  }
}

const periodLabel = computed(() => {
  if (!startDate.value || !endDate.value) return '';
  const start = new Date(startDate.value).toLocaleDateString('pt-BR');
  const end = new Date(endDate.value).toLocaleDateString('pt-BR');
  return `${start} - ${end}`;
});

const totalExpenses = computed(() => {
  return expenses.value.reduce((sum, e) => sum + (parseFloat(e.amount) || 0), 0);
});

const paymentsGrandTotal = computed(() => {
  if (!report.value?.payment_methods) return 0;
  return report.value.payment_methods.reduce((s: number, m: any) => s + m.total, 0);
});

const paymentsGrandCount = computed(() => {
  if (!report.value?.payment_methods) return 0;
  return report.value.payment_methods.reduce((s: number, m: any) => s + m.count, 0);
});

const paymentsGrandPercentage = computed(() => {
  const methods = report.value?.payment_methods ?? [];
  if (!methods.length) return 0;
  return Math.round(methods.reduce((s: number, m: any) => s + m.percentage, 0));
});

const paymentsAriaLabel = computed(() => {
  const methods = report.value?.payment_methods ?? [];
  if (!methods.length || methods.every((m: any) => m.count === 0)) {
    return 'Distribuição de formas de pagamento: sem dados no período.';
  }
  return 'Distribuição de formas de pagamento: ' + methods
    .filter((m: any) => m.count > 0)
    .map((m: any) => `${m.label} ${m.percentage}% (R$ ${m.total.toLocaleString('pt-BR', { minimumFractionDigits: 2 })})`)
    .join('; ');
});
</script>

<template>
  <AppLayout title="Relatórios">
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Relatórios Financeiros</h2>
          <p class="text-muted">Acompanhe o desempenho do salão</p>
        </div>
      </div>

      <!-- Date Filter -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl p-4 border border-border/50">
        <div class="flex flex-col sm:flex-row gap-4 items-end">
          <div class="flex-1">
            <label class="block text-sm text-muted mb-1">Data Inicial</label>
            <input v-model="startDate" type="date" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 outline-none" />
          </div>
          <div class="flex-1">
            <label class="block text-sm text-muted mb-1">Data Final</label>
            <input v-model="endDate" type="date" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 outline-none" />
          </div>
          <button @click="fetchReport(); fetchExpenses(); fetchTransactions(); fetchProfessionalsPerformance();" class="px-6 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
            Filtrar
          </button>
          <button
            v-if="activeTab === 'resumo'"
            @click="exportPdf"
            :disabled="pdfExporting"
            class="inline-flex items-center gap-2 px-6 py-2 border border-border/50 text-text dark:text-white rounded-xl hover:border-teal-600 hover:text-teal-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
          >
            <PhFilePdf class="w-5 h-5" />
            {{ pdfExporting ? 'Gerando...' : 'Exportar PDF' }}
          </button>
        </div>
      </div>

      <!-- Tabs -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <div class="flex border-b border-border/50">
          <button
            @click="activeTab = 'resumo'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'resumo' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhChartLine class="w-4 h-4" />
              Resumo
            </div>
          </button>
          <button
            @click="activeTab = 'despesas'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'despesas' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhReceipt class="w-4 h-4" />
              Despesas
            </div>
          </button>
          <button
            @click="activeTab = 'pagamentos'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'pagamentos' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhCreditCard class="w-4 h-4" />
              Pagamentos
            </div>
          </button>
          <button
            @click="activeTab = 'transacoes'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'transacoes' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhWallet class="w-4 h-4" />
              Transações
            </div>
          </button>
          <button
            @click="activeTab = 'conferencia'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'conferencia' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhScales class="w-4 h-4" />
              Conferência
            </div>
          </button>
          <button
            @click="activeTab = 'desempenho'"
            class="flex-1 px-4 py-3 text-sm font-medium transition-colors"
            :class="activeTab === 'desempenho' ? 'text-teal-600 border-b-2 border-teal-600 bg-teal-50 dark:bg-teal-900/10' : 'text-muted hover:text-text'"
          >
            <div class="flex items-center justify-center gap-2">
              <PhTrophy class="w-4 h-4" />
              Desempenho
            </div>
          </button>
        </div>

        <div v-if="reportLoading" class="flex items-center justify-center py-20">
          <div class="w-8 h-8 border-4 border-teal-600 border-t-transparent rounded-full animate-spin"></div>
        </div>

        <!-- Resumo Tab -->
        <div v-else-if="activeTab === 'resumo' && report" class="p-6 space-y-6">
          <p class="text-sm text-muted">Período: {{ periodLabel }}</p>

          <!-- KPI Cards -->
          <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center">
                  <PhCurrencyCircleDollar class="w-5 h-5 text-success" />
                </div>
                <span class="text-sm text-muted">Faturamento</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white">{{ formatCurrency(report.period?.revenue) }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-lg bg-danger/10 flex items-center justify-center">
                  <PhWallet class="w-5 h-5 text-danger" />
                </div>
                <span class="text-sm text-muted">Comissões</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white">{{ formatCurrency(report.period?.commission) }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center">
                  <PhReceipt class="w-5 h-5 text-warning" />
                </div>
                <span class="text-sm text-muted">Despesas</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white">{{ formatCurrency(report.period?.expenses) }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3 mb-2">
                <div class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
                  <PhChartLine class="w-5 h-5 text-primary" />
                </div>
                <span class="text-sm text-muted">Lucro</span>
              </div>
              <p class="text-2xl font-bold" :class="report.period?.profit >= 0 ? 'text-success' : 'text-danger'">
                {{ formatCurrency(report.period?.profit) }}
              </p>
            </div>
          </div>

          <!-- Top Services -->
          <div class="bg-secondary/30 rounded-2xl p-6">
            <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Serviços Mais Realizados</h3>
            <div v-if="report.top_services?.length" class="space-y-3">
              <div v-for="(service, idx) in report.top_services" :key="idx" class="flex items-center justify-between p-4 bg-white dark:bg-zinc-800 rounded-xl">
                <div class="flex items-center gap-3">
                  <span class="w-8 h-8 rounded-lg bg-teal-600/10 text-teal-600 flex items-center justify-center text-sm font-bold">{{ idx + 1 }}</span>
                  <span class="font-medium text-text dark:text-white">{{ service.name }}</span>
                </div>
                <div class="flex items-center gap-4 text-sm">
                  <span class="text-muted">{{ service.count }}x</span>
                  <span class="font-semibold text-teal-600">{{ formatCurrency(service.total) }}</span>
                </div>
              </div>
            </div>
            <div v-else class="text-center py-8 text-muted">
              <p>Nenhum dado disponível</p>
            </div>
          </div>

          <!-- Top Professionals -->
          <div class="bg-secondary/30 rounded-2xl p-6">
            <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Comissões por Profissional</h3>
            <div v-if="report.top_professionals?.length" class="space-y-3">
              <div v-for="(prof, idx) in report.top_professionals" :key="idx" class="flex items-center justify-between p-4 bg-white dark:bg-zinc-800 rounded-xl">
                <div class="flex items-center gap-3">
                  <span class="w-8 h-8 rounded-lg bg-accent/10 text-accent flex items-center justify-center text-sm font-bold">{{ idx + 1 }}</span>
                  <span class="font-medium text-text dark:text-white">{{ prof.name }}</span>
                </div>
                <span class="font-semibold text-danger">{{ formatCurrency(prof.commission) }}</span>
              </div>
            </div>
            <div v-else class="text-center py-8 text-muted">
              <p>Nenhum dado disponível</p>
            </div>
          </div>

          <!-- Stats -->
          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3">
                <PhUsers class="w-5 h-5 text-muted" />
                <span class="text-muted">Total de Clientes</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white mt-2">{{ report.stats?.total_customers || 0 }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3">
                <PhUsers class="w-5 h-5 text-muted" />
                <span class="text-muted">Profissionais Ativos</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white mt-2">{{ report.stats?.total_professionals || 0 }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-6">
              <div class="flex items-center gap-3">
                <PhScissors class="w-5 h-5 text-muted" />
                <span class="text-muted">Serviços Ativos</span>
              </div>
              <p class="text-2xl font-bold text-text dark:text-white mt-2">{{ report.stats?.total_services || 0 }}</p>
            </div>
          </div>
        </div>

        <!-- Despesas Tab -->
        <div v-else-if="activeTab === 'despesas'" class="p-6 space-y-6">
          <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
            <div>
              <h3 class="text-lg font-semibold text-text dark:text-white">Despesas do Período</h3>
              <p class="text-sm text-muted">{{ periodLabel }}</p>
            </div>
            <button @click="openExpenseModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
              <PhPlus class="w-5 h-5" />
              Nova Despesa
            </button>
          </div>

          <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3 mb-4">
            <label id="expenses-filter-label" class="text-sm font-medium text-muted whitespace-nowrap">Filtrar por categoria:</label>
            <MultiSelect
              v-model="expenseCategoryFilterIds"
              :options="expenseCategoryOptions"
              placeholder="Todas as categorias"
              aria-labelledby="expenses-filter-label"
              class="w-full sm:w-72"
            />
          </div>

          <!-- Total -->
          <div class="bg-secondary/30 rounded-2xl p-6">
            <p class="text-sm text-muted mb-1">Total de Despesas</p>
            <p class="text-3xl font-bold text-danger">{{ formatCurrency(totalExpenses) }}</p>
          </div>

          <!-- Expenses List -->
          <div class="space-y-3">
            <div
              v-for="expense in expenses"
              :key="expense.id"
              class="bg-secondary/30 rounded-2xl p-4 flex items-center justify-between"
            >
              <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-lg bg-danger/10 flex items-center justify-center">
                  <PhReceipt class="w-5 h-5 text-danger" />
                </div>
                <div>
                  <p class="font-medium text-text dark:text-white">{{ expense.description }}</p>
                  <div class="flex items-center gap-2 text-sm text-muted flex-wrap">
                    <span
                      v-if="expense.categories?.length"
                      class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs"
                    >{{ expense.categories.map(c => c.name).join(', ') }}</span>
                    <span
                      v-else
                      class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs text-muted"
                    >Sem categoria</span>
                    <span>{{ new Date(expense.expense_date).toLocaleDateString('pt-BR') }}</span>
                  </div>
                </div>
              </div>
              <div class="flex items-center gap-3">
                <span class="font-semibold text-danger">{{ formatCurrency(expense.amount) }}</span>
                <button @click="openExpenseModal(expense)" class="p-2 text-muted hover:text-teal-600 transition-colors">
                  <PhFunnel class="w-4 h-4" />
                </button>
                <button @click="deleteExpense(expense)" :disabled="expenseLoading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                  <PhTrash class="w-4 h-4" />
                </button>
              </div>
            </div>

            <div v-if="expenses.length === 0" class="text-center py-12 text-muted">
              <PhReceipt class="w-12 h-12 mx-auto mb-4 opacity-50" />
              <p>Nenhuma despesa para este período</p>
            </div>
          </div>
        </div>

        <!-- Pagamentos Tab -->
        <div v-else-if="activeTab === 'pagamentos'" class="p-6 space-y-6">
          <div v-if="report?.payment_methods?.length" class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Table -->
            <div class="bg-secondary/30 rounded-2xl p-6">
              <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Formas de Pagamento</h3>
              <div class="overflow-x-auto">
                <table class="w-full text-sm">
                  <thead>
                    <tr class="border-b border-border/50 text-muted">
                      <th class="text-left py-2 font-medium">Método</th>
                      <th class="text-right py-2 font-medium">Qtd</th>
                      <th class="text-right py-2 font-medium">Total</th>
                      <th class="text-right py-2 font-medium">%</th>
                    </tr>
                  </thead>
                  <tbody>
                    <tr
                      v-for="(m, idx) in report.payment_methods"
                      :key="m.method"
                      tabindex="0"
                      role="button"
                      :aria-label="`Ver lançamentos pagos em ${m.label} entre ${startDate} e ${endDate}`"
                      @click="goToMethodEntries(m.method)"
                      @keydown.enter.prevent="goToMethodEntries(m.method)"
                      @keydown.space.prevent="goToMethodEntries(m.method)"
                      class="border-b border-border/50 hover:bg-white dark:hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-teal-600 focus-visible:bg-white dark:focus-visible:bg-zinc-800 cursor-pointer transition-colors"
                    >
                      <td class="py-3 font-medium text-text dark:text-white">{{ m.label }}</td>
                      <td class="py-3 text-right text-muted">{{ m.count }}</td>
                      <td class="py-3 text-right font-semibold text-teal-600">{{ formatCurrency(m.total) }}</td>
                      <td class="py-3 text-right text-muted">{{ m.percentage }}%</td>
                    </tr>
                    <!-- Grand Total -->
                    <tr class="font-semibold bg-secondary/50">
                      <td class="py-3 text-text dark:text-white">Total</td>
                      <td class="py-3 text-right text-text dark:text-white">{{ paymentsGrandCount }}</td>
                      <td class="py-3 text-right text-teal-600">{{ formatCurrency(paymentsGrandTotal) }}</td>
                      <td class="py-3 text-right text-text dark:text-white">{{ paymentsGrandPercentage }}%</td>
                    </tr>
                  </tbody>
                </table>
              </div>
            </div>
            <!-- Donut -->
            <div class="bg-secondary/30 rounded-2xl p-6">
              <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Distribuição</h3>
              <div id="payments-donut" role="img" :aria-label="paymentsAriaLabel"></div>
            </div>
          </div>
          <div v-else class="text-center py-12 text-muted">
            <PhCreditCard class="w-12 h-12 mx-auto mb-4 opacity-50" />
            <p>Nenhum lançamento pago no período</p>
          </div>
        </div>

        <!-- Transações Tab -->
        <div v-else-if="activeTab === 'transacoes'" class="p-6 space-y-6">
          <div>
            <h3 class="text-lg font-semibold text-text dark:text-white">Transações do Período</h3>
            <p class="text-sm text-muted">{{ periodLabel }}</p>
          </div>

          <!-- Type totals + quick launch -->
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <button
              v-for="(config, type) in transactionTypeConfig"
              :key="type"
              type="button"
              @click="openTransactionModal(type as TransactionType)"
              class="bg-secondary/30 rounded-2xl p-4 text-left hover:bg-secondary/50 transition-colors"
            >
              <div class="flex items-center gap-2 mb-2">
                <component :is="config.icon" class="w-5 h-5" :class="config.color" />
                <span class="text-sm text-muted">{{ config.label }}</span>
              </div>
              <p class="text-xl font-bold" :class="config.color">{{ formatCurrency(report?.cash_transactions?.[type] || 0) }}</p>
              <p class="text-xs text-muted mt-1 flex items-center gap-1">
                <PhPlus class="w-3 h-3" />
                Lançar {{ config.singular.toLowerCase() }}
              </p>
            </button>
          </div>

          <!-- Transactions List -->
          <div class="space-y-3">
            <div
              v-for="transaction in transactions"
              :key="transaction.id"
              class="bg-secondary/30 rounded-2xl p-4 flex items-center justify-between"
            >
              <div class="flex items-start gap-3">
                <div class="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center">
                  <component :is="transactionTypeConfig[transaction.type as TransactionType]?.icon" class="w-5 h-5" :class="transactionTypeConfig[transaction.type as TransactionType]?.color" />
                </div>
                <div>
                  <p class="font-medium text-text dark:text-white">{{ transaction.description }}</p>
                  <div class="flex items-center gap-2 text-sm text-muted flex-wrap">
                    <span class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs">{{ transactionTypeConfig[transaction.type as TransactionType]?.singular }}</span>
                    <span v-if="transaction.payment_method" class="px-2 py-0.5 bg-secondary/50 rounded-full text-xs">
                      {{ PAYMENT_METHOD_LABELS[transaction.payment_method] }}
                    </span>
                    <span>{{ formatDateTime(transaction.created_at) }}</span>
                  </div>
                </div>
              </div>
              <div class="flex items-center gap-2">
                <span class="font-semibold" :class="transactionTypeConfig[transaction.type as TransactionType]?.color">{{ formatCurrency(transaction.amount) }}</span>
                <button @click="deleteTransaction(transaction)" :disabled="transactionLoading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                  <PhTrash class="w-4 h-4" />
                </button>
              </div>
            </div>

            <div v-if="transactions.length === 0" class="text-center py-12 text-muted">
              <PhWallet class="w-12 h-12 mx-auto mb-4 opacity-50" />
              <p>Nenhuma transação neste período</p>
            </div>
          </div>
        </div>

        <!-- Conferência Tab -->
        <div v-else-if="activeTab === 'conferencia'" class="p-6 space-y-6">
          <div>
            <h3 class="text-lg font-semibold text-text dark:text-white">Conferência de Faturamento</h3>
            <p class="text-sm text-muted">Compare o valor calculado pelo sistema com o valor apurado, para qualquer período — sem precisar abrir ou fechar caixa.</p>
          </div>

          <!-- Registration form -->
          <form @submit.prevent="saveReconciliation" class="bg-secondary/30 rounded-2xl p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Data Inicial *</label>
                <input v-model="reconciliationForm.start_date" type="date" required class="w-full px-4 py-2 bg-white dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Data Final *</label>
                <input v-model="reconciliationForm.end_date" type="date" required class="w-full px-4 py-2 bg-white dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor Contado (R$) *</label>
                <input v-model="reconciliationForm.counted_amount" type="number" step="0.01" min="0" required class="w-full px-4 py-2 bg-white dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Observação</label>
              <input v-model="reconciliationForm.note" type="text" maxlength="500" placeholder="Opcional" class="w-full px-4 py-2 bg-white dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div v-if="Object.keys(reconciliationErrors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in reconciliationErrors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>
            <div class="flex justify-end">
              <button type="submit" :disabled="reconciliationLoading" class="px-6 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Registrar Conferência
              </button>
            </div>
          </form>

          <!-- History -->
          <div class="space-y-3">
            <h4 class="text-sm font-medium text-muted">Histórico</h4>
            <div
              v-for="reconciliation in reconciliations"
              :key="reconciliation.id"
              class="bg-secondary/30 rounded-2xl p-4 flex items-center justify-between flex-wrap gap-3"
            >
              <div>
                <p class="font-medium text-text dark:text-white">
                  {{ new Date(reconciliation.start_date).toLocaleDateString('pt-BR') }} - {{ new Date(reconciliation.end_date).toLocaleDateString('pt-BR') }}
                </p>
                <div class="flex items-center gap-2 text-sm text-muted flex-wrap">
                  <span>Esperado: {{ formatCurrency(reconciliation.expected_amount) }}</span>
                  <span>Contado: {{ formatCurrency(reconciliation.counted_amount) }}</span>
                  <span v-if="reconciliation.note">{{ reconciliation.note }}</span>
                  <span>por {{ reconciliation.creator?.name }} em {{ formatDateTime(reconciliation.created_at) }}</span>
                </div>
              </div>
              <span
                class="font-semibold"
                :class="parseFloat(reconciliation.difference_amount) === 0 ? 'text-muted' : (parseFloat(reconciliation.difference_amount) > 0 ? 'text-success' : 'text-danger')"
              >
                {{ parseFloat(reconciliation.difference_amount) > 0 ? '+' : '' }}{{ formatCurrency(reconciliation.difference_amount) }}
              </span>
            </div>

            <div v-if="reconciliations.length === 0" class="text-center py-12 text-muted">
              <PhScales class="w-12 h-12 mx-auto mb-4 opacity-50" />
              <p>Nenhuma conferência registrada</p>
            </div>
          </div>
        </div>

        <!-- Desempenho Tab -->
        <div v-else-if="activeTab === 'desempenho'" class="p-6 space-y-6">
          <div>
            <h3 class="text-lg font-semibold text-text dark:text-white">Desempenho por Profissional</h3>
            <p class="text-sm text-muted">{{ periodLabel }}</p>
          </div>

          <div v-if="professionalsPerformanceLoading" class="flex items-center justify-center py-20">
            <div class="w-8 h-8 border-4 border-teal-600 border-t-transparent rounded-full animate-spin"></div>
          </div>

          <div v-else-if="professionalsPerformance.length === 0" class="text-center py-12 text-muted">
            <PhTrophy class="w-12 h-12 mx-auto mb-4 opacity-50" />
            <p>Nenhum profissional cadastrado</p>
          </div>

          <div v-else class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border/50 text-muted">
                  <th class="w-8"></th>
                  <th class="text-left py-2 font-medium">Profissional</th>
                  <th class="text-right py-2 font-medium">Faturamento</th>
                  <th class="text-right py-2 font-medium">Comissão</th>
                  <th class="text-right py-2 font-medium">Atendimentos</th>
                  <th class="text-right py-2 font-medium">Ticket Médio</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="prof in professionalsPerformance" :key="prof.id">
                  <tr
                    tabindex="0"
                    role="button"
                    :aria-expanded="expandedProfessionalId === prof.id"
                    :aria-label="`Ver serviços mais realizados por ${prof.name}`"
                    @click="toggleProfessionalExpand(prof.id)"
                    @keydown.enter.prevent="toggleProfessionalExpand(prof.id)"
                    @keydown.space.prevent="toggleProfessionalExpand(prof.id)"
                    class="border-b border-border/50 hover:bg-white dark:hover:bg-zinc-800 focus-visible:ring-2 focus-visible:ring-teal-600 cursor-pointer transition-colors"
                  >
                    <td class="py-3 text-muted">
                      <PhCaretDown v-if="expandedProfessionalId === prof.id" class="w-4 h-4" />
                      <PhCaretRight v-else class="w-4 h-4" />
                    </td>
                    <td class="py-3 font-medium text-text dark:text-white">{{ prof.name }}</td>
                    <td class="py-3 text-right font-semibold text-teal-600">{{ formatCurrency(prof.revenue) }}</td>
                    <td class="py-3 text-right text-danger">{{ formatCurrency(prof.commission) }}</td>
                    <td class="py-3 text-right text-muted">{{ prof.services_count }}</td>
                    <td class="py-3 text-right text-muted">{{ formatCurrency(prof.avg_ticket) }}</td>
                  </tr>
                  <tr v-if="expandedProfessionalId === prof.id" class="bg-secondary/20">
                    <td colspan="6" class="p-4">
                      <p class="text-xs font-medium text-muted mb-3">Serviços mais realizados</p>
                      <div v-if="prof.top_services.length" class="space-y-2">
                        <div
                          v-for="(service, idx) in prof.top_services"
                          :key="idx"
                          class="flex items-center justify-between px-4 py-2 bg-white dark:bg-zinc-800 rounded-xl text-sm"
                        >
                          <span class="font-medium text-text dark:text-white">{{ service.name }}</span>
                          <div class="flex items-center gap-4">
                            <span class="text-muted">{{ service.count }}x</span>
                            <span class="font-semibold text-teal-600">{{ formatCurrency(service.total) }}</span>
                          </div>
                        </div>
                      </div>
                      <p v-else class="text-sm text-muted">Nenhum atendimento no período</p>
                    </td>
                  </tr>
                </template>
              </tbody>
            </table>
          </div>
        </div>
      </div>

      <!-- Expense Modal -->
      <div v-if="showExpenseModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeExpenseModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingExpense ? 'Editar' : 'Nova' }} Despesa
            </h3>
            <button @click="closeExpenseModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveExpense" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Data *</label>
              <input v-model="expenseForm.expense_date" type="date" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div>
              <label id="expense-category-label" class="block text-sm font-medium text-text dark:text-white mb-2">Categorias</label>
              <MultiSelect v-model="expenseForm.category_ids" :options="expenseCategoryOptions" placeholder="Selecione categorias" aria-labelledby="expense-category-label" :error="firstError(errors, 'category_ids')" />
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Descrição *</label>
              <input v-model="expenseForm.description" type="text" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor (R$) *</label>
              <input v-model="expenseForm.amount" type="number" step="0.01" min="0.01" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div v-if="Object.keys(errors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in errors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeExpenseModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="expenseLoading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                {{ editingExpense ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <!-- Transaction Modal -->
      <div v-if="showTransactionModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeTransactionModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              Nova {{ transactionTypeConfig[transactionForm.type].singular }}
            </h3>
            <button @click="closeTransactionModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveTransaction" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Descrição *</label>
              <input v-model="transactionForm.description" type="text" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor (R$) *</label>
                <input v-model="transactionForm.amount" type="number" step="0.01" min="0.01" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Forma de Pagamento</label>
                <select v-model="transactionForm.payment_method" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
                  <option v-for="m in PAYMENT_METHODS" :key="m" :value="m">{{ PAYMENT_METHOD_LABELS[m] }}</option>
                </select>
              </div>
            </div>
            <div v-if="Object.keys(transactionErrors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in transactionErrors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeTransactionModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="transactionLoading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                Criar
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
