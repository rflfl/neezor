<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { PhCheck, PhCrown, PhSparkle, PhWarningCircle, PhX } from '@phosphor-icons/vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { formatBRL, formatDateBR } from '@/lib/format';
import type { BillingSnapshot } from '@/composables/types/billing';

export interface PlanChoice {
  id: number;
  slug: string;
  name: string;
  price_cents: number;
  currency: string;
  description: string | null;
  features: {
    max_customers: number | null;
    max_professionals: number | null;
    max_users: number | null;
    max_services: number | null;
  } | null;
}

const props = defineProps<{
  open: boolean;
  plans: PlanChoice[];
  snapshot: BillingSnapshot | null;
  loading: boolean;
}>();

const emit = defineEmits<{
  close: [];
  confirm: [planId: number];
}>();

const dialogRef = ref<HTMLElement | null>(null);
const openComputed = computed(() => props.open);
useFocusTrap(openComputed, dialogRef, () => emit('close'));

const step = ref<'choose' | 'confirm'>('choose');
const selectedPlanId = ref<number | null>(null);
const confirming = ref(false);

const currentPlanSlug = computed<string | null>(
  () => props.snapshot?.subscription?.plan?.slug ?? null,
);

const currentPlan = computed<PlanChoice | null>(
  () => props.plans.find((p) => p.slug === currentPlanSlug.value) ?? null,
);

const selectedPlan = computed<PlanChoice | null>(
  () => props.plans.find((p) => p.id === selectedPlanId.value) ?? null,
);

const isCurrentSelected = computed<boolean>(
  () => selectedPlan.value?.slug === currentPlanSlug.value,
);

const capWarnings = computed<string[]>(() => {
  if (!selectedPlan.value || !props.snapshot) return [];
  const features = selectedPlan.value.features ?? null;
  if (!features) return [];

  const usage = props.snapshot.usage;
  const warnings: string[] = [];
  const labels: Record<string, string> = {
    customers: 'clientes',
    professionals: 'profissionais',
    users: 'usuários',
    services: 'serviços',
  };

  (['customers', 'professionals', 'users', 'services'] as const).forEach((key) => {
    const cap = features[`max_${key}` as keyof typeof features] as number | null | undefined;
    if (cap === null || cap === undefined || cap === 0) return;
    if (usage[key] > cap) {
      warnings.push(`${usage[key]} ${labels[key]} (plano permite ${cap})`);
    }
  });

  return warnings;
});

const planBadgeClass = (slug: string): string => {
  const map: Record<string, string> = {
    basic: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
    pro: 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-400',
    enterprise: 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
  };
  return map[slug] ?? 'bg-zinc-100 text-zinc-700';
};

const formatCap = (cap: number | null | undefined): string => {
  if (cap === null || cap === undefined || cap === 0) return 'Ilimitado';
  return cap.toLocaleString('pt-BR');
};

function selectPlan(plan: PlanChoice) {
  if (plan.slug === currentPlanSlug.value) return;
  selectedPlanId.value = plan.id;
}

function proceedToConfirm() {
  if (!selectedPlanId.value) return;
  step.value = 'confirm';
}

function backToChoose() {
  step.value = 'choose';
}

async function handleConfirm() {
  if (!selectedPlanId.value || confirming.value) return;
  confirming.value = true;
  try {
    emit('confirm', selectedPlanId.value);
    reset();
  } finally {
    confirming.value = false;
  }
}

function reset() {
  step.value = 'choose';
  selectedPlanId.value = null;
  confirming.value = false;
}

function close() {
  reset();
  emit('close');
}

watch(
  () => props.open,
  (open) => {
    if (open) reset();
  },
);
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
        :aria-labelledby="step === 'choose' ? 'plan-modal-title' : 'plan-modal-confirm-title'"
        tabindex="-1"
        class="relative z-50 w-full max-w-5xl bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 max-h-[90vh] overflow-y-auto outline-none"
      >
        <div class="flex items-center justify-between mb-4">
          <h2
            :id="step === 'choose' ? 'plan-modal-title' : 'plan-modal-confirm-title'"
            class="text-xl font-bold text-text dark:text-white"
          >
            <span v-if="step === 'choose'">Escolher plano</span>
            <span v-else>Confirmar mudança</span>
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

        <div v-if="step === 'choose'">
          <p class="text-sm text-muted mb-6">
            Compare os planos e escolha a melhor opção para o seu salão.
          </p>

          <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div
              v-for="plan in plans"
              :key="plan.id"
              :class="[
                'relative rounded-2xl border-2 p-5 flex flex-col transition-all',
                plan.slug === currentPlanSlug
                  ? 'border-teal-600 bg-teal-50/50 dark:bg-teal-900/10'
                  : selectedPlanId === plan.id
                  ? 'border-violet-500 bg-violet-50/50 dark:bg-violet-900/10 cursor-pointer'
                  : 'border-border/50 hover:border-border cursor-pointer',
                plan.slug === currentPlanSlug ? 'cursor-default' : '',
              ]"
              role="button"
              :tabindex="plan.slug === currentPlanSlug ? -1 : 0"
              :aria-pressed="selectedPlanId === plan.id"
              :aria-disabled="plan.slug === currentPlanSlug"
              :aria-label="`Selecionar plano ${plan.name}`"
              @click="selectPlan(plan)"
              @keydown.enter.prevent="selectPlan(plan)"
              @keydown.space.prevent="selectPlan(plan)"
            >
              <div
                v-if="plan.slug === 'pro'"
                class="absolute -top-3 left-1/2 -translate-x-1/2 inline-flex items-center gap-1 px-2.5 py-0.5 bg-violet-600 text-white text-xs font-semibold rounded-full"
              >
                <PhSparkle class="w-3 h-3" weight="fill" />
                Recomendado
              </div>

              <div class="flex items-center justify-between mb-2">
                <span
                  :class="['inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium', planBadgeClass(plan.slug)]"
                >
                  {{ plan.name }}
                </span>
                <PhCheck
                  v-if="selectedPlanId === plan.id"
                  class="w-5 h-5 text-violet-600"
                  weight="bold"
                />
              </div>

              <p class="text-2xl font-bold text-text dark:text-white mb-1">
                {{ formatBRL(plan.price_cents / 100) }}
                <span class="text-sm font-normal text-muted">/mês</span>
              </p>

              <p v-if="plan.description" class="text-xs text-muted mb-3 min-h-[2.5rem]">
                {{ plan.description }}
              </p>
              <p v-else class="text-xs text-muted mb-3 min-h-[2.5rem]">&nbsp;</p>

              <ul class="text-sm space-y-1.5 text-text dark:text-zinc-200 flex-1">
                <li class="flex items-center justify-between">
                  <span class="text-muted">Clientes</span>
                  <span class="font-medium">{{ formatCap(plan.features?.max_customers) }}</span>
                </li>
                <li class="flex items-center justify-between">
                  <span class="text-muted">Profissionais</span>
                  <span class="font-medium">{{ formatCap(plan.features?.max_professionals) }}</span>
                </li>
                <li class="flex items-center justify-between">
                  <span class="text-muted">Usuários</span>
                  <span class="font-medium">{{ formatCap(plan.features?.max_users) }}</span>
                </li>
                <li class="flex items-center justify-between">
                  <span class="text-muted">Serviços</span>
                  <span class="font-medium">{{ formatCap(plan.features?.max_services) }}</span>
                </li>
              </ul>

              <p
                v-if="plan.slug === currentPlanSlug"
                class="mt-4 text-xs font-semibold text-teal-700 dark:text-teal-400 inline-flex items-center gap-1"
              >
                <PhCrown class="w-3.5 h-3.5" weight="fill" />
                Plano atual
              </p>
              <p
                v-else-if="currentPlanSlug"
                class="mt-4 text-xs text-muted"
              >
                A partir de hoje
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
              :disabled="!selectedPlanId || isCurrentSelected"
              @click="proceedToConfirm"
              class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              Continuar
            </button>
          </div>
        </div>

        <div v-else-if="step === 'confirm' && selectedPlan">
          <div class="space-y-4">
            <p class="text-sm text-muted">
              Você está prestes a mudar de
              <strong class="text-text dark:text-white">{{ currentPlan?.name ?? '—' }}</strong>
              para
              <strong class="text-text dark:text-white">{{ selectedPlan.name }}</strong>.
            </p>

            <div
              v-if="capWarnings.length"
              class="p-4 rounded-xl bg-amber-50 dark:bg-amber-900/20 border border-amber-200 dark:border-amber-800"
            >
              <div class="flex items-start gap-2">
                <PhWarningCircle
                  class="w-5 h-5 text-amber-600 dark:text-amber-400 flex-shrink-0 mt-0.5"
                  weight="fill"
                />
                <div>
                  <p class="text-sm font-semibold text-amber-800 dark:text-amber-300">
                    Atenção: você excede o limite deste plano
                  </p>
                  <ul class="text-sm text-amber-700 dark:text-amber-200 mt-1 list-disc pl-5 space-y-0.5">
                    <li v-for="msg in capWarnings" :key="msg">{{ msg }}</li>
                  </ul>
                </div>
              </div>
            </div>

            <div
              v-else
              class="p-4 rounded-xl bg-emerald-50 dark:bg-emerald-900/20 border border-emerald-200 dark:border-emerald-800"
            >
              <p class="text-sm text-emerald-800 dark:text-emerald-300">
                Sem impactos nos seus dados atuais. A mudança é imediata.
              </p>
            </div>

            <p class="text-sm text-muted">
              O plano
              <strong class="text-text dark:text-white">{{ selectedPlan.name }}</strong>
              ({{ formatBRL(selectedPlan.price_cents / 100) }} /mês) entrará em vigor ao final do ciclo atual
              <strong v-if="snapshot?.subscription?.current_period_end" class="text-text dark:text-white">
                ({{ formatDateBR(snapshot.subscription.current_period_end) }})
              </strong>.
            </p>
          </div>

          <div class="flex justify-end gap-3 pt-6">
            <button
              type="button"
              @click="backToChoose"
              :disabled="confirming"
              class="px-4 py-2 text-muted hover:text-text transition-colors disabled:opacity-50"
            >
              Voltar
            </button>
            <button
              type="button"
              :disabled="confirming || loading"
              @click="handleConfirm"
              class="px-5 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
              {{ confirming || loading ? 'Confirmando...' : 'Confirmar mudança' }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </Teleport>
</template>
