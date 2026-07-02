<script setup lang="ts">
import { ref, computed, onMounted, onBeforeUnmount, nextTick } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { PhChartLine, PhBuildings, PhUsers, PhTrendUp, PhTrendDown, PhWallet, PhClock, PhWarning, PhCurrencyDollar, PhRocket, PhMapPin, PhShieldCheck, PhArrowsClockwise, PhReceipt, PhArrowRight } from '@phosphor-icons/vue';
import AdminLayout from '@/Layouts/AdminLayout.vue';

interface KpiData {
  total_tenants: number;
  total_active_tenants: number;
  total_trial_tenants: number;
  total_suspended_tenants: number;
  new_signups: number;
  trial_to_paid_conversion_rate: number;
  churned_tenants: number;
}

interface MrrByPlan {
  name: string;
  slug: string;
  count: number;
  total_cents: number;
}

interface MrrData {
  total_mrr_cents: number;
  total_mrr: number;
  by_plan: MrrByPlan[];
  plan_changes_last_30d: number;
}

interface AcquisitionChart {
  labels: string[];
  values: number[];
}

interface PerTenantRow {
  id: number;
  name: string;
  slug: string;
  plan: string;
  status: string;
  customers_count: number;
  services_performed: number;
  transactions_logged: number;
  latest_user_created_at: string | null;
  last_activity: string | null;
}

interface LeastActiveTenant {
  id: number;
  name: string;
  slug: string;
  plan: string;
  status: string;
  last_activity: string | null;
}

interface RecentPlanChange {
  id: number;
  at: string | null;
  action: 'subscription.plan_changed_by_tenant' | 'tenant.change_plan';
  source: 'self_service' | 'admin' | 'scheduler' | string;
  from_plan: string | null;
  to_plan: string | null;
  payment_status: string | null;
  actor_name: string;
  organization_id: number | null;
  organization_name: string | null;
}

interface CollectionPreviewRow {
  id: number;
  at: string | null;
  organization_id: number | null;
  organization_name: string | null;
  plan_slug: string | null;
  price_cents: number;
  actor_name: string;
}

interface DashboardData {
  kpis: KpiData;
  mrr: MrrData;
  acquisition_chart: AcquisitionChart;
  per_tenant: PerTenantRow[];
  least_active: LeastActiveTenant[];
  recent_plan_changes: RecentPlanChange[];
  collections_preview: CollectionPreviewRow[];
}

const page = usePage<DashboardData>();

const kpis = computed(() => page.props.kpis);
const mrr = computed(() => page.props.mrr);
const acquisitionChart = computed(() => page.props.acquisition_chart);
const perTenant = computed(() => page.props.per_tenant);
const leastActive = computed(() => page.props.least_active);
const recentPlanChanges = computed<RecentPlanChange[]>(() => page.props.recent_plan_changes ?? []);
const collectionsPreview = computed<CollectionPreviewRow[]>(() => page.props.collections_preview ?? []);

const sortField = ref<string>('name');
const sortDir = ref<'asc' | 'desc'>('asc');

const sortedPerTenant = computed(() => {
  const data = [...perTenant.value];
  data.sort((a, b) => {
    let aVal: any = (a as any)[sortField.value];
    let bVal: any = (b as any)[sortField.value];
    if (typeof aVal === 'string') aVal = aVal.toLowerCase();
    if (typeof bVal === 'string') bVal = bVal.toLowerCase();
    if (aVal == null) aVal = '';
    if (bVal == null) bVal = '';
    if (aVal < bVal) return sortDir.value === 'asc' ? -1 : 1;
    if (aVal > bVal) return sortDir.value === 'asc' ? 1 : -1;
    return 0;
  });
  return data;
});

function toggleSort(field: string) {
  if (sortField.value === field) {
    sortDir.value = sortDir.value === 'asc' ? 'desc' : 'asc';
  } else {
    sortField.value = field;
    sortDir.value = 'asc';
  }
}

function formatCurrency(cents: number): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format((cents || 0) / 100);
}

function formatDateTime(val: string | null): string {
  if (!val) return '-';
  return new Date(val).toLocaleString('pt-BR');
}

function formatDate(val: string): string {
  return new Date(val + 'T00:00:00').toLocaleDateString('pt-BR');
}

function statusColor(status: string): string {
  switch (status) {
    case 'active': return 'text-green-600 bg-green-100 dark:bg-green-900/20 dark:text-green-400';
    case 'trial': return 'text-blue-600 bg-blue-100 dark:bg-blue-900/20 dark:text-blue-400';
    case 'suspended': return 'text-red-600 bg-red-100 dark:bg-red-900/20 dark:text-red-400';
    default: return 'text-muted bg-secondary/30';
  }
}

// Keep references to the live ApexCharts instances so we can destroy
// them before re-rendering. Without this, every renderCharts() call
// leaks a new chart (and its ResizeObserver / rAF / listeners).
let mrrChart: any = null;
let acqChart: any = null;

function destroyCharts() {
  if (mrrChart) {
    try { mrrChart.destroy(); } catch (_) { /* noop */ }
    mrrChart = null;
  }
  if (acqChart) {
    try { acqChart.destroy(); } catch (_) { /* noop */ }
    acqChart = null;
  }
}

onMounted(() => {
  if (page.props.kpis) {
    nextTick(() => renderCharts());
  }
});

onBeforeUnmount(() => {
  destroyCharts();
});

function renderCharts() {
  const ApexCharts = (window as any).ApexCharts;
  if (!ApexCharts) return;

  const chartData = {
    mrr: mrr.value,
    acquisition_chart: acquisitionChart.value,
  };

  // Destroy any prior instances before re-rendering, otherwise the old
  // chart's internal observers and event listeners stay attached to
  // the same DOM nodes and leak.
  destroyCharts();

  const mrrChartEl = document.getElementById('mrr-chart');
  if (mrrChartEl) {
    const byPlan = chartData.mrr?.by_plan || [];
    mrrChart = new ApexCharts(mrrChartEl, {
      chart: { type: 'donut', height: 300, fontFamily: 'Inter, sans-serif' },
      series: byPlan.length ? byPlan.map((p: MrrByPlan) => p.total_cents) : [1],
      labels: byPlan.length ? byPlan.map((p: MrrByPlan) => `${p.name} (${p.count})`) : ['No data'],
      colors: ['#0d9488', '#d97706', '#7c3aed'],
      legend: { position: 'bottom', labels: { colors: '#7A7974' } },
      plotOptions: { pie: { donut: { size: '70%', labels: { show: true, total: { show: true, label: 'Total MRR', formatter: () => formatCurrency(chartData.mrr?.total_mrr_cents || 0) } } } } },
      dataLabels: { enabled: false },
      stroke: { width: 0 },
    });
    mrrChart.render();
  }

  const acqChartEl = document.getElementById('acquisition-chart');
  if (acqChartEl) {
    const acq = chartData.acquisition_chart || { labels: [], values: [] };
    acqChart = new ApexCharts(acqChartEl, {
      chart: { type: 'area', height: 280, toolbar: { show: false }, fontFamily: 'Inter, sans-serif', background: 'transparent' },
      series: [{ name: 'Signups', data: acq.values }],
      colors: ['#0d9488'],
      fill: { type: 'gradient', gradient: { shadeIntensity: 1, opacityFrom: 0.5, opacityTo: 0.1, stops: [0, 100] } },
      stroke: { curve: 'smooth', width: 3 },
      dataLabels: { enabled: false },
      xaxis: { categories: acq.labels, labels: { style: { colors: '#7A7974' }, rotate: -45 } },
      yaxis: { labels: { style: { colors: '#7A7974' } } },
      grid: { borderColor: '#D4D1CA', strokeDashArray: 4 },
    });
    acqChart.render();
  }
}
</script>

<template>
  <AdminLayout title="Admin Console — Dashboard">
    <div class="space-y-8">
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Platform Dashboard</h2>
          <p class="text-muted">Cross-tenant business health overview</p>
        </div>
      </div>

      <template v-if="kpis">
        <!-- Empty-state checklist when no tenants exist -->
        <div v-if="kpis.total_tenants === 0" class="bg-white dark:bg-zinc-900 rounded-2xl p-8 border border-border/50 text-center max-w-xl mx-auto">
          <div class="w-16 h-16 rounded-2xl bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center mx-auto mb-6">
            <PhRocket class="w-8 h-8 text-teal-600 dark:text-teal-400" />
          </div>
          <h3 class="text-xl font-bold text-text dark:text-white mb-2">Welcome to the Platform Console</h3>
          <p class="text-muted mb-8">Your platform is ready. Here are the first steps to get started:</p>

          <div class="space-y-4 text-left">
            <div class="flex items-start gap-4 p-4 rounded-xl bg-secondary/20 border border-border/30">
              <div class="w-8 h-8 rounded-lg bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center shrink-0">
                <PhCurrencyDollar class="w-4 h-4 text-teal-600 dark:text-teal-400" />
              </div>
              <div>
                <p class="font-medium text-text dark:text-white">Add your first plan</p>
                <p class="text-sm text-muted mt-1">Create pricing plans so new tenants can subscribe.</p>
                <Link href="/admin/billing/plans" class="inline-block mt-2 text-sm font-medium text-teal-600 dark:text-teal-400 hover:underline">
                  Go to Billing Plans →
                </Link>
              </div>
            </div>

            <div class="flex items-start gap-4 p-4 rounded-xl bg-secondary/20 border border-border/30">
              <div class="w-8 h-8 rounded-lg bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center shrink-0">
                <PhMapPin class="w-4 h-4 text-teal-600 dark:text-teal-400" />
              </div>
              <div>
                <p class="font-medium text-text dark:text-white">Promote another operator</p>
                <p class="text-sm text-muted mt-1">Grant super-admin access to a trusted team member.</p>
                <Link href="/admin/help" class="inline-block mt-2 text-sm font-medium text-teal-600 dark:text-teal-400 hover:underline">
                  Learn how →
                </Link>
              </div>
            </div>

            <div class="flex items-start gap-4 p-4 rounded-xl bg-secondary/20 border border-border/30">
              <div class="w-8 h-8 rounded-lg bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center shrink-0">
                <PhShieldCheck class="w-4 h-4 text-teal-600 dark:text-teal-400" />
              </div>
              <div>
                <p class="font-medium text-text dark:text-white">Review the audit log</p>
                <p class="text-sm text-muted mt-1">Monitor all admin actions in real time.</p>
                <Link href="/admin/audit-log" class="inline-block mt-2 text-sm font-medium text-teal-600 dark:text-teal-400 hover:underline">
                  Go to Audit Log →
                </Link>
              </div>
            </div>
          </div>

          <p class="text-xs text-muted mt-8">
            Once tenants start signing up, this checklist will be replaced by the live dashboard.
          </p>
        </div>

        <!-- KPI Cards -->
        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-5 gap-4">
          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-5 border border-border/50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-green-100 dark:bg-green-900/20 flex items-center justify-center">
                <PhBuildings class="w-5 h-5 text-green-600 dark:text-green-400" />
              </div>
              <span class="text-sm text-muted">Active Tenants</span>
            </div>
            <p class="text-2xl font-bold text-text dark:text-white">{{ kpis.total_active_tenants }}</p>
          </div>

          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-5 border border-border/50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-blue-100 dark:bg-blue-900/20 flex items-center justify-center">
                <PhClock class="w-5 h-5 text-blue-600 dark:text-blue-400" />
              </div>
              <span class="text-sm text-muted">Trial Tenants</span>
            </div>
            <p class="text-2xl font-bold text-text dark:text-white">{{ kpis.total_trial_tenants }}</p>
          </div>

          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-5 border border-border/50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-teal-100 dark:bg-teal-900/20 flex items-center justify-center">
                <PhTrendUp class="w-5 h-5 text-teal-600 dark:text-teal-400" />
              </div>
              <span class="text-sm text-muted">New Signups</span>
            </div>
            <p class="text-2xl font-bold text-text dark:text-white">{{ kpis.new_signups }}</p>
          </div>

          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-5 border border-border/50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-purple-100 dark:bg-purple-900/20 flex items-center justify-center">
                <PhCurrencyDollar class="w-5 h-5 text-purple-600 dark:text-purple-400" />
              </div>
              <span class="text-sm text-muted">Trial→Paid Rate</span>
            </div>
            <p class="text-2xl font-bold text-text dark:text-white">{{ kpis.trial_to_paid_conversion_rate }}%</p>
          </div>

          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-5 border border-border/50">
            <div class="flex items-center gap-3 mb-2">
              <div class="w-10 h-10 rounded-lg bg-red-100 dark:bg-red-900/20 flex items-center justify-center">
                <PhTrendDown class="w-5 h-5 text-red-600 dark:text-red-400" />
              </div>
              <span class="text-sm text-muted">Churned</span>
            </div>
            <p class="text-2xl font-bold text-text dark:text-white">{{ kpis.churned_tenants }}</p>
          </div>
        </div>

        <!-- Cobranças pendentes (F7) -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
          <div class="p-6 border-b border-border/50 flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-amber-100 dark:bg-amber-900/20 flex items-center justify-center">
              <PhReceipt class="w-4 h-4 text-amber-600 dark:text-amber-400" />
            </div>
            <div>
              <h3 class="text-lg font-semibold text-text dark:text-white">Cobranças pendentes</h3>
              <p class="text-sm text-muted">Self-service plan changes awaiting manual collection</p>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border/50 text-muted">
                  <th class="text-left px-4 py-3 font-medium">Organization</th>
                  <th class="text-left px-4 py-3 font-medium">Plan</th>
                  <th class="text-right px-4 py-3 font-medium">Value</th>
                  <th class="text-left px-4 py-3 font-medium">By</th>
                  <th class="text-left px-4 py-3 font-medium">At</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="row in collectionsPreview" :key="row.id" class="border-b border-border/30 hover:bg-secondary/20 transition-colors">
                  <td class="px-4 py-3">
                    <Link v-if="row.organization_id" :href="`/admin/tenants/${row.organization_id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ row.organization_name }}
                    </Link>
                    <span v-else class="text-muted">—</span>
                  </td>
                  <td class="px-4 py-3 capitalize">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400">
                      {{ row.plan_slug ?? '—' }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right font-medium text-text dark:text-white">{{ formatCurrency(row.price_cents) }}</td>
                  <td class="px-4 py-3 text-muted">{{ row.actor_name }}</td>
                  <td class="px-4 py-3 text-muted">{{ formatDateTime(row.at) }}</td>
                </tr>
                <tr v-if="collectionsPreview.length === 0">
                  <td colspan="5" class="text-center py-10 text-muted">No pending collections — every self-service change has been reconciled.</td>
                </tr>
              </tbody>
            </table>
          </div>
          <div class="p-4 border-t border-border/50 flex justify-end">
            <Link href="/admin/billing/collections" class="inline-flex items-center gap-1 text-sm font-medium text-teal-600 dark:text-teal-400 hover:underline">
              Ver todas
              <PhArrowRight class="w-4 h-4" />
            </Link>
          </div>
        </div>

        <!-- Charts Section -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <!-- MRR by Plan (Donut) -->
          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
            <div class="flex items-center justify-between mb-4">
              <h3 class="text-lg font-semibold text-text dark:text-white">MRR by Plan</h3>
              <span class="text-xl font-bold text-teal-600">{{ formatCurrency(mrr.total_mrr_cents) }}</span>
            </div>
            <div id="mrr-chart"></div>
            <div class="mt-4 space-y-2">
              <div v-for="plan in mrr.by_plan" :key="plan.slug" class="flex items-center justify-between text-sm">
                <span class="text-muted">{{ plan.name }} ({{ plan.count }})</span>
                <span class="font-medium text-text dark:text-white">{{ formatCurrency(plan.total_cents) }}</span>
              </div>
            </div>
          </div>

          <!-- Acquisition Chart (Area) -->
          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
            <div class="flex items-center justify-between mb-4">
              <h3 class="text-lg font-semibold text-text dark:text-white">New Signups per Day</h3>
            </div>
            <div id="acquisition-chart"></div>
          </div>
        </div>

        <!-- Recent Plan Changes (F7) -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
          <div class="p-6 border-b border-border/50 flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-indigo-100 dark:bg-indigo-900/20 flex items-center justify-center">
              <PhArrowsClockwise class="w-4 h-4 text-indigo-600 dark:text-indigo-400" />
            </div>
            <div>
              <h3 class="text-lg font-semibold text-text dark:text-white">Recent plan changes</h3>
              <p class="text-sm text-muted">Latest 10 plan transitions across all tenants</p>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border/50 text-muted">
                  <th class="text-left px-4 py-3 font-medium">Organization</th>
                  <th class="text-left px-4 py-3 font-medium">Change</th>
                  <th class="text-left px-4 py-3 font-medium">By</th>
                  <th class="text-left px-4 py-3 font-medium">At</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="change in recentPlanChanges" :key="change.id" class="border-b border-border/30 hover:bg-secondary/20 transition-colors">
                  <td class="px-4 py-3">
                    <Link v-if="change.organization_id" :href="`/admin/tenants/${change.organization_id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ change.organization_name }}
                    </Link>
                    <span v-else class="text-muted">—</span>
                  </td>
                  <td class="px-4 py-3">
                    <div class="flex items-center gap-2 flex-wrap">
                      <span class="capitalize text-text dark:text-white">{{ change.from_plan ?? '—' }}</span>
                      <span class="text-muted">→</span>
                      <span class="capitalize font-medium text-text dark:text-white">{{ change.to_plan ?? '—' }}</span>
                      <span
                        v-if="change.source === 'self_service'"
                        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400"
                      >
                        Autoatendimento
                      </span>
                    </div>
                  </td>
                  <td class="px-4 py-3 text-muted">{{ change.actor_name }}</td>
                  <td class="px-4 py-3 text-muted">{{ formatDateTime(change.at) }}</td>
                </tr>
                <tr v-if="recentPlanChanges.length === 0">
                  <td colspan="4" class="text-center py-10 text-muted">No plan changes yet.</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Per-Tenant Table -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
          <div class="p-6 border-b border-border/50">
            <h3 class="text-lg font-semibold text-text dark:text-white">Operational Health</h3>
            <p class="text-sm text-muted">All tenants — click column headers to sort</p>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border/50 text-muted">
                  <th @click="toggleSort('name')" class="text-left px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Name <span v-if="sortField === 'name'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('plan')" class="text-left px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Plan <span v-if="sortField === 'plan'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('status')" class="text-left px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Status <span v-if="sortField === 'status'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('customers_count')" class="text-right px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Customers <span v-if="sortField === 'customers_count'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('services_performed')" class="text-right px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Services <span v-if="sortField === 'services_performed'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('transactions_logged')" class="text-right px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Transactions <span v-if="sortField === 'transactions_logged'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('latest_user_created_at')" class="text-left px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Latest User <span v-if="sortField === 'latest_user_created_at'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                  <th @click="toggleSort('last_activity')" class="text-left px-4 py-3 font-medium cursor-pointer hover:text-primary transition-colors">
                    Last Activity <span v-if="sortField === 'last_activity'">{{ sortDir === 'asc' ? '▲' : '▼' }}</span>
                  </th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="tenant in sortedPerTenant" :key="tenant.id" class="border-b border-border/30 hover:bg-secondary/20 transition-colors">
                  <td class="px-4 py-3">
                    <Link :href="`/admin/tenants/${tenant.id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ tenant.name }}
                    </Link>
                  </td>
                  <td class="px-4 py-3">
                    <span class="capitalize">{{ tenant.plan }}</span>
                  </td>
                  <td class="px-4 py-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="statusColor(tenant.status)">
                      {{ tenant.status }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-right">{{ tenant.customers_count }}</td>
                  <td class="px-4 py-3 text-right">{{ tenant.services_performed }}</td>
                  <td class="px-4 py-3 text-right">{{ tenant.transactions_logged }}</td>
                  <td class="px-4 py-3 text-sm">{{ formatDateTime(tenant.latest_user_created_at) }}</td>
                  <td class="px-4 py-3 text-sm">{{ formatDateTime(tenant.last_activity) }}</td>
                </tr>
                <tr v-if="sortedPerTenant.length === 0">
                  <td colspan="8" class="text-center py-10 text-muted">No tenants found</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Least Active Panel -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
          <div class="p-6 border-b border-border/50 flex items-center gap-3">
            <div class="w-8 h-8 rounded-lg bg-yellow-100 dark:bg-yellow-900/20 flex items-center justify-center">
              <PhWarning class="w-4 h-4 text-yellow-600 dark:text-yellow-400" />
            </div>
            <div>
              <h3 class="text-lg font-semibold text-text dark:text-white">Least Active Tenants</h3>
              <p class="text-sm text-muted">Top 10 tenants with oldest last activity (excluding suspended)</p>
            </div>
          </div>
          <div class="overflow-x-auto">
            <table class="w-full text-sm">
              <thead>
                <tr class="border-b border-border/50 text-muted">
                  <th class="text-left px-4 py-3 font-medium">Name</th>
                  <th class="text-left px-4 py-3 font-medium">Plan</th>
                  <th class="text-left px-4 py-3 font-medium">Status</th>
                  <th class="text-left px-4 py-3 font-medium">Last Activity</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="tenant in leastActive" :key="tenant.id" class="border-b border-border/30 hover:bg-secondary/20 transition-colors">
                  <td class="px-4 py-3">
                    <Link :href="`/admin/tenants/${tenant.id}`" class="font-medium text-text dark:text-white hover:text-primary transition-colors">
                      {{ tenant.name }}
                    </Link>
                  </td>
                  <td class="px-4 py-3 capitalize">{{ tenant.plan }}</td>
                  <td class="px-4 py-3">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="statusColor(tenant.status)">
                      {{ tenant.status }}
                    </span>
                  </td>
                  <td class="px-4 py-3 text-sm">{{ formatDateTime(tenant.last_activity) || 'Never' }}</td>
                </tr>
                <tr v-if="leastActive.length === 0">
                  <td colspan="4" class="text-center py-10 text-muted">No data available</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>
      </template>

      <div v-else class="text-center py-20 text-muted">
        <PhChartLine class="w-12 h-12 mx-auto mb-4 opacity-50" />
        <p>No dashboard data available. Add some tenants and activity to see metrics.</p>
      </div>
    </div>
  </AdminLayout>
</template>
