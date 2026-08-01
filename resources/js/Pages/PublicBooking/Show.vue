<script setup lang="ts">
import { ref, computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import { PhCheckCircle, PhClock, PhCurrencyCircleDollar, PhCaretLeft, PhScissors, PhUser, PhCalendarBlank } from '@phosphor-icons/vue';
import { useApi } from '@/composables/useApi';

interface ServiceOption {
  id: number;
  name: string;
  price: number | string;
  duration_minutes: number;
}

interface ProfessionalOption {
  id: number;
  name: string;
}

const props = defineProps<{
  organization: { name: string; logo_url: string | null };
  services: ServiceOption[];
  professionals: ProfessionalOption[];
}>();

const api = useApi();
const slug = window.location.pathname.split('/').filter(Boolean).pop() as string;

const step = ref(1);
const selectedService = ref<ServiceOption | null>(null);
const selectedProfessional = ref<ProfessionalOption | null>(null);
const selectedDate = ref('');
const slots = ref<string[]>([]);
const loadingSlots = ref(false);
const selectedSlot = ref<string | null>(null);

const form = ref({
  name: '',
  phone: '',
  email: '',
  consent: false,
});
const errors = ref<Record<string, string[]>>({});
const genericError = ref('');
const submitting = ref(false);
const confirmed = ref(false);

const minDate = computed(() => new Date().toISOString().slice(0, 10));

function formatPrice(value: number | string): string {
  return new Intl.NumberFormat('pt-BR', { style: 'currency', currency: 'BRL' }).format(Number(value));
}

function chooseService(service: ServiceOption) {
  selectedService.value = service;
  step.value = 2;
}

function chooseProfessional(professional: ProfessionalOption) {
  selectedProfessional.value = professional;
  step.value = 3;
}

async function fetchSlots() {
  if (!selectedDate.value || !selectedService.value || !selectedProfessional.value) return;
  loadingSlots.value = true;
  selectedSlot.value = null;
  try {
    const data = await api.get(`/public/${slug}/availability`, {
      params: {
        professional_id: selectedProfessional.value.id,
        service_id: selectedService.value.id,
        date: selectedDate.value,
      },
    });
    slots.value = data.slots || [];
  } catch (e) {
    console.error('Erro ao buscar horários:', e);
    slots.value = [];
  } finally {
    loadingSlots.value = false;
  }
}

function chooseSlot(slot: string) {
  selectedSlot.value = slot;
  step.value = 4;
}

function backTo(target: number) {
  step.value = target;
  genericError.value = '';
}

async function confirmBooking() {
  if (!selectedService.value || !selectedProfessional.value || !selectedSlot.value) return;
  submitting.value = true;
  errors.value = {};
  genericError.value = '';
  try {
    await api.post(`/public/${slug}/appointments`, {
      service_id: selectedService.value.id,
      professional_id: selectedProfessional.value.id,
      date: selectedDate.value,
      starts_at: selectedSlot.value,
      name: form.value.name,
      phone: form.value.phone,
      email: form.value.email || undefined,
      consent: form.value.consent,
    });
    confirmed.value = true;
  } catch (e: any) {
    if (e.response?.status === 422 && e.response.data?.errors) {
      errors.value = e.response.data.errors;
    } else if (e.response?.status === 422) {
      // Availability race: the slot was taken between listing and confirming.
      genericError.value = e.response.data?.message || 'Este horário não está mais disponível. Escolha outro.';
      step.value = 3;
      fetchSlots();
    } else {
      genericError.value = 'Não foi possível confirmar o agendamento. Tente novamente.';
    }
  } finally {
    submitting.value = false;
  }
}
</script>

<template>
  <Head :title="`Agendar em ${organization.name}`" />

  <div class="min-h-screen bg-secondary/20 dark:bg-zinc-950 py-10 px-4">
    <div class="max-w-2xl mx-auto">
      <div class="flex items-center gap-3 mb-6">
        <img v-if="organization.logo_url" :src="organization.logo_url" alt="" class="w-12 h-12 rounded-xl object-cover" />
        <div>
          <p class="text-sm text-muted">Agendar em</p>
          <h1 class="text-xl font-bold text-text dark:text-white">{{ organization.name }}</h1>
        </div>
      </div>

      <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm p-6">
        <!-- Confirmation -->
        <div v-if="confirmed" class="text-center py-10">
          <PhCheckCircle class="w-16 h-16 mx-auto text-success mb-4" weight="fill" />
          <h2 class="text-xl font-bold text-text dark:text-white mb-2">Agendamento confirmado!</h2>
          <p class="text-muted">
            {{ selectedService?.name }} com {{ selectedProfessional?.name }}<br />
            {{ new Date(selectedDate + 'T00:00:00').toLocaleDateString('pt-BR') }} às {{ selectedSlot }}
          </p>
          <p class="text-sm text-muted mt-4">Você vai receber um e-mail de confirmação em breve.</p>
        </div>

        <template v-else>
          <p v-if="genericError" class="mb-4 text-sm text-danger bg-danger/5 border border-danger/20 rounded-lg px-4 py-2">
            {{ genericError }}
          </p>

          <!-- Step 1: Service -->
          <div v-if="step === 1">
            <h2 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
              <PhScissors class="w-5 h-5 text-primary" />
              Escolha o serviço
            </h2>
            <div class="space-y-2">
              <button
                v-for="service in services"
                :key="service.id"
                type="button"
                @click="chooseService(service)"
                class="w-full flex items-center justify-between p-4 rounded-xl border border-border/50 hover:border-primary hover:bg-primary/5 transition-colors text-left"
              >
                <div>
                  <p class="font-medium text-text dark:text-white">{{ service.name }}</p>
                  <p class="text-xs text-muted flex items-center gap-1 mt-1">
                    <PhClock class="w-3 h-3" />
                    {{ service.duration_minutes }} min
                  </p>
                </div>
                <span class="text-sm font-semibold text-primary flex items-center gap-1">
                  <PhCurrencyCircleDollar class="w-4 h-4" />
                  {{ formatPrice(service.price) }}
                </span>
              </button>
              <p v-if="services.length === 0" class="text-sm text-muted text-center py-8">
                Nenhum serviço disponível no momento.
              </p>
            </div>
          </div>

          <!-- Step 2: Professional -->
          <div v-else-if="step === 2">
            <button type="button" @click="backTo(1)" class="text-sm text-muted hover:text-text flex items-center gap-1 mb-4">
              <PhCaretLeft class="w-4 h-4" />
              Voltar
            </button>
            <h2 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
              <PhUser class="w-5 h-5 text-primary" />
              Escolha o profissional
            </h2>
            <div class="space-y-2">
              <button
                v-for="professional in professionals"
                :key="professional.id"
                type="button"
                @click="chooseProfessional(professional)"
                class="w-full flex items-center gap-3 p-4 rounded-xl border border-border/50 hover:border-primary hover:bg-primary/5 transition-colors text-left"
              >
                <div class="w-10 h-10 rounded-full bg-primary/10 flex items-center justify-center text-primary font-semibold">
                  {{ professional.name.charAt(0) }}
                </div>
                <p class="font-medium text-text dark:text-white">{{ professional.name }}</p>
              </button>
              <p v-if="professionals.length === 0" class="text-sm text-muted text-center py-8">
                Nenhum profissional disponível no momento.
              </p>
            </div>
          </div>

          <!-- Step 3: Date + slot -->
          <div v-else-if="step === 3">
            <button type="button" @click="backTo(2)" class="text-sm text-muted hover:text-text flex items-center gap-1 mb-4">
              <PhCaretLeft class="w-4 h-4" />
              Voltar
            </button>
            <h2 class="text-lg font-semibold text-text dark:text-white mb-4 flex items-center gap-2">
              <PhCalendarBlank class="w-5 h-5 text-primary" />
              Escolha data e horário
            </h2>
            <input
              v-model="selectedDate"
              type="date"
              :min="minDate"
              @change="fetchSlots"
              class="w-full px-4 py-2 mb-4 rounded-lg border border-border/50 bg-secondary/30 dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none"
            />

            <div v-if="loadingSlots" class="flex items-center justify-center py-8">
              <div class="w-6 h-6 border-4 border-primary border-t-transparent rounded-full animate-spin"></div>
            </div>
            <div v-else-if="selectedDate" class="grid grid-cols-3 sm:grid-cols-4 gap-2">
              <button
                v-for="slot in slots"
                :key="slot"
                type="button"
                @click="chooseSlot(slot)"
                class="px-3 py-2 rounded-lg border border-border/50 hover:border-primary hover:bg-primary/5 text-sm font-medium text-text dark:text-white transition-colors"
              >
                {{ slot }}
              </button>
              <p v-if="slots.length === 0" class="col-span-full text-sm text-muted text-center py-8">
                Nenhum horário disponível nessa data. Tente outro dia.
              </p>
            </div>
          </div>

          <!-- Step 4: Customer info + consent -->
          <div v-else-if="step === 4">
            <button type="button" @click="backTo(3)" class="text-sm text-muted hover:text-text flex items-center gap-1 mb-4">
              <PhCaretLeft class="w-4 h-4" />
              Voltar
            </button>
            <h2 class="text-lg font-semibold text-text dark:text-white mb-1">Seus dados</h2>
            <p class="text-sm text-muted mb-4">
              {{ selectedService?.name }} com {{ selectedProfessional?.name }} —
              {{ new Date(selectedDate + 'T00:00:00').toLocaleDateString('pt-BR') }} às {{ selectedSlot }}
            </p>

            <form @submit.prevent="confirmBooking" class="space-y-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Nome *</label>
                <input v-model="form.name" type="text" required class="w-full px-4 py-2 rounded-lg border border-border/50 bg-secondary/30 dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none" />
                <p v-if="errors.name" class="mt-1 text-sm text-danger">{{ errors.name[0] }}</p>
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">Telefone *</label>
                <input v-model="form.phone" type="tel" required placeholder="(00) 00000-0000" class="w-full px-4 py-2 rounded-lg border border-border/50 bg-secondary/30 dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none" />
                <p v-if="errors.phone" class="mt-1 text-sm text-danger">{{ errors.phone[0] }}</p>
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-2">E-mail</label>
                <input v-model="form.email" type="email" placeholder="Opcional" class="w-full px-4 py-2 rounded-lg border border-border/50 bg-secondary/30 dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none" />
                <p v-if="errors.email" class="mt-1 text-sm text-danger">{{ errors.email[0] }}</p>
              </div>
              <label class="flex items-start gap-2 cursor-pointer">
                <input v-model="form.consent" type="checkbox" required class="w-4 h-4 mt-0.5 rounded border-border text-primary focus:ring-primary/20" />
                <span class="text-sm text-muted">
                  Concordo com o uso dos meus dados para confirmar e gerenciar este agendamento.
                </span>
              </label>
              <p v-if="errors.consent" class="text-sm text-danger">{{ errors.consent[0] }}</p>

              <button
                type="submit"
                :disabled="submitting || !form.consent"
                class="w-full px-4 py-3 bg-primary text-white rounded-lg font-medium hover:bg-primary/90 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
              >
                {{ submitting ? 'Confirmando...' : 'Confirmar Agendamento' }}
              </button>
            </form>
          </div>
        </template>
      </div>
    </div>
  </div>
</template>
