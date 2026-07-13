<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import {
  PhCheck,
  PhCopy,
  PhQrCode,
  PhX,
  PhSpinner,
  PhCreditCard,
  PhReceipt,
  PhQrCode as PhQrCodeIcon,
} from '@phosphor-icons/vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useMask } from '@/composables/useMask';
import { useBilling, type PaymentMethodLiteral, type SubscribeAuthorization } from '@/composables/useBilling';
import { useAsaasSdk } from '@/composables/useAsaasSdk';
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
const { maskCpfCnpj, maskPhone, maskCustom, unmask } = useMask();
const { ensureLoaded } = useAsaasSdk();

const dialogRef = ref<HTMLElement | null>(null);
const openComputed = computed(() => props.open);
useFocusTrap(openComputed, dialogRef, () => emit('close'));

const step = ref<'method-select' | 'form' | 'qr' | 'polling' | 'cartao-form' | 'boleto-result' | 'success' | 'error'>('method-select');
const selectedMethod = ref<PaymentMethodLiteral>('pix_automatico');
const document = ref('');
const documentError = ref<string | null>(null);
const authorization = ref<SubscribeAuthorization | null>(null);
const copied = ref(false);
const pollTimer = ref<ReturnType<typeof setInterval> | null>(null);

const creditCard = ref({
  holder_name: '',
  number: '',
  expiry_month: '',
  expiry_year: '',
  ccv: '',
});

const cardHolder = ref({
  name: '',
  cpf_cnpj: '',
  postal_code: '',
  address_number: '',
  phone: '',
  email: '',
});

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

function selectMethod(method: PaymentMethodLiteral) {
  selectedMethod.value = method;
  if (method === 'cartao') {
    step.value = 'cartao-form';
  } else {
    step.value = 'form';
  }
}

async function handleSubmit() {
  if (!validateDocument(document.value)) return;

  const planId = props.snapshot?.subscription?.plan?.id;
  if (!planId) return;

  try {
    const auth = await billing.subscribe({
      document: unmask(document.value),
      planId,
      method: selectedMethod.value,
    });
    authorization.value = auth;

    if (selectedMethod.value === 'pix_automatico') {
      step.value = 'polling';
      startPolling();
    } else if (selectedMethod.value === 'boleto') {
      step.value = 'boleto-result';
    } else {
      step.value = 'success';
      emit('subscribed');
    }
  } catch {
    step.value = 'error';
  }
}

async function submitCartao() {
  if (!validateDocument(document.value)) return;

  const planId = props.snapshot?.subscription?.plan?.id;
  if (!planId) return;

  try {
    await ensureLoaded();
    if (!window.Asaas) throw new Error('Asaas SDK indisponível');

    const token = await window.Asaas.card.tokenize({
      number: creditCard.value.number,
      holderName: creditCard.value.holder_name,
      expiryMonth: creditCard.value.expiry_month,
      expiryYear: creditCard.value.expiry_year,
      ccv: creditCard.value.ccv,
    });

    // Send only the token to the backend; PAN/CVV never leave the browser.
    const masked = {
      ...creditCard.value,
      number: '**** **** **** ' + creditCard.value.number.slice(-4),
      ccv: '***',
    };

    await billing.subscribe({
      document: unmask(document.value),
      planId,
      method: 'cartao',
      creditCard: { ...masked, number: token.token },
      creditCardHolderInfo: {
        ...cardHolder.value,
        cpf_cnpj: unmask(cardHolder.value.cpf_cnpj),
        postal_code: unmask(cardHolder.value.postal_code),
        phone: unmask(cardHolder.value.phone),
      },
    });

    step.value = 'success';
    emit('subscribed');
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
  const text = authorization.value?.method === 'pix_automatico'
    ? authorization.value.qr_code_payload
    : authorization.value?.method === 'boleto'
      ? (authorization.value.boleto_barcode ?? '')
      : '';
  if (!text) return;
  try {
    await navigator.clipboard.writeText(text);
    copied.value = true;
    setTimeout(() => { copied.value = false; }, 2000);
  } catch {
    // fallback: select text
  }
}

function openBoleto() {
  const url = authorization.value?.method === 'boleto' ? authorization.value.boleto_url : null;
  if (url) window.open(url, '_blank');
}

function reset() {
  step.value = 'method-select';
  selectedMethod.value = 'pix_automatico';
  document.value = '';
  documentError.value = null;
  authorization.value = null;
  copied.value = false;
  stopPolling();
  creditCard.value = { holder_name: '', number: '', expiry_month: '', expiry_year: '', ccv: '' };
  cardHolder.value = { name: '', cpf_cnpj: '', postal_code: '', address_number: '', phone: '', email: '' };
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
            <span v-if="step === 'method-select'">Escolher forma de pagamento</span>
            <span v-else-if="step === 'form'">Ativar cobrança automática</span>
            <span v-else-if="step === 'cartao-form'">Pagar com cartão</span>
            <span v-else-if="step === 'polling'">Aguardando autorização</span>
            <span v-else-if="step === 'boleto-result'">Boleto gerado</span>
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

        <!-- Step: Method Select -->
        <div v-if="step === 'method-select'" class="space-y-3">
          <p class="text-sm text-muted mb-4">
            Selecione como deseja pagar a assinatura mensal. A cobrança será processada automaticamente pelo Asaas.
          </p>

          <button
            type="button"
            class="w-full flex items-center gap-4 p-4 rounded-xl border border-border hover:border-teal-500 hover:bg-teal-50 dark:hover:bg-teal-900/20 transition-colors text-left"
            @click="selectMethod('pix_automatico')"
          >
            <div class="w-10 h-10 rounded-full bg-teal-100 dark:bg-teal-900/30 flex items-center justify-center">
              <PhQrCodeIcon class="w-5 h-5 text-teal-600 dark:text-teal-400" weight="bold" />
            </div>
            <div>
              <p class="text-sm font-semibold text-text dark:text-white">Pix Automático</p>
              <p class="text-xs text-muted">Autorize com QR Code no app do seu banco.</p>
            </div>
          </button>

          <button
            type="button"
            class="w-full flex items-center gap-4 p-4 rounded-xl border border-border hover:border-teal-500 hover:bg-teal-50 dark:hover:bg-teal-900/20 transition-colors text-left"
            @click="selectMethod('cartao')"
          >
            <div class="w-10 h-10 rounded-full bg-violet-100 dark:bg-violet-900/30 flex items-center justify-center">
              <PhCreditCard class="w-5 h-5 text-violet-600 dark:text-violet-400" weight="bold" />
            </div>
            <div>
              <p class="text-sm font-semibold text-text dark:text-white">Cartão de Crédito</p>
              <p class="text-xs text-muted">Pagamento recorrente com segurança.</p>
            </div>
          </button>

          <button
            type="button"
            class="w-full flex items-center gap-4 p-4 rounded-xl border border-border hover:border-teal-500 hover:bg-teal-50 dark:hover:bg-teal-900/20 transition-colors text-left"
            @click="selectMethod('boleto')"
          >
            <div class="w-10 h-10 rounded-full bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center">
              <PhReceipt class="w-5 h-5 text-amber-600 dark:text-amber-400" weight="bold" />
            </div>
            <div>
              <p class="text-sm font-semibold text-text dark:text-white">Boleto Bancário</p>
              <p class="text-xs text-muted">Gere um boleto para pagamento.</p>
            </div>
          </button>
        </div>

        <!-- Step: Form (Pix / Boleto) -->
        <div v-else-if="step === 'form'">
          <p class="text-sm text-muted mb-4">
            <span v-if="selectedMethod === 'pix_automatico'">
              Para ativar a cobrança automática via Pix, informe seu CPF ou CNPJ. O pagamento será processado automaticamente pelo Asaas.
            </span>
            <span v-else>
              Para gerar o boleto, informe seu CPF ou CNPJ. O pagamento será processado automaticamente pelo Asaas após a compensação.
            </span>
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
              <span v-if="billing.isSubscribing.value">Processando...</span>
              <span v-else-if="selectedMethod === 'pix_automatico'">Gerar QR Code Pix</span>
              <span v-else>Gerar boleto</span>
            </button>
          </div>
        </div>

        <!-- Step: Cartão Form -->
        <div v-else-if="step === 'cartao-form'">
          <p class="text-sm text-muted mb-4">
            Preencha os dados do cartão. Os números são tokenizados pelo Asaas e não passam pelo nosso servidor.
          </p>

          <div class="space-y-4 max-h-[50vh] overflow-y-auto pr-1">
            <div>
              <label for="card-document" class="block text-sm font-medium text-text dark:text-white mb-1">
                CPF ou CNPJ do pagador
              </label>
              <input
                id="card-document"
                v-model="document"
                type="text"
                placeholder="000.000.000-00"
                maxlength="18"
                :disabled="billing.isSubscribing.value"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50"
                :class="documentError ? 'border-rose-500' : ''"
                @input="document = maskCpfCnpj(document)"
              />
              <p v-if="documentError" class="text-xs text-rose-600 dark:text-rose-400 mt-1">
                {{ documentError }}
              </p>
            </div>

            <div>
              <label for="card-holder-name" class="block text-sm font-medium text-text dark:text-white mb-1">
                Nome no cartão
              </label>
              <input
                id="card-holder-name"
                v-model="creditCard.holder_name"
                type="text"
                placeholder="Como está no cartão"
                maxlength="100"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              />
            </div>

            <div>
              <label for="card-number" class="block text-sm font-medium text-text dark:text-white mb-1">
                Número do cartão
              </label>
              <input
                id="card-number"
                v-model="creditCard.number"
                type="text"
                placeholder="0000 0000 0000 0000"
                maxlength="19"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              />
            </div>

            <div class="grid grid-cols-3 gap-3">
              <div>
                <label for="card-expiry-month" class="block text-sm font-medium text-text dark:text-white mb-1">
                  Mês
                </label>
                <input
                  id="card-expiry-month"
                  v-model="creditCard.expiry_month"
                  type="text"
                  placeholder="MM"
                  maxlength="2"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
              </div>
              <div>
                <label for="card-expiry-year" class="block text-sm font-medium text-text dark:text-white mb-1">
                  Ano
                </label>
                <input
                  id="card-expiry-year"
                  v-model="creditCard.expiry_year"
                  type="text"
                  placeholder="AAAA"
                  maxlength="4"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
              </div>
              <div>
                <label for="card-ccv" class="block text-sm font-medium text-text dark:text-white mb-1">
                  CVV
                </label>
                <input
                  id="card-ccv"
                  v-model="creditCard.ccv"
                  type="text"
                  placeholder="123"
                  maxlength="4"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
              </div>
            </div>

            <hr class="border-border">

            <div>
              <label for="holder-name" class="block text-sm font-medium text-text dark:text-white mb-1">
                Nome completo do titular
              </label>
              <input
                id="holder-name"
                v-model="cardHolder.name"
                type="text"
                maxlength="100"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
              />
            </div>

            <div>
              <label for="holder-cpf-cnpj" class="block text-sm font-medium text-text dark:text-white mb-1">
                CPF ou CNPJ do titular
              </label>
              <input
                id="holder-cpf-cnpj"
                v-model="cardHolder.cpf_cnpj"
                type="text"
                placeholder="000.000.000-00"
                maxlength="18"
                class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                @input="cardHolder.cpf_cnpj = maskCpfCnpj(cardHolder.cpf_cnpj)"
              />
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="holder-postal-code" class="block text-sm font-medium text-text dark:text-white mb-1">
                  CEP
                </label>
                <input
                  id="holder-postal-code"
                  v-model="cardHolder.postal_code"
                  type="text"
                  placeholder="00000-000"
                  maxlength="9"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                  @input="cardHolder.postal_code = maskCustom(cardHolder.postal_code, '99999-999')"
                />
              </div>
              <div>
                <label for="holder-address-number" class="block text-sm font-medium text-text dark:text-white mb-1">
                  Número
                </label>
                <input
                  id="holder-address-number"
                  v-model="cardHolder.address_number"
                  type="text"
                  maxlength="20"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
              </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div>
                <label for="holder-phone" class="block text-sm font-medium text-text dark:text-white mb-1">
                  Telefone
                </label>
                <input
                  id="holder-phone"
                  v-model="cardHolder.phone"
                  type="text"
                  placeholder="(00) 00000-0000"
                  maxlength="15"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                  @input="cardHolder.phone = maskPhone(cardHolder.phone)"
                />
              </div>
              <div>
                <label for="holder-email" class="block text-sm font-medium text-text dark:text-white mb-1">
                  E-mail
                </label>
                <input
                  id="holder-email"
                  v-model="cardHolder.email"
                  type="email"
                  maxlength="100"
                  class="flex h-10 w-full rounded-md border border-border bg-background px-3 py-2 text-sm ring-offset-background placeholder:text-muted focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-ring focus-visible:ring-offset-2"
                />
              </div>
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
              :disabled="billing.isSubscribing.value"
              @click="submitCartao"
              class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {{ billing.isSubscribing.value ? 'Processando...' : 'Confirmar pagamento' }}
            </button>
          </div>
        </div>

        <!-- Step: Polling (waiting for authorization) -->
        <div v-else-if="step === 'polling' && authorization?.method === 'pix_automatico'">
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

        <!-- Step: Boleto Result -->
        <div v-else-if="step === 'boleto-result' && authorization?.method === 'boleto'">
          <div class="flex flex-col items-center gap-4">
            <div class="w-16 h-16 rounded-full bg-amber-100 dark:bg-amber-900/30 flex items-center justify-center">
              <PhReceipt class="w-8 h-8 text-amber-600 dark:text-amber-400" weight="bold" />
            </div>

            <p class="text-sm text-text dark:text-white text-center font-medium">
              Boleto gerado com sucesso
            </p>

            <p v-if="authorization.due_date" class="text-xs text-muted text-center">
              Vencimento: <strong class="text-text dark:text-white">{{ authorization.due_date }}</strong>
            </p>

            <div class="w-full space-y-2">
              <button
                type="button"
                :disabled="!authorization.boleto_url"
                @click="openBoleto"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50"
              >
                <PhReceipt class="w-4 h-4" />
                Abrir boleto
              </button>

              <button
                type="button"
                :disabled="!authorization.boleto_barcode"
                @click="copyPayload"
                class="w-full inline-flex items-center justify-center gap-2 px-4 py-2 text-sm border border-border rounded-xl hover:bg-zinc-50 dark:hover:bg-zinc-800 transition-colors"
              >
                <PhCopy class="w-4 h-4" />
                {{ copied ? 'Copiado!' : 'Copiar código de barras' }}
              </button>
            </div>

            <p class="text-xs text-muted text-center">
              A assinatura será ativada automaticamente após a compensação do boleto.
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
