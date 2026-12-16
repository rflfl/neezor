<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import TenantActionModal from '@/Components/Admin/TenantActionModal.vue';
import { useApi } from '@/composables/useApi';
import { isAxiosError } from 'axios';
import { PhBuildings, PhArrowLeft, PhX } from '@phosphor-icons/vue';

const props = defineProps<{
  tenant: {
    id: number;
    name: string;
    slug: string;
    status: string;
    plan: string;
    created_at: string;
    users: Array<{
      id: number;
      name: string;
      email: string;
      pivot: { role: string };
    }>;
  };
  subscription: {
    id: number;
    plan_id: number;
    plan: { id: number; name: string; slug: string; price_cents: number };
    status: string;
    trial_ends_at: string | null;
    current_period_end: string | null;
    provider: string;
    created_at: string;
  } | null;
  totals: {
    daily_service_entries: number;
    cash_transactions: number;
    monthly_expenses: number;
  };
  recent_activity: Array<{
    id: number;
    action: string;
    actor: { id: number; name: string } | null;
    created_at: string;
    metadata: Record<string, unknown>;
  }>;
  available_plans: Array<{ id: number; name: string; slug: string; price_cents: number }>;
}>();

type ActionKind = 'suspend' | 'reactivate' | 'change-plan' | 'change-status' | 'extend-trial';

const showActionModal = ref(false);
const currentAction = ref<ActionKind | null>(null);
const loading = ref(false);
const fieldErrors = ref<Record<string, string[]>>({});
const errorMessage = ref<string | null>(null);
const api = useApi();

function openActionModal(action: ActionKind) {
  currentAction.value = action;
  showActionModal.value = true;
  errorMessage.value = null;
  fieldErrors.value = {};
}

async function handleActionConfirm(payload: { plan_id?: number; status?: string; days?: number; reason: string }) {
  if (!currentAction.value || loading.value) return;
  loading.value = true;
  errorMessage.value = null;
  fieldErrors.value = {};

  try {
    await api.post(`/admin/tenants/${props.tenant.id}/${currentAction.value}`, payload);
    showActionModal.value = false;
    currentAction.value = null;
    router.reload({ preserveState: true, preserveScroll: true });
  } catch (error) {
    const data = isAxiosError(error) ? error.response?.data : null;
    fieldErrors.value = data?.errors ?? {};
    errorMessage.value = Object.values(fieldErrors.value)[0]?.[0]
      ?? data?.message
      ?? 'Não foi possível concluir a ação. Tente novamente.';
  } finally {
    loading.value = false;
  }
}

function handleActionCancel() {
  showActionModal.value = false;
  currentAction.value = null;
  fieldErrors.value = {};
  errorMessage.value = null;
}

const statusBadge = (status: string) => {
  const map: Record<string, string> = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    trial: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    suspended: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    trialing: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    canceled: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
  };
  return map[status] ?? 'bg-zinc-100 text-zinc-700';
};

const formatCurrency = (value: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(value);

const formatDate = (date: string | null) =>
  date ? new Date(date).toLocaleDateString() : '—';
</script>

<template>
  <AdminLayout :title="`Admin Console — ${tenant.name}`">
    <Head :title="tenant.name" />

    <div class="space-y-6">
      <Link href="/admin/tenants" class="inline-flex items-center gap-2 text-sm text-muted hover:text-primary transition-colors">
        <PhArrowLeft class="w-4 h-4" />
        Voltar para Tenants
      </Link>

      <div class="flex items-start justify-between">
        <div class="flex items-center gap-4">
          <div class="w-14 h-14 rounded-xl bg-primary/10 flex items-center justify-center">
            <PhBuildings class="w-7 h-7 text-primary" />
          </div>
          <div>
            <h2 class="text-2xl font-bold text-text dark:text-white">{{ tenant.name }}</h2>
            <p class="text-muted text-sm">{{ tenant.slug }} · Criado em {{ formatDate(tenant.created_at) }}</p>
          </div>
        </div>
        <div class="flex gap-2 flex-wrap">
          <Button
            v-if="tenant.status === 'suspended'"
            variant="default"
            size="sm"
            :disabled="loading"
            @click="openActionModal('reactivate')"
          >
            Reativar
          </Button>
          <Button
            v-else
            variant="destructive"
            size="sm"
            :disabled="loading"
            @click="openActionModal('suspend')"
          >
            Suspender
          </Button>
          <Button variant="secondary" size="sm" :disabled="loading" @click="openActionModal('change-plan')">
            Alterar Plano
          </Button>
          <Button variant="secondary" size="sm" :disabled="loading" @click="openActionModal('change-status')">
            Alterar Status
          </Button>
          <Button variant="secondary" size="sm" :disabled="loading" @click="openActionModal('extend-trial')">
            Estender Trial
          </Button>
        </div>
      </div>

      <div v-if="errorMessage" class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 rounded-2xl p-4 text-red-800 dark:text-red-200 text-sm">
        {{ errorMessage }}
      </div>

      <div class="flex gap-3">
        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium" :class="statusBadge(tenant.status)">
          {{ tenant.status }}
        </span>
        <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-medium bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
          {{ tenant.plan }}
        </span>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
          <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Assinatura</h3>
          <div v-if="subscription" class="space-y-3">
            <div class="flex justify-between text-sm">
              <span class="text-muted">Plano</span>
              <span class="font-medium text-text dark:text-white">{{ subscription.plan?.name ?? subscription.plan_id }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Preço</span>
              <span class="font-medium text-text dark:text-white">{{ formatCurrency((subscription.plan?.price_cents ?? 0) / 100) }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Status</span>
              <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium" :class="statusBadge(subscription.status)">
                {{ subscription.status }}
              </span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Trial termina em</span>
              <span class="font-medium text-text dark:text-white">{{ formatDate(subscription.trial_ends_at) }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Período termina em</span>
              <span class="font-medium text-text dark:text-white">{{ formatDate(subscription.current_period_end) }}</span>
            </div>
            <div class="flex justify-between text-sm">
              <span class="text-muted">Provedor</span>
              <span class="font-medium text-text dark:text-white">{{ subscription.provider }}</span>
            </div>
          </div>
          <p v-else class="text-sm text-muted">Nenhuma assinatura encontrada.</p>
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
          <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Usuários ({{ tenant.users.length }})</h3>
          <div class="space-y-3">
            <div v-for="user in tenant.users" :key="user.id" class="flex items-center justify-between">
              <div>
                <p class="text-sm font-medium text-text dark:text-white">{{ user.name }}</p>
                <p class="text-xs text-muted">{{ user.email }}</p>
              </div>
              <span class="text-xs px-2 py-0.5 rounded-full bg-secondary text-muted">
                {{ user.pivot.role }}
              </span>
            </div>
          </div>
        </div>

        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
          <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Últimos 30 dias</h3>
          <div class="space-y-4">
            <div>
              <p class="text-xs text-muted">Receita de Serviços</p>
              <p class="text-xl font-bold text-text dark:text-white">{{ formatCurrency(totals.daily_service_entries) }}</p>
            </div>
            <div>
              <p class="text-xs text-muted">Transações de Caixa</p>
              <p class="text-xl font-bold text-text dark:text-white">{{ formatCurrency(totals.cash_transactions) }}</p>
            </div>
            <div>
              <p class="text-xs text-muted">Despesas</p>
              <p class="text-xl font-bold text-text dark:text-white">{{ formatCurrency(totals.monthly_expenses) }}</p>
            </div>
          </div>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
        <h3 class="text-sm font-semibold text-muted uppercase tracking-wider mb-4">Atividade Recente</h3>
        <div v-if="recent_activity.length > 0" class="space-y-3">
          <div v-for="entry in recent_activity" :key="entry.id" class="flex items-start gap-3 pb-3 border-b border-border/25 last:border-0">
            <div class="w-8 h-8 rounded-full bg-secondary flex items-center justify-center shrink-0">
              <PhX class="w-4 h-4 text-muted" />
            </div>
            <div class="flex-1 min-w-0">
              <p class="text-sm text-text dark:text-white">
                <span class="font-medium">{{ entry.actor?.name ?? 'Sistema' }}</span>
                <span class="text-muted"> executou </span>
                <code class="text-xs bg-secondary px-1.5 py-0.5 rounded">{{ entry.action }}</code>
              </p>
              <p v-if="entry.metadata?.reason" class="text-xs text-muted mt-0.5">{{ entry.metadata.reason as string }}</p>
              <p class="text-xs text-muted mt-0.5">{{ formatDate(entry.created_at) }}</p>
            </div>
          </div>
        </div>
        <p v-else class="text-sm text-muted">Nenhuma atividade recente.</p>
      </div>
    </div>

    <TenantActionModal
      v-model:show="showActionModal"
      :action="currentAction"
      :tenant-name="tenant.name"
      :available-plans="available_plans"
      :loading="loading"
      :field-errors="fieldErrors"
      :error-message="errorMessage"
      @confirm="handleActionConfirm"
      @cancel="handleActionCancel"
    />
  </AdminLayout>
</template>
