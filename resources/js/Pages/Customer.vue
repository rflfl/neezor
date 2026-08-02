<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { PhArrowLeft, PhPencil, PhPhone, PhEnvelope, PhCake, PhCalendar, PhScissors, PhCurrencyCircleDollar, PhTrophy, PhCaretLeft, PhCaretRight, PhGift } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';

const api = useApi();

const page = usePage();
const customerId = computed(() => Number(page.props.customer?.id));
const isAdmin = computed(() => (page.props.auth as any)?.user?.role === 'admin');

const customer = ref<any>(null);
const loading = ref(true);

const appointments = ref<any[]>([]);
const appointmentsPage = ref(1);
const appointmentsLastPage = ref(1);

const dailyEntries = ref<any[]>([]);
const entriesPage = ref(1);
const entriesLastPage = ref(1);

const loyaltyHistory = ref<any[]>([]);
const loyaltyPage = ref(1);
const loyaltyLastPage = ref(1);

const adjustPoints = ref<number | null>(null);
const adjustReason = ref('');
const adjustingLoyalty = ref(false);
const adjustError = ref('');
const showAdjustForm = ref(false);

onMounted(async () => {
  if (!customerId.value) {
    loading.value = false;
    return;
  }
  try {
    const data = await api.get(`/customers/${customerId.value}`);
    customer.value = data;
  } catch (e) {
    console.error('Erro ao carregar cliente:', e);
  } finally {
    loading.value = false;
  }

  fetchAppointments();
  fetchDailyEntries();
  fetchLoyaltyHistory();
});

async function fetchAppointments() {
  try {
    const data = await api.get(`/appointments?customer_id=${customerId.value}&page=${appointmentsPage.value}`);
    appointments.value = data.data || [];
    appointmentsPage.value = data.current_page || 1;
    appointmentsLastPage.value = data.last_page || 1;
  } catch (e) {
    console.error('Erro ao carregar agendamentos:', e);
  }
}

function goToAppointmentsPage(target: number) {
  if (target < 1 || target > appointmentsLastPage.value || target === appointmentsPage.value) return;
  appointmentsPage.value = target;
  fetchAppointments();
}

async function fetchDailyEntries() {
  try {
    const data = await api.get(`/daily-service-entries?customer_id=${customerId.value}&page=${entriesPage.value}`);
    dailyEntries.value = data.data || [];
    entriesPage.value = data.current_page || 1;
    entriesLastPage.value = data.last_page || 1;
  } catch (e) {
    console.error('Erro ao carregar lançamentos:', e);
  }
}

function goToEntriesPage(target: number) {
  if (target < 1 || target > entriesLastPage.value || target === entriesPage.value) return;
  entriesPage.value = target;
  fetchDailyEntries();
}

async function fetchLoyaltyHistory() {
  try {
    const data = await api.get(`/customers/${customerId.value}/loyalty-history?page=${loyaltyPage.value}`);
    loyaltyHistory.value = data.data || [];
    loyaltyPage.value = data.current_page || 1;
    loyaltyLastPage.value = data.last_page || 1;
  } catch (e) {
    console.error('Erro ao carregar histórico de pontos:', e);
  }
}

function goToLoyaltyPage(target: number) {
  if (target < 1 || target > loyaltyLastPage.value || target === loyaltyPage.value) return;
  loyaltyPage.value = target;
  fetchLoyaltyHistory();
}

const loyaltyTypeLabels: Record<string, string> = {
  earn: 'Ganho',
  redeem: 'Resgate',
  reversal: 'Estorno',
  refund: 'Reembolso',
  adjustment: 'Ajuste manual',
};

async function submitAdjustment() {
  adjustError.value = '';
  if (!adjustPoints.value || !adjustReason.value.trim()) {
    adjustError.value = 'Informe os pontos e o motivo.';
    return;
  }
  adjustingLoyalty.value = true;
  try {
    const result = await api.post<{ balance: number }>(`/customers/${customerId.value}/loyalty-adjustments`, {
      points: adjustPoints.value,
      reason: adjustReason.value,
    });
    if (customer.value?.stats) {
      customer.value.stats.loyalty_balance = result.balance;
    }
    adjustPoints.value = null;
    adjustReason.value = '';
    showAdjustForm.value = false;
    loyaltyPage.value = 1;
    fetchLoyaltyHistory();
  } catch (e: any) {
    adjustError.value = e?.response?.data?.errors?.points?.[0]
      || e?.response?.data?.errors?.reason?.[0]
      || 'Não foi possível ajustar os pontos.';
  } finally {
    adjustingLoyalty.value = false;
  }
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value || 0);
}

function formatAppointmentDate(apt: any) {
  if (!apt.appointment_date) return '-';
  const date = new Date(`${apt.appointment_date}T${apt.starts_at || '00:00'}`);
  return date.toLocaleDateString('pt-BR');
}

function goBack() {
  router.visit('/clientes');
}
</script>

<template>
  <AppLayout title="Cliente">
    <div class="space-y-6">
      <div class="flex items-center gap-4">
        <button @click="goBack" class="p-2 text-muted hover:text-text transition-colors">
          <PhArrowLeft class="w-5 h-5" />
        </button>
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Cliente</h2>
          <p class="text-muted">Detalhes do cliente</p>
        </div>
      </div>

      <div v-if="loading" class="flex items-center justify-center py-20">
        <div class="w-8 h-8 border-4 border-teal-600 border-t-transparent rounded-full animate-spin"></div>
      </div>

      <div v-else-if="customer" class="space-y-6">
        <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <div class="flex items-start justify-between mb-6">
            <div class="flex items-center gap-4">
              <div class="w-16 h-16 rounded-full bg-teal-600/20 flex items-center justify-center">
                <span class="text-teal-600 text-2xl font-semibold">{{ customer.name?.charAt(0) }}</span>
              </div>
              <div>
                <h3 class="text-xl font-semibold text-text dark:text-white">{{ customer.name }}</h3>
                <span
                  :class="customer.active ? 'bg-green-600/10 text-green-600' : 'bg-red-600/10 text-red-600'"
                  class="px-2 py-1 rounded-full text-xs font-medium"
                >
                  {{ customer.active ? 'Ativo' : 'Inativo' }}
                </span>
              </div>
            </div>
            <button @click="router.visit(`/clientes`)" class="p-2 text-muted hover:text-teal-600 transition-colors">
              <PhPencil class="w-5 h-5" />
            </button>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="flex items-center gap-3 p-3 bg-secondary/30 dark:bg-zinc-800 rounded-xl">
              <PhPhone class="w-5 h-5 text-muted" />
              <div>
                <p class="text-xs text-muted">Telefone</p>
                <p class="font-medium text-text dark:text-white">{{ customer.phone }}</p>
              </div>
            </div>
            <div v-if="customer.email" class="flex items-center gap-3 p-3 bg-secondary/30 dark:bg-zinc-800 rounded-xl">
              <PhEnvelope class="w-5 h-5 text-muted" />
              <div>
                <p class="text-xs text-muted">Email</p>
                <p class="font-medium text-text dark:text-white">{{ customer.email }}</p>
              </div>
            </div>
            <div v-if="customer.birth_date" class="flex items-center gap-3 p-3 bg-secondary/30 dark:bg-zinc-800 rounded-xl">
              <PhCake class="w-5 h-5 text-muted" />
              <div>
                <p class="text-xs text-muted">Nascimento</p>
                <p class="font-medium text-text dark:text-white">{{ new Date(customer.birth_date).toLocaleDateString('pt-BR') }}</p>
              </div>
            </div>
            <div class="flex items-center gap-3 p-3 bg-secondary/30 dark:bg-zinc-800 rounded-xl">
              <PhCalendar class="w-5 h-5 text-muted" />
              <div>
                <p class="text-xs text-muted">Cliente desde</p>
                <p class="font-medium text-text dark:text-white">{{ customer.created_at ? new Date(customer.created_at).toLocaleDateString('pt-BR') : '-' }}</p>
              </div>
            </div>
          </div>

          <div v-if="customer.notes" class="mt-4 p-4 bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-xl">
            <p class="text-sm text-yellow-800 dark:text-yellow-200">{{ customer.notes }}</p>
          </div>
        </div>

        <!-- Histórico: resumo -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <h3 class="text-lg font-semibold text-text dark:text-white mb-4">Histórico</h3>
          <div v-if="customer.stats" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="bg-secondary/30 rounded-2xl p-4">
              <div class="flex items-center gap-2 mb-1">
                <PhCurrencyCircleDollar class="w-4 h-4 text-success" />
                <span class="text-xs text-muted">Total gasto</span>
              </div>
              <p class="text-xl font-bold text-text dark:text-white">{{ formatCurrency(customer.stats.total_spent) }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-4">
              <div class="flex items-center gap-2 mb-1">
                <PhCurrencyCircleDollar class="w-4 h-4 text-teal-600" />
                <span class="text-xs text-muted">Ticket médio</span>
              </div>
              <p class="text-xl font-bold text-text dark:text-white">{{ formatCurrency(customer.stats.avg_ticket) }}</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-4">
              <div class="flex items-center gap-2 mb-1">
                <PhScissors class="w-4 h-4 text-muted" />
                <span class="text-xs text-muted">Serviço favorito</span>
              </div>
              <p v-if="customer.stats.favorite_service" class="text-sm font-semibold text-text dark:text-white">
                {{ customer.stats.favorite_service.name }} <span class="text-muted font-normal">({{ customer.stats.favorite_service.count }}x)</span>
              </p>
              <p v-else class="text-sm text-muted">Nenhum atendimento ainda</p>
            </div>
            <div class="bg-secondary/30 rounded-2xl p-4">
              <div class="flex items-center gap-2 mb-1">
                <PhTrophy class="w-4 h-4 text-muted" />
                <span class="text-xs text-muted">Profissional favorito</span>
              </div>
              <p v-if="customer.stats.favorite_professional" class="text-sm font-semibold text-text dark:text-white">
                {{ customer.stats.favorite_professional.name }} <span class="text-muted font-normal">({{ customer.stats.favorite_professional.count }}x)</span>
              </p>
              <p v-else class="text-sm text-muted">Nenhum atendimento ainda</p>
            </div>
            <div v-if="customer.stats?.loyalty_balance !== undefined" class="bg-secondary/30 rounded-2xl p-4">
              <div class="flex items-center gap-2 mb-1">
                <PhGift class="w-4 h-4 text-primary" />
                <span class="text-xs text-muted">Pontos de fidelidade</span>
              </div>
              <p class="text-xl font-bold text-text dark:text-white">{{ customer.stats.loyalty_balance }}</p>
            </div>
          </div>
        </div>

        <div v-if="appointments.length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
            <PhCalendar class="w-5 h-5 text-teal-600" />
            Agendamentos
          </h3>
          <div class="overflow-x-auto">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border/50">
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Data</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Serviço</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Profissional</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Status</th>
                  <th class="text-right py-3 px-4 text-sm font-medium text-muted">Valor</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="apt in appointments"
                  :key="apt.id"
                  class="border-b border-border/30 hover:bg-secondary/20 transition-colors"
                >
                  <td class="py-3 px-4 text-sm text-text dark:text-white">
                    {{ formatAppointmentDate(apt) }}
                  </td>
                  <td class="py-3 px-4 text-sm text-muted">
                    {{ apt.service?.name }}
                  </td>
                  <td class="py-3 px-4 text-sm text-muted">
                    {{ apt.professional?.name }}
                  </td>
                  <td class="py-3 px-4">
                    <span
                      :class="{
                        'bg-yellow-600/10 text-yellow-600': apt.status === 'scheduled',
                        'bg-green-600/10 text-green-600': apt.status === 'completed',
                        'bg-red-600/10 text-red-600': apt.status === 'cancelled',
                      }"
                      class="px-2 py-1 rounded-full text-xs font-medium"
                    >
                      {{ apt.status }}
                    </span>
                  </td>
                  <td class="py-3 px-4 text-right font-medium text-teal-600">
                    {{ formatCurrency(apt.service_price) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="appointmentsLastPage > 1" class="flex items-center justify-between mt-4">
            <p class="text-sm text-muted">Página {{ appointmentsPage }} de {{ appointmentsLastPage }}</p>
            <div class="flex items-center gap-1">
              <button
                :disabled="appointmentsPage <= 1"
                @click="goToAppointmentsPage(appointmentsPage - 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Página anterior de agendamentos"
              >
                <PhCaretLeft class="w-4 h-4" />
              </button>
              <button
                :disabled="appointmentsPage >= appointmentsLastPage"
                @click="goToAppointmentsPage(appointmentsPage + 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Próxima página de agendamentos"
              >
                <PhCaretRight class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>

        <div v-if="dailyEntries.length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
            <PhScissors class="w-5 h-5 text-teal-600" />
            Lançamentos Diários
          </h3>
          <div class="overflow-x-auto">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border/50">
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Data</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Serviço</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Profissional</th>
                  <th class="text-right py-3 px-4 text-sm font-medium text-muted">Valor</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="entry in dailyEntries"
                  :key="entry.id"
                  class="border-b border-border/30 hover:bg-secondary/20 transition-colors"
                >
                  <td class="py-3 px-4 text-sm text-text dark:text-white">
                    {{ new Date(entry.service_date).toLocaleDateString('pt-BR') }}
                  </td>
                  <td class="py-3 px-4 text-sm text-muted">
                    {{ entry.service?.name }}
                  </td>
                  <td class="py-3 px-4 text-sm text-muted">
                    {{ entry.professional?.name }}
                  </td>
                  <td class="py-3 px-4 text-right font-medium text-teal-600">
                    {{ formatCurrency(entry.gross_amount) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <div v-if="entriesLastPage > 1" class="flex items-center justify-between mt-4">
            <p class="text-sm text-muted">Página {{ entriesPage }} de {{ entriesLastPage }}</p>
            <div class="flex items-center gap-1">
              <button
                :disabled="entriesPage <= 1"
                @click="goToEntriesPage(entriesPage - 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Página anterior de lançamentos"
              >
                <PhCaretLeft class="w-4 h-4" />
              </button>
              <button
                :disabled="entriesPage >= entriesLastPage"
                @click="goToEntriesPage(entriesPage + 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Próxima página de lançamentos"
              >
                <PhCaretRight class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>

        <div v-if="customer.stats?.loyalty_balance !== undefined" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-semibold text-text dark:text-white flex items-center gap-2">
              <PhGift class="w-5 h-5 text-primary" />
              Fidelização
            </h3>
            <button
              v-if="isAdmin"
              @click="showAdjustForm = !showAdjustForm"
              class="text-sm text-primary hover:underline"
            >
              Ajustar pontos
            </button>
          </div>

          <div v-if="showAdjustForm" class="mb-4 p-4 bg-secondary/30 rounded-xl space-y-3">
            <div class="flex gap-3">
              <input
                v-model.number="adjustPoints"
                type="number"
                placeholder="Pontos (+/-)"
                class="w-40 px-3 py-2 rounded-lg border border-border/50 bg-white dark:bg-zinc-800 text-text dark:text-white outline-none focus:ring-2 focus:ring-primary"
              />
              <input
                v-model="adjustReason"
                type="text"
                placeholder="Motivo"
                class="flex-1 px-3 py-2 rounded-lg border border-border/50 bg-white dark:bg-zinc-800 text-text dark:text-white outline-none focus:ring-2 focus:ring-primary"
              />
            </div>
            <p v-if="adjustError" class="text-sm text-danger">{{ adjustError }}</p>
            <button
              @click="submitAdjustment"
              :disabled="adjustingLoyalty"
              class="px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90 transition-colors disabled:opacity-50"
            >
              {{ adjustingLoyalty ? 'Salvando...' : 'Confirmar ajuste' }}
            </button>
          </div>

          <div v-if="loyaltyHistory.length > 0" class="overflow-x-auto">
            <table class="w-full">
              <thead>
                <tr class="border-b border-border/50">
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Data</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Tipo</th>
                  <th class="text-left py-3 px-4 text-sm font-medium text-muted">Motivo</th>
                  <th class="text-right py-3 px-4 text-sm font-medium text-muted">Pontos</th>
                </tr>
              </thead>
              <tbody>
                <tr
                  v-for="tx in loyaltyHistory"
                  :key="tx.id"
                  class="border-b border-border/30 hover:bg-secondary/20 transition-colors"
                >
                  <td class="py-3 px-4 text-sm text-text dark:text-white">
                    {{ new Date(tx.created_at).toLocaleDateString('pt-BR') }}
                  </td>
                  <td class="py-3 px-4 text-sm text-muted">{{ loyaltyTypeLabels[tx.type] || tx.type }}</td>
                  <td class="py-3 px-4 text-sm text-muted">{{ tx.reason || '-' }}</td>
                  <td class="py-3 px-4 text-right font-medium" :class="tx.points >= 0 ? 'text-success' : 'text-danger'">
                    {{ tx.points >= 0 ? '+' : '' }}{{ tx.points }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
          <p v-else class="text-sm text-muted">Nenhuma movimentação de pontos ainda</p>

          <div v-if="loyaltyLastPage > 1" class="flex items-center justify-between mt-4">
            <p class="text-sm text-muted">Página {{ loyaltyPage }} de {{ loyaltyLastPage }}</p>
            <div class="flex items-center gap-1">
              <button
                :disabled="loyaltyPage <= 1"
                @click="goToLoyaltyPage(loyaltyPage - 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Página anterior de fidelização"
              >
                <PhCaretLeft class="w-4 h-4" />
              </button>
              <button
                :disabled="loyaltyPage >= loyaltyLastPage"
                @click="goToLoyaltyPage(loyaltyPage + 1)"
                class="p-2 rounded-lg border border-border/50 text-muted hover:text-teal-600 hover:border-teal-600 transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                aria-label="Próxima página de fidelização"
              >
                <PhCaretRight class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>

        <div v-if="appointments.length === 0 && dailyEntries.length === 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 text-center text-muted">
          <PhCalendar class="w-10 h-10 mx-auto mb-3 opacity-50" />
          <p>Nenhum histórico ainda</p>
        </div>
      </div>

      <div v-else class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 text-center text-muted">
        <p>Não foi possível carregar os dados do cliente.</p>
      </div>
    </div>
  </AppLayout>
</template>
