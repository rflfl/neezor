---
provider: manual
pr:
round: 3
round_created_at: 2026-06-05T17:41:25Z
status: resolved
file: resources/js/Components/CashRegisterStaleCleanupBanner.vue
line: 85
severity: low
author: claude-code
provider_ref:
---

# Issue 004: Bulk close can hang indefinitely without a request timeout

## Review Comment

`resources/js/Components/CashRegisterStaleCleanupBanner.vue:79-113` runs a
sequential `for...of` loop of `await api.put(...)` calls. The catch
block at lines 92-107 resets `isSubmitting` and returns, but it only fires
when the request *errors* (4xx, 5xx, network rejection). If a request
*hangs* (e.g., the server accepts the TCP connection but never responds,
or returns a 200 after a long delay), the `await` never resolves, the
`isSubmitting` flag stays `true`, the modal stays open with both buttons
disabled, and the user is stuck.

The DialogModal at line 148 already prevents the user from closing the
modal during submission (`:closeable="!isSubmitting"`), which is the
correct behavior during normal operation but compounds the problem: the
user cannot dismiss the modal even if they realize the operation is
stuck.

Two complementary mitigations:

1. Add a per-request timeout on the axios call (e.g., 15 seconds). The
   cleanest way in this project is a `signal: AbortController` passed
   through `useApi().put(url, data, { signal: controller.signal })`,
   with `setTimeout(() => controller.abort(), 15_000)` in the loop.

2. Add a global "Cancel" affordance that aborts the in-flight request
   and resets state. The Cancel button already exists (line 172), but
   it only calls `closeModal()` which doesn't abort the request.

A minimal fix:

```js
async function confirmCloseAll() {
  if (!validateReason()) return;
  isSubmitting.value = true;
  apiError.value = '';
  const controller = new AbortController();
  const timeout = setTimeout(() => controller.abort(), 15_000);

  try {
    for (const register of staleRegisters.value) {
      try {
        await api.put(
          `/cash-registers/${register.id}/close-stale`,
          { reason: reason.value.trim() },
          { signal: controller.signal }
        );
        completedCount.value++;
        applyOpenChange({ state: 'closed' });
      } catch (e: any) {
        if (e?.name === 'CanceledError' || e?.code === 'ERR_CANCELED') {
          apiError.value = 'Operação cancelada por timeout.';
        } else if (e?.response?.status === 422) {
          // existing 422 handling
        } else {
          apiError.value = 'Ocorreu um erro ao fechar o caixa. Tente novamente.';
        }
        clearTimeout(timeout);
        isSubmitting.value = false;
        return;
      }
    }
    await fetchStale();
    clearTimeout(timeout);
    isSubmitting.value = false;
    showModal.value = false;
  } finally {
    clearTimeout(timeout);
  }
}
```

This is a low-severity issue today (the server is local and responsive
in practice), but it becomes a UX trap the first time a network blip or
load-related slowdown coincides with the bulk action.

## Triage

- Decision: `valid`
- Notes: confirmCloseAll runs sequential await api.put() calls with zero timeout/cancel safety. If a request hangs, isSubmitting stays true, dialog is not closeable, Cancel button is disabled — user is stuck until browser tab is closed. Fix: AbortController with 15s per-request timeout + Cancel button triggers abort.
