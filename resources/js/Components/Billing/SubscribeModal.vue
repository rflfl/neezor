<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { PhCheck, PhCopy, PhQrCode, PhX, PhSpinner } from '@phosphor-icons/vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useMask } from '@/composables/useMask';
import { useBilling, type PixAuthorization } from '@/composables/useBilling';
import type { BillingSnapshot } from '@/composables/types/billing';

const props = defineProps<{
  open: boolean;
  snapshot: BillingSnapshot | null;
}>();

const emit = defineEmits<{
  close: [];
  subscribed: [];
}>();

const billing = useBilling();
const { maskCpfCnpj, unmask } = useMask();

const dialogRef = ref<HTMLElement | null>(null);
const openComputed = computed(() => props.open);
useFocusTrap(openComputed, dialogRef, () => emit('close'));

const step = ref<'form' | 'qr' | 'polling' | 'success' | 'error'>('form');
const document = ref('');
const documentError = ref<string | null>(null);
const authorization = ref<PixAuthorization | null>(null);
const copied = ref(false);
const pollTimer = ref<ReturnType<typeof setInterval> | null>(null);

const currentPlanSlug = computed(() => props.snapshot?.subscription?.plan?.slug ?? null);

function validateDocument(raw: string): boolean {
  const digits = unmask(raw);
  if (digits.length !== 11 && digits.length !== 14) {
    documentError.value = 'Informe um CPF (11 dígitos) ou CNPJ (14 dígitos) válido.';
    return false;
  }
  documentError.value = null;
  return true;
}

async function handleSubmit() {
  if (!validateDocument(document.value)) return;

  const planId = props.snapshot?.subscription?.plan?.id;
  if (!planId) return;

  try {
    const auth = await billing.subscribe(unmask(document.value), planId);
    authorization.value = auth;
    step.value = 'polling';
    startPolling();
  } catch {
    step.value = 'error';
  }
}

function startPolling() {
  stopPolling();
  pollTimer.value = setInterval(async () => {
    try {
      const status = await billing.subscribeStatus();
      if (status === 'authorized') {
        stopPolling();
        step.value = 'success';
        emit('subscribed');
      } else if (status === 'failed' || status === 'suspended') {
        stopPolling();
        step.value = 'error';
      }
    } catch {
      stopPolling();
      step.value = 'error';
    }
  }, 3000);
}

function stopPolling() {
  if (pollTimer.value !== null) {
    clearInterval(pollTimer.value);
    pollTimer.value = null;
  }
}

async function copyPayload() {
  if (!authorization.value) return;
  try {
    await navigator.clipboard.writeText(authorization.value.qr_code_payload);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    // fallback: select text
  }
}

function reset() {
  step.value = 'form';
  document.value = '';
  documentError.value = null;
  authorization.value = null;
  copied.value = false;
  stopPolling();
}

function close() {
  reset();
  emit('close');
}

watch(() => props.open, (open) => {
  if (open) reset();
});

onBeforeUnmount(() => {
  stopPolling();
});
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-center justify-center p-4"
    >
      <div class="fixed inset-0 bg-black/50" @click="close" />

      <div
        ref="dialogRef"
        role="dialog"
        aria-modal="true"
        aria-labelledby="subscribe-modal-title"
        tabindex="-1"
        class="relative z-50 w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 max-h-[90vh] overflow-y-auto outline-none"
      >
        <div class="flex items-center justify-between mb-4">
          <h2 id="subscribe-modal-title" class="text-xl font-bold text-text dark:text-white">
            <span v-if="step === 'form'">Ativar cobrança automática</span>
            <span v-else-if="step === 'polling'">Aguardando autorização</span>
            <span v-else-if="step === 'success'">Assinatura ativada</span>
            <span v-else>Ativar cobrança automática</span>
          </h2>
          <button
            type="button"
            @click="close"
            class="p-2 text-muted hover:text-text dark:hover:text-white transition-colors"
            aria-label="Fechar"
          >
            <PhX class="w-5 h-5" />
          </button>
        </div>

        <!-- Step: Form -->
        <div v-if="step === 'form'">
          <p class="text-sm text-muted mb-4">
            Para ativar a cobrança automática via Pix, informe seu CPF ou CNPJ. O pagamento será processado automaticamente pelo Asaas.
          </p>

          <div class="space-y-4">
            <div>
              <label for="cpf-cnpj" class="block text-sm font-medium text-text dark:text-white mb-1">
                CPF ou CNPJ
              </label>
              <input
                id="cpf-cnpj"
                v-model="document"
                type="text"
                placeholder="000.000.000-00"
                maxlength="18"
                :disabled="billing.isSubscribing.value"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                :class="documentError ? 'border-rose-500' : ''"
                @input="document = maskCpfCnpj(document)"
                @keydown.enter.prevent="handleSubmit"
              />
              <p v-if="documentError" class="text-xs text-rose-600 dark:text-rose-400 mt-1">
                {{ documentError }}
              </p>
            </div>
          </div>

          <div class="flex justify-end gap-3 pt-6">
            <button
              type="button"
              @click="close"
              class="px-4 py-2 text-muted hover:text-text transition-colors"
            >
              Cancelar
            </button>
            <button
              type="button"
              :disabled="!document || billing.isSubscribing.value"
              @click="handleSubmit"
              class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {{ billing.isSubscribing.value ? 'Gerando QR Code...' : 'Gerar QR Code Pix' }}
            </button>
          </div>
        </div>

        <!-- Step: Polling (waiting for authorization) -->
        <div v-else-if="step === 'polling' && authorization">
          <div class="flex flex-col items-center gap-4">
            <div class="relative">
              <img
                :src="authorization.qr_code_image"
                alt="QR Code Pix"
                class="w-56 h-56 rounded-xl border border-border"
              />
              <div class="absolute inset-0 flex items-center justify-center bg-black/5 rounded-xl">
                <PhSpinner class="w-8 h-8 text-teal-500 animate-spin" />
              </div>
            </div>

            <p class="text-sm text-muted text-center">
              Escaneie o QR Code com o aplicativo do seu banco para autorizar a cobrança automática.
            </p>

            <button
              type="button"
              @click="copyPayload"
              class="inline-flex items-center gap-2 px-4 py-2 text-sm border border-border rounded-xl hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors"
            >
              <PhCopy class="w-4 h-4" />
              {{ copied ? 'Copiado!' : 'Copiar código Pix' }}
            </button>

            <p class="text-xs text-muted">
              Aguardando autorização... O modal fechará automaticamente.
            </p>
          </div>
        </div>

        <!-- Step: Success -->
        <div v-else-if="step === 'success'">
          <div class="flex flex-col items-center gap-4 py-4">
            <div class="w-16 h-16 rounded-full bg-emerald-100 dark:bg-emerald-900/30 flex items-center justify-center">
              <PhCheck class="w-8 h-8 text-emerald-600 dark:text-emerald-400" weight="bold" />
            </div>
            <p class="text-sm text-text dark:text-white text-center font-medium">
              Cobrança automática ativada com sucesso!
            </p>
            <button
              type="button"
              @click="close"
              class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
            >
              Fechar
            </button>
          </div>
        </div>

        <!-- Step: Error -->
        <div v-else-if="step === 'error'">
          <div class="flex flex-col items-center gap-4 py-4">
            <p class="text-sm text-rose-700 dark:text-rose-300 text-center">
              Não foi possível ativar a cobrança automática. Tente novamente ou entre em contato com o suporte.
            </p>
            <div class="flex gap-3">
              <button
                type="button"
                @click="close"
                class="px-4 py-2 text-muted hover:text-text transition-colors"
              >
                Fechar
              </button>
              <button
                type="button"
                @click="reset"
                class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors"
              >
                Tentar novamente
              </button>
            </div>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>
