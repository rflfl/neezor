<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import { PhMagnifyingGlass, PhBuildings, PhSlidersHorizontal } from '@phosphor-icons/vue';

const props = defineProps<{
  tenants: {
    data: Array<{
      id: number;
      name: string;
      slug: string;
      status: string;
      plan: string;
      created_at: string;
      users_count: number;
      has_owner: boolean;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}>();

const search = ref('');
const statusFilter = ref('');
const planFilter = ref('');

function applyFilters() {
  router.get('/admin/tenants', {
    q: search.value || undefined,
    status: statusFilter.value || undefined,
    plan: planFilter.value || undefined,
  }, { preserveState: true, preserveScroll: true });
}

function clearFilters() {
  search.value = '';
  statusFilter.value = '';
  planFilter.value = '';
  router.get('/admin/tenants', {}, { preserveState: true, preserveScroll: true });
}

const statusBadge = (status: string) => {
  const map: Record<string, string> = {
    active: 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    trial: 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    suspended: 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
  };
  return map[status] ?? 'bg-zinc-100 text-zinc-700';
};

const planBadge = (plan: string) => {
  const map: Record<string, string> = {
    basic: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    pro: 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    enterprise: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
  };
  return map[plan] ?? 'bg-zinc-100 text-zinc-700';
};
</script>

<template>
  <AdminLayout title="Admin Console — Tenants">
    <Head title="Tenants" />

    <div class="space-y-6">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Tenants</h2>
          <p class="text-muted text-sm mt-1">{{ tenants.total }} total organizations</p>
        </div>
      </div>

      <!-- Filters -->
      <div class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
          <div class="relative">
            <PhMagnifyingGlass class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" />
            <input
              v-model="search"
              type="text"
              placeholder="Search by name, slug, or owner email..."
              class="w-full pl-10 pr-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @keyup.enter="applyFilters"
            />
          </div>
        </div>
        <select
          v-model="statusFilter"
          class="px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          @change="applyFilters"
        >
          <option value="">All Status</option>
          <option value="active">Active</option>
          <option value="trial">Trial</option>
          <option value="suspended">Suspended</option>
        </select>
        <select
          v-model="planFilter"
          class="px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          @change="applyFilters"
        >
          <option value="">All Plans</option>
          <option value="basic">Basic</option>
          <option value="pro">Pro</option>
          <option value="enterprise">Enterprise</option>
        </select>
        <Button variant="ghost" size="sm" @click="clearFilters">
          <PhSlidersHorizontal class="w-4 h-4" />
          Clear
        </Button>
      </div>

      <!-- Table -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Organization</th>
              <th class="px-6 py-4">Status</th>
              <th class="px-6 py-4">Plan</th>
              <th class="px-6 py-4">Users</th>
              <th class="px-6 py-4">Created</th>
              <th class="px-6 py-4"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="tenant in tenants.data"
              :key="tenant.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-lg bg-primary/10 flex items-center justify-center shrink-0">
                    <PhBuildings class="w-4 h-4 text-primary" />
                  </div>
                  <div>
                    <Link :href="`/admin/tenants/${tenant.id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ tenant.name }}
                    </Link>
                    <p class="text-xs text-muted">{{ tenant.slug }}</p>
                  </div>
                </div>
              </td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="statusBadge(tenant.status)">
                  {{ tenant.status }}
                </span>
              </td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="planBadge(tenant.plan)">
                  {{ tenant.plan }}
                </span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ tenant.users_count }}</td>
              <td class="px-6 py-4 text-sm text-muted">{{ new Date(tenant.created_at).toLocaleDateString() }}</td>
              <td class="px-6 py-4 text-right">
                <Link :href="`/admin/tenants/${tenant.id}`" class="text-sm text-primary hover:underline">
                  View
                </Link>
              </td>
            </tr>
            <tr v-if="tenants.data.length === 0">
              <td colspan="6" class="px-6 py-12 text-center text-muted">
                No tenants found.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="tenants.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">
          Page {{ tenants.current_page }} of {{ tenants.last_page }}
        </p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="tenants.current_page <= 1"
            @click="router.get(`/admin/tenants?page=${tenants.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="tenants.current_page >= tenants.last_page"
            @click="router.get(`/admin/tenants?page=${tenants.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
