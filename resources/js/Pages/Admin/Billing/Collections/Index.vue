<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import { formatBRL, formatDateBR } from '@/lib/format';

defineProps<{
  collections: {
    data: Array<{
      id: number;
      at: string | null;
      organization_id: number | null;
      organization_name: string | null;
      plan_slug: string | null;
      price_cents: number;
      actor_name: string;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}>();

function formatDateTime(iso: string | null): string {
  if (!iso) return '—';
  return formatDateBR(iso, { withYear: true, withTime: true });
}
</script>

<template>
  <AdminLayout title="Admin Console — Cobranças pendentes">
    <Head title="Cobranças pendentes" />

    <div class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Cobranças pendentes</h2>
          <p class="text-muted text-sm mt-1">
            {{ collections.total }} {{ collections.total === 1 ? 'cobrança' : 'cobranças' }} aguardando pagamento manual
          </p>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Tenant</th>
              <th class="px-6 py-4">Plano</th>
              <th class="px-6 py-4">Valor</th>
              <th class="px-6 py-4">Data</th>
              <th class="px-6 py-4">Ação</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in collections.data"
              :key="row.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4 font-medium text-text dark:text-white">
                <a
                  v-if="row.organization_id"
                  :href="`/admin/tenants/${row.organization_id}`"
                  class="hover:text-primary transition-colors"
                >
                  {{ row.organization_name ?? `#${row.organization_id}` }}
                </a>
                <span v-else class="text-muted">—</span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ row.plan_slug ?? '—' }}</td>
              <td class="px-6 py-4 text-sm text-text dark:text-white">{{ formatBRL(row.price_cents / 100) }}</td>
              <td class="px-6 py-4 text-sm text-muted">{{ formatDateTime(row.at) }}</td>
              <td class="px-6 py-4">
                <Button
                  size="sm"
                  variant="outline"
                  disabled
                  :title="'Disponível na Fase 3 (Asaas)'"
                >
                  Marcar como pago
                </Button>
              </td>
            </tr>
            <tr v-if="collections.data.length === 0">
              <td colspan="5" class="px-6 py-12 text-center text-muted">
                Nenhuma cobrança pendente.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="collections.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">Página {{ collections.current_page }} de {{ collections.last_page }}</p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="collections.current_page <= 1"
            @click="router.get(`/admin/billing/collections?page=${collections.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Anterior
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="collections.current_page >= collections.last_page"
            @click="router.get(`/admin/billing/collections?page=${collections.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Próxima
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
