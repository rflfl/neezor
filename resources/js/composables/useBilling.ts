import { computed, ref } from 'vue';
import { useApi } from '@/composables/useApi';
import type { BillingSnapshot } from '@/composables/types/billing';

export interface PixAuthorization {
  id: string;
  qr_code_payload: string;
  qr_code_image: string;
  expires_at: string;
}

export interface UseBillingApi {
  snapshot: ReturnType<typeof ref<BillingSnapshot | null>>;
  loading: ReturnType<typeof ref<boolean>>;
  error: ReturnType<typeof ref<unknown>>;
  canChange: ReturnType<typeof computed<boolean>>;
  isScheduling: ReturnType<typeof ref<boolean>>;
  isChanging: ReturnType<typeof ref<boolean>>;
  isReversing: ReturnType<typeof ref<boolean>>;
  isSubscribing: ReturnType<typeof ref<boolean>>;
  flash: ReturnType<typeof ref<string | null>>;
  flashKind: ReturnType<typeof ref<'success' | 'error'>>;
  loadSnapshot: () => Promise<BillingSnapshot | null>;
  refresh: () => Promise<BillingSnapshot | null>;
  changePlan: (planId: number) => Promise<void>;
  subscribe: (document: string, planId: number, email?: string) => Promise<PixAuthorization>;
  subscribeStatus: () => Promise<string>;
  scheduleCancel: () => Promise<void>;
  cancelScheduledCancel: () => Promise<void>;
  clearFlash: () => void;
}

export function useBilling(): UseBillingApi {
  const api = useApi();

  const snapshot = ref<BillingSnapshot | null>(null);
  const loading = ref(false);
  const error = ref<unknown>(null);
  const isScheduling = ref(false);
  const isChanging = ref(false);
  const isReversing = ref(false);
  const isSubscribing = ref(false);
  const flash = ref<string | null>(null);
  const flashKind = ref<'success' | 'error'>('success');

  const canChange = computed<boolean>(() => snapshot.value?.can_change === true);

  function setFlash(message: string, kind: 'success' | 'error' = 'success'): void {
    flash.value = message;
    flashKind.value = kind;
  }

  function clearFlash(): void {
    flash.value = null;
  }

  async function loadSnapshot(): Promise<BillingSnapshot | null> {
    loading.value = true;
    error.value = null;
    try {
      const data = await api.get<BillingSnapshot>('/billing/snapshot');
      snapshot.value = data;
      return data;
    } catch (e) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
  }

  async function refresh(): Promise<BillingSnapshot | null> {
    return loadSnapshot();
  }

  async function changePlan(planId: number): Promise<void> {
    if (isChanging.value) return;
    isChanging.value = true;
    try {
      await api.post('/billing/change-plan', { plan_id: planId, confirm: true });
      setFlash('Plano alterado com sucesso. A mudança entrará em vigor ao final do ciclo atual.');
      await loadSnapshot();
    } catch (e: any) {
      const message = e?.response?.data?.message ?? 'Não foi possível alterar o plano. Tente novamente.';
      setFlash(message, 'error');
      throw e;
    } finally {
      isChanging.value = false;
    }
  }

  async function scheduleCancel(): Promise<void> {
    if (isScheduling.value) return;
    isScheduling.value = true;
    try {
      await api.post('/billing/schedule-cancel', {});
      setFlash('Cancelamento agendado. Você pode reverter até a data limite.');
      await loadSnapshot();
    } catch (e: any) {
      const message = e?.response?.data?.message ?? 'Não foi possível agendar o cancelamento.';
      setFlash(message, 'error');
      throw e;
    } finally {
      isScheduling.value = false;
    }
  }

  async function cancelScheduledCancel(): Promise<void> {
    if (isReversing.value) return;
    isReversing.value = true;
    try {
      await api.post('/billing/cancel-scheduled-cancel', {});
      setFlash('Cancelamento revertido. Sua assinatura continua ativa.');
      await loadSnapshot();
    } catch (e: any) {
      const message = e?.response?.data?.message ?? 'Não foi possível reverter o cancelamento.';
      setFlash(message, 'error');
      throw e;
    } finally {
      isReversing.value = false;
    }
  }

  async function subscribe(document: string, planId: number, email?: string): Promise<PixAuthorization> {
    if (isSubscribing.value) throw new Error('Already subscribing');
    isSubscribing.value = true;
    try {
      const payload = await api.post<{ authorization: PixAuthorization }>('/billing/subscribe', {
        document,
        plan_id: planId,
        consent: true,
        ...(email ? { email } : {}),
      });
      return payload.authorization;
    } catch (e: any) {
      const message = e?.response?.data?.message ?? 'Não foi possível iniciar a assinatura. Tente novamente.';
      setFlash(message, 'error');
      throw e;
    } finally {
      isSubscribing.value = false;
    }
  }

  async function subscribeStatus(): Promise<string> {
    const data = await api.get<{ status: string; next_poll_in_ms: number }>('/billing/subscribe/status');
    return data.status;
  }

  return {
    snapshot,
    loading,
    error,
    canChange,
    isScheduling,
    isChanging,
    isReversing,
    isSubscribing,
    flash,
    flashKind,
    loadSnapshot,
    refresh,
    changePlan,
    subscribe,
    subscribeStatus,
    scheduleCancel,
    cancelScheduledCancel,
    clearFlash,
  };
}
