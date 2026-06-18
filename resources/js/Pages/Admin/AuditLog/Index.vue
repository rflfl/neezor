<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import { PhMagnifyingGlass, PhDownload, PhSlidersHorizontal } from '@phosphor-icons/vue';

interface Actor {
  id: number;
  name: string;
  email: string;
}

interface LogEntry {
  id: number;
  actor_id: number | null;
  action: string;
  target_type: string | null;
  target_id: number | null;
  metadata: Record<string, unknown> | null;
  ip: string | null;
  user_agent: string | null;
  created_at: string;
  actor: { id: number; name: string; email: string } | null;
}

interface PaginatedData<T> {
  data: T[];
  current_page: number;
  last_page: number;
  total: number;
  per_page: number;
}

interface Filters {
  actor_id: string;
  action: string;
  target_type: string;
  target_id: string;
  from: string;
  to: string;
  q: string;
}

const props = defineProps<{
  logs: PaginatedData<LogEntry>;
  filters: Filters;
  actors: Actor[];
}>();

const expandedRows = ref<Set<number>>(new Set());

const search = ref(props.filters.q || '');
const actorId = ref(props.filters.actor_id || '');
const action = ref(props.filters.action || '');
const targetType = ref(props.filters.target_type || '');
const targetId = ref(props.filters.target_id || '');
const dateFrom = ref(props.filters.from || '');
const dateTo = ref(props.filters.to || '');

function toggleExpand(id: number) {
  if (expandedRows.value.has(id)) {
    expandedRows.value.delete(id);
  } else {
    expandedRows.value.add(id);
  }
}

function metadataPreview(metadata: Record<string, unknown> | null): string {
  if (!metadata) return '—';
  const str = JSON.stringify(metadata);
  return str.length > 100 ? str.slice(0, 100) + '...' : str;
}

function applyFilters() {
  router.get('/admin/audit-log', {
    q: search.value || undefined,
    actor_id: actorId.value || undefined,
    action: action.value || undefined,
    target_type: targetType.value || undefined,
    target_id: targetId.value || undefined,
    from: dateFrom.value || undefined,
    to: dateTo.value || undefined,
  }, { preserveState: true, preserveScroll: true });
}

function clearFilters() {
  search.value = '';
  actorId.value = '';
  action.value = '';
  targetType.value = '';
  targetId.value = '';
  dateFrom.value = '';
  dateTo.value = '';
  router.get('/admin/audit-log', {}, { preserveState: true, preserveScroll: true });
}

const csvExportUrl = computed(() => {
  const params = new URLSearchParams();
  if (search.value) params.set('q', search.value);
  if (actorId.value) params.set('actor_id', actorId.value);
  if (action.value) params.set('action', action.value);
  if (targetType.value) params.set('target_type', targetType.value);
  if (targetId.value) params.set('target_id', targetId.value);
  if (dateFrom.value) params.set('from', dateFrom.value);
  if (dateTo.value) params.set('to', dateTo.value);
  const qs = params.toString();
  return `/api/admin/audit-log/export.csv${qs ? '?' + qs : ''}`;
});

const actionBadge = (action: string) => {
  const map: Record<string, string> = {
    'audit_log.view': 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
    'tenant.suspend': 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
    'tenant.reactivate': 'bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400',
    'tenant.change_plan': 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
    'tenant.change_status': 'bg-orange-100 text-orange-700 dark:bg-orange-900/30 dark:text-orange-400',
    'tenant.extend_trial': 'bg-purple-100 text-purple-700 dark:bg-purple-900/30 dark:text-purple-400',
    'user.impersonate.start': 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    'user.impersonate.end': 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    'user.force_password_reset': 'bg-pink-100 text-pink-700 dark:bg-pink-900/30 dark:text-pink-400',
  };
  return map[action] ?? 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300';
};

const formatDate = (date: string) => new Date(date).toLocaleString();
</script>

<template>
  <AdminLayout title="Admin Console — Audit Log">
    <Head title="Audit Log" />

    <div class="space-y-6">
      <!-- Header -->
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Audit Log</h2>
          <p class="text-muted text-sm mt-1">{{ logs.total }} total entries</p>
        </div>
        <a :href="csvExportUrl">
          <Button variant="outline" size="sm">
            <PhDownload class="w-4 h-4" />
            Export CSV
          </Button>
        </a>
      </div>

      <!-- Filters -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-4">
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">Actor</label>
            <select
              v-model="actorId"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @change="applyFilters"
            >
              <option value="">All actors</option>
              <option v-for="actor in actors" :key="actor.id" :value="actor.id">
                {{ actor.name }} ({{ actor.email }})
              </option>
            </select>
          </div>

          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">Action</label>
            <input
              v-model="action"
              type="text"
              placeholder="e.g. tenant.suspend or tenant.%"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @keyup.enter="applyFilters"
            />
          </div>

          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">Target Type</label>
            <input
              v-model="targetType"
              type="text"
              placeholder="e.g. App\Models\Organization"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @keyup.enter="applyFilters"
            />
          </div>

          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">Target ID</label>
            <input
              v-model="targetId"
              type="text"
              placeholder="Target ID"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @keyup.enter="applyFilters"
            />
          </div>

          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">From</label>
            <input
              v-model="dateFrom"
              type="date"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @change="applyFilters"
            />
          </div>

          <div>
            <label class="block text-xs font-medium text-muted mb-1.5">To</label>
            <input
              v-model="dateTo"
              type="date"
              class="w-full px-3 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
              @change="applyFilters"
            />
          </div>

          <div class="md:col-span-2">
            <label class="block text-xs font-medium text-muted mb-1.5">Free-text search (metadata)</label>
            <div class="relative">
              <PhMagnifyingGlass class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-muted" />
              <input
                v-model="search"
                type="text"
                placeholder="Search metadata content..."
                class="w-full pl-10 pr-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
                @keyup.enter="applyFilters"
              />
            </div>
          </div>
        </div>

        <div class="flex gap-2 mt-4">
          <Button variant="ghost" size="sm" @click="clearFilters">
            <PhSlidersHorizontal class="w-4 h-4" />
            Clear Filters
          </Button>
        </div>
      </div>

      <!-- Table -->
      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Timestamp</th>
              <th class="px-6 py-4">Actor</th>
              <th class="px-6 py-4">Action</th>
              <th class="px-6 py-4">Target</th>
              <th class="px-6 py-4">Metadata</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="log in logs.data"
              :key="log.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
            >
              <td class="px-6 py-4 text-sm text-muted whitespace-nowrap">{{ formatDate(log.created_at) }}</td>
              <td class="px-6 py-4 text-sm">
                <span v-if="log.actor" class="font-medium text-text dark:text-white">{{ log.actor.name }}</span>
                <span v-else-if="log.actor_id" class="text-muted">User #{{ log.actor_id }}</span>
                <span v-else class="text-muted">System</span>
              </td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="actionBadge(log.action)">
                  {{ log.action }}
                </span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">
                <template v-if="log.target_type">
                  <div class="truncate max-w-[200px]" :title="log.target_type">
                    {{ log.target_type.split('\\').pop() }}#{{ log.target_id }}
                  </div>
                </template>
                <span v-else>—</span>
              </td>
              <td class="px-6 py-4">
                <button
                  class="text-xs text-left font-mono text-muted hover:text-primary transition-colors max-w-[250px] truncate block"
                  :title="log.metadata ? JSON.stringify(log.metadata) : ''"
                  @click="toggleExpand(log.id)"
                >
                  {{ metadataPreview(log.metadata) }}
                </button>
                <pre
                  v-if="expandedRows.has(log.id)"
                  class="mt-2 p-2 bg-secondary/50 rounded-lg text-xs font-mono text-text dark:text-white overflow-x-auto max-w-md"
                >{{ JSON.stringify(log.metadata, null, 2) }}</pre>
              </td>
            </tr>
            <tr v-if="logs.data.length === 0">
              <td colspan="5" class="px-6 py-12 text-center text-muted">
                No audit log entries found.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <!-- Pagination -->
      <div v-if="logs.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">
          Page {{ logs.current_page }} of {{ logs.last_page }} ({{ logs.total }} entries)
        </p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="logs.current_page <= 1"
            @click="router.get(`/admin/audit-log?page=${logs.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="logs.current_page >= logs.last_page"
            @click="router.get(`/admin/audit-log?page=${logs.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>
  </AdminLayout>
</template>
