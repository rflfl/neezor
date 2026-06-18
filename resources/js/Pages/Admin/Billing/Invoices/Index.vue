<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';

const props = defineProps<{
  events: {
    data: Array<{
      id: number;
      action: string;
      target_type: string | null;
      target_id: number | null;
      metadata: Record<string, unknown> | null;
      ip: string | null;
      user_agent: string | null;
      created_at: string;
      actor: {
        id: number;
        name: string;
        email: string;
      } | null;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}>();

const formatDate = (date: string) =>
  new Date(date).toLocaleString();

const formatAction = (action: string) => {
  const map: Record<string, string> = {
    'subscription.change_plan': 'Plan Changed',
    'subscription.cancel': 'Subscription Canceled',
    'subscription.resume': 'Subscription Resumed',
    'subscription.extend_trial': 'Trial Extended',
    'subscription.manual_event': 'Manual Event',
    'plan.update_price': 'Price Updated',
    'plan.archive': 'Plan Archived',
    'plan.create': 'Plan Created',
    'tenant.suspend': 'Tenant Suspended',
    'tenant.reactivate': 'Tenant Reactivated',
    'tenant.change_status': 'Status Changed',
  };
  return map[action] ?? action;
};

const actionColor = (action: string) => {
  if (action.startsWith('subscription.cancel') || action === 'plan.archive' || action === 'tenant.suspend') {
    return 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400';
  }
  if (action.startsWith('plan.create') || action.startsWith('subscription.resume') || action === 'tenant.reactivate') {
    return 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400';
  }
  return 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400';
};
</script>

<template>
  <AdminLayout title="Admin Console — Billing Invoices & Events">
    <Head title="Billing Invoices & Events" />

    <div class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Billing Events</h2>
          <p class="text-muted text-sm mt-1">{{ events.total }} total events</p>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Date</th>
              <th class="px-6 py-4">Action</th>
              <th class="px-6 py-4">Actor</th>
              <th class="px-6 py-4">Target</th>
              <th class="px-6 py-4 hidden lg:table-cell">Reason / Metadata</th>
              <th class="px-6 py-4 hidden lg:table-cell">IP</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="event in events.data"
              :key="event.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4 text-sm text-muted whitespace-nowrap">{{ formatDate(event.created_at) }}</td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="actionColor(event.action)">
                  {{ formatAction(event.action) }}
                </span>
              </td>
              <td class="px-6 py-4 text-sm text-text dark:text-white">{{ event.actor?.name ?? 'System' }}</td>
              <td class="px-6 py-4 text-sm text-muted">
                <template v-if="event.target_type">
                  {{ event.target_type.split('\\').pop() }} #{{ event.target_id }}
                </template>
                <span v-else>—</span>
              </td>
              <td class="px-6 py-4 text-sm text-muted hidden lg:table-cell max-w-[200px] truncate">
                {{ event.metadata?.reason ?? (event.metadata ? JSON.stringify(event.metadata) : '—') }}
              </td>
              <td class="px-6 py-4 text-sm text-muted hidden lg:table-cell">{{ event.ip ?? '—' }}</td>
            </tr>
            <tr v-if="events.data.length === 0">
              <td colspan="6" class="px-6 py-12 text-center text-muted">No billing events found.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="events.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">Page {{ events.current_page }} of {{ events.last_page }}</p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="events.current_page <= 1"
            @click="router.get(`/admin/billing/invoices?page=${events.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="events.current_page >= events.last_page"
            @click="router.get(`/admin/billing/invoices?page=${events.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
