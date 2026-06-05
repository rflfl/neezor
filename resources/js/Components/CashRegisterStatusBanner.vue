<script setup lang="ts">
import { ref, computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { PhCheckCircle, PhXCircle, PhWarning } from '@phosphor-icons/vue';
import {
  useCashRegisterStatus,
  applyOpenChange,
} from '@/composables/useCashRegisterStatus';
import { useApi } from '@/composables/useApi';
import DialogModal from '@/Components/DialogModal.vue';
import InputError from '@/Components/InputError.vue';

const { state } = useCashRegisterStatus();
const api = useApi();

const page = usePage<{
  auth: {
    user: {
      id: number;
      name: string;
      email: string;
      needs_reconsent: boolean;
      reconsent_deadline: string | null;
      role: 'admin' | 'attendant';
      organization_id: number;
    } | null;
  };
}>();

const isAdmin = computed(() => page.props.auth.user?.role === 'admin');

const openBanner = computed(() => state.value.state === 'open');
const closedBanner = computed(() => state.value.state === 'closed');
const staleBanner = computed(() => state.value.state === 'stale');

const staleLabel = computed(() => {
  if (state.value.state !== 'stale') return '';
  const r = state.value.register;
  const date = new Intl.DateTimeFormat('pt-BR', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
  }).format(new Date(r.open_date + 'T' + (r.open_time || '00:00:00')));
  const time = (r.open_time || '').substring(0, 5);
  return `Existe um caixa em aberto de ${date} às ${time}. Peça ao administrador para fechá-lo.`;
});

const showModal = ref(false);
const reason = ref('');
const reasonError = ref('');
const apiError = ref('');
const isSubmitting = ref(false);
const currentController = ref<AbortController | null>(null);

function openCloseModal() {
  showModal.value = true;
}

function closeModal() {
  currentController.value?.abort();
  currentController.value = null;
  showModal.value = false;
  reason.value = '';
  reasonError.value = '';
  apiError.value = '';
}

function validateReason(): boolean {
  if (reason.value.trim().length < 5) {
    reasonError.value = 'A razão deve ter pelo menos 5 caracteres.';
    return false;
  }
  reasonError.value = '';
  return true;
}

async function confirmClose() {
  if (!validateReason() || state.value.state !== 'stale') return;

  isSubmitting.value = true;
  apiError.value = '';

  const controller = new AbortController();
  currentController.value = controller;

  try {
    await api.put(
      `/cash-registers/${state.value.register.id}/close-stale`,
      { reason: reason.value.trim() },
      { signal: controller.signal },
    );
    applyOpenChange({ state: 'closed' });
    closeModal();
  } catch (e: any) {
    if (e?.response?.status === 422) {
      const data = e.response.data;
      if (data?.errors?.reason) {
        reasonError.value = data.errors.reason[0];
      } else if (data?.message) {
        apiError.value = data.message;
      }
    } else if (e?.response?.status === 403) {
      apiError.value = 'Você não tem permissão para fechar este caixa.';
    } else {
      apiError.value = 'Ocorreu um erro ao fechar o caixa. Tente novamente.';
    }
  } finally {
    currentController.value = null;
    isSubmitting.value = false;
  }
}
</script>

<template>
  <div role="status" aria-live="polite">
    <div
      v-if="openBanner"
      class="flex items-center gap-3 rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800"
    >
      <PhCheckCircle class="h-5 w-5 flex-shrink-0 text-green-500" weight="fill" />
      <span>Caixa aberto. Transações serão vinculadas automaticamente.</span>
    </div>

    <div
      v-if="closedBanner"
      class="flex items-center gap-3 rounded-lg border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm text-zinc-800"
    >
      <PhXCircle class="h-5 w-5 flex-shrink-0 text-zinc-400" weight="fill" />
      <span>Caixa fechado. Abra o caixa para registrar pagamentos.</span>
      <a
        :href="route('cash-register')"
        class="ml-auto whitespace-nowrap font-medium text-zinc-600 underline hover:text-zinc-900"
      >
        Ir para o caixa
      </a>
    </div>

    <div
      v-if="staleBanner"
      class="flex items-center gap-3 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"
    >
      <PhWarning class="h-5 w-5 flex-shrink-0 text-amber-500" weight="fill" />
      <span class="flex-1">{{ staleLabel }}</span>
      <button
        v-if="isAdmin"
        class="ml-auto whitespace-nowrap rounded-md bg-amber-100 px-3 py-1.5 text-sm font-medium text-amber-900 hover:bg-amber-200"
        @click="openCloseModal"
      >
        Fechar Caixa
      </button>
    </div>
  </div>

  <DialogModal :show="showModal" max-width="md" :closeable="!isSubmitting" @close="closeModal">
    <template #title>
      Fechar caixa em aberto
    </template>
    <template #content>
      <p class="mb-3 text-sm text-gray-600">
        Informe o motivo do fechamento do caixa que está em aberto desde
        <span v-if="state.value.state === 'stale'">
          {{ new Intl.DateTimeFormat('pt-BR', { day: '2-digit', month: '2-digit', year: 'numeric' }).format(new Date(state.value.register.open_date)) }}
        </span>.
      </p>
      <textarea
        v-model="reason"
        class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm focus:border-primary focus:ring-1 focus:ring-primary"
        rows="3"
        placeholder="Descreva o motivo do fechamento..."
        :maxlength="500"
        :disabled="isSubmitting"
      ></textarea>
      <InputError v-if="reasonError" :message="reasonError" class="mt-1" />
      <p v-if="apiError" class="mt-1 text-sm text-red-600">{{ apiError }}</p>
    </template>
    <template #footer>
      <button
        class="rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300"
        :disabled="isSubmitting"
        @click="closeModal"
      >
        Cancelar
      </button>
      <button
        class="ml-3 rounded-lg bg-amber-600 px-4 py-2 text-sm font-medium text-white hover:bg-amber-700 disabled:opacity-50"
        :disabled="isSubmitting"
        @click="confirmClose"
      >
        {{ isSubmitting ? 'Fechando...' : 'Confirmar Fechamento' }}
      </button>
    </template>
  </DialogModal>
</template>
