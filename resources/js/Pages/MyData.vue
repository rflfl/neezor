<script setup lang="ts">
import { ref, reactive, onMounted } from 'vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';
import { PhDownloadSimple, PhPencil, PhTrash, PhCheck, PhX } from '@phosphor-icons/vue';

interface UserData {
  id: number;
  name: string;
  email: string;
  phone: string | null;
  document: string | null;
  created_at: string;
}

interface OrgMembership {
  organization_id: number;
  organization_name: string;
  role: string;
  joined_at: string;
}

const userData = ref<UserData | null>(null);
const orgMembership = ref<OrgMembership | null>(null);
const isEditing = ref(false);
const isExporting = ref(false);

const api = useApi();

const initialState = {
  name: '',
  email: '',
  phone: '',
  document: '',
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

onMounted(async () => {
  try {
    const response = await fetch('/api/my-data', {
      headers: {
        'Accept': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });
    const data = await response.json();
    userData.value = data.user;
    orgMembership.value = data.organization_membership;
    form.name = data.user.name;
    form.email = data.user.email;
    form.phone = data.user.phone || '';
    form.document = data.user.document || '';
    Object.assign(initialState, {
      name: data.user.name,
      email: data.user.email,
      phone: data.user.phone || '',
      document: data.user.document || '',
    });
  } catch (error) {
    console.error('Failed to load user data:', error);
  }
});

function startEditing() {
  isEditing.value = true;
}

function cancelEditing() {
  isEditing.value = false;
  Object.assign(form, initialState);
  errors.value = {};
}

async function saveChanges() {
  loading.value = true;
  errors.value = {};
  try {
    const response = await api.put('/my-data', { ...form });
    userData.value = response.user;
    Object.assign(initialState, { ...form });
    isEditing.value = false;
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    } else {
      console.error('Erro ao salvar dados do usuário:', e);
    }
  } finally {
    loading.value = false;
  }
}

async function exportData(format: 'json' | 'csv') {
  isExporting.value = true;
  try {
    const response = await fetch(`/api/my-data/export?format=${format}`, {
      headers: {
        'Accept': format === 'csv' ? 'text/csv' : 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
      },
    });

    const blob = await response.blob();
    const url = window.URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = format === 'csv' ? 'meus-dados-neezor.csv' : 'meus-dados-neezor.json';
    document.body.appendChild(a);
    a.click();
    document.body.removeChild(a);
    window.URL.revokeObjectURL(url);
  } catch (error) {
    console.error('Export failed:', error);
  } finally {
    isExporting.value = false;
  }
}
</script>

<template>
  <AppLayout title="Meus Dados">
    <div class="max-w-2xl mx-auto space-y-6">
      <!-- Profile Information -->
      <div class="bg-white dark:bg-zinc-900 border border-border/50 rounded-2xl p-6 shadow-sm">
        <div class="flex items-center justify-between mb-6">
          <h2 class="text-lg font-semibold text-text dark:text-white">
            Informações Pessoais
          </h2>
          <button
            v-if="!isEditing"
            @click="startEditing"
            class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-primary rounded-lg hover:bg-primary/5 transition-colors"
          >
            <PhPencil class="w-4 h-4" />
            Editar
          </button>
        </div>

        <div v-if="!isEditing && userData" class="space-y-4">
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
              <label class="block text-sm font-medium text-muted mb-1">Nome</label>
              <p class="text-text dark:text-white">{{ userData.name }}</p>
            </div>
            <div>
              <label class="block text-sm font-medium text-muted mb-1">E-mail</label>
              <p class="text-text dark:text-white">{{ userData.email }}</p>
            </div>
            <div>
              <label class="block text-sm font-medium text-muted mb-1">Telefone</label>
              <p class="text-text dark:text-white">{{ userData.phone || '—' }}</p>
            </div>
            <div>
              <label class="block text-sm font-medium text-muted mb-1">Documento</label>
              <p class="text-text dark:text-white">{{ userData.document || '—' }}</p>
            </div>
          </div>
        </div>

        <form v-if="isEditing" @submit.prevent="saveChanges" class="space-y-4">
          <div>
            <label for="name" class="block text-sm font-medium text-muted mb-1">Nome</label>
            <input
              id="name"
              v-model="form.name"
              type="text"
              class="w-full px-4 py-2.5 rounded-xl border border-border bg-surface text-text dark:bg-zinc-800 dark:text-white dark:border-zinc-700 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
            />
            <p v-if="errors.name" class="mt-1 text-sm text-danger">{{ errors.name?.[0] }}</p>
          </div>

          <div>
            <label for="email" class="block text-sm font-medium text-muted mb-1">E-mail</label>
            <input
              id="email"
              v-model="form.email"
              type="email"
              class="w-full px-4 py-2.5 rounded-xl border border-border bg-surface text-text dark:bg-zinc-800 dark:text-white dark:border-zinc-700 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
            />
            <p v-if="errors.email" class="mt-1 text-sm text-danger">{{ errors.email?.[0] }}</p>
          </div>

          <div>
            <label for="phone" class="block text-sm font-medium text-muted mb-1">Telefone</label>
            <input
              id="phone"
              v-model="form.phone"
              type="text"
              class="w-full px-4 py-2.5 rounded-xl border border-border bg-surface text-text dark:bg-zinc-800 dark:text-white dark:border-zinc-700 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
            />
            <p v-if="errors.phone" class="mt-1 text-sm text-danger">{{ errors.phone?.[0] }}</p>
          </div>

          <div>
            <label for="document" class="block text-sm font-medium text-muted mb-1">Documento</label>
            <input
              id="document"
              v-model="form.document"
              type="text"
              class="w-full px-4 py-2.5 rounded-xl border border-border bg-surface text-text dark:bg-zinc-800 dark:text-white dark:border-zinc-700 focus:border-primary focus:ring-1 focus:ring-primary outline-none transition-colors"
            />
            <p v-if="errors.document" class="mt-1 text-sm text-danger">{{ errors.document?.[0] }}</p>
          </div>

          <div class="flex items-center gap-3 pt-2">
            <button
              type="submit"
              :disabled="loading"
              class="inline-flex items-center gap-2 px-4 py-2 text-sm font-semibold text-white rounded-lg bg-primary hover:bg-primary-600 disabled:opacity-50 transition-colors"
            >
              <PhCheck class="w-4 h-4" />
              Salvar alterações
            </button>
            <button
              type="button"
              @click="cancelEditing"
              class="inline-flex items-center gap-2 px-4 py-2 text-sm font-medium text-muted rounded-lg hover:bg-surface transition-colors"
            >
              <PhX class="w-4 h-4" />
              Cancelar
            </button>
          </div>
        </form>
      </div>

      <!-- Organization Membership -->
      <div v-if="orgMembership" class="bg-white dark:bg-zinc-900 border border-border/50 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-text dark:text-white mb-4">
          Minha Organização
        </h2>
        <div class="space-y-3">
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Nome da Organização</label>
            <p class="text-text dark:text-white">{{ orgMembership.organization_name }}</p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Sua Função</label>
            <p class="text-text dark:text-white capitalize">{{ orgMembership.role }}</p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Desde</label>
            <p class="text-text dark:text-white">{{ new Date(orgMembership.joined_at).toLocaleDateString('pt-BR') }}</p>
          </div>
        </div>
      </div>

      <!-- Data Export -->
      <div class="bg-white dark:bg-zinc-900 border border-border/50 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-text dark:text-white mb-4">
          Exportar Meus Dados
        </h2>
        <p class="text-muted text-sm mb-6 leading-relaxed">
          Baixe uma cópia dos seus dados pessoais e associação à organização em formato JSON ou CSV.
          Seus dados são exportados conforme seus direitos sob a LGPD (Lei Geral de Proteção de Dados).
        </p>
        <div class="flex flex-col sm:flex-row gap-3">
          <button
            @click="exportData('json')"
            :disabled="isExporting"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-text dark:text-white rounded-xl border border-border hover:bg-surface transition-colors disabled:opacity-50"
          >
            <PhDownloadSimple class="w-5 h-5" />
            Exportar JSON
          </button>
          <button
            @click="exportData('csv')"
            :disabled="isExporting"
            class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-text dark:text-white rounded-xl border border-border hover:bg-surface transition-colors disabled:opacity-50"
          >
            <PhDownloadSimple class="w-5 h-5" />
            Exportar CSV
          </button>
        </div>
      </div>

      <!-- Account Deletion -->
      <div class="bg-white dark:bg-zinc-900 border border-border/50 rounded-2xl p-6 shadow-sm">
        <h2 class="text-lg font-semibold text-text dark:text-white mb-4">
          Excluir Conta
        </h2>
        <p class="text-muted text-sm mb-6 leading-relaxed">
          Você pode solicitar a exclusão da sua conta e todos os dados associados a ela.
          Esta ação é irreversível.
        </p>
        <a
          href="/user/confirm-password"
          class="inline-flex items-center gap-2 px-5 py-2.5 text-sm font-medium text-danger rounded-xl border border-danger/30 hover:bg-danger/5 transition-colors"
        >
          <PhTrash class="w-5 h-5" />
          Excluir minha conta
        </a>
      </div>
    </div>
  </AppLayout>
</template>