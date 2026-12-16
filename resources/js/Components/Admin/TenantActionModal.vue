<script setup lang="ts">
import { ref, computed, watch } from 'vue';
import Button from '@/components/ui/Button.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';

type ActionKind = 'suspend' | 'reactivate' | 'change-plan' | 'change-status' | 'extend-trial';

const props = defineProps<{
  show: boolean;
  action: ActionKind | null;
  tenantName: string;
  availablePlans: Array<{ id: number; name: string; slug: string; price_cents: number }>;
  loading?: boolean;
  fieldErrors?: Record<string, string[]>;
  errorMessage?: string | null;
}>();

const emit = defineEmits<{
  confirm: [payload: { plan_id?: number; status?: string; days?: number; reason: string }];
  cancel: [];
}>();

const show = defineModel<boolean>('show', { required: true });

const dialogRef = ref<HTMLElement | null>(null);
useFocusTrap(show, dialogRef, () => handleCancel());

const planId = ref<number | null>(null);
const status = ref<'active' | 'trial' | 'suspended'>('active');
const days = ref<number>(7);
const reason = ref<string>('');

const reasonError = computed<string | null>(() => {
  if (props.fieldErrors?.reason?.length) {
    return props.fieldErrors.reason[0];
  }
  if (reason.value.trim().length === 0) {
    return null;
  }
  if (reason.value.trim().length < 5) {
    return 'A razão deve ter no mínimo 5 caracteres.';
  }
  if (reason.value.length > 250) {
    return 'A razão deve ter no máximo 250 caracteres.';
  }
  return null;
});

const planIdError = computed<string | null>(() => {
  if (props.fieldErrors?.plan_id?.length) {
    return props.fieldErrors.plan_id[0];
  }
  if (props.action === 'change-plan' && planId.value === null) {
    return 'Selecione um plano.';
  }
  return null;
});

const statusError = computed<string | null>(() => {
  if (props.fieldErrors?.status?.length) {
    return returnFirstError(props.fieldErrors.status);
  }
  return null;
});

const daysError = computed<string | null>(() => {
  if (props.fieldErrors?.days?.length) {
    return returnFirstError(props.fieldErrors.days);
  }
  if (props.action === 'extend-trial' && (!Number.isInteger(days.value) || days.value < 1 || days.value > 365)) {
    return 'Informe um valor entre 1 e 365 dias.';
  }
  return null;
});

function returnFirstError(errs: string[]): string {
  return errs[0] ?? '';
}

const title = computed(() => {
  switch (props.action) {
    case 'suspend': return 'Suspender tenant';
    case 'reactivate': return 'Reativar tenant';
    case 'change-plan': return 'Alterar plano';
    case 'change-status': return 'Alterar status';
    case 'extend-trial': return 'Estender trial';
    default: return '';
  }
});

const description = computed(() => {
  if (!props.action) return '';
  switch (props.action) {
    case 'suspend':
      return `Esta ação suspende ${props.tenantName}. O acesso será bloqueado.`;
    case 'reactivate':
      return `Esta ação reativa ${props.tenantName}.`;
    case 'change-plan':
      return `Selecione o novo plano para ${props.tenantName}.`;
    case 'change-status':
      return `Selecione o novo status para ${props.tenantName}.`;
    case 'extend-trial':
      return `Informe quantos dias adicionar ao trial de ${props.tenantName}. Trials vencidos recebem o prazo a partir de hoje.`;
    default:
      return '';
  }
});

const requiresReason = computed(() => {
  return props.action === 'suspend'
    || props.action === 'reactivate'
    || props.action === 'change-plan'
    || props.action === 'change-status'
    || props.action === 'extend-trial';
});

const isValid = computed(() => {
  if (requiresReason.value && (reason.value.trim().length < 5 || reason.value.length > 250)) {
    return false;
  }
  if (props.action === 'change-plan' && planId.value === null) return false;
  if (props.action === 'extend-trial' && (!Number.isInteger(days.value) || days.value < 1 || days.value > 365)) return false;
  return true;
});

watch(show, (open) => {
  if (open) {
    if (planId.value === null && props.availablePlans.length > 0) {
      planId.value = props.availablePlans[0].id;
    }
  } else {
    reason.value = '';
  }
});

function handleConfirm() {
  if (!isValid.value || !props.action || props.loading) return;

  const payload: { plan_id?: number; status?: string; days?: number; reason: string } = {
    reason: reason.value.trim(),
  };
  if (props.action === 'change-plan' && planId.value !== null) {
    payload.plan_id = planId.value;
  }
  if (props.action === 'change-status') {
    payload.status = status.value;
  }
  if (props.action === 'extend-trial') {
    payload.days = days.value;
  }

  emit('confirm', payload);
}

function handleCancel() {
  if (props.loading) return;
  emit('cancel');
  show.value = false;
}
</script>

<template>
  <Teleport to="body">
    <div v-if="show" class="fixed inset-0 z-50 flex items-center justify-center">
      <div class="fixed inset-0 bg-black/50" @click="handleCancel" />
      <div
        ref="dialogRef"
        role="dialog"
        aria-modal="true"
        :aria-labelledby="`tenant-action-title`"
        :aria-describedby="`tenant-action-description`"
        tabindex="-1"
        class="relative z-50 w-full max-w-md bg-white dark:bg-zinc-900 rounded-2xl shadow-2xl p-6 mx-4 outline-none"
      >
        <h3 id="tenant-action-title" class="text-lg font-semibold text-text dark:text-white mb-2">{{ title }}</h3>
        <p id="tenant-action-description" class="text-muted text-sm mb-4">{{ description }}</p>

        <p v-if="errorMessage" role="alert" class="text-sm text-red-600 dark:text-red-400 mb-4">{{ errorMessage }}</p>

        <div v-if="action === 'change-plan'" class="mb-4">
          <label class="block text-sm font-medium text-muted mb-1">Plano</label>
          <select
            v-model="planId"
            class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          >
            <option :value="null" disabled>Selecione um plano…</option>
            <option v-for="p in availablePlans" :key="p.id" :value="p.id">
              {{ p.name }} — R$ {{ (p.price_cents / 100).toFixed(2) }}
            </option>
          </select>
          <p v-if="planIdError" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ planIdError }}</p>
        </div>

        <div v-else-if="action === 'change-status'" class="mb-4">
          <label class="block text-sm font-medium text-muted mb-1">Status</label>
          <select
            v-model="status"
            class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          >
            <option value="active">active</option>
            <option value="trial">trial</option>
            <option value="suspended">suspended</option>
          </select>
          <p v-if="statusError" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ statusError }}</p>
        </div>

        <div v-else-if="action === 'extend-trial'" class="mb-4">
          <label class="block text-sm font-medium text-muted mb-1">Dias a adicionar (1–365)</label>
          <input
            v-model.number="days"
            type="number"
            min="1"
            max="365"
            step="1"
            class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          />
          <p v-if="daysError" class="text-xs text-red-600 dark:text-red-400 mt-1">{{ daysError }}</p>
        </div>

        <div v-if="requiresReason" class="mb-4">
          <label class="block text-sm font-medium text-muted mb-1">
            Razão
            <span class="text-xs text-muted">(obrigatório, 5–250 caracteres)</span>
          </label>
          <textarea
            v-model="reason"
            rows="3"
            maxlength="250"
            placeholder="Descreva o motivo desta ação…"
            class="w-full px-4 py-2 rounded-xl border border-border bg-white dark:bg-zinc-900 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30 dark:text-white"
          />
          <div class="flex items-center justify-between mt-1">
            <p v-if="reasonError" class="text-xs text-red-600 dark:text-red-400">{{ reasonError }}</p>
            <p v-else class="text-xs text-muted">A razão será registrada no log de auditoria.</p>
            <p class="text-xs text-muted">{{ reason.length }}/250</p>
          </div>
        </div>

        <div class="flex justify-end gap-3 mt-6">
          <Button variant="outline" :disabled="loading" @click="handleCancel">
            Cancelar
          </Button>
          <Button
            :variant="action === 'reactivate' ? 'default' : 'destructive'"
            :disabled="loading || !isValid"
            @click="handleConfirm"
          >
            {{ loading ? 'Processando…' : 'Confirmar' }}
          </Button>
        </div>
      </div>
    </div>
  </Teleport>
</template>
