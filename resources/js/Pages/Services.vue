<script setup lang="ts">
import { ref, reactive, onMounted, watch } from 'vue';
import { PhScissors, PhPlus, PhX, PhPencil, PhTrash, PhClock, PhCurrencyCircleDollar } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import MultiSelect from '@/Components/MultiSelect.vue';
import PlanCapLimitErrorBanner from '@/Components/PlanCapLimitErrorBanner.vue';
import { firstError } from '@/lib/utils';
import { useApi } from '@/composables/useApi';
import { usePlanCapLimitError } from '@/composables/usePlanCapLimitError';

const api = useApi();
const { capLimitError, reset: resetCapLimitError, handleApiError: handleCapLimitError } = usePlanCapLimitError();

const services = ref([]);
const serviceCategoryOptions = ref<{id: number; name: string}[]>([]);
const categoryFilterIds = ref<number[]>([]);
const showModal = ref(false);
const editingService = ref(null);

const initialState = {
  name: '',
  category_ids: [] as number[],
  duration_minutes: 60,
  price: 0,
  professional_percentage: 40,
  salon_percentage: 60,
  active: true,
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

onMounted(() => {
  fetchServices();
  fetchServiceCategoryOptions();
});

watch(categoryFilterIds, () => {
  fetchServices();
});

async function fetchServices() {
  try {
    const params = new URLSearchParams();
    if (categoryFilterIds.value.length) {
      params.set('category_ids', categoryFilterIds.value.join(','));
    }
    const qs = params.toString();
    const data = await api.get(`/services${qs ? `?${qs}` : ''}`);
    services.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar servicos:', e);
  }
}

async function fetchServiceCategoryOptions() {
  try {
    serviceCategoryOptions.value = await api.get('/service-categories/list/all');
  } catch (e) {
    console.error('Erro ao buscar opcoes de categorias:', e);
  }
}

function openModal(service = null) {
  if (service) {
    editingService.value = service;
    form.name = service.name;
    form.category_ids = service.categories?.map((c: any) => c.id) || [];
    form.duration_minutes = service.duration_minutes;
    form.price = service.price;
    form.professional_percentage = service.professional_percentage;
    form.salon_percentage = service.salon_percentage;
    form.active = service.active;
  } else {
    editingService.value = null;
    Object.assign(form, initialState);
    errors.value = {};
    resetCapLimitError();
  }
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingService.value = null;
  Object.assign(form, initialState);
  errors.value = {};
  resetCapLimitError();
}

async function saveService() {
  loading.value = true;
  errors.value = {};
  resetCapLimitError();
  try {
    if (editingService.value) {
      await api.put(`/services/${editingService.value.id}`, { ...form });
    } else {
      await api.post('/services', { ...form });
    }
    closeModal();
    fetchServices();
  } catch (e: any) {
    if (handleCapLimitError(e)) {
      // cap-limit branch already populated capLimitError
    } else if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    } else {
      console.error('Erro ao salvar servico:', e);
    }
  } finally {
    loading.value = false;
  }
}

async function deleteService(service: any) {
  if (confirm(`Tem certeza que deseja excluir ${service.name}?`)) {
    loading.value = true;
    try {
      await api.delete(`/services/${service.id}`);
      fetchServices();
    } catch (e: any) {
      console.error('Erro ao excluir servico:', e);
    } finally {
      loading.value = false;
    }
  }
}

function formatCurrency(value: number) {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);
}
</script>

<template>
  <AppLayout title="Serviços">
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Serviços</h2>
          <p class="text-muted">Gerencie os serviços do seu salão</p>
        </div>
        <button @click="openModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
          <PhPlus class="w-5 h-5" />
          Novo Serviço
        </button>
      </div>

      <!-- Filter Bar -->
      <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3">
        <label id="services-filter-label" class="text-sm font-medium text-muted whitespace-nowrap">Filtrar por categoria:</label>
        <MultiSelect
          v-model="categoryFilterIds"
          :options="serviceCategoryOptions"
          placeholder="Todas as categorias"
          aria-labelledby="services-filter-label"
          class="w-full sm:w-72"
        />
      </div>

      <!-- Services Grid -->
      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
          v-for="service in services"
          :key="service.id"
          class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 hover:border-teal-600/50 transition-all"
        >
          <div class="flex items-start justify-between mb-4">
            <div>
              <h3 class="font-semibold text-text dark:text-white">{{ service.name }}</h3>
              <div v-if="service.categories?.length" class="mt-1 flex flex-wrap gap-1">
                <span
                  v-for="cat in service.categories"
                  :key="cat.id"
                  class="inline-block px-2 py-0.5 bg-secondary/50 rounded-full text-xs text-muted"
                >{{ cat.name }}</span>
              </div>
            </div>
            <span :class="service.active ? 'bg-green-600/10 text-green-600' : 'bg-red-600/10 text-red-600'" class="px-2 py-1 rounded-full text-xs font-medium">
              {{ service.active ? 'Ativo' : 'Inativo' }}
            </span>
          </div>
          
          <div class="space-y-2 text-sm">
            <div class="flex items-center justify-between">
              <span class="text-muted flex items-center gap-1">
                <PhCurrencyCircleDollar class="w-4 h-4" />
                Valor
              </span>
              <span class="font-semibold text-teal-600">{{ formatCurrency(service.price) }}</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-muted flex items-center gap-1">
                <PhClock class="w-4 h-4" />
                Duração
              </span>
              <span>{{ service.duration_minutes }} min</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-muted">Profissional</span>
              <span>{{ service.professional_percentage }}%</span>
            </div>
            <div class="flex items-center justify-between">
              <span class="text-muted">Salão</span>
              <span>{{ service.salon_percentage }}%</span>
            </div>
          </div>

          <div class="flex justify-end gap-2 mt-4 pt-4 border-t border-border/50">
            <button @click="openModal(service)" class="p-2 text-muted hover:text-teal-600 transition-colors">
              <PhPencil class="w-5 h-5" />
            </button>
            <button @click="deleteService(service)" :disabled="loading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
              <PhTrash class="w-5 h-5" />
            </button>
          </div>
        </div>

        <div v-if="services.length === 0" class="col-span-full text-center py-12 text-muted">
          <PhScissors class="w-12 h-12 mx-auto mb-4 opacity-50" />
          <p>Nenhum serviço encontrado</p>
          <button @click="openModal()" class="mt-4 text-teal-600 hover:underline">
            Cadastrar primeiro serviço
          </button>
        </div>
      </div>

      <!-- Modal -->
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingService ? 'Editar Serviço' : 'Novo Serviço' }}
            </h3>
            <button @click="closeModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveService" class="space-y-4">
            <PlanCapLimitErrorBanner
              :message="capLimitError ?? ''"
              test-id="service-cap-limit-error"
              @dismiss="resetCapLimitError"
            />
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Nome *</label>
              <input v-model="form.name" type="text" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
            </div>
            <div>
              <label id="service-category-label" class="block text-sm font-medium text-text dark:text-white mb-2">Categorias</label>
              <MultiSelect v-model="form.category_ids" :options="serviceCategoryOptions" placeholder="Selecione categorias" aria-labelledby="service-category-label" :error="firstError(errors, 'category_ids')" />
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Duração (min) *</label>
                <input v-model="form.duration_minutes" type="number" required min="5" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Valor (R$) *</label>
                <input v-model="form.price" type="number" required step="0.01" min="0" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
            </div>
            <div class="grid grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">% Profissional *</label>
                <input v-model="form.professional_percentage" type="number" required step="0.01" min="0" max="100" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">% Salão *</label>
                <input v-model="form.salon_percentage" type="number" required step="0.01" min="0" max="100" class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
            </div>
            <label class="flex items-center gap-2 cursor-pointer">
              <input type="checkbox" v-model="form.active" class="w-4 h-4 rounded border-border text-teal-600" />
              <span class="text-sm text-muted">Serviço ativo</span>
            </label>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50">
                {{ editingService ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>