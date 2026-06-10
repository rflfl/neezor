<script setup lang="ts">
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import { PhMagnifyingGlass, PhUser, PhSlidersHorizontal } from '@phosphor-icons/vue';

const props = defineProps<{
  users: {
    data: Array<{
      id: number;
      name: string;
      email: string;
      is_super_admin: boolean;
      created_at: string;
      updated_at: string;
      organizations: Array<{
        id: number;
        name: string;
        pivot: { role: string };
      }>;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
}>();

const search = ref('');

function applyFilters() {
  router.get('/admin/users', {
    q: search.value || undefined,
  }, { preserveState: true, preserveScroll: true });
}

function clearFilters() {
  search.value = '';
  router.get('/admin/users', {}, { preserveState: true, preserveScroll: true });
}

const roleBadge = (role: string) => {
  const map: Record<string, string> = {
    admin: 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    attendant: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
  };
  return map[role] ?? 'bg-zinc-100 text-zinc-700';
};

const formatDate = (date: string | null) =>
  date ? new Date(date).toLocaleDateString() : '—';
</script>

<template>
  <AdminLayout title="Admin Console — Users">
    <Head title="Users" />

    <div class="space-y-6">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Users</h2>
          <p class="text-muted text-sm mt-1">{{ users.total }} total users</p>
        </div>
      </div>

      <!-- Search -->
      <div class="flex flex-wrap gap-3 items-end">
        <div class="flex-1 min-w-[200px]">
          <div class="relative">
            <PhMagnifyingGlass class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" />
            <input
              v-model="search"
              type="text"
              placeholder="Search by name or email..."
              class="w-full pl-10 pr-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @keyup.enter="applyFilters"
            />
          </div>
        </div>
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
              <th class="px-6 py-4">User</th>
              <th class="px-6 py-4">Email</th>
              <th class="px-6 py-4">Organizations</th>
              <th class="px-6 py-4">Role</th>
              <th class="px-6 py-4">Created</th>
              <th class="px-6 py-4"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="user in users.data"
              :key="user.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4">
                <div class="flex items-center gap-3">
                  <div class="w-9 h-9 rounded-lg bg-primary/10 flex items-center justify-center shrink-0">
                    <PhUser class="w-4 h-4 text-primary" />
                  </div>
                  <div>
                    <Link :href="`/admin/users/${user.id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ user.name }}
                    </Link>
                  </div>
                </div>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ user.email }}</td>
              <td class="px-6 py-4">
                <div class="flex flex-wrap gap-1">
                  <span
                    v-for="org in user.organizations"
                    :key="org.id"
                    class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-secondary text-muted"
                  >
                    {{ org.name }}
                  </span>
                  <span v-if="user.organizations.length === 0" class="text-xs text-muted">—</span>
                </div>
              </td>
              <td class="px-6 py-4">
                <span
                  v-if="user.is_super_admin"
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400"
                >
                  super-admin
                </span>
                <span v-else-if="user.organizations.length > 0" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="roleBadge(user.organizations[0].pivot.role)">
                  {{ user.organizations[0].pivot.role }}
                </span>
                <span v-else class="text-xs text-muted">—</span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ formatDate(user.created_at) }}</td>
              <td class="px-6 py-4 text-right">
                <Link :href="`/admin/users/${user.id}`" class="text-sm text-primary hover:underline">
                  View
                </Link>
              </td>
            </tr>
            <tr v-if="users.data.length === 0">
              <td colspan="6" class="px-6 py-12 text-center text-muted">
                No users found.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="users.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">
          Page {{ users.current_page }} of {{ users.last_page }}
        </p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="users.current_page <= 1"
            @click="router.get(`/admin/users?page=${users.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="users.current_page >= users.last_page"
            @click="router.get(`/admin/users?page=${users.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
