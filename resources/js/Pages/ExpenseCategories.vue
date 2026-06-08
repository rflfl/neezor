<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue';
import { PhTag, PhPlus, PhX, PhPencil, PhTrash } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';

const api = useApi();

const categories = ref([]);
const showModal = ref(false);
const editingCategory = ref(null);

const initialState = {
  name: '',
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

onMounted(() => {
  fetchCategories();
});

async function fetchCategories() {
  try {
    const data = await api.get('/expense-categories');
    categories.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar categorias:', e);
  }
}

function openModal(category = null) {
  if (category) {
    editingCategory.value = category;
    form.name = category.name;
  } else {
    editingCategory.value = null;
    Object.assign(form, initialState);
    errors.value = {};
  }
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingCategory.value = null;
  Object.assign(form, initialState);
  errors.value = {};
}

async function saveCategory() {
  loading.value = true;
  errors.value = {};
  try {
    if (editingCategory.value) {
      await api.put(`/expense-categories/${editingCategory.value.id}`, { ...form });
    } else {
      await api.post('/expense-categories', { ...form });
    }
    closeModal();
    fetchCategories();
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    } else {
      console.error('Erro ao salvar categoria:', e);
    }
  } finally {
    loading.value = false;
  }
}

async function deleteCategory(category: any) {
  if (confirm(`Tem certeza que deseja excluir ${category.name}?`)) {
    loading.value = true;
    try {
      await api.delete(`/expense-categories/${category.id}`);
      fetchCategories();
    } catch (e: any) {
      if (e.response?.status === 422) {
        alert(e.response.data.message);
      } else {
        console.error('Erro ao excluir categoria:', e);
      }
    } finally {
      loading.value = false;
    }
  }
}
</script>

<template>
  <AppLayout title="Categorias de Despesas">
    <div class="space-y-6">
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Categorias de Despesas</h2>
          <p class="text-muted">Gerencie as categorias das despesas</p>
        </div>
        <button @click="openModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
          <PhPlus class="w-5 h-5" />
          Nova Categoria
        </button>
      </div>

      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
          v-for="category in categories"
          :key="category.id"
          class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50 hover:border-teal-600/50 transition-all"
        >
          <div class="flex items-start justify-between">
            <div class="flex items-center gap-3">
              <PhTag class="w-5 h-5 text-teal-600" />
              <div>
                <h3 class="font-semibold text-text dark:text-white">{{ category.name }}</h3>
                <p class="text-xs text-muted">
                  {{ category.monthly_expenses_count }}
                  {{ category.monthly_expenses_count === 1 ? 'despesa vinculada' : 'despesas vinculadas' }}
                </p>
              </div>
            </div>
            <div class="flex items-center gap-2">
              <button @click="openModal(category)" class="p-2 text-muted hover:text-teal-600 transition-colors">
                <PhPencil class="w-5 h-5" />
              </button>
              <button @click="deleteCategory(category)" :disabled="loading" class="p-2 text-muted hover:text-red-600 transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
                <PhTrash class="w-5 h-5" />
              </button>
            </div>
          </div>
        </div>

        <div v-if="categories.length === 0" class="col-span-full text-center py-12 text-muted">
          <PhTag class="w-12 h-12 mx-auto mb-4 opacity-50" />
          <p>Nenhuma categoria encontrada</p>
          <button @click="openModal()" class="mt-4 text-teal-600 hover:underline">
            Cadastrar primeira categoria
          </button>
        </div>
      </div>

      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingCategory ? 'Editar Categoria' : 'Nova Categoria' }}
            </h3>
            <button @click="closeModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveCategory" class="space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Nome *</label>
              <input v-model="form.name" type="text" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              <div v-if="errors.name" class="mt-1 text-sm text-red-600">
                {{ Array.isArray(errors.name) ? errors.name[0] : errors.name }}
              </div>
            </div>
            <div v-if="Object.keys(errors).length > 0 && !errors.name" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in errors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50">
                {{ editingCategory ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
