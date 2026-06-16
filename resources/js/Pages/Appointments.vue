<script setup lang="ts">
import { ref, reactive, computed, onMounted, onUnmounted, watch } from 'vue';
import { PhCalendar, PhPlus, PhX, PhCaretLeft, PhCaretRight, PhPackage } from '@phosphor-icons/vue';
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
const selectedDate = ref(localDateStr());
const currentMonth = ref(new Date());
const showModal = ref(false);
const editingAppointment = ref(null);
const packageSuggestion = ref<any>(null);
const pendingAppointmentId = ref<any>(null);
const pendingCustomerId = ref<any>(null);
const showFinalizeModal = ref(false);
const finalizeTargetAppointment = ref<any>(null);
const windowWidth = ref(typeof window !== 'undefined' ? window.innerWidth : COMPACT_BREAKPOINT);

const initialState = {
  customer_id: '',
  professional_id: '',
  service_id: '',
  appointment_date: selectedDate.value,
  starts_at: '09:00',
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
  } else {
    editingAppointment.value = null;
    Object.assign(form, initialState);
    errors.value = {};
    form.appointment_date = selectedDate.value;
    form.starts_at = '09:00';
  }
  showModal.value = true;
}

function closeModal() {
  showModal.value = false;
  editingAppointment.value = null;
  Object.assign(form, initialState);
  errors.value = {};
}

async function saveAppointment() {
  loading.value = true;
  errors.value = {};
  try {
    let response: any;
    if (editingAppointment.value) {
      response = await api.put(`/appointments/${editingAppointment.value.id}`, { ...form });
    } else {
      response = await api.post('/appointments', { ...form });
    }
    closeModal();

    if (response.package_suggestion) {
      pendingAppointmentId.value = response.id;
      pendingCustomerId.value = response.customer_id;
      packageSuggestion.value = response.package_suggestion;
    } else {
      fetchAppointments();
      fetchMonthAppointments();
    }
  } catch (e: any) {
    if (e.response?.data?.errors) {
      errors.value = e.response.data.errors;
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
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-2">Cliente *</label>
              <select v-model="form.customer_id" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
                <option value="">Selecione...</option>
                <option v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</option>
              </select>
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
              <select v-model="form.service_id" required class="w-full px-4 py-2 bg-secondary/30 dark:bg-zinc-800 border border-border/50 rounded-xl focus:border-teal-600 focus:ring-2 focus:ring-teal-600/20 outline-none">
                <option value="">Selecione...</option>
                <option v-for="s in services" :key="s.id" :value="s.id">{{ s.name }} - {{ new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(s.price) }}</option>
              </select>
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
