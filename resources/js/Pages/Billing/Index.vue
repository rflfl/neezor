<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import { PhCreditCard, PhCrown, PhArrowsClockwise, PhCaretRight, PhReceipt, PhWallet } from '@phosphor-icons/vue';
import AppLayout from '@/Layouts/AppLayout.vue';
import UsageBar from '@/Components/Billing/UsageBar.vue';
import TrialCountdownBanner from '@/Components/Billing/TrialCountdownBanner.vue';
import CancellationScheduledBanner from '@/Components/Billing/CancellationScheduledBanner.vue';
import PlanChangeModal from '@/Components/Billing/PlanChangeModal.vue';
import SubscribeModal from '@/Components/Billing/SubscribeModal.vue';
import { useBilling } from '@/composables/useBilling';
import { formatBRL, formatDateBR } from '@/lib/format';
import { subscriptionActionLabel } from '@/lib/billingHistory';

const billing = useBilling();

const snapshot = billing.snapshot;
const loading = billing.loading;
const error = billing.error;
const flash = billing.flash;
const flashKind = billing.flashKind;
const canChange = billing.canChange;
const isChanging = billing.isChanging;
const isScheduling = billing.isScheduling;
const isReversing = billing.isReversing;

const showChangeModal = ref(false);
const showScheduleModal = ref(false);
const showReverseConfirm = ref(false);
const showSubscribeModal = ref(false);

const plans = computed(() => snapshot.value?.plans ?? []);

const subscription = computed(() => snapshot.value?.subscription ?? null);
const usage = computed(() => snapshot.value?.usage ?? { customers: 0, professionals: 0, users: 0, services: 0 });
const caps = computed(() => snapshot.value?.caps ?? { customers: null, professionals: null, users: null, services: null });
const history = computed(() => snapshot.value?.history ?? []);

const statusLabel = computed<string>(() => {
  const s = subscription.value?.status;
  if (s === 'trialing') return 'Em trial';
  if (s === 'active') return 'Ativa';
  if (s === 'past_due') return 'Pagamento pendente';
  if (s === 'canceled') return 'Cancelada';
  if (s === 'suspended') return 'Suspensa';
  return s ?? '—';
});

const statusClass = computed<string>(() => {
  const s = subscription.value?.status;
  if (s === 'active') return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300';
  if (s === 'trialing') return 'bg-violet-100 text-violet-700 dark:bg-violet-900/30 dark:text-violet-300';
  if (s === 'canceled' || s === 'suspended') return 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-300';
  return 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300';
});

const trialEndsAt = computed<string | null>(() => {
  if (subscription.value?.status !== 'trialing') return null;
  return subscription.value.trial_ends_at ?? null;
});

const cancellationDeadline = computed<string | null>(() => {
  if (!subscription.value?.cancel_at_period_end) return null;
  return subscription.value.cancel_scheduled_at ?? subscription.value.current_period_end ?? null;
});

const scheduledPlan = computed(() => subscription.value?.scheduled_plan ?? null);
const scheduledPlanStartsAt = computed(() => subscription.value?.scheduled_plan_starts_at ?? null);

const needsAsaasSetup = computed(() => {
  const pm = snapshot.value?.payment_method;
  if (!pm) return false;
  if (pm.provider === 'manual') return true;
  if (pm.provider === 'asaas' && (pm.status === 'none' || pm.status === 'awaiting_authorization')) return true;
  return false;
});

function openChangeModal() {
  if (!canChange.value) return;
  showChangeModal.value = true;
  billing.clearFlash();
}

function closeChangeModal() {
  showChangeModal.value = false;
}

function openSubscribeModal() {
  showSubscribeModal.value = true;
  billing.clearFlash();
}

function closeSubscribeModal() {
  showSubscribeModal.value = false;
}

async function onSubscribed() {
  await billing.refresh();
}

async function onConfirmPlan(planId: number) {
  try {
    await billing.changePlan(planId);
    showChangeModal.value = false;
  } catch {
    // flash already set in composable
  }
}

function openScheduleModal() {
  if (!canChange.value) return;
  showScheduleModal.value = true;
}

function closeScheduleModal() {
  showScheduleModal.value = false;
}

async function confirmSchedule() {
  try {
    await billing.scheduleCancel();
    showScheduleModal.value = false;
  } catch {
    // flash already set
  }
}

function openReverseConfirm() {
  showReverseConfirm.value = true;
}

function closeReverseConfirm() {
  showReverseConfirm.value = false;
}

async function confirmReverse() {
  try {
    await billing.cancelScheduledCancel();
    showReverseConfirm.value = false;
  } catch {
    // flash already set
  }
}

onMounted(async () => {
  try {
    await billing.loadSnapshot();
  } catch (e) {
    console.error('Erro ao carregar portal de cobrança:', e);
  }
});
</script>

<template>
  <AppLayout title="Cobrança">
    <Head title="Cobrança" />

    <div class="max-w-5xl mx-auto space-y-6">
      <header class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-primary/10 flex items-center justify-center">
          <PhCreditCard class="w-5 h-5 text-primary" weight="fill" />
        </div>
        <div class="flex-1 min-w-0">
          <h1 class="text-2xl font-bold text-text dark:text-white">Cobrança</h1>
          <p class="text-sm text-muted">Gerencie seu plano, uso e histórico de assinatura.</p>
        </div>
        <button
          v-if="!loading"
          type="button"
          class="inline-flex items-center gap-1.5 text-sm text-muted hover:text-text dark:hover:text-white"
          @click="billing.refresh()"
        >
          <PhArrowsClockwise class="w-4 h-4" />
          Atualizar
        </button>
      </header>

      <div
        v-if="flash"
        :class="[
          'rounded-xl p-4 text-sm border flex items-center gap-2',
          flashKind === 'success'
            ? 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-900/20 dark:border-emerald-800 dark:text-emerald-200'
            : 'bg-rose-50 border-rose-200 text-rose-800 dark:bg-rose-900/20 dark:border-rose-800 dark:text-rose-200',
        ]"
        role="status"
      >
        {{ flash }}
      </div>

      <CancellationScheduledBanner
        v-if="cancellationDeadline"
        :deadline="cancellationDeadline"
        :reversing="isReversing"
        @reverse="openReverseConfirm"
      />

      <TrialCountdownBanner v-if="trialEndsAt" :trial-ends-at="trialEndsAt" />

      <div
        v-if="scheduledPlan && scheduledPlanStartsAt"
        class="rounded-xl p-4 text-sm border flex items-center gap-2 bg-violet-50 border-violet-200 text-violet-800 dark:bg-violet-900/20 dark:border-violet-800 dark:text-violet-200"
        role="status"
      >
        <PhArrowsClockwise class="w-4 h-4 flex-shrink-0" weight="bold" />
        <span>
          Plano <strong>{{ scheduledPlan.name }}</strong> será ativado em
          <strong>{{ formatDateBR(scheduledPlanStartsAt) }}</strong>.
        </span>
      </div>

      <section class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm">
        <div class="p-6 border-b border-border/50 flex items-center justify-between gap-3">
          <div class="flex items-center gap-2">
            <PhCrown class="w-5 h-5 text-primary" weight="fill" />
            <h2 class="text-lg font-semibold text-text dark:text-white">Plano atual</h2>
          </div>
          <span v-if="subscription" :class="['inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium', statusClass]">
            {{ statusLabel }}
          </span>
        </div>

        <div class="p-6">
          <div v-if="loading && !subscription" class="space-y-2">
            <div class="h-6 w-1/2 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse" />
            <div class="h-4 w-1/3 rounded bg-zinc-200 dark:bg-zinc-800 animate-pulse" />
          </div>

          <div v-else-if="error" class="text-sm text-rose-700 dark:text-rose-300">
            Não foi possível carregar os dados de cobrança. Tente novamente.
          </div>

          <div v-else-if="subscription" class="space-y-4">
            <div class="flex flex-wrap items-baseline gap-3">
              <span class="text-2xl font-bold text-text dark:text-white">
                {{ subscription.plan?.name ?? '—' }}
              </span>
              <span v-if="subscription.plan" class="text-base text-muted">
                {{ formatBRL(subscription.plan.price_cents / 100) }} /mês
              </span>
            </div>
            <p v-if="subscription.current_period_end" class="text-sm text-muted">
              Próxima renovação: <strong class="text-text dark:text-white">{{ formatDateBR(subscription.current_period_end) }}</strong>
            </p>

            <div v-if="!canChange && subscription.plan" class="text-sm text-muted rounded-xl bg-zinc-50 dark:bg-zinc-800/50 border border-border/50 p-3">
              Apenas o administrador pode mudar o plano. Fale com o dono do salão.
            </div>

            <div v-if="canChange" class="flex flex-wrap gap-3 pt-2">
              <button
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 bg-primary text-white rounded-xl hover:bg-primary/90 transition-colors disabled:opacity-50"
                :disabled="isChanging || loading"
                @click="openChangeModal"
              >
                <PhCaretRight class="w-4 h-4" weight="bold" />
                Mudar plano
              </button>
              <button
                v-if="needsAsaasSetup"
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 bg-teal-600 text-white rounded-xl hover:bg-teal-700 transition-colors disabled:opacity-50"
                :disabled="loading"
                @click="openSubscribeModal"
              >
                <PhWallet class="w-4 h-4" weight="fill" />
                Ativar cobrança automática
              </button>
              <button
                v-if="!subscription.cancel_at_period_end && subscription.status !== 'canceled' && subscription.status !== 'suspended'"
                type="button"
                class="inline-flex items-center gap-2 px-4 py-2 border border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300 rounded-xl hover:bg-rose-50 dark:hover:bg-rose-900/20 transition-colors disabled:opacity-50"
                :disabled="isScheduling || loading"
                @click="openScheduleModal"
              >
                <PhReceipt class="w-4 h-4" />
                Cancelar assinatura
              </button>
              <span
                v-else-if="subscription.cancel_at_period_end"
                class="inline-flex items-center gap-2 px-4 py-2 text-sm text-muted border border-border/50 rounded-xl"
              >
                <PhReceipt class="w-4 h-4" />
                Cancelamento agendado
              </span>
            </div>
          </div>
        </div>
      </section>

      <section class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm">
        <div class="p-6 border-b border-border/50">
          <h2 class="text-lg font-semibold text-text dark:text-white">Uso e limites</h2>
          <p class="text-sm text-muted">Clientes ilimitados em todos os planos. Acompanhe seu uso atual.</p>
        </div>
        <div class="p-6 space-y-4">
          <UsageBar label="Clientes" :used="usage.customers" :cap="caps.customers" />
          <UsageBar label="Profissionais" :used="usage.professionals" :cap="caps.professionals" />
          <UsageBar label="Usuários" :used="usage.users" :cap="caps.users" />
          <UsageBar label="Serviços" :used="usage.services" :cap="caps.services" />
        </div>
      </section>

      <section class="bg-white dark:bg-zinc-900 rounded-2xl border border-border/50 shadow-sm">
        <div class="p-6 border-b border-border/50">
          <h2 class="text-lg font-semibold text-text dark:text-white">Histórico de mudanças</h2>
          <p class="text-sm text-muted">Os últimos 50 eventos de assinatura.</p>
        </div>
        <div class="p-6">
          <p v-if="!history.length" class="text-sm text-muted">
            Nenhuma mudança registrada ainda.
          </p>
          <ul v-else class="divide-y divide-border/50">
            <li v-for="(entry, idx) in history" :key="idx" class="py-3 first:pt-0 last:pb-0 flex items-start gap-3">
              <div class="flex-shrink-0 w-2 h-2 mt-2 rounded-full bg-primary/60" />
              <div class="flex-1 min-w-0">
                <p class="text-sm text-text dark:text-white">
                  <strong>{{ subscriptionActionLabel(entry.action) }}</strong>
                  <template v-if="entry.from && entry.to">
                    — de <span class="font-medium">{{ entry.from }}</span> para <span class="font-medium">{{ entry.to }}</span>
                  </template>
                </p>
                <p class="text-xs text-muted mt-0.5">
                  <span v-if="entry.at">{{ formatDateBR(entry.at, { withTime: true }) }}</span>
                  <template v-if="entry.by"> · por {{ entry.by }}</template>
                  <template v-if="entry.source"> · {{ entry.source }}</template>
                </p>
              </div>
            </li>
          </ul>
        </div>
      </section>
    </div>

    <PlanChangeModal
      v-if="canChange"
      :open="showChangeModal"
      :plans="plans"
      :snapshot="snapshot"
      :loading="isChanging"
      @close="closeChangeModal"
      @confirm="onConfirmPlan"
    />

    <Teleport to="body">
      <div
        v-if="showScheduleModal"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
      >
        <div class="fixed inset-0 bg-black/50" @click="closeScheduleModal" />
        <div
          class="relative z-50 w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 outline-none"
          role="dialog"
          aria-modal="true"
          aria-labelledby="schedule-modal-title"
          tabindex="-1"
        >
          <h2 id="schedule-modal-title" class="text-lg font-semibold text-text dark:text-white">
            Agendar cancelamento
          </h2>
          <p class="mt-3 text-sm text-text dark:text-zinc-200">
            Sua assinatura continuará ativa até
            <strong>{{ subscription?.current_period_end ? formatDateBR(subscription.current_period_end) : 'o fim do ciclo atual' }}</strong>.
            Após essa data, seu acesso será bloqueado. Você pode reverter o cancelamento a qualquer momento antes da data.
          </p>
          <div class="mt-6 flex justify-end gap-3">
            <button
              type="button"
              class="px-4 py-2 text-muted hover:text-text transition-colors"
              :disabled="isScheduling"
              @click="closeScheduleModal"
            >
              Manter assinatura
            </button>
            <button
              type="button"
              class="px-5 py-2 bg-rose-600 text-white rounded-xl hover:bg-rose-700 transition-colors disabled:opacity-50"
              :disabled="isScheduling"
              @click="confirmSchedule"
            >
              {{ isScheduling ? 'Agendando...' : 'Agendar cancelamento' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <Teleport to="body">
      <div
        v-if="showReverseConfirm"
        class="fixed inset-0 z-50 flex items-center justify-center p-4"
      >
        <div class="fixed inset-0 bg-black/50" @click="closeReverseConfirm" />
        <div
          class="relative z-50 w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 outline-none"
          role="dialog"
          aria-modal="true"
          aria-labelledby="reverse-modal-title"
          tabindex="-1"
        >
          <h2 id="reverse-modal-title" class="text-lg font-semibold text-text dark:text-white">
            Reverter cancelamento
          </h2>
          <p class="mt-3 text-sm text-text dark:text-zinc-200">
            Sua assinatura voltará a ser renovada normalmente. Confirmar?
          </p>
          <div class="mt-6 flex justify-end gap-3">
            <button
              type="button"
              class="px-4 py-2 text-muted hover:text-text transition-colors"
              :disabled="isReversing"
              @click="closeReverseConfirm"
            >
              Voltar
            </button>
            <button
              type="button"
              class="px-5 py-2 bg-emerald-600 text-white rounded-xl hover:bg-emerald-700 transition-colors disabled:opacity-50"
              :disabled="isReversing"
              @click="confirmReverse"
            >
              {{ isReversing ? 'Revertendo...' : 'Confirmar' }}
            </button>
          </div>
        </div>
      </div>
    </Teleport>

    <SubscribeModal
      :open="showSubscribeModal"
      :snapshot="snapshot"
      @close="closeSubscribeModal"
      @subscribed="onSubscribed"
    />
  </AppLayout>
</template>
