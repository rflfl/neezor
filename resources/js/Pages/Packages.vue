<script setup lang="ts">
import { ref, reactive, computed, onMounted } from 'vue';
import { PhPackage, PhPlus, PhX, PhPencil, PhTrash, PhMagnifyingGlass, PhCurrencyCircleDollar } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi, localDateStr } from '@/composables/useApi';
import { PAYMENT_METHODS, PAYMENT_METHOD_LABELS } from '@/lib/paymentMethod';

const api = useApi();

const templates = ref([]);
const purchases = ref([]);
const customers = ref([]);
const cashRegister = ref<any>(null);
const searchCustomer = ref('');
const selectedCustomer = ref<any>(null);
const showTemplateModal = ref(false);
const showSellModal = ref(false);
const editingTemplate = ref(null);

const templateInitialState = {
  name: '',
  sessions_quantity: 4,
  price: 0,
  is_active: true,
};
const templateForm = reactive({ ...templateInitialState });
const templateErrors = ref<Record<string, string[]>>({});

const sellInitialState = {
  customer_id: '',
  package_template_id: '',
  payment_method: 'pix',
};
const sellForm = reactive({ ...sellInitialState });
const sellErrors = ref<Record<string, string[]>>({});

const loading = ref(false);

onMounted(() => {
  fetchTemplates();
  fetchPurchases();
  fetchCashRegister();
});

async function fetchTemplates() {
  try {
    const data = await api.get('/service-package-templates');
    templates.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar modelos:', e);
  }
}

async function fetchPurchases() {
  try {
    const data = await api.get('/service-package-purchases');
    purchases.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar compras:', e);
  }
}

async function fetchCashRegister() {
  try {
    cashRegister.value = await api.get('/cash-registers/open');
  } catch (e) {
    cashRegister.value = null;
  }
}

async function searchCustomers(query: string) {
  if (query.length < 2) {
    customers.value = [];
    return;
  }
  try {
    const data = await api.get(`/customers?search=${query}&active=true&all=true`);
    customers.value = Array.isArray(data) ? data : (data.data || []);
  } catch (e) {
    console.error('Erro ao buscar clientes:', e);
  }
}

function openTemplateModal(template = null) {
  if (template) {
    editingTemplate.value = template;
    templateForm.name = template.name;
    templateForm.sessions_quantity = template.sessions_quantity;
    templateForm.price = template.price;
    templateForm.is_active = template.is_active;
  } else {
    editingTemplate.value = null;
    Object.assign(templateForm, templateInitialState);
    templateErrors.value = {};
  }
  showTemplateModal.value = true;
}

function closeTemplateModal() {
  showTemplateModal.value = false;
  editingTemplate.value = null;
  Object.assign(templateForm, templateInitialState);
  templateErrors.value = {};
}

async function saveTemplate() {
  loading.value = true;
  templateErrors.value = {};
  try {
    if (editingTemplate.value) {
      await api.put(`/service-package-templates/${editingTemplate.value.id}`, { ...templateForm });
    } else {
      await api.post('/service-package-templates', { ...templateForm });
    }
    closeTemplateModal();
    fetchTemplates();
  } catch (e: any) {
    if (e.response?.data?.errors) {
      templateErrors.value = e.response.data.errors;
    } else {
      console.error('Erro ao salvar modelo:', e);
    }
  } finally {
    loading.value = false;
  }
}

async function deleteTemplate(template: any) {
  if (confirm(`Tem certeza que deseja excluir "${template.name}"?`)) {
    loading.value = true;
    try {
      await api.delete(`/service-package-templates/${template.id}`);
      fetchTemplates();
    } catch (e: any) {
      console.error('Erro ao excluir modelo:', e);
    } finally {
      loading.value = false;
    }
  }
}

function openSellModal() {
  Object.assign(sellForm, sellInitialState);
  sellErrors.value = {};
  customers.value = [];
  searchCustomer.value = '';
  selectedCustomer.value = null;
  showSellModal.value = true;
}

function closeSellModal() {
  showSellModal.value = false;
  Object.assign(sellForm, sellInitialState);
  sellErrors.value = {};
  customers.value = [];
  searchCustomer.value = '';
  selectedCustomer.value = null;
}

async function sellPackage() {
  if (!sellForm.customer_id || !sellForm.package_template_id) {
    return;
  }
  loading.value = true;
  sellErrors.value = {};
  try {
    await api.post('/service-package-purchases', { ...sellForm });
    closeSellModal();
    fetchPurchases();
    fetchCashRegister();
  } catch (e: any) {
    if (e.response?.data?.errors) {
      sellErrors.value = e.response.data.errors;
    } else {
      console.error('Erro ao vender pacote:', e);
    }
  } finally {
    loading.value = false;
  }
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value || 0);
}

function pricePerSession(template: any) {
  if (!template.sessions_quantity) return formatCurrency(0);
  return formatCurrency(template.price / template.sessions_quantity);
}

function getPurchaseStatus(purchase: any) {
  if (purchase.sessions_remaining === 0) {
    return { label: 'Concluído', class: 'bg-gray-600/10 text-gray-600' };
  }
  return { label: 'Ativo', class: 'bg-green-600/10 text-green-600' };
}

const hasOpenCashRegister = computed(() => cashRegister.value !== null);
</script>

<template>
  <AppLayout title="Pacotes de Serviços">
    <div class="space-y-6">
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Pacotes de Serviços</h2>
          <p class="text-muted">Gerencie modelos de pacotes e vendas</p>
        </div>
        <div class="flex items-center gap-3">
          <button
            @click="openSellModal"
            :disabled="!hasOpenCashRegister"
            :class="[
              'inline-flex items-center gap-2 px-4 py-2 rounded-xl transition-colors',
              hasOpenCashRegister
                ? 'bg-teal-600 text-white hover:bg-teal-700'
                : 'bg-gray-300 text-gray-500 cursor-not-allowed'
            ]"
          >
            <PhPlus class="w-5 h-5" />
            Vender Pacote
          </button>
          <button
            @click="openTemplateModal()"
            class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
          >
            <PhPlus class="w-5 h-5" />
            Novo Modelo
          </button>
        </div>
      </div>

      <div v-if="!hasOpenCashRegister" class="bg-yellow-50 dark:bg-yellow-900/20 border border-yellow-200 dark:border-yellow-800 rounded-2xl p-4 flex items-center gap-3">
        <span class="w-3 h-3 rounded-full bg-yellow-600"></span>
        <p class="text-sm text-yellow-800 dark:text-yellow-200">
          Caixa fechado. Abra o caixa para vender pacotes.
        </p>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
        <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
          <PhPackage class="w-5 h-5 text-teal-600" />
          Modelos de Pacote
        </h3>

        <div v-if="templates.length === 0" class="text-center py-12 text-muted">
          <PhPackage class="w-12 h-12 mx-auto mb-4 opacity-50" />
          <p>Nenhum modelo de pacote criado</p>
          <button @click="openTemplateModal()" class="mt-4 text-teal-600 hover:underline">
            Criar primeiro modelo
          </button>
        </div>

        <div v-else class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div
            v-for="template in templates"
            :key="template.id"
            class="bg-secondary/30 dark:bg-zinc-800 rounded-xl p-5 border border-border/50"
          >
            <div class="flex items-start justify-between mb-3">
              <h4 class="font-semibold text-text dark:text-white">{{ template.name }}</h4>
              <span
                :class="template.is_active ? 'bg-green-600/10 text-green-600' : 'bg-red-600/10 text-red-600'"
                class="px-2 py-1 rounded-full text-xs font-medium"
              >
                {{ template.is_active ? 'Ativo' : 'Inativo' }}
              </span>
            </div>

            <div class="space-y-2 text-sm mb-4">
              <div class="flex items-center justify-between">
                <span class="text-muted flex items-center gap-1">
                  <PhCurrencyCircleDollar class="w-4 h-4" />
                  Valor total
                </span>
                <span class="font-semibold text-teal-600">{{ formatCurrency(template.price) }}</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-muted">Sessões</span>
                <span>{{ template.sessions_quantity }} sessões</span>
              </div>
              <div class="flex items-center justify-between">
                <span class="text-muted">Por sessão</span>
                <span class="text-teal-600/80">{{ pricePerSession(template) }}</span>
              </div>
            </div>

            <div class="flex justify-end gap-2 pt-3 border-t border-border/50">
              <button @click="openTemplateModal(template)" class="p-2 text-muted hover:text-teal-600 transition-colors">
                <PhPencil class="w-4 h-4" />
              </button>
              <button @click="deleteTemplate(template)" :disabled="loading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                <PhTrash class="w-4 h-4" />
              </button>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
        <h3 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
          <PhCurrencyCircleDollar class="w-5 h-5 text-teal-600" />
          Pacotes Vendidos
        </h3>

        <div v-if="purchases.length === 0" class="text-center py-12 text-muted">
          <PhPackage class="w-12 h-12 mx-auto mb-4 opacity-50" />
          <p>Nenhum pacote vendido ainda</p>
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full">
            <thead>
              <tr class="border-b border-border/50">
                <th class="text-left py-3 px-4 text-sm font-medium text-muted">Cliente</th>
                <th class="text-left py-3 px-4 text-sm font-medium text-muted">Pacote</th>
                <th class="text-center py-3 px-4 text-sm font-medium text-muted">Total</th>
                <th class="text-center py-3 px-4 text-sm font-medium text-muted">Usadas</th>
                <th class="text-center py-3 px-4 text-sm font-medium text-muted">Restantes</th>
                <th class="text-left py-3 px-4 text-sm font-medium text-muted">Data</th>
                <th class="text-center py-3 px-4 text-sm font-medium text-muted">Status</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="purchase in purchases"
                :key="purchase.id"
                class="border-b border-border/30 hover:bg-secondary/20 transition-colors"
              >
                <td class="py-3 px-4 font-medium text-text dark:text-white">
                  {{ purchase.customer?.name }}
                </td>
                <td class="py-3 px-4 text-muted">
                  {{ purchase.template?.name }}
                </td>
                <td class="py-3 px-4 text-center">
                  {{ purchase.sessions_total }}
                </td>
                <td class="py-3 px-4 text-center">
                  {{ purchase.sessions_total - purchase.sessions_remaining }}
                </td>
                <td class="py-3 px-4 text-center font-semibold text-teal-600">
                  {{ purchase.sessions_remaining }}
                </td>
                <td class="py-3 px-4 text-muted text-sm">
                  {{ purchase.purchase_date }}
                </td>
                <td class="py-3 px-4 text-center">
                  <span
                    :class="getPurchaseStatus(purchase).class"
                    class="px-2 py-1 rounded-full text-xs font-medium"
                  >
                    {{ getPurchaseStatus(purchase).label }}
                  </span>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </div>

      <div v-if="showTemplateModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeTemplateModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingTemplate ? 'Editar Modelo' : 'Novo Modelo de Pacote' }}
            </h3>
            <button @click="closeTemplateModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveTemplate" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Nome do Pacote *</label>
              <input
                v-model="templateForm.name"
                type="text"
                required
                placeholder="Ex: Pacote Manicure"
                class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Quantidade de Sessões *</label>
              <input
                v-model="templateForm.sessions_quantity"
                type="number"
                required
                min="1"
                class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              />
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor Total (R$) *</label>
              <input
                v-model="templateForm.price"
                type="number"
                required
                step="0.01"
                min="0"
                class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              />
            </div>
            <div v-if="editingTemplate" class="flex items-center gap-2">
              <input type="checkbox" v-model="templateForm.is_active" id="is_active" class="w-4 h-4 rounded border-border text-teal-600" />
              <label for="is_active" class="text-sm text-muted">Pacote ativo</label>
            </div>
            <div v-if="templateForm.price && templateForm.sessions_quantity" class="bg-secondary/30 dark:bg-zinc-800 rounded-xl p-4 text-sm">
              <span class="text-muted">Valor por sessão: </span>
              <span class="font-semibold text-teal-600">{{ pricePerSession({ price: templateForm.price, sessions_quantity: templateForm.sessions_quantity }) }}</span>
            </div>
            <div v-if="Object.keys(templateErrors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in templateErrors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeTemplateModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
                {{ editingTemplate ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <div v-if="showSellModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeSellModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">Vender Pacote</h3>
            <button @click="closeSellModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="sellPackage" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Cliente *</label>
              <div class="relative">
                <PhMagnifyingGlass class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" />
                <input
                  v-model="searchCustomer"
                  @input="searchCustomers(searchCustomer)"
                  type="text"
                  placeholder="Buscar por nome ou telefone..."
                  class="w-full pl-10 pr-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
                />
              </div>
              <div v-if="customers.length > 0" class="mt-2 bg-white dark:bg-zinc-800 border border-border/50 rounded-xl max-h-48 overflow-y-auto">
                <button
                  v-for="c in customers"
                  :key="c.id"
                  type="button"
                  @click="selectedCustomer = c; sellForm.customer_id = c.id; customers = []; searchCustomer = c.name"
                  class="w-full text-left px-4 py-2 hover:bg-secondary/50 transition-colors flex justify-between"
                >
                  <span class="font-medium text-text dark:text-white">{{ c.name }}</span>
                  <span class="text-muted text-sm">{{ c.phone }}</span>
                </button>
              </div>
              <div v-if="selectedCustomer" class="mt-2 p-2 bg-teal-600/10 text-teal-600 rounded-lg text-sm">
                Cliente selecionado: {{ selectedCustomer.name }}
              </div>
            </div>

            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Modelo de Pacote *</label>
              <select
                v-model="sellForm.package_template_id"
                required
                class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              >
                <option value="">Selecione...</option>
                <option
                  v-for="t in templates"
                  :key="t.id"
                  :value="t.id"
                >
                  {{ t.name }} - {{ t.sessions_quantity }} sessões - {{ formatCurrency(t.price) }}
                </option>
              </select>
            </div>

            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Forma de Pagamento *</label>
              <select
                v-model="sellForm.payment_method"
                required
                class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              >
                <option v-for="m in PAYMENT_METHODS" :key="m" :value="m">{{ PAYMENT_METHOD_LABELS[m] }}</option>
              </select>
            </div>

            <div v-if="Object.keys(sellErrors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in sellErrors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeSellModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button
                type="submit"
                :disabled="loading || !sellForm.customer_id || !sellForm.package_template_id"
                :class="[
                  'px-4 py-2 rounded-xl transition-colors',
                  sellForm.customer_id && sellForm.package_template_id
                    ? 'bg-teal-600 text-white hover:bg-teal-700'
                    : 'bg-gray-300 text-gray-500 cursor-not-allowed'
                ]"
              >
                Confirmar Venda
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>