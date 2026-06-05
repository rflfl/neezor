import { ref, readonly, type Ref } from 'vue';
import { useApi } from './useApi';
import type { CashRegisterState } from '@/types/cash-register';

const state: Ref<CashRegisterState> = ref({ state: 'closed' });
let initialized = false;

export function useCashRegisterStatus() {
  return { state: readonly(state) };
}

export async function refresh(): Promise<void> {
  const api = useApi();
  state.value = await api.get<CashRegisterState>('/cash-registers/open');
  initialized = true;
}

export function applyOpenChange(newState: CashRegisterState): void {
  state.value = newState;
  initialized = true;
}

export function recordFailure(failedState: CashRegisterState): void {
  state.value = failedState;
  initialized = true;
}

export function isInitialized(): boolean {
  return initialized;
}
