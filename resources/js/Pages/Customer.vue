<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import { PhArrowLeft, PhPencil, PhPhone, PhEnvelope, PhCake, PhCalendar, PhScissors, PhPackage, PhEye } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi, localDateStr } from '@/composables/useApi';

const api = useApi();

const page = usePage();
const customerId = computed(() => Number(page.props.customer?.id));

const customer = ref<any>(null);
const appointments = ref<any[]>([]);
const dailyEntries = ref<any[]>([]);
const servicePackagePurchases = ref<any[]>([]);
const loading = ref(true);

onMounted(async () => {
  if (!customerId.value) {
    loading.value = false;
    return;
  }
  try {
    const data = await api.get(`/customers/${customerId.value}`);
    customer.value = data;
    appointments.value = data.appointments || [];
    dailyEntries.value = data.daily_service_entries || [];
    servicePackagePurchases.value = data.service_package_purchases || [];
  } catch (e) {
    console.error('Erro ao carregar cliente:', e);
  } finally {
    loading.value = false;
  }
});

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value || 0);
}

function getPackageProgress(purchase: any) {
  if (!purchase.sessions_total) return 0;
  return Math.round((purchase.sessions_used / purchase.sessions_total) * 100);
}

function getPackageStatus(purchase: any) {
  if (purchase.sessions_remaining === 0) {
    return { label: 'Concluído', class: 'bg-gray-600/10 text-gray-600' };
  }
  return { label: 'Ativo', class: 'bg-green-600/10 text-green-600' };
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

        <div v-if="servicePackagePurchases.length > 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
            <PhPackage class="w-5 h-5 text-teal-600" />
            Pacotes
          </h3>
          <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
            <div
              v-for="purchase in servicePackagePurchases"
              :key="purchase.id"
              class="bg-secondary/30 dark:bg-zinc-800 rounded-xl p-4 border border-border/50"
            >
              <div class="flex items-start justify-between mb-3">
                <h4 class="font-semibold text-text dark:text-white">{{ purchase.template_name }}</h4>
                <span
                  :class="getPackageStatus(purchase).class"
                  class="px-2 py-1 rounded-full text-xs font-medium"
                >
                  {{ getPackageStatus(purchase).label }}
                </span>
              </div>
              <p class="text-xs text-muted mb-3">
                Comprado em {{ new Date(purchase.purchase_date).toLocaleDateString('pt-BR') }}
              </p>
              <div class="mb-2">
                <div class="flex items-center justify-between text-xs mb-1">
                  <span class="text-muted">Sessões</span>
                  <span class="font-medium text-text dark:text-white">
                    {{ purchase.sessions_used }} / {{ purchase.sessions_total }}
                  </span>
                </div>
                <div class="h-2 bg-gray-200 dark:bg-zinc-700 rounded-full overflow-hidden">
                  <div
                    class="h-full bg-teal-600 rounded-full transition-all"
                    :style="{ width: `${getPackageProgress(purchase)}%` }"
                  ></div>
                </div>
              </div>
              <p class="text-sm font-semibold text-teal-600">
                {{ purchase.sessions_remaining }} restante(s)
              </p>
            </div>
          </div>
        </div>

        <div v-if="servicePackagePurchases.length === 0 && !loading" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
            <PhPackage class="w-5 h-5 text-teal-600" />
            Pacotes
          </h3>
          <div class="text-center py-8 text-muted">
            <PhPackage class="w-10 h-10 mx-auto mb-3 opacity-50" />
            <p class="text-sm">Nenhum pacote adquirido</p>
            <button @click="router.visit('/pacotes')" class="mt-2 text-sm text-teal-600 hover:underline">
              Ver pacotes disponíveis
            </button>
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
                    {{ new Date(apt.scheduled_at).toLocaleDateString('pt-BR') }}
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
                    {{ formatCurrency(apt.total_price) }}
                  </td>
                </tr>
              </tbody>
            </table>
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
                    {{ formatCurrency(entry.price) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <div v-if="appointments.length === 0 && dailyEntries.length === 0 && !loading" class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 text-center text-muted">
          <PhCalendar class="w-10 h-10 mx-auto mb-3 opacity-50" />
          <p>Nenhum agendamento ou lançamento encontrado</p>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
