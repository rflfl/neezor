<script setup lang="ts">
import { ref, computed, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import { PhBuildings, PhCheck, PhClock, PhCopy, PhLink, PhMapPin, PhImage, PhTrash, PhUsers } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import { useApi } from '@/composables/useApi';
import { useMask } from '@/composables/useMask';

const props = defineProps<{
  auth: {
    user: {
      role?: 'admin' | 'attendant';
    };
  };
}>();

const isAdmin = computed(() => props.auth.user.role === 'admin');

const { get: apiGet, post: apiPost, put: apiPut, delete: apiDelete } = useApi();
const { maskCnpj, maskPhone, maskCustom, unmask } = useMask();

interface OrganizationData {
  name: string;
  cnpj: string | null;
  phone: string | null;
  email: string | null;
  logo_url: string | null;
  booking_url: string | null;
  address_zip_code: string | null;
  address_street: string | null;
  address_number: string | null;
  address_complement: string | null;
  address_neighborhood: string | null;
  address_city: string | null;
  address_state: string | null;
}

interface OrganizationMember {
  id: number;
  name: string;
  email: string;
  role: 'admin' | 'attendant';
}

interface OrganizationInvitation {
  id: number;
  email: string;
  role: 'admin' | 'attendant';
  created_at: string;
}

interface BusinessHourDay {
  day_of_week: number;
  is_closed: boolean;
  opens_at: string | null;
  closes_at: string | null;
}

const dayOfWeekLabels = ['Domingo', 'Segunda-feira', 'Terça-feira', 'Quarta-feira', 'Quinta-feira', 'Sexta-feira', 'Sábado'];

const loading = ref(true);
const saving = ref(false);
const saved = ref(false);
const errors = ref<Record<string, string>>({});
const logoUrl = ref<string | null>(null);
const logoPreview = ref<string | null>(null);
const logoFile = ref<File | null>(null);
const removeLogoFlag = ref(false);
const logoInput = ref<HTMLInputElement | null>(null);

const members = ref<OrganizationMember[]>([]);
const memberError = ref<string | null>(null);
const invitations = ref<OrganizationInvitation[]>([]);
const inviteForm = ref({ email: '', role: 'attendant' as 'admin' | 'attendant' });
const inviteErrors = ref<Record<string, string>>({});
const inviting = ref(false);

const businessHours = ref<BusinessHourDay[]>([]);
const businessHoursSaving = ref(false);
const businessHoursSaved = ref(false);
const businessHoursError = ref<string | null>(null);

const form = ref<OrganizationData>({
  name: '',
  cnpj: '',
  phone: '',
  email: '',
  logo_url: null,
  booking_url: null,
  address_zip_code: '',
  address_street: '',
  address_number: '',
  address_complement: '',
  address_neighborhood: '',
  address_city: '',
  address_state: '',
});

onMounted(async () => {
  try {
    const data = await apiGet<OrganizationData>('/organization');
    form.value = { ...form.value, ...data };
    logoUrl.value = data.logo_url;
  } finally {
    loading.value = false;
  }
});

const fetchMembers = async () => {
  members.value = await apiGet<OrganizationMember[]>('/organization/users');
};

const fetchInvitations = async () => {
  invitations.value = await apiGet<OrganizationInvitation[]>('/organization/invitations');
};

onMounted(() => {
  fetchMembers();
  fetchInvitations();
  fetchBusinessHours();
});

const fetchBusinessHours = async () => {
  businessHours.value = await apiGet<BusinessHourDay[]>('/organization/business-hours');
};

const saveBusinessHours = async () => {
  businessHoursSaving.value = true;
  businessHoursSaved.value = false;
  businessHoursError.value = null;
  try {
    businessHours.value = await apiPut<BusinessHourDay[]>('/organization/business-hours', {
      days: businessHours.value,
    });
    businessHoursSaved.value = true;
    setTimeout(() => (businessHoursSaved.value = false), 3000);
  } catch (e: any) {
    if (e?.response?.status === 422) {
      const errors = e.response.data.errors || {};
      const firstKey = Object.keys(errors)[0];
      businessHoursError.value = firstKey ? errors[firstKey][0] : 'Não foi possível salvar o horário de funcionamento.';
    } else {
      businessHoursError.value = 'Não foi possível salvar o horário de funcionamento.';
    }
  } finally {
    businessHoursSaving.value = false;
  }
};

const changeMemberRole = async (member: OrganizationMember, role: 'admin' | 'attendant') => {
  const previousRole = member.role;
  memberError.value = null;
  try {
    await apiPut(`/organization/users/${member.id}`, { role });
    await fetchMembers();
  } catch (e: any) {
    member.role = previousRole;
    memberError.value = e?.response?.data?.message || 'Não foi possível alterar o papel deste membro.';
  }
};

const removeMember = async (member: OrganizationMember) => {
  if (!confirm(`Tem certeza que deseja remover ${member.name} da equipe?`)) return;
  memberError.value = null;
  try {
    await apiDelete(`/organization/users/${member.id}`);
    await fetchMembers();
  } catch (e: any) {
    memberError.value = e?.response?.data?.message || 'Não foi possível remover este membro.';
  }
};

const sendInvitation = async () => {
  inviting.value = true;
  inviteErrors.value = {};
  try {
    await apiPost('/organization/invitations', inviteForm.value);
    inviteForm.value = { email: '', role: 'attendant' };
    await fetchInvitations();
  } catch (e: any) {
    if (e?.response?.status === 422) {
      const data = e.response.data;
      if (data.errors) {
        const fieldErrors: Record<string, string> = {};
        for (const [key, messages] of Object.entries<string[]>(data.errors)) {
          fieldErrors[key] = messages[0];
        }
        inviteErrors.value = fieldErrors;
      } else if (data.message) {
        inviteErrors.value = { email: data.message };
      }
    }
  } finally {
    inviting.value = false;
  }
};

const cancelInvitation = async (invitation: OrganizationInvitation) => {
  if (!confirm(`Cancelar o convite enviado para ${invitation.email}?`)) return;
  try {
    await apiDelete(`/organization/invitations/${invitation.id}`);
    await fetchInvitations();
  } catch (e: any) {
    memberError.value = e?.response?.data?.message || 'Não foi possível cancelar este convite.';
  }
};

const selectLogo = () => logoInput.value?.click();

const onLogoChange = (event: Event) => {
  const file = (event.target as HTMLInputElement).files?.[0];
  if (!file) return;
  logoFile.value = file;
  removeLogoFlag.value = false;
  const reader = new FileReader();
  reader.onload = (e) => {
    logoPreview.value = e.target?.result as string;
  };
  reader.readAsDataURL(file);
};

const removeLogo = () => {
  logoFile.value = null;
  logoPreview.value = null;
  removeLogoFlag.value = true;
  if (logoInput.value) logoInput.value.value = '';
};

const displayedLogo = computed(() => logoPreview.value ?? (removeLogoFlag.value ? null : logoUrl.value));

const bookingLinkCopied = ref(false);

const copyBookingLink = async () => {
  if (!form.value.booking_url) return;
  try {
    await navigator.clipboard.writeText(form.value.booking_url);
    bookingLinkCopied.value = true;
    setTimeout(() => (bookingLinkCopied.value = false), 2000);
  } catch {
    // clipboard unavailable; user can still select and copy the text manually
  }
};

const onZipInput = (e: Event) => {
  form.value.address_zip_code = maskCustom((e.target as HTMLInputElement).value, '99999-999');
};

const save = async () => {
  saving.value = true;
  saved.value = false;
  errors.value = {};
  try {
    const payload = new FormData();
    payload.append('name', form.value.name);
    payload.append('cnpj', unmask(form.value.cnpj || ''));
    payload.append('phone', unmask(form.value.phone || ''));
    payload.append('email', form.value.email || '');
    payload.append('address_zip_code', unmask(form.value.address_zip_code || ''));
    payload.append('address_street', form.value.address_street || '');
    payload.append('address_number', form.value.address_number || '');
    payload.append('address_complement', form.value.address_complement || '');
    payload.append('address_neighborhood', form.value.address_neighborhood || '');
    payload.append('address_city', form.value.address_city || '');
    payload.append('address_state', form.value.address_state || '');
    if (logoFile.value) payload.append('logo', logoFile.value);
    if (removeLogoFlag.value) payload.append('remove_logo', '1');

    const data = await apiPost<OrganizationData>('/organization', payload, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    form.value = { ...form.value, ...data };
    logoUrl.value = data.logo_url;
    logoFile.value = null;
    logoPreview.value = null;
    removeLogoFlag.value = false;
    saved.value = true;
    setTimeout(() => (saved.value = false), 3000);
  } catch (e: any) {
    if (e?.response?.status === 422) {
      const fieldErrors: Record<string, string> = {};
      for (const [key, messages] of Object.entries<string[]>(e.response.data.errors || {})) {
        fieldErrors[key] = messages[0];
      }
      errors.value = fieldErrors;
    }
  } finally {
    saving.value = false;
  }
};
</script>

<template>
  <AppLayout title="Empresa">
    <Head title="Empresa" />

    <div class="max-w-3xl mx-auto space-y-6">
      <!-- Header -->
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
          <PhBuildings class="w-5 h-5 text-primary" />
        </div>
        <div>
          <h1 class="text-2xl font-bold text-text dark:text-white">Empresa</h1>
          <p class="text-sm text-muted">Dados do seu salão, exibidos em recibos e comunicações</p>
        </div>
      </div>

      <div v-if="!loading">
        <p v-if="!isAdmin" class="text-sm text-muted bg-white dark:bg-zinc-900 border border-border/50 rounded-xl p-4">
          Apenas administradores podem editar os dados da empresa.
        </p>

        <!-- Logo -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <div class="flex items-center gap-2">
              <PhImage class="w-5 h-5 text-primary" />
              <h2 class="text-lg font-semibold text-text dark:text-white">Logo</h2>
            </div>
          </div>
          <div class="p-6 flex items-center gap-4">
            <div class="w-20 h-20 rounded-xl bg-surface dark:bg-zinc-800 border border-border/50 flex items-center justify-center overflow-hidden">
              <img v-if="displayedLogo" :src="displayedLogo" alt="Logo" class="w-full h-full object-cover" />
              <PhBuildings v-else class="w-8 h-8 text-muted" />
            </div>
            <div v-if="isAdmin" class="flex gap-3">
              <input ref="logoInput" type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onLogoChange" />
              <button
                @click="selectLogo"
                class="px-4 py-2 border border-border/50 rounded-lg text-sm text-muted hover:text-primary hover:bg-primary/5 transition-colors"
              >
                Selecionar imagem
              </button>
              <button
                v-if="displayedLogo"
                @click="removeLogo"
                class="inline-flex items-center gap-2 px-4 py-2 border border-border/50 rounded-lg text-sm text-danger hover:bg-danger/5 transition-colors"
              >
                <PhTrash class="w-4 h-4" />
                Remover
              </button>
            </div>
          </div>
        </div>

        <!-- General info -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <h2 class="text-lg font-semibold text-text dark:text-white">Dados Gerais</h2>
          </div>
          <div class="p-6 space-y-4">
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-1">Nome do Salão</label>
              <input
                v-model="form.name"
                type="text"
                :disabled="!isAdmin"
                class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
              />
              <p v-if="errors.name" class="mt-1 text-sm text-danger">{{ errors.name }}</p>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">CNPJ</label>
                <input
                  :value="form.cnpj"
                  @input="form.cnpj = maskCnpj(($event.target as HTMLInputElement).value)"
                  type="text"
                  :disabled="!isAdmin"
                  placeholder="00.000.000/0000-00"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
                <p v-if="errors.cnpj" class="mt-1 text-sm text-danger">{{ errors.cnpj }}</p>
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Telefone</label>
                <input
                  :value="form.phone"
                  @input="form.phone = maskPhone(($event.target as HTMLInputElement).value)"
                  type="text"
                  :disabled="!isAdmin"
                  placeholder="(00) 00000-0000"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
                <p v-if="errors.phone" class="mt-1 text-sm text-danger">{{ errors.phone }}</p>
              </div>
            </div>
            <div>
              <label class="block text-sm font-medium text-text dark:text-white mb-1">E-mail de Contato</label>
              <input
                v-model="form.email"
                type="email"
                :disabled="!isAdmin"
                class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
              />
              <p v-if="errors.email" class="mt-1 text-sm text-danger">{{ errors.email }}</p>
            </div>
          </div>
        </div>

        <!-- Booking Link -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <div class="flex items-center gap-2">
              <PhLink class="w-5 h-5 text-primary" />
              <h2 class="text-lg font-semibold text-text dark:text-white">Link de Agendamento Online</h2>
            </div>
          </div>
          <div class="p-6 space-y-3">
            <p class="text-sm text-muted">
              Compartilhe este link com suas clientes (WhatsApp, redes sociais, Google Meu Negócio) para que elas agendem horário sozinhas, sem precisar ligar para o salão.
            </p>
            <div class="flex flex-col sm:flex-row gap-3">
              <input
                :value="form.booking_url"
                type="text"
                readonly
                @click="($event.target as HTMLInputElement).select()"
                class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white text-sm outline-none"
              />
              <button
                @click="copyBookingLink"
                :disabled="!form.booking_url"
                class="inline-flex items-center justify-center gap-2 px-4 py-2 border border-border/50 rounded-lg text-sm text-muted hover:text-primary hover:bg-primary/5 transition-colors disabled:opacity-50 shrink-0"
              >
                <PhCopy class="w-4 h-4" />
                {{ bookingLinkCopied ? 'Copiado!' : 'Copiar link' }}
              </button>
            </div>
          </div>
        </div>

        <!-- Address -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <div class="flex items-center gap-2">
              <PhMapPin class="w-5 h-5 text-primary" />
              <h2 class="text-lg font-semibold text-text dark:text-white">Endereço</h2>
            </div>
          </div>
          <div class="p-6 space-y-4">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">CEP</label>
                <input
                  :value="form.address_zip_code"
                  @input="onZipInput"
                  type="text"
                  :disabled="!isAdmin"
                  placeholder="00000-000"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
              <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Logradouro</label>
                <input
                  v-model="form.address_street"
                  type="text"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Número</label>
                <input
                  v-model="form.address_number"
                  type="text"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
              <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Complemento</label>
                <input
                  v-model="form.address_complement"
                  type="text"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Bairro</label>
                <input
                  v-model="form.address_neighborhood"
                  type="text"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">Cidade</label>
                <input
                  v-model="form.address_city"
                  type="text"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
              <div>
                <label class="block text-sm font-medium text-text dark:text-white mb-1">UF</label>
                <input
                  v-model="form.address_state"
                  type="text"
                  maxlength="2"
                  :disabled="!isAdmin"
                  class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60 uppercase"
                />
              </div>
            </div>
          </div>
        </div>

        <div v-if="isAdmin" class="flex items-center justify-end gap-3 mt-6">
          <span v-if="saved" class="text-sm text-success">Salvo!</span>
          <button
            @click="save"
            :disabled="saving"
            class="inline-flex items-center gap-2 px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90 transition-colors disabled:opacity-50"
          >
            <PhCheck v-if="!saving" class="w-4 h-4" />
            <span v-if="saving">Salvando...</span>
            <span v-else>Salvar</span>
          </button>
        </div>

        <!-- Business Hours -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <div class="flex items-center gap-2">
              <PhClock class="w-5 h-5 text-primary" />
              <h2 class="text-lg font-semibold text-text dark:text-white">Horário de Funcionamento</h2>
            </div>
          </div>
          <div class="p-6 space-y-4">
            <p v-if="businessHoursError" class="text-sm text-danger bg-danger/5 border border-danger/20 rounded-lg px-4 py-2">
              {{ businessHoursError }}
            </p>

            <div
              v-for="day in businessHours"
              :key="day.day_of_week"
              class="flex flex-col sm:flex-row sm:items-center gap-3 py-2 border-b border-border/50 last:border-b-0"
            >
              <label class="flex items-center gap-2 w-full sm:w-48 shrink-0">
                <input
                  type="checkbox"
                  :checked="!day.is_closed"
                  :disabled="!isAdmin"
                  @change="day.is_closed = !($event.target as HTMLInputElement).checked"
                  class="w-4 h-4 rounded border-border text-primary focus:ring-primary/20"
                />
                <span class="text-sm font-medium text-text dark:text-white">{{ dayOfWeekLabels[day.day_of_week] }}</span>
              </label>

              <div v-if="!day.is_closed" class="flex items-center gap-2">
                <input
                  v-model="day.opens_at"
                  type="time"
                  :disabled="!isAdmin"
                  class="px-3 py-1.5 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white text-sm focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
                <span class="text-sm text-muted">até</span>
                <input
                  v-model="day.closes_at"
                  type="time"
                  :disabled="!isAdmin"
                  class="px-3 py-1.5 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white text-sm focus:ring-2 focus:ring-primary focus:border-transparent outline-none disabled:opacity-60"
                />
              </div>
              <span v-else class="text-sm text-muted">Fechado</span>
            </div>

            <div v-if="isAdmin" class="flex items-center justify-end gap-3 pt-2">
              <span v-if="businessHoursSaved" class="text-sm text-success">Salvo!</span>
              <button
                @click="saveBusinessHours"
                :disabled="businessHoursSaving"
                class="inline-flex items-center gap-2 px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90 transition-colors disabled:opacity-50"
              >
                <PhCheck v-if="!businessHoursSaving" class="w-4 h-4" />
                <span v-if="businessHoursSaving">Salvando...</span>
                <span v-else>Salvar</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Team -->
        <div class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm mt-6">
          <div class="p-6 border-b border-border/50">
            <div class="flex items-center gap-2">
              <PhUsers class="w-5 h-5 text-primary" />
              <h2 class="text-lg font-semibold text-text dark:text-white">Equipe</h2>
            </div>
          </div>
          <div class="p-6 space-y-6">
            <p v-if="memberError" class="text-sm text-danger bg-danger/5 border border-danger/20 rounded-lg px-4 py-2">
              {{ memberError }}
            </p>

            <!-- Member list -->
            <div class="space-y-2">
              <div
                v-for="member in members"
                :key="member.id"
                class="flex items-center justify-between gap-4 px-4 py-3 rounded-lg border border-border/50"
              >
                <div class="min-w-0">
                  <p class="text-sm font-medium text-text dark:text-white truncate">{{ member.name }}</p>
                  <p class="text-sm text-muted truncate">{{ member.email }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                  <select
                    v-if="isAdmin"
                    :value="member.role"
                    @change="changeMemberRole(member, ($event.target as HTMLSelectElement).value as 'admin' | 'attendant')"
                    class="px-3 py-1.5 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white text-sm focus:ring-2 focus:ring-primary focus:border-transparent outline-none"
                  >
                    <option value="admin">Admin</option>
                    <option value="attendant">Atendente</option>
                  </select>
                  <span v-else class="text-sm text-muted">
                    {{ member.role === 'admin' ? 'Admin' : 'Atendente' }}
                  </span>
                  <button
                    v-if="isAdmin"
                    @click="removeMember(member)"
                    class="p-2 text-muted hover:text-danger transition-colors"
                    title="Remover"
                  >
                    <PhTrash class="w-4 h-4" />
                  </button>
                </div>
              </div>
              <p v-if="members.length === 0" class="text-sm text-muted">Nenhum membro encontrado.</p>
            </div>

            <template v-if="isAdmin">
              <!-- Invite form -->
              <div class="pt-4 border-t border-border/50">
                <h3 class="text-sm font-medium text-text dark:text-white mb-3">Convidar Membro</h3>
                <div class="grid grid-cols-1 sm:grid-cols-[1fr_auto_auto] gap-3 items-start">
                  <div>
                    <input
                      v-model="inviteForm.email"
                      type="email"
                      placeholder="email@exemplo.com"
                      class="w-full px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none"
                    />
                    <p v-if="inviteErrors.email" class="mt-1 text-sm text-danger">{{ inviteErrors.email }}</p>
                  </div>
                  <div>
                    <select
                      v-model="inviteForm.role"
                      class="px-4 py-2 rounded-lg border border-border/50 bg-surface dark:bg-zinc-800 text-text dark:text-white focus:ring-2 focus:ring-primary focus:border-transparent outline-none"
                    >
                      <option value="admin">Admin</option>
                      <option value="attendant">Atendente</option>
                    </select>
                    <p v-if="inviteErrors.role" class="mt-1 text-sm text-danger">{{ inviteErrors.role }}</p>
                  </div>
                  <button
                    @click="sendInvitation"
                    :disabled="inviting"
                    class="inline-flex items-center justify-center gap-2 px-4 py-2 bg-primary text-white rounded-lg hover:bg-primary/90 transition-colors disabled:opacity-50"
                  >
                    <span v-if="inviting">Enviando...</span>
                    <span v-else>Convidar</span>
                  </button>
                </div>
              </div>

              <!-- Pending invitations -->
              <div class="pt-4 border-t border-border/50">
                <h3 class="text-sm font-medium text-text dark:text-white mb-3">Convites Pendentes</h3>
                <div class="space-y-2">
                  <div
                    v-for="invitation in invitations"
                    :key="invitation.id"
                    class="flex items-center justify-between gap-4 px-4 py-3 rounded-lg border border-border/50"
                  >
                    <div class="min-w-0">
                      <p class="text-sm font-medium text-text dark:text-white truncate">{{ invitation.email }}</p>
                      <p class="text-sm text-muted">
                        {{ invitation.role === 'admin' ? 'Admin' : 'Atendente' }} · enviado em
                        {{ new Date(invitation.created_at).toLocaleDateString('pt-BR') }}
                      </p>
                    </div>
                    <button
                      @click="cancelInvitation(invitation)"
                      class="p-2 text-muted hover:text-danger transition-colors shrink-0"
                      title="Cancelar convite"
                    >
                      <PhTrash class="w-4 h-4" />
                    </button>
                  </div>
                  <p v-if="invitations.length === 0" class="text-sm text-muted">Nenhum convite pendente.</p>
                </div>
              </div>
            </template>
          </div>
        </div>
      </div>
    </div>
  </AppLayout>
</template>
