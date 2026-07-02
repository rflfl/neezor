<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import Button from '@/components/ui/Button.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';

const props = defineProps<{
  plans: {
    data: Array<{
      id: number;
      slug: string;
      name: string;
      price_cents: number;
      currency: string;
      description: string | null;
      is_active: boolean;
      archived_at: string | null;
      trial_days: number;
      features: {
        max_customers?: number;
        max_professionals?: number;
        max_users?: number;
        max_services?: number;
      } | null;
      created_at: string;
    }>;
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
  };
  mrr_preview: {
    per_plan: Record<number, {
      active_subscriptions_count: number;
      plan_mrr_cents: number;
    }>;
    total_mrr_cents: number;
  };
  mrr_change_threshold: number;
}>();

const formatCurrency = (cents: number) =>
  new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(cents / 100);

const formatReais = (cents: number) =>
  (cents / 100).toLocaleString('pt-BR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });

const parseReaisToCents = (raw: string): number => {
  // pt-BR format: dot = thousand separator, comma = decimal separator.
  // Strip all non-digit/separator chars, then remove thousand dots, then
  // convert decimal comma to dot so parseFloat reads it as a single number.
  const cleaned = raw
    .replace(/[^\d.,]/g, '')
    .replace(/\./g, '')
    .replace(',', '.');
  if (cleaned === '' || cleaned === '.') return 0;
  const parsed = parseFloat(cleaned);
  if (isNaN(parsed) || parsed < 0) return 0;
  return Math.round(parsed * 100);
};

const showAddForm = ref(false);
const addForm = ref({
  slug: '',
  name: '',
  price_cents: 0,
  description: '',
  features: {
    max_customers: 0,
    max_professionals: 0,
    max_users: 0,
    max_services: 0,
  },
  trial_days: 14,
});
const addFormPriceDraft = ref('');
const addFormErrors = ref<Record<string, string[]>>({});
const adding = ref(false);

function onAddPriceInput(event: Event) {
  const target = event.target as HTMLInputElement;
  addFormPriceDraft.value = target.value;
  addForm.value.price_cents = parseReaisToCents(target.value);
}

function resetAddForm() {
  addForm.value = {
    slug: '',
    name: '',
    price_cents: 0,
    description: '',
    features: {
      max_customers: 0,
      max_professionals: 0,
      max_users: 0,
      max_services: 0,
    },
    trial_days: 14,
  };
  addFormPriceDraft.value = '';
  addFormErrors.value = {};
  showAddForm.value = false;
}

function firstAddError(path: string): string | null {
  const errs = addFormErrors.value[path];
  if (!errs || !errs.length) return null;
  return Array.isArray(errs) ? errs[0] : errs;
}

function buildFeaturesPayload(
  f: {
    max_customers: number;
    max_professionals: number;
    max_users: number;
    max_services: number;
  },
): Record<string, number> {
  const out: Record<string, number> = {};
  if (f.max_customers > 0) out.max_customers = f.max_customers;
  if (f.max_professionals > 0) out.max_professionals = f.max_professionals;
  if (f.max_users > 0) out.max_users = f.max_users;
  if (f.max_services > 0) out.max_services = f.max_services;
  return out;
}

async function handleAdd() {
  adding.value = true;
  addFormErrors.value = {};
  try {
    const featuresPayload = buildFeaturesPayload(addForm.value.features);
    await router.post('/api/admin/billing/plans', {
      slug: addForm.value.slug,
      name: addForm.value.name,
      price_cents: addForm.value.price_cents,
      description: addForm.value.description || undefined,
      features: featuresPayload,
      trial_days: addForm.value.trial_days,
    }, {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        resetAddForm();
        router.reload({ preserveState: true, preserveScroll: true });
      },
      onError: (errors) => {
        addFormErrors.value = errors as Record<string, string[]>;
        const hasFieldErrors = Object.keys(errors).length > 0;
        if (!hasFieldErrors) {
          const messages = Object.values(errors).join(', ');
          alert(`Error: ${messages}`);
        }
      },
    });
  } finally {
    adding.value = false;
  }
}

const editingPlan = ref<{
  id: number;
  name: string;
  price_cents: number;
  slug: string;
  trial_days: number;
  features: {
    max_customers?: number;
    max_professionals?: number;
    max_users?: number;
    max_services?: number;
  } | null;
} | null>(null);
const priceCentsInput = ref(0);
const priceInputDraft = ref('');
const editFeatures = ref({
  max_customers: 0,
  max_professionals: 0,
  max_users: 0,
  max_services: 0,
});
const editTrialDays = ref(14);
const editErrors = ref<Record<string, string[]>>({});
const mrrImpact = ref<{
  impact_cents: number;
  impact_formatted: string;
  threshold_cents: number;
  threshold_formatted: string;
  total_mrr_cents: number;
  total_mrr_formatted: string;
} | null>(null);
const savingPrice = ref(false);

function onEditPriceInput(event: Event) {
  const target = event.target as HTMLInputElement;
  priceInputDraft.value = target.value;
  priceCentsInput.value = parseReaisToCents(target.value);
  computeMrrImpact();
}

function openEditPrice(plan: {
  id: number;
  name: string;
  price_cents: number;
  slug: string;
  trial_days: number;
  features: {
    max_customers?: number;
    max_professionals?: number;
    max_users?: number;
    max_services?: number;
  } | null;
}) {
  editingPlan.value = plan;
  priceCentsInput.value = plan.price_cents;
  priceInputDraft.value = formatReais(plan.price_cents);
  editFeatures.value = {
    max_customers: plan.features?.max_customers ?? 0,
    max_professionals: plan.features?.max_professionals ?? 0,
    max_users: plan.features?.max_users ?? 0,
    max_services: plan.features?.max_services ?? 0,
  };
  editTrialDays.value = plan.trial_days ?? 14;
  editErrors.value = {};
  mrrImpact.value = null;
}

function computeMrrImpact() {
  if (!editingPlan.value) return;

  const perPlan = props.mrr_preview?.per_plan?.[editingPlan.value.id] ?? {
    active_subscriptions_count: 0,
    plan_mrr_cents: 0,
  };
  const activeSubCount = perPlan.active_subscriptions_count;
  const totalMrrCents = props.mrr_preview?.total_mrr_cents ?? 0;

  const delta = (priceCentsInput.value - editingPlan.value.price_cents);
  const impactCents = delta * activeSubCount;
  const maxAllowed = Math.round(totalMrrCents * (props.mrr_change_threshold ?? 0.10));

  mrrImpact.value = {
    impact_cents: impactCents,
    impact_formatted: formatCurrency(impactCents),
    threshold_cents: maxAllowed,
    threshold_formatted: formatCurrency(maxAllowed),
    total_mrr_cents: totalMrrCents,
    total_mrr_formatted: formatCurrency(totalMrrCents),
  };
}

const impactExceedsThreshold = computed(() => {
  if (!mrrImpact.value) return false;
  return Math.abs(mrrImpact.value.impact_cents) > mrrImpact.value.threshold_cents;
});

async function handleSavePrice() {
  if (!editingPlan.value || impactExceedsThreshold.value) return;
  savingPrice.value = true;
  editErrors.value = {};

  const featuresPayload = buildFeaturesPayload(editFeatures.value);

  try {
    await router.put(`/api/admin/billing/plans/${editingPlan.value.id}`, {
      price_cents: priceCentsInput.value,
      features: featuresPayload,
      trial_days: editTrialDays.value,
    }, {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        editingPlan.value = null;
        mrrImpact.value = null;
        router.reload({ preserveState: true, preserveScroll: true });
      },
      onError: (errors) => {
        editErrors.value = errors as Record<string, string[]>;
        const hasFieldErrors = Object.keys(errors).length > 0;
        if (!hasFieldErrors) {
          const messages = Object.values(errors).join(', ');
          alert(`Error: ${messages}`);
        }
      },
    });
  } finally {
    savingPrice.value = false;
  }
}

function firstEditError(path: string): string | null {
  const errs = editErrors.value[path];
  if (!errs || !errs.length) return null;
  return Array.isArray(errs) ? errs[0] : errs;
}

const archiveTarget = ref<{
  id: number;
  name: string;
  slug: string;
} | null>(null);
const archivingReason = ref('');
const archiving = ref(false);

const editPriceDialogRef = ref<HTMLElement | null>(null);
const archiveDialogRef = ref<HTMLElement | null>(null);
const editPriceOpen = computed(() => editingPlan.value !== null);
const archiveOpen = computed(() => archiveTarget.value !== null);
useFocusTrap(editPriceOpen, editPriceDialogRef, () => { editingPlan.value = null; });
useFocusTrap(archiveOpen, archiveDialogRef, () => { archiveTarget.value = null; });

function openArchiveModal(plan: { id: number; name: string }) {
  archiveTarget.value = plan;
  archivingReason.value = '';
}

async function handleArchive() {
  if (!archiveTarget.value || !archivingReason.value || archivingReason.value.length < 5) {
    alert('Reason must be at least 5 characters.');
    return;
  }

  archiving.value = true;
  try {
    await router.post(`/api/admin/billing/plans/${archiveTarget.value.id}/archive`, {
      reason: archivingReason.value,
    }, {
      preserveState: true,
      preserveScroll: true,
      onSuccess: () => {
        archiveTarget.value = null;
        archivingReason.value = '';
        router.reload({ preserveState: true, preserveScroll: true });
      },
      onError: (errors) => {
        const messages = Object.values(errors).join(', ');
        alert(`Error: ${messages}`);
      },
    });
  } finally {
    archiving.value = false;
  }
}

const planBadge = (slug: string) => {
  const map: Record<string, string> = {
    basic: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    pro: 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    enterprise: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
  };
  return map[slug] ?? 'bg-zinc-100 text-zinc-700';
};
</script>

<template>
  <AdminLayout title="Admin Console — Billing Plans">
    <Head title="Billing Plans" />

    <div class="space-y-6">
      <div class="flex items-center justify-between">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Plans</h2>
          <p class="text-muted text-sm mt-1">{{ plans.total }} total plans</p>
        </div>
        <Button variant="default" size="sm" @click="showAddForm = true">
          Add Plan
        </Button>
      </div>

      <div v-if="showAddForm" class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 p-6">
        <h3 class="text-lg font-semibold text-text dark:text-white mb-4">New Plan</h3>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Slug</label>
            <input
              v-model="addForm.slug"
              type="text"
              placeholder="e.g., basic"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Name</label>
            <input
              v-model="addForm.name"
              type="text"
              placeholder="e.g., Basic"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Price (BRL)</label>
            <input
              :value="addFormPriceDraft"
              @input="onAddPriceInput"
              type="text"
              inputmode="decimal"
              placeholder="e.g., 49,90"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Description</label>
            <input
              v-model="addForm.description"
              type="text"
              placeholder="Optional description"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Trial Days</label>
            <input
              v-model.number="addForm.trial_days"
              type="number"
              min="1"
              max="365"
              placeholder="e.g., 14"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstAddError('trial_days')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstAddError('trial_days') }}
            </p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Max Customers</label>
            <input
              v-model.number="addForm.features.max_customers"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstAddError('features.max_customers')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstAddError('features.max_customers') }}
            </p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Max Professionals</label>
            <input
              v-model.number="addForm.features.max_professionals"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstAddError('features.max_professionals')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstAddError('features.max_professionals') }}
            </p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Max Users</label>
            <input
              v-model.number="addForm.features.max_users"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstAddError('features.max_users')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstAddError('features.max_users') }}
            </p>
          </div>
          <div>
            <label class="block text-sm font-medium text-muted mb-1">Max Services</label>
            <input
              v-model.number="addForm.features.max_services"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstAddError('features.max_services')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstAddError('features.max_services') }}
            </p>
          </div>
        </div>
        <div class="flex gap-2 mt-4">
          <Button variant="default" size="sm" :disabled="adding" @click="handleAdd">
            {{ adding ? 'Saving...' : 'Save' }}
          </Button>
          <Button variant="ghost" size="sm" @click="resetAddForm">Cancel</Button>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 overflow-hidden">
        <table class="w-full">
          <thead>
            <tr class="border-b border-border/50 text-left text-sm font-medium text-muted">
              <th class="px-6 py-4">Plan</th>
              <th class="px-6 py-4">Price</th>
              <th class="px-6 py-4">Status</th>
              <th class="px-6 py-4">Created</th>
              <th class="px-6 py-4"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="plan in plans.data"
              :key="plan.id"
              class="border-b border-border/25 hover:bg-secondary/30 transition-colors"
              :class="{ 'opacity-60': plan.archived_at }"
            >
              <td class="px-6 py-4">
                <div class="flex items-center gap-3">
                  <div>
                    <p class="font-medium text-text dark:text-white">{{ plan.name }}</p>
                    <p class="text-xs text-muted">{{ plan.description || plan.slug }}</p>
                  </div>
                </div>
              </td>
              <td class="px-6 py-4">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium" :class="planBadge(plan.slug)">
                  {{ formatCurrency(plan.price_cents) }}/mo
                </span>
              </td>
              <td class="px-6 py-4">
                <span
                  v-if="plan.archived_at"
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400"
                >
                  Archived
                </span>
                <span
                  v-else
                  class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-green-100 text-green-700 dark:bg-green-900/30 dark:text-green-400"
                >
                  Active
                </span>
              </td>
              <td class="px-6 py-4 text-sm text-muted">{{ new Date(plan.created_at).toLocaleDateString() }}</td>
              <td class="px-6 py-4 text-right space-x-2">
                <Button
                  v-if="!plan.archived_at"
                  variant="secondary"
                  size="sm"
                  @click="openEditPrice(plan)"
                >
                  Edit Price
                </Button>
                <Button
                  v-if="!plan.archived_at"
                  variant="destructive"
                  size="sm"
                  @click="openArchiveModal(plan)"
                >
                  Archive
                </Button>
              </td>
            </tr>
            <tr v-if="plans.data.length === 0">
              <td colspan="5" class="px-6 py-12 text-center text-muted">No plans found.</td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="plans.last_page > 1" class="flex items-center justify-between">
        <p class="text-sm text-muted">Page {{ plans.current_page }} of {{ plans.last_page }}</p>
        <div class="flex gap-2">
          <Button
            variant="outline"
            size="sm"
            :disabled="plans.current_page <= 1"
            @click="router.get(`/admin/billing/plans?page=${plans.current_page - 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Previous
          </Button>
          <Button
            variant="outline"
            size="sm"
            :disabled="plans.current_page >= plans.last_page"
            @click="router.get(`/admin/billing/plans?page=${plans.current_page + 1}`, {}, { preserveState: true, preserveScroll: true })"
          >
            Next
          </Button>
        </div>
      </div>
    </div>

    <Teleport to="body">
      <div v-if="editingPlan" class="fixed inset-0 z-50 flex items-center justify-center">
        <div class="fixed inset-0 bg-black/50" @click="editingPlan = null" />
        <div
          ref="editPriceDialogRef"
          role="dialog"
          aria-modal="true"
          aria-labelledby="edit-price-title"
          aria-describedby="edit-price-description"
          tabindex="-1"
          class="relative z-50 w-full max-w-lg bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 outline-none"
        >
          <h3 id="edit-price-title" class="text-lg font-semibold text-text dark:text-white mb-2">
            Edit Price — {{ editingPlan.name }}
          </h3>
          <p id="edit-price-description" class="text-muted text-sm mb-4">Current price: {{ formatCurrency(editingPlan.price_cents) }}/mo</p>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">New Price (BRL)</label>
            <input
              :value="priceInputDraft"
              @input="onEditPriceInput"
              type="text"
              inputmode="decimal"
              placeholder="e.g., 99,90"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Trial Days</label>
            <input
              v-model.number="editTrialDays"
              type="number"
              min="1"
              max="365"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstEditError('trial_days')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstEditError('trial_days') }}
            </p>
          </div>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Max Customers</label>
            <input
              v-model.number="editFeatures.max_customers"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstEditError('features.max_customers')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstEditError('features.max_customers') }}
            </p>
          </div>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Max Professionals</label>
            <input
              v-model.number="editFeatures.max_professionals"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstEditError('features.max_professionals')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstEditError('features.max_professionals') }}
            </p>
          </div>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Max Users</label>
            <input
              v-model.number="editFeatures.max_users"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstEditError('features.max_users')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstEditError('features.max_users') }}
            </p>
          </div>

          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Max Services</label>
            <input
              v-model.number="editFeatures.max_services"
              type="number"
              min="0"
              placeholder="0 = unlimited"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
            <p v-if="firstEditError('features.max_services')" class="mt-1 text-sm text-red-600 dark:text-red-400">
              {{ firstEditError('features.max_services') }}
            </p>
          </div>

          <div
            v-if="mrrImpact"
            class="p-4 rounded-xl"
            :class="impactExceedsThreshold ? 'bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800' : 'bg-blue-50 dark:bg-blue-900/20'"
          >
            <p class="text-sm font-medium text-text dark:text-white">MRR Impact Preview</p>
            <div class="mt-2 space-y-1 text-sm">
              <p class="text-muted">Delta per subscription: {{ formatCurrency(mrrImpact.impact_cents) }}</p>
              <p class="text-muted">Total MRR: {{ mrrImpact.total_mrr_formatted }}</p>
              <p class="text-muted">Threshold (±10%): {{ mrrImpact.threshold_formatted }}</p>
              <p
                class="font-semibold mt-2"
                :class="impactExceedsThreshold ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'"
              >
                {{ impactExceedsThreshold
                  ? 'Impact exceeds threshold — cannot save'
                  : 'Impact within threshold' }}
              </p>
            </div>
          </div>

          <div v-else class="mb-4">
            <p class="text-xs text-muted">Change the price above to see the MRR impact preview.</p>
          </div>

          <div class="flex justify-end gap-3 mt-6">
            <Button variant="outline" @click="editingPlan = null">Cancel</Button>
            <Button
              variant="default"
              :disabled="savingPrice || impactExceedsThreshold"
              @click="handleSavePrice"
            >
              {{ savingPrice ? 'Saving...' : 'Save Price' }}
            </Button>
          </div>
        </div>
      </div>
    </Teleport>

    <Teleport to="body">
      <div v-if="archiveTarget" class="fixed inset-0 z-50 flex items-center justify-center">
        <div class="fixed inset-0 bg-black/50" @click="archiveTarget = null" />
        <div
          ref="archiveDialogRef"
          role="dialog"
          aria-modal="true"
          aria-labelledby="archive-plan-title"
          aria-describedby="archive-plan-description"
          tabindex="-1"
          class="relative z-50 w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 outline-none"
        >
          <h3 id="archive-plan-title" class="text-lg font-semibold text-text dark:text-white mb-2">Archive Plan</h3>
          <p id="archive-plan-description" class="text-muted text-sm mb-4">
            Are you sure you want to archive <strong>{{ archiveTarget.name }}</strong>? Archived plans cannot be assigned to new tenants.
          </p>
          <div class="mb-4">
            <label class="block text-sm font-medium text-muted mb-1">Reason (required, min 5 chars)</label>
            <input
              v-model="archivingReason"
              type="text"
              placeholder="Why is this plan being archived?"
              class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
            />
          </div>
          <div class="flex justify-end gap-3">
            <Button variant="outline" @click="archiveTarget = null">Cancel</Button>
            <Button
              variant="destructive"
              :disabled="archiving || archivingReason.length < 5"
              @click="handleArchive"
            >
              {{ archiving ? 'Archiving...' : 'Archive Plan' }}
            </Button>
          </div>
        </div>
      </div>
    </Teleport>
  </AdminLayout>
</template>
