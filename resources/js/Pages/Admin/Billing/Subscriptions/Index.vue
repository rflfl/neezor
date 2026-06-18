<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';

const props = defineProps<{
  subscriptions: {
    data: Array<{
      id: number;
      organization_id: number;
      plan_id: number;
      status: string;
      trial_ends_at: string | null;
      current_period_end: string | null;
      provider: string;
      created_at: string;
      updated_at: string;
      plan: {
        id: number;
        name: string;
        slug: string;
        price_cents: number;
      } | null;
      organization: {
        id: number;
        name: string;
        slug: string;
      } | null;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}>();

const formatCurrency = (cents: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(cents / 100);

const formatDate = (date: string | null) =>
  date ? new Date(date).toLocaleDateString() : '—';

const statusBadge = (status: string) => {
  const map: Record<string, string> = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    trialing: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    canceled: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    past_due: 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
  };
  return map[status] ?? 'bg-zinc-100 text-zinc-700';
};
</script>

<template>
  <AdminLayout title="Admin Console — Subscriptions">
    <Head title="Subscriptions" />

    <div class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Subscriptions</h2>
          <p class="text-muted text-sm mt-1">{{ subscriptions.total }} total subscriptions</p>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Organization</th>
              <th class="px-6 py-4">Plan</th>
              <th class="px-6 py-4">Price</th>
              <th class="px-6 py-4">Status</th>
              <th class="px-6 py-4">Trial Ends</th>
              <th class="px-6 py-4">Provider</th>
              <th class="px-6 py-4">Last Change</th>
              <th class="px-6 py-4"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="sub in subscriptions.data"
              :key="sub.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4">
                <Link
                  v-if="sub.organization"
                  :href="`/admin/tenants/${sub.organization_id}`"
                  class="font-medium text-text dark:text-white hover:text-primary transition-colors"
                >
                  {{ sub.organization.name }}
                </Link>
                <span v-else class="text-muted">#{{ sub.organization_id }}</span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ sub.plan?.name ?? sub.plan_id }}</td>
              <td class="px-6 py-4 text-sm text-muted">{{ sub.plan ? formatCurrency(sub.plan.price_cents) : '—' }}</td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="statusBadge(sub.status)">
                  {{ sub.status }}
                </span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ formatDate(sub.trial_ends_at) }}</td>
              <td class="px-6 py-4 text-sm text-muted">{{ sub.provider }}</td>
              <td class="px-6 py-4 text-sm text-muted">{{ formatDate(sub.updated_at) }}</td>
              <td class="px-6 py-4 text-right">
                <Link
                  :href="`/admin/tenants/${sub.organization_id}`"
                  class="text-sm text-primary hover:underline"
                >
                  View
                </Link>
              </td>
            </tr>
            <tr v-if="subscriptions.data.length === 0">
              <td colspan="8" class="px-6 py-12 text-center text-muted">No subscriptions found.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="subscriptions.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">Page {{ subscriptions.current_page }} of {{ subscriptions.last_page }}</p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="subscriptions.current_page <= 1"
            @click="router.get(`/admin/billing/subscriptions?page=${subscriptions.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="subscriptions.current_page >= subscriptions.last_page"
            @click="router.get(`/admin/billing/subscriptions?page=${subscriptions.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
