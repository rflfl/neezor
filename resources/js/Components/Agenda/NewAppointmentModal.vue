<script setup lang="ts">
import { ref, reactive, computed, watch, nextTick, onBeforeUnmount } from 'vue';
import { PhX, PhMagnifyingGlass, PhCaretDown, PhInfo, PhWarning, PhCheckCircle } from '@phosphor-icons/vue';
import { useApi, localDateStr } from '@/composables/useApi';

interface ServiceCategory {
  id: number;
  name: string;
}

interface Service {
  id: number;
  name: string;
  price: number | string;
  duration_minutes: number | string;
  categories?: Array<{ id: number; name: string }>;
}

interface Customer {
  id: number;
  name: string;
}

interface Professional {
  id: number;
  name: string;
}

interface PackagePurchase {
  id: number;
  sessions_total: number | string;
  sessions_remaining: number | string;
  template?: { name?: string | null } | null;
}

interface EditingAppointment {
  id: number;
  customer_id: number;
  professional_id: number;
  service_id: number;
  appointment_date: string;
  starts_at: string;
  package_purchase_id?: number | null;
  has_conflict?: boolean;
}

interface Appointment {
  id: number;
  appointment_date: string;
  session_number?: number | null;
  sessions_total?: number | string | null;
}

interface SeriesConflict {
  session_index: number;
  appointment_id?: number;
  has_conflict: boolean;
  reason?: string | null;
}

interface SaveResponse {
  id?: number;
  customer_id?: number;
  data?: unknown;
  conflicts?: SeriesConflict[];
  package_suggestion?: unknown;
}

const props = defineProps<{
  appointment: EditingAppointment | null;
  customers: Customer[];
  professionals: Professional[];
  services: Service[];
  serviceCategories: ServiceCategory[];
  defaultDate: string;
  defaultStartTime: string;
}>();

const emit = defineEmits<{
  close: [];
  saved: [response: SaveResponse];
  refresh: [];
}>();

const api = useApi();

const usePackageSession = ref(false);
const availablePackages = ref<PackagePurchase[]>([]);
const selectedPackageId = ref<number | ''>('');
const packageSeriesSessions = ref<Appointment[]>([]);
const seriesConflicts = ref<SeriesConflict[]>([]);
const appointmentDateInput = ref<HTMLInputElement | null>(null);
const saveSummary = ref<{ created: number; conflictIndexes: number[] } | null>(null);
const pendingSavedResponse = ref<SaveResponse | null>(null);
let summaryDismissTimer: ReturnType<typeof setTimeout> | null = null;

const initialState = {
  customer_id: '' as number | '',
  professional_id: '' as number | '',
  service_id: '' as number | '',
  appointment_date: props.defaultDate,
  starts_at: props.defaultStartTime,
  package_purchase_id: '' as number | '',
  auto_schedule: false,
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);
const serviceSearch = ref('');

function buildInitialState() {
  return {
    customer_id: '' as number | '',
    professional_id: '' as number | '',
    service_id: '' as number | '',
    appointment_date: props.defaultDate,
    starts_at: props.defaultStartTime,
    package_purchase_id: '' as number | '',
    auto_schedule: false,
  };
}

function resetForm() {
  Object.assign(form, buildInitialState());
  errors.value = {};
  serviceSearch.value = '';
  usePackageSession.value = false;
  selectedPackageId.value = '';
  availablePackages.value = [];
  packageSeriesSessions.value = [];
  seriesConflicts.value = [];
  saveSummary.value = null;
  pendingSavedResponse.value = null;
  if (summaryDismissTimer) {
    clearTimeout(summaryDismissTimer);
    summaryDismissTimer = null;
  }
}

let resetting = false;

watch(
  () => props.appointment,
  (appointment) => {
    resetting = true;
    resetForm();
    if (appointment) {
      form.customer_id = appointment.customer_id;
      form.professional_id = appointment.professional_id;
      form.service_id = appointment.service_id;
      form.appointment_date = appointment.appointment_date;
      form.starts_at = appointment.starts_at ? appointment.starts_at.substring(0, 5) : props.defaultStartTime;
      form.package_purchase_id = appointment.package_purchase_id || '';
      form.auto_schedule = false;
    }
    if (form.customer_id) {
      fetchAvailablePackages(form.customer_id);
    }
    if (appointment?.package_purchase_id) {
      fetchPackageSeriesSessions(appointment.package_purchase_id);
    }
    void nextTick(() => {
      resetting = false;
      if (appointment?.has_conflict) {
        appointmentDateInput.value?.focus();
      }
    });
  },
  { immediate: true },
);

watch(() => form.customer_id, (newId) => {
  if (resetting) return;
  fetchAvailablePackages(newId);
  selectedPackageId.value = '';
  if (usePackageSession.value) {
    usePackageSession.value = false;
    form.package_purchase_id = '';
    form.auto_schedule = false;
  }
  packageSeriesSessions.value = [];
});

async function fetchAvailablePackages(customerId: number | '') {
  if (!customerId) {
    availablePackages.value = [];
    return;
  }
  try {
    const data = await api.get(`/service-package-purchases?customer_id=${customerId}&active=true`);
    availablePackages.value = (data.data || []) as PackagePurchase[];
  } catch (e) {
    console.error('Erro ao carregar pacotes do cliente:', e);
    availablePackages.value = [];
  }
}

async function fetchPackageSeriesSessions(packagePurchaseId: number | '' | null | undefined) {
  if (!packagePurchaseId) {
    packageSeriesSessions.value = [];
    return;
  }
  try {
    const data = await api.get(`/appointments?package_purchase_id=${packagePurchaseId}`);
    const all: Appointment[] = (data.data || []) as Appointment[];
    packageSeriesSessions.value = all
      .slice()
      .sort((a, b) => String(a.appointment_date).localeCompare(String(b.appointment_date)));
  } catch (e) {
    console.error('Erro ao carregar sessoes do pacote:', e);
    packageSeriesSessions.value = [];
  }
}

function selectService(service: Service) {
  form.service_id = service.id;
}

function enablePackageSession() {
  if (availablePackages.value.length === 0) return;
  if (!selectedPackageId.value) {
    const def = availablePackages.value
      .slice()
      .sort((a, b) => Number(b.sessions_remaining) - Number(a.sessions_remaining))[0];
    selectedPackageId.value = def ? def.id : '';
  }
  usePackageSession.value = true;
  form.package_purchase_id = selectedPackageId.value;
  form.auto_schedule = true;
}

function disablePackageSession() {
  usePackageSession.value = false;
  form.package_purchase_id = '';
  form.auto_schedule = false;
  seriesConflicts.value = [];
  packageSeriesSessions.value = [];
}

function onPackageChange() {
  if (usePackageSession.value) {
    form.package_purchase_id = selectedPackageId.value;
  }
}

async function saveAppointment() {
  loading.value = true;
  errors.value = {};
  try {
    const payload: Record<string, unknown> = { ...form };
    if (!usePackageSession.value) {
      delete payload.package_purchase_id;
      delete payload.auto_schedule;
    }

    let response: SaveResponse;
    if (props.appointment) {
      response = await api.put(`/appointments/${props.appointment.id}`, payload);
    } else {
      response = await api.post('/appointments', payload);
    }

    if (usePackageSession.value && response && Array.isArray(response.data)) {
      seriesConflicts.value = Array.isArray(response.conflicts) ? response.conflicts : [];
      const created = (response.data as unknown[]).length;
      const conflictIndexes = seriesConflicts.value
        .filter((c) => c.has_conflict)
        .map((c) => Number(c.session_index))
        .filter((n) => Number.isFinite(n) && n > 0)
        .sort((a, b) => a - b);
      showSaveSummary(created, conflictIndexes);
      pendingSavedResponse.value = response;
      return;
    }

    emit('saved', response);
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
    }
    if (usePackageSession.value && e?.response?.data?.conflicts) {
      seriesConflicts.value = e.response.data.conflicts;
    }
    console.error('Erro ao salvar agendamento:', e);
  } finally {
    loading.value = false;
  }
}

const SUMMARY_AUTO_DISMISS_MS = 3500;

function showSaveSummary(created: number, conflictIndexes: number[]) {
  saveSummary.value = { created, conflictIndexes };
  if (summaryDismissTimer) clearTimeout(summaryDismissTimer);
  summaryDismissTimer = setTimeout(() => {
    dismissSaveSummary();
  }, SUMMARY_AUTO_DISMISS_MS);
}

function dismissSaveSummary() {
  close();
}

onBeforeUnmount(() => {
  if (summaryDismissTimer) {
    clearTimeout(summaryDismissTimer);
    summaryDismissTimer = null;
  }
});

const summaryTitle = computed<string | null>(() => {
  const s = saveSummary.value;
  if (!s) return null;
  if (s.conflictIndexes.length === 0) {
    return `${s.created} ${s.created === 1 ? 'sessão criada' : 'sessões criadas'} com sucesso.`;
  }
  return `${s.created} ${s.created === 1 ? 'sessão criada' : 'sessões criadas'}, ${s.conflictIndexes.length} com conflito.`;
});

const summaryDescription = computed<string | null>(() => {
  const s = saveSummary.value;
  if (!s || s.conflictIndexes.length === 0) return null;
  return formatConflictList(s.conflictIndexes);
});

function formatConflictList(indexes: number[]): string {
  if (indexes.length === 0) return '';
  if (indexes.length === 1) return `Sessão ${indexes[0]} com conflito — reagende na agenda.`;
  if (indexes.length === 2) return `Sessões ${indexes[0]} e ${indexes[1]} com conflito — re-agende na agenda.`;
  const head = indexes.slice(0, -1).join(', ');
  const tail = indexes[indexes.length - 1];
  return `Sessões ${head} e ${tail} com conflito — re-agende na agenda.`;
}

function close() {
  if (loading.value) return;
  if (summaryDismissTimer) {
    clearTimeout(summaryDismissTimer);
    summaryDismissTimer = null;
  }
  const pending = pendingSavedResponse.value;
  saveSummary.value = null;
  pendingSavedResponse.value = null;
  if (pending) {
    emit('saved', pending);
    return;
  }
  emit('close');
}

const servicePriceFormatter = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

function formatServicePrice(service: Service): string {
  const price = Number(service.price);
  return servicePriceFormatter.format(Number.isFinite(price) ? price : 0);
}

function formatServiceDuration(service: Service): string {
  const minutes = Number(service.duration_minutes);
  return Number.isFinite(minutes) ? `${minutes} min` : '';
}

function formatPreviewDate(dateStr: string): string {
  if (!dateStr) return '';
  const d = new Date(`${dateStr}T00:00:00`);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function sortByName<T extends { name: string | number | null | undefined }>(list: T[]): T[] {
  return [...list].sort((a, b) => String(a.name ?? '').localeCompare(String(b.name ?? ''), 'pt-BR'));
}

const groupedServices = computed<Array<{ key: string; label: string; services: Service[] }>>(() => {
  const query = serviceSearch.value.trim().toLowerCase();
  const allServices: Service[] = props.services || [];

  const matches = (s: Service) => {
    if (!query) return true;
    return String(s.name || '').toLowerCase().includes(query);
  };

  const byCategory = new Map<number, Service[]>();
  const others: Service[] = [];

  for (const service of allServices) {
    if (!matches(service)) continue;
    const categories = Array.isArray(service.categories) ? service.categories : [];
    if (categories.length === 0) {
      others.push(service);
      continue;
    }
    const first = categories[0];
    const categoryId = Number(first.id);
    if (!byCategory.has(categoryId)) {
      byCategory.set(categoryId, []);
    }
    byCategory.get(categoryId)!.push(service);
  }

  const orderedCategories = sortByName(props.serviceCategories || []);

  const groups: Array<{ key: string; label: string; services: Service[] }> = [];
  for (const category of orderedCategories) {
    const list = byCategory.get(Number(category.id)) || [];
    if (list.length === 0) continue;
    groups.push({
      key: `cat-${category.id}`,
      label: category.name,
      services: sortByName(list),
    });
  }

  if (others.length > 0) {
    groups.push({
      key: 'others',
      label: 'Outros',
      services: sortByName(others),
    });
  }

  return groups;
});

const selectedServiceSummary = computed(() => {
  if (!form.service_id) return null;
  const found = (props.services || []).find((s) => String(s.id) === String(form.service_id));
  if (!found) return null;
  const categories = Array.isArray(found.categories) ? found.categories : [];
  const categoryName = categories.length > 0 ? categories[0].name : 'Outros';
  return {
    name: found.name,
    category: categoryName,
    duration: formatServiceDuration(found),
    price: formatServicePrice(found),
  };
});

const selectedPackage = computed(() => {
  if (!selectedPackageId.value) return null;
  return availablePackages.value.find((p) => String(p.id) === String(selectedPackageId.value)) || null;
});

const previewSessions = computed(() => {
  if (!usePackageSession.value) return [];
  const pkg = selectedPackage.value;
  if (!pkg) return [];
  const total = Number(pkg.sessions_total) || 0;
  if (total <= 0) return [];
  if (!form.appointment_date) return [];
  const base = new Date(`${form.appointment_date}T00:00:00`);
  if (Number.isNaN(base.getTime())) return [];

  const professionalName = (() => {
    if (!form.professional_id) return '';
    const p = props.professionals.find((x) => String(x.id) === String(form.professional_id));
    return p ? p.name : '';
  })();

  const serviceName = selectedServiceSummary.value?.name || '';

  const out: Array<{
    index: number;
    date: string;
    dayOfWeek: string;
    time: string;
    professionalName: string;
    serviceName: string;
    hasConflict: boolean;
    conflictReason: string | null;
  }> = [];
  for (let i = 1; i <= total; i++) {
    const d = new Date(base);
    d.setDate(d.getDate() + 7 * (i - 1));
    const dateStr = localDateStr(d);
    const conflict = seriesConflicts.value.find((c) => Number(c.session_index) === i);
    out.push({
      index: i,
      date: dateStr,
      dayOfWeek: d.toLocaleDateString('pt-BR', { weekday: 'long' }),
      time: form.starts_at || '',
      professionalName,
      serviceName,
      hasConflict: !!(conflict && conflict.has_conflict),
      conflictReason: conflict?.reason || null,
    });
  }
  return out;
});

const seriesRescheduleWarning = computed<string | null>(() => {
  if (!props.appointment?.package_purchase_id) return null;
  if (!form.appointment_date) return null;
  if (form.appointment_date === props.appointment.appointment_date) return null;
  const currentId = String(props.appointment.id);
  const currentDate = form.appointment_date;
  const others = packageSeriesSessions.value.filter((a) => String(a.id) !== currentId);
  if (others.length === 0) return null;

  const current = new Date(`${currentDate}T00:00:00`);
  if (Number.isNaN(current.getTime())) return null;

  for (const a of others) {
    const other = new Date(`${a.appointment_date}T00:00:00`);
    if (Number.isNaN(other.getTime())) continue;
    const diffDays = Math.abs((other.getTime() - current.getTime()) / (1000 * 60 * 60 * 24));
    if (diffDays < 7) {
      const label = a.session_number && a.sessions_total
        ? `${a.session_number}/${a.sessions_total}`
        : a.sessions_total
          ? `próxima/${a.sessions_total}`
          : 'próxima';
      return `Reagendamentos não cascateiam: a sessão ${label} do pacote está em ${a.appointment_date} (${Math.round(diffDays)} dia(s) de diferença).`;
    }
  }
  return null;
});

const seriesCascadeNote = computed<string | null>(() => {
  if (!props.appointment?.package_purchase_id) return null;
  return 'Reagendamentos de uma sessão não movem as demais. O intervalo de 7 dias pode ser quebrado.';
});
</script>

<template>
  <div class="fixed inset-0 z-50 flex items-center justify-center p-4" data-testid="new-appointment-modal">
    <div class="absolute inset-0 bg-black/50" @click="close"></div>
    <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
      <div class="flex items-center justify-between mb-6">
        <h3 class="text-xl font-semibold text-text dark:text-white">
          {{ appointment ? 'Editar Agendamento' : 'Novo Agendamento' }}
        </h3>
        <button
          type="button"
          @click="close"
          :disabled="loading"
          class="p-2 text-muted hover:text-text disabled:opacity-50 disabled:cursor-not-allowed"
        >
          <PhX class="w-5 h-5" />
        </button>
      </div>

      <div
        v-if="saveSummary"
        :data-testid="saveSummary.conflictIndexes.length > 0 ? 'save-summary-with-conflicts' : 'save-summary-success'"
        class="mb-4 p-4 rounded-xl border"
        :class="saveSummary.conflictIndexes.length > 0
          ? 'border-amber-300/60 bg-amber-50 text-amber-900 dark:bg-amber-900/20 dark:text-amber-100'
          : 'border-emerald-300/60 bg-emerald-50 text-emerald-900 dark:bg-emerald-900/20 dark:text-emerald-100'"
        role="status"
        aria-live="polite"
      >
        <div class="flex items-start gap-3">
          <component
            :is="saveSummary.conflictIndexes.length > 0 ? PhWarning : PhCheckCircle"
            class="w-5 h-5 mt-0.5 shrink-0"
            :class="saveSummary.conflictIndexes.length > 0 ? 'text-amber-600 dark:text-amber-300' : 'text-emerald-600 dark:text-emerald-300'"
          />
          <div class="flex-1 min-w-0 space-y-1">
            <p class="text-sm font-semibold" data-testid="save-summary-title">{{ summaryTitle }}</p>
            <p
              v-if="summaryDescription"
              class="text-xs leading-snug"
              data-testid="save-summary-description"
            >{{ summaryDescription }}</p>
            <ul
              v-if="saveSummary.conflictIndexes.length > 0"
              class="mt-2 flex flex-wrap gap-1.5"
              data-testid="save-summary-conflict-list"
            >
              <li
                v-for="idx in saveSummary.conflictIndexes"
                :key="idx"
                class="inline-flex items-center justify-center min-w-[1.75rem] h-7 px-2 rounded-full text-xs font-semibold bg-amber-200/70 text-amber-900 dark:bg-amber-800/60 dark:text-amber-100"
              >
                {{ idx }}
              </li>
            </ul>
          </div>
        </div>
        <div class="mt-3 flex justify-end">
          <button
            type="button"
            @click="dismissSaveSummary"
            class="text-xs font-medium px-3 py-1.5 rounded-lg transition-colors"
            :class="saveSummary.conflictIndexes.length > 0
              ? 'bg-amber-600 text-white hover:bg-amber-700'
              : 'bg-emerald-600 text-white hover:bg-emerald-700'"
            data-testid="save-summary-close"
          >
            Fechar
          </button>
        </div>
      </div>

      <form v-if="!saveSummary" @submit.prevent="saveAppointment" class="space-y-4">
        <div v-if="seriesCascadeNote" class="flex items-start gap-2 p-3 rounded-xl border border-amber-300/60 bg-amber-50 text-amber-800 dark:bg-amber-900/20 dark:text-amber-200" data-testid="series-cascade-note">
          <PhWarning class="w-4 h-4 mt-0.5 shrink-0" />
          <p class="text-xs leading-snug">{{ seriesCascadeNote }}</p>
        </div>
        <div v-if="seriesRescheduleWarning" class="flex items-start gap-2 p-3 rounded-xl border border-red-300/60 bg-red-50 text-red-800 dark:bg-red-900/20 dark:text-red-200" data-testid="series-reschedule-warning">
          <PhWarning class="w-4 h-4 mt-0.5 shrink-0" />
          <p class="text-xs leading-snug">{{ seriesRescheduleWarning }}</p>
        </div>
        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">Cliente *</label>
          <select v-model="form.customer_id" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
            <option value="">Selecione...</option>
            <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
          </select>
        </div>
        <div v-if="availablePackages.length > 0 && !appointment" class="p-3 rounded-xl border border-teal-600/30 bg-teal-50/50 dark:bg-teal-900/10 space-y-2" data-testid="package-toggle-block">
          <div class="flex items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm font-medium text-text dark:text-white cursor-pointer">
              <input
                type="checkbox"
                v-model="usePackageSession"
                data-testid="package-toggle"
                @change="usePackageSession ? enablePackageSession() : disablePackageSession()"
                class="w-4 h-4 rounded border-border/60 text-teal-600 focus:ring-teal-600/30"
              />
              <span>Usar sessão de pacote</span>
              <span
                class="relative inline-flex items-center"
                :title="'O sistema cria as N sessões restantes com intervalo de 7 dias. Conflitos são sinalizados em vermelho; você poderá reagendar.'"
              >
                <PhInfo class="w-4 h-4 text-muted cursor-help" />
              </span>
            </label>
          </div>
          <div v-if="usePackageSession" class="space-y-2">
            <div v-if="availablePackages.length > 1">
              <label class="block text-xs font-medium text-muted mb-1">Pacote</label>
              <select
                v-model="selectedPackageId"
                data-testid="package-selector"
                @change="onPackageChange"
                class="w-full px-3 py-2 text-sm bg-white dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none"
              >
                <option v-for="p in availablePackages" :key="p.id" :value="p.id">
                  {{ p.template?.name || ('Pacote #' + p.id) }} - {{ p.sessions_remaining }}/{{ p.sessions_total }} restantes
                </option>
              </select>
            </div>
            <p class="text-xs text-muted" v-if="selectedPackage">
              Pacote: <span class="font-medium text-text dark:text-white">{{ selectedPackage.template?.name || ('Pacote #' + selectedPackage.id) }}</span> · {{ selectedPackage.sessions_remaining }} de {{ selectedPackage.sessions_total }} sessões restantes
            </p>
          </div>
        </div>
        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">Profissional *</label>
          <select v-model="form.professional_id" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
            <option value="">Selecione...</option>
            <option v-for="p in professionals" :key="p.id" :value="p.id">{{ p.name }}</option>
          </select>
        </div>
        <div>
          <label class="block text-sm font-medium text-text dark:text-white mb-2">Serviço *</label>
          <div class="border border-border/50 rounded-xl bg-secondary/30 dark:bg-zinc-800">
            <div class="relative p-2 border-b border-border/50">
              <PhMagnifyingGlass class="w-4 h-4 text-muted absolute left-4 top-1/2 -translate-y-1/2 pointer-events-none" />
              <input
                v-model="serviceSearch"
                type="search"
                placeholder="Buscar serviço..."
                aria-label="Buscar serviço"
                class="w-full pl-9 pr-3 py-2 bg-transparent text-sm text-text dark:text-white placeholder:text-muted outline-none"
              />
            </div>
            <div class="max-h-56 overflow-y-auto p-1" data-testid="service-picker">
              <p
                v-if="groupedServices.length === 0"
                class="px-3 py-2 text-sm text-muted"
              >
                Nenhum serviço encontrado.
              </p>
              <details
                v-for="group in groupedServices"
                :key="group.key"
                :open="serviceSearch.trim().length > 0 || form.service_id !== '' && selectedServiceSummary?.category === group.label"
                class="group rounded-lg"
              >
                <summary class="flex items-center justify-between gap-2 px-3 py-2 cursor-pointer text-sm font-medium text-text dark:text-white select-none rounded-lg hover:bg-secondary/60">
                  <span>{{ group.label }}</span>
                  <span class="flex items-center gap-2 text-xs text-muted">
                    <span>{{ group.services.length }}</span>
                    <PhCaretDown class="w-4 h-4 transition-transform group-open:rotate-180" />
                  </span>
                </summary>
                <ul class="mt-1 mb-2 space-y-1">
                  <li v-for="service in group.services" :key="service.id">
                    <button
                      type="button"
                      :data-testid="`service-option-${service.id}`"
                      :aria-pressed="String(form.service_id) === String(service.id)"
                      @click="selectService(service)"
                      class="w-full text-left px-3 py-2 rounded-lg border border-transparent text-sm transition-colors hover:bg-secondary/60 focus:outline-none focus:ring-2 focus:ring-teal-600/30"
                      :class="String(form.service_id) === String(service.id) ? 'bg-teal-600/10 border-teal-600 text-teal-700 dark:text-teal-300' : 'text-text dark:text-white'"
                    >
                      <span class="flex items-center justify-between gap-3">
                        <span class="font-medium truncate">{{ service.name }}</span>
                        <span class="flex items-center gap-3 text-xs text-muted shrink-0">
                          <span>{{ formatServiceDuration(service) }}</span>
                          <span>{{ formatServicePrice(service) }}</span>
                        </span>
                      </span>
                    </button>
                  </li>
                </ul>
              </details>
            </div>
          </div>
          <p v-if="selectedServiceSummary" class="mt-2 text-xs text-muted" data-testid="service-picker-summary">
            Selecionado: <span class="font-medium text-text dark:text-white">{{ selectedServiceSummary.name }}</span> · {{ selectedServiceSummary.duration }} · {{ selectedServiceSummary.price }}
          </p>
          <input type="hidden" :value="form.service_id" required />
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">Data *</label>
            <input ref="appointmentDateInput" v-model="form.appointment_date" type="date" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
          </div>
          <div>
            <label class="block text-sm font-medium text-text dark:text-white mb-2">Horário *</label>
            <input v-model="form.starts_at" type="time" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
          </div>
        </div>
        <div v-if="usePackageSession" class="space-y-2" data-testid="autoschedule-preview">
          <div class="flex items-center justify-between">
            <h4 class="text-sm font-medium text-text dark:text-white">Preview do auto-agendamento</h4>
            <span class="text-xs text-muted">{{ previewSessions.length }} sessões a cada 7 dias</span>
          </div>
          <ol class="space-y-1 max-h-40 overflow-y-auto p-1 rounded-xl border border-border/50 bg-secondary/20 dark:bg-zinc-800/50">
            <li
              v-for="s in previewSessions"
              :key="s.index"
              class="flex items-center justify-between gap-3 p-2 rounded-lg text-xs"
              :class="s.hasConflict ? 'bg-red-50 text-red-800 dark:bg-red-900/20 dark:text-red-200 border border-red-300/60' : 'text-text dark:text-white'"
              :data-testid="`preview-session-${s.index}`"
            >
              <div class="flex items-center gap-2 min-w-0">
                <span class="inline-flex items-center justify-center w-6 h-6 rounded-full bg-teal-600/15 text-teal-700 dark:text-teal-300 font-semibold shrink-0">
                  {{ s.index }}
                </span>
                <span class="truncate">
                  <span class="font-medium">{{ formatPreviewDate(s.date) }}</span>
                  <span class="text-muted"> ({{ s.dayOfWeek }})</span>
                </span>
              </div>
              <div class="flex items-center gap-2 text-muted shrink-0">
                <span>{{ s.time }}</span>
                <span v-if="s.professionalName">· {{ s.professionalName }}</span>
                <span v-if="s.serviceName">· {{ s.serviceName }}</span>
              </div>
              <span v-if="s.hasConflict" class="inline-flex items-center gap-1 text-red-700 dark:text-red-300 font-medium shrink-0" data-testid="preview-conflict-badge">
                <PhWarning class="w-3.5 h-3.5" />
                Conflito - precisa reagendar
              </span>
            </li>
            <li v-if="previewSessions.length === 0" class="p-2 text-xs text-muted">
              Selecione um pacote e uma data para visualizar as sessões.
            </li>
          </ol>
        </div>
        <div v-if="Object.keys(errors).length" class="text-sm text-red-600 space-y-1">
          <p v-for="(error, key) in errors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
        </div>

        <div class="flex justify-end gap-3 pt-4">
          <button type="button" @click="close" :disabled="loading" class="px-4 py-2 text-muted hover:text-text transition-colors disabled:opacity-50 disabled:cursor-not-allowed">
            Cancelar
          </button>
          <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
            {{ appointment ? 'Salvar' : 'Criar' }}
          </button>
        </div>
      </form>
    </div>
  </div>
</template>
