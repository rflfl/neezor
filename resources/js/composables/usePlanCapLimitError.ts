import { ref, type Ref } from 'vue';

export interface PlanCapLimitErrorApiError {
  response?: {
    data?: {
      error?: string;
      message?: string;
    };
  };
}

export function usePlanCapLimitError() {
  const capLimitError: Ref<string | null> = ref(null);

  function reset(): void {
    capLimitError.value = null;
  }

  function handleApiError(e: unknown): boolean {
    const apiError = e as PlanCapLimitErrorApiError;
    if (apiError?.response?.data?.error === 'plan_limit_exceeded') {
      capLimitError.value = apiError.response.data.message ?? '';
      return true;
    }
    return false;
  }

  return { capLimitError, reset, handleApiError };
}
