<script setup lang="ts">
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue';
import { PhCalendar, PhPlus, PhX, PhCaretLeft, PhCaretRight, PhPackage, PhMagnifyingGlass, PhCaretDown, PhInfo, PhWarning } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi, localDateStr } from '@/composables/useApi';
import { useCashRegisterStatus, refresh as refreshCashRegister, isInitialized as isCashRegisterInitialized } from '@/composables/useCashRegisterStatus';
import FinalizeAndChargeModal from '@/Components/Checkout/FinalizeAndChargeModal.vue';
import AppointmentCard from '@/Components/Agenda/AppointmentCard.vue';

const api = useApi();
const { state: cashRegisterState } = useCashRegisterStatus();

const COMPACT_BREAKPOINT = 768;

const appointments = ref([]);
const monthAppointments = ref([]);
const customers = ref([]);
const professionals = ref([]);
const services = ref([]);
const serviceCategories = ref<Array<{ id: number; name: string }>>([]);
const serviceSearch = ref('');
const selectedDate = ref(localDateStr());
const currentMonth = ref(new Date());
const showModal = ref(false);
const editingAppointment = ref(null);
const packageSuggestion = ref<any>(null);
const pendingAppointmentId = ref<number | null>(null);
const pendingCustomerId = ref<number | null>(null);
const showFinalizeModal = ref(false);
const finalizeTargetAppointment = ref<any>(null);
const windowWidth = ref(typeof window !== 'undefined' ? window.innerWidth : COMPACT_BREAKPOINT);

const usePackageSession = ref(false);
const availablePackages = ref<any[]>([]);
const selectedPackageId = ref<any>('');
const packageSeriesSessions = ref<any[]>([]);
const seriesConflicts = ref<Array<{ session_index: number; appointment_id?: number; has_conflict: boolean; reason?: string | null }>>([]);

const initialState = {
  customer_id: '',
  professional_id: '',
  service_id: '',
  appointment_date: selectedDate.value,
  starts_at: '09:00',
  package_purchase_id: '',
  auto_schedule: false,
};
const form = reactive({ ...initialState });
const errors = ref<Record<string, string[]>>({});
const loading = ref(false);

const weekDays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];
const monthNames = [
  'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho',
  'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro',
];

const isCompact = computed(() => windowWidth.value < COMPACT_BREAKPOINT);

function handleResize() {
  windowWidth.value = window.innerWidth;
}

onMounted(() => {
  window.addEventListener('resize', handleResize);
  handleResize();
  fetchAppointments();
  fetchMonthAppointments();
  fetchRelatedData();
  fetchServiceCategories();
  if (!isCashRegisterInitialized()) {
    refreshCashRegister().catch((e) => console.error('Erro ao buscar estado do caixa:', e));
  }
});

onUnmounted(() => {
  window.removeEventListener('resize', handleResize);
});

watch(currentMonth, () => {
  fetchMonthAppointments();
});

watch(() => form.customer_id, (newId) => {
  if (showModal.value) {
    fetchAvailablePackages(newId);
    selectedPackageId.value = '';
    if (usePackageSession.value) {
      usePackageSession.value = false;
      form.package_purchase_id = '';
      form.auto_schedule = false;
    }
  }
});

async function fetchAppointments() {
  try {
    const data = await api.get(`/appointments?date=${selectedDate.value}`);
    appointments.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar agenda:', e);
  }
}

async function fetchMonthAppointments() {
  try {
    const year = currentMonth.value.getFullYear();
    const month = String(currentMonth.value.getMonth() + 1).padStart(2, '0');
    const start = `${year}-${month}-01`;
    const endDate = new Date(year, currentMonth.value.getMonth() + 1, 0);
    const end = `${year}-${month}-${String(endDate.getDate()).padStart(2, '0')}`;
    const data = await api.get(`/appointments?date_from=${start}&date_to=${end}`);
    monthAppointments.value = data.data || [];
  } catch (e) {
    console.error('Erro ao buscar agenda do mes:', e);
  }
}

async function fetchRelatedData() {
  try {
    const [c, p, s] = await Promise.all([
      api.get('/customers?active=true'),
      api.get('/professionals?active=true'),
      api.get('/services?active=true'),
    ]);
    customers.value = c.data || [];
    professionals.value = p.data || [];
    services.value = s.data || [];
  } catch (e) {
    console.error('Erro ao carregar dados:', e);
  }
}

async function fetchServiceCategories() {
  try {
    const data = await api.get('/service-categories/list/all');
    serviceCategories.value = Array.isArray(data) ? data : data.data || [];
  } catch (e) {
    console.error('Erro ao carregar categorias de servico:', e);
  }
}

async function fetchAvailablePackages(customerId: any) {
  if (!customerId) {
    availablePackages.value = [];
    return;
  }
  try {
    const data = await api.get(`/service-package-purchases?customer_id=${customerId}&active=true`);
    availablePackages.value = data.data || [];
  } catch (e) {
    console.error('Erro ao carregar pacotes do cliente:', e);
    availablePackages.value = [];
  }
}

async function fetchPackageSeriesSessions(packagePurchaseId: any) {
  if (!packagePurchaseId) {
    packageSeriesSessions.value = [];
    return;
  }
  try {
    const start = localDateStr(new Date(Date.now() - 60 * 24 * 60 * 60 * 1000));
    const end = localDateStr(new Date(Date.now() + 365 * 24 * 60 * 60 * 1000));
    const data = await api.get(`/appointments?date_from=${start}&date_to=${end}`);
    const all: any[] = data.data || [];
    packageSeriesSessions.value = all
      .filter((a) => String(a.package_purchase_id) === String(packagePurchaseId))
      .sort((a, b) => String(a.appointment_date).localeCompare(String(b.appointment_date)));
  } catch (e) {
    console.error('Erro ao carregar sessoes do pacote:', e);
    packageSeriesSessions.value = [];
  }
}

function changeDate(days: number) {
  const date = new Date(selectedDate.value);
  date.setDate(date.getDate() + days);
  selectedDate.value = localDateStr(date);
  currentMonth.value = new Date(date.getFullYear(), date.getMonth(), 1);
  fetchAppointments();
}

function selectDate(dateStr: string) {
  selectedDate.value = dateStr;
  fetchAppointments();
}

function goToToday() {
  const today = new Date();
  selectedDate.value = localDateStr(today);
  currentMonth.value = new Date(today.getFullYear(), today.getMonth(), 1);
  fetchAppointments();
}

function changeMonth(delta: number) {
  currentMonth.value = new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + delta, 1);
}

function formatDate(dateStr: string) {
  return new Date(dateStr + 'T00:00:00').toLocaleDateString('pt-BR', { weekday: 'long', day: 'numeric', month: 'long' });
}

async function updateStatus(appointment: any, newStatus: string) {
  try {
    await api.patch(`/appointments/${appointment.id}`, { status: newStatus });
    fetchAppointments();
    fetchMonthAppointments();
  } catch (e) {
    console.error('Erro ao atualizar status:', e);
  }
}

function openModal(appointment: any = null) {
  if (appointment) {
    editingAppointment.value = appointment;
    form.customer_id = appointment.customer_id;
    form.professional_id = appointment.professional_id;
    form.service_id = appointment.service_id;
    form.appointment_date = appointment.appointment_date;
    form.starts_at = appointment.starts_at ? appointment.starts_at.substring(0, 5) : '09:00';
    form.package_purchase_id = appointment.package_purchase_id || '';
    form.auto_schedule = false;
  } else {
    editingAppointment.value = null;
    Object.assign(form, initialState);
    errors.value = {};
    form.appointment_date = selectedDate.value;
    form.starts_at = '09:00';
  }
  serviceSearch.value = '';
  usePackageSession.value = false;
  selectedPackageId.value = '';
  availablePackages.value = [];
  seriesConflicts.value = [];
  showModal.value = true;

  if (form.customer_id) {
    fetchAvailablePackages(form.customer_id);
  }
  if (editingAppointment.value?.package_purchase_id) {
    fetchPackageSeriesSessions(editingAppointment.value.package_purchase_id);
  }
}

function closeModal() {
  showModal.value = false;
  editingAppointment.value = null;
  Object.assign(form, initialState);
  errors.value = {};
  serviceSearch.value = '';
  usePackageSession.value = false;
  selectedPackageId.value = '';
  availablePackages.value = [];
  packageSeriesSessions.value = [];
  seriesConflicts.value = [];
}

function selectService(service: any) {
  form.service_id = service.id;
}

function enablePackageSession() {
  if (availablePackages.value.length === 0) return;
  if (!selectedPackageId.value) {
    const def = availablePackages.value.slice().sort((a, b) => Number(b.sessions_remaining) - Number(a.sessions_remaining))[0];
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
    const payload: any = { ...form };
    if (!usePackageSession.value) {
      delete payload.package_purchase_id;
      delete payload.auto_schedule;
    }

    let response: any;
    if (editingAppointment.value) {
      response = await api.put(`/appointments/${editingAppointment.value.id}`, payload);
    } else {
      response = await api.post('/appointments', payload);
    }

    if (usePackageSession.value && response && Array.isArray(response.data)) {
      seriesConflicts.value = Array.isArray(response.conflicts) ? response.conflicts : [];
      closeModal();
      fetchAppointments();
      fetchMonthAppointments();
      return;
    }

    if (response && response.package_suggestion) {
      pendingAppointmentId.value = response.id;
      pendingCustomerId.value = response.customer_id;
      packageSuggestion.value = response.package_suggestion;
    } else {
      closeModal();
      fetchAppointments();
      fetchMonthAppointments();
    }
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

async function deleteAppointment(appointment: any) {
  if (confirm(`Tem certeza que deseja excluir o agendamento de ${appointment.customer?.name}?`)) {
    loading.value = true;
    try {
      await api.delete(`/appointments/${appointment.id}`);
      fetchAppointments();
      fetchMonthAppointments();
    } catch (e: any) {
      console.error('Erro ao excluir agendamento:', e);
    } finally {
      loading.value = false;
    }
  }
}

function openFinalizeModal(appointment: any) {
  finalizeTargetAppointment.value = appointment;
  showFinalizeModal.value = true;
}

function closeFinalizeModal() {
  showFinalizeModal.value = false;
  finalizeTargetAppointment.value = null;
}

async function onEntrySaved() {
  await fetchAppointments();
  await fetchMonthAppointments();
  closeFinalizeModal();
}

function openLaunch() {
  window.open('/lancamentos', '_blank');
}

const filteredAppointments = computed(() => {
  return [...appointments.value].sort((a, b) => a.starts_at.localeCompare(b.starts_at));
});

const servicePriceFormatter = new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' });

function formatServicePrice(service: any): string {
  const price = Number(service.price);
  return servicePriceFormatter.format(Number.isFinite(price) ? price : 0);
}

function formatServiceDuration(service: any): string {
  const minutes = Number(service.duration_minutes);
  return Number.isFinite(minutes) ? `${minutes} min` : '';
}

function formatPreviewDate(dateStr: string): string {
  if (!dateStr) return '';
  const d = new Date(`${dateStr}T00:00:00`);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' });
}

function sortByName(list: any[]): any[] {
  return [...list].sort((a, b) => String(a.name).localeCompare(String(b.name), 'pt-BR'));
}

const groupedServices = computed<Array<{ key: string; label: string; services: any[] }>>(() => {
  const query = serviceSearch.value.trim().toLowerCase();
  const allServices: any[] = services.value || [];

  const matches = (s: any) => {
    if (!query) return true;
    return String(s.name || '').toLowerCase().includes(query);
  };

  const byCategory = new Map<number, any[]>();
  const others: any[] = [];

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

  const orderedCategories = sortByName(serviceCategories.value || []);

  const groups: Array<{ key: string; label: string; services: any[] }> = [];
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
  const found = (services.value || []).find((s: any) => String(s.id) === String(form.service_id));
  if (!found) return null;
  const categories: any[] = Array.isArray(found.categories) ? found.categories : [];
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
  return availablePackages.value.find((p: any) => String(p.id) === String(selectedPackageId.value)) || null;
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
    const p = professionals.value.find((x: any) => String(x.id) === String(form.professional_id));
    return p ? p.name : '';
  })();

  const serviceName = selectedServiceSummary.value?.name || '';

  const out: any[] = [];
  for (let i = 1; i <= total; i++) {
    const d = new Date(base);
    d.setDate(d.getDate() + 7 * (i - 1));
    const dateStr = localDateStr(d);
    const conflict = seriesConflicts.value.find((c: any) => Number(c.session_index) === i);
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
  if (!editingAppointment.value?.package_purchase_id) return null;
  if (!form.appointment_date) return null;
  const currentId = String(editingAppointment.value.id);
  const currentDate = form.appointment_date;
  const others = packageSeriesSessions.value.filter((a: any) => String(a.id) !== currentId);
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
          ? `proxima/${a.sessions_total}`
          : 'proxima';
      return `Reagendamentos nao cascateiam: a sessao ${label} do pacote esta em ${a.appointment_date} (${Math.round(diffDays)} dia(s) de diferenca).`;
    }
  }
  return null;
});

const seriesCascadeNote = computed<string | null>(() => {
  if (!editingAppointment.value?.package_purchase_id) return null;
  return 'Reagendamentos de uma sessao nao movem as demais. O intervalo de 7 dias pode ser quebrado.';
});

// Calendario
const calendarDays = computed(() => {
  const year = currentMonth.value.getFullYear();
  const month = currentMonth.value.getMonth();
  const firstDayOfMonth = new Date(year, month, 1);
  const lastDayOfMonth = new Date(year, month + 1, 0);
  const startDay = firstDayOfMonth.getDay();
  const daysInMonth = lastDayOfMonth.getDate();

  const days = [];
  for (let i = 0; i < startDay; i++) {
    days.push({ date: null, dayNumber: null });
  }
  for (let i = 1; i <= daysInMonth; i++) {
    const dateStr = `${year}-${String(month + 1).padStart(2, '0')}-${String(i).padStart(2, '0')}`;
    days.push({ date: dateStr, dayNumber: i });
  }
  return days;
});

function hasAppointments(dateStr: string) {
  return monthAppointments.value.some((a: any) => a.appointment_date === dateStr);
}

function appointmentCount(dateStr: string) {
  return monthAppointments.value.filter((a: any) => a.appointment_date === dateStr).length;
}

function isSelected(dateStr: string) {
  return dateStr === selectedDate.value;
}

function isToday(dateStr: string) {
  const today = localDateStr();
  return dateStr === today;
}

async function confirmPackageUse() {
  if (!packageSuggestion.value || !pendingAppointmentId.value || !pendingCustomerId.value) return;
  try {
    await api.post(`/customers/${pendingCustomerId.value}/use-package`, {
      purchase_id: packageSuggestion.value.purchase_id,
      appointment_id: pendingAppointmentId.value,
    });
    packageSuggestion.value = null;
    pendingAppointmentId.value = null;
    pendingCustomerId.value = null;
    fetchAppointments();
    fetchMonthAppointments();
  } catch (e) {
    console.error('Erro ao usar pacote:', e);
  }
}

function declinePackageUse() {
  packageSuggestion.value = null;
  pendingAppointmentId.value = null;
  pendingCustomerId.value = null;
  fetchAppointments();
  fetchMonthAppointments();
}
</script>

<template>
  <AppLayout title="Agenda">
    <div class="space-y-6">
      <!-- Header -->
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4">
        <div>
          <h2 class="text-2xl font-bold text-text dark:text-white">Agenda</h2>
          <p class="text-muted">Gerencie os atendimentos do dia</p>
        </div>
        <div class="flex items-center gap-2">
          <button @click="goToToday" class="px-3 py-2 text-sm text-muted hover:text-teal-600 border border-border/50 rounded-xl hover:border-teal-600 transition-colors">
            Hoje
          </button>
          <button @click="openModal()" class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
            <PhPlus class="w-5 h-5" />
            Novo Agendamento
          </button>
        </div>
      </div>

      <!-- Calendar + Day View Grid -->
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Calendar -->
        <div class="lg:col-span-1 bg-white dark:bg-zinc-900 rounded-2xl p-6 border border-border/50">
          <div class="flex items-center justify-between mb-4">
            <button @click="changeMonth(-1)" class="p-1 text-muted hover:text-teal-600 transition-colors">
              <PhCaretLeft class="w-5 h-5" />
            </button>
            <h3 class="font-semibold text-text dark:text-white">
              {{ monthNames[currentMonth.getMonth()] }} {{ currentMonth.getFullYear() }}
            </h3>
            <button @click="changeMonth(1)" class="p-1 text-muted hover:text-teal-600 transition-colors">
              <PhCaretRight class="w-5 h-5" />
            </button>
          </div>

          <div class="grid grid-cols-7 gap-1 text-center mb-2">
            <div v-for="day in weekDays" :key="day" class="text-xs font-medium text-muted py-1">
              {{ day }}
            </div>
          </div>

          <div class="grid grid-cols-7 gap-1">
            <div
              v-for="(day, idx) in calendarDays"
              :key="idx"
              class="aspect-square flex flex-col items-center justify-center rounded-xl text-sm relative cursor-pointer transition-all"
              :class="[
                day.date
                  ? isSelected(day.date)
                    ? 'bg-teal-600 text-white shadow-md'
                    : isToday(day.date)
                      ? 'bg-teal-50 text-teal-700 dark:bg-teal-900/30 dark:text-teal-300 border border-teal-200 dark:border-teal-800'
                      : 'hover:bg-secondary/50 text-text dark:text-white'
                  : ''
              ]"
              @click="day.date && selectDate(day.date)"
            >
              <span v-if="day.dayNumber" class="font-medium">{{ day.dayNumber }}</span>
              <span
                v-if="day.date && hasAppointments(day.date)"
                class="absolute bottom-1 w-1.5 h-1.5 rounded-full"
                :class="isSelected(day.date) ? 'bg-white' : 'bg-teal-600'"
              ></span>
            </div>
          </div>

          <div class="mt-4 pt-4 border-t border-border/30 flex items-center gap-4 text-xs text-muted">
            <div class="flex items-center gap-1">
              <span class="w-2 h-2 rounded-full bg-teal-600"></span>
              <span>Com agendamento</span>
            </div>
            <div class="flex items-center gap-1">
              <span class="w-2 h-2 rounded-full bg-teal-600/20 border border-teal-600"></span>
              <span>Hoje</span>
            </div>
          </div>
        </div>

        <!-- Day Appointments -->
        <div class="lg:col-span-2 grid grid-cols-1 xl:grid-cols-2 gap-3">
          <div class="bg-white dark:bg-zinc-900 rounded-2xl p-4 border border-border/50 flex items-center justify-between xl:col-span-2">
            <button @click="changeDate(-1)" class="p-2 text-muted hover:text-teal-600 transition-colors">
              <PhCaretLeft class="w-5 h-5" />
            </button>
            <div class="text-center">
              <h3 class="text-lg font-semibold text-text dark:text-white">{{ formatDate(selectedDate) }}</h3>
              <p v-if="appointments.length > 0" class="text-xs text-muted">{{ appointments.length }} agendamento(s)</p>
            </div>
            <button @click="changeDate(1)" class="p-2 text-muted hover:text-teal-600 transition-colors">
              <PhCaretRight class="w-5 h-5" />
            </button>
          </div>

          <AppointmentCard
            v-for="appointment in filteredAppointments"
            :key="appointment.id"
            :appointment="appointment"
            :is-compact="isCompact"
            :loading="loading"
            @status-change="(newStatus: string) => updateStatus(appointment, newStatus)"
            @edit="openModal(appointment)"
            @delete="deleteAppointment(appointment)"
            @click="openModal(appointment)"
            @launch="openLaunch"
            @finalize="openFinalizeModal(appointment)"
          />

          <div v-if="appointments.length === 0" class="text-center py-12 text-muted bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 xl:col-span-2">
            <PhCalendar class="w-12 h-12 mx-auto mb-4 opacity-50" />
            <p>Nenhum agendamento para esta data</p>
            <button @click="openModal()" class="mt-4 text-teal-600 hover:underline text-sm">
              Criar agendamento
            </button>
          </div>
        </div>
      </div>

      <!-- Modal -->
      <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50" @click="closeModal"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in max-h-[90vh] overflow-y-auto">
          <div class="flex items-center justify-between mb-6">
            <h3 class="text-xl font-semibold text-text dark:text-white">
              {{ editingAppointment ? 'Editar Agendamento' : 'Novo Agendamento' }}
            </h3>
            <button @click="closeModal" class="p-2 text-muted hover:text-text">
              <PhX class="w-5 h-5" />
            </button>
          </div>

          <form @submit.prevent="saveAppointment" class="space-y-4">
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
            <div v-if="availablePackages.length > 0 && !editingAppointment" class="p-3 rounded-xl border border-teal-600/30 bg-teal-50/50 dark:bg-teal-900/10 space-y-2" data-testid="package-toggle-block">
              <div class="flex items-center justify-between gap-2">
                <label class="flex items-center gap-2 text-sm font-medium text-text dark:text-white cursor-pointer">
                  <input
                    type="checkbox"
                    v-model="usePackageSession"
                    data-testid="package-toggle"
                    @change="usePackageSession ? enablePackageSession() : disablePackageSession()"
                    class="w-4 h-4 rounded border-border/60 text-teal-600 focus:ring-teal-600/30"
                  />
                  <span>Usar sessao de pacote</span>
                  <span
                    class="relative inline-flex items-center"
                    :title="'O sistema cria as N sessoes restantes com intervalo de 7 dias. Conflitos sao sinalizados em vermelho; voce podera reagendar.'"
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
                  Pacote: <span class="font-medium text-text dark:text-white">{{ selectedPackage.template?.name || ('Pacote #' + selectedPackage.id) }}</span> · {{ selectedPackage.sessions_remaining }} de {{ selectedPackage.sessions_total }} sessoes restantes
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
                    placeholder="Buscar servico..."
                    aria-label="Buscar servico"
                    class="w-full pl-9 pr-3 py-2 bg-transparent text-sm text-text dark:text-white placeholder:text-muted outline-none"
                  />
                </div>
                <div class="max-h-56 overflow-y-auto p-1" data-testid="service-picker">
                  <p
                    v-if="groupedServices.length === 0"
                    class="px-3 py-2 text-sm text-muted"
                  >
                    Nenhum servico encontrado.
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
                <input v-model="form.appointment_date" type="date" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Horário *</label>
                <input v-model="form.starts_at" type="time" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none" />
              </div>
            </div>
            <div v-if="usePackageSession" class="space-y-2" data-testid="autoschedule-preview">
              <div class="flex items-center justify-between">
                <h4 class="text-sm font-medium text-text dark:text-white">Preview do auto-agendamento</h4>
                <span class="text-xs text-muted">{{ previewSessions.length }} sessoes a cada 7 dias</span>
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
                  Selecione um pacote e uma data para visualizar as sessoes.
                </li>
              </ol>
            </div>
            <div v-if="Object.keys(errors).length" class="text-sm text-red-600 space-y-1">
              <p v-for="(error, key) in errors" :key="key">{{ Array.isArray(error) ? error[0] : error }}</p>
            </div>

            <div class="flex justify-end gap-3 pt-4">
              <button type="button" @click="closeModal" class="px-4 py-2 text-muted hover:text-text transition-colors">
                Cancelar
              </button>
              <button type="submit" :disabled="loading" class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors">
                {{ editingAppointment ? 'Salvar' : 'Criar' }}
              </button>
            </div>
          </form>
        </div>
      </div>

      <div v-if="packageSuggestion" class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="absolute inset-0 bg-black/50"></div>
        <div class="relative w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl p-6 shadow-xl animate-scale-in">
          <div class="text-center mb-6">
            <div class="w-16 h-16 mx-auto mb-4 rounded-full bg-teal-600/20 flex items-center justify-center">
              <PhPackage class="w-8 h-8 text-teal-600" />
            </div>
            <h3 class="text-xl font-semibold text-text dark:text-white mb-2">Usar Pacote?</h3>
            <p class="text-muted">
              Cliente possui <strong class="text-teal-600">{{ packageSuggestion.sessions_remaining }} sessões</strong>
              restantes do pacote <strong>{{ packageSuggestion.template_name }}</strong>
            </p>
          </div>
          <div class="flex justify-center gap-3">
            <button
              @click="declinePackageUse"
              class="px-4 py-2 text-muted hover:text-text transition-colors"
            >
              Não, obrigado
            </button>
            <button
              @click="confirmPackageUse"
              class="px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
            >
              Usar 1 sessão
            </button>
          </div>
        </div>
      </div>

      <FinalizeAndChargeModal
        v-if="showFinalizeModal && finalizeTargetAppointment"
        :appointment="finalizeTargetAppointment"
        :services="services"
        :professionals="professionals"
        :customers="customers"
        :cashRegisterState="cashRegisterState"
        @saved="onEntrySaved"
        @close="closeFinalizeModal"
      />
    </div>
  </AppLayout>
</template>
