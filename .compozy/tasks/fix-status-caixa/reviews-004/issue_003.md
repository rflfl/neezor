---
provider: manual
pr:
round: 4
round_created_at: 2026-06-05T18:05:09Z
status: resolved
file: resources/js/composables/useApi.ts
line: 43
severity: low
author: claude-code
provider_ref:
---

# Issue 003: useApi composable: put accepts config but post/patch/delete do not

## Review Comment

The round-3 fix to `CashRegisterStaleCleanupBanner.vue` (lines 88-98) passes
a third argument (`{ signal: controller.signal }`) to `api.put(...)` for
request cancellation. The `useApi` composable was updated to support
this:

```ts
async function put<T = any>(url: string, data?: any, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await window.axios.put(url, data, config);
      return response.data;
    } catch (e: any) { ... }
}
```

But the sibling methods still do not accept a `config` argument:

```ts
async function post<T = any>(url: string, data?: any): Promise<T> { ... }
async function patch<T = any>(url: string, data?: any): Promise<T> { ... }
async function del<T = any>(url: string): Promise<T> { ... }
```

The inconsistency means a future page that needs to cancel a POST (e.g.,
the `DailyEntries.vue` save flow when the user navigates away mid-submit)
would have to either patch the composable locally or accept the hang.
The fix is uniform: all four mutating methods should accept the same
`config?: any` third argument and pass it to axios.

The cleanest patch is one per method:

```ts
async function post<T = any>(url: string, data?: any, config?: any): Promise<T> {
    loading.value = true;
    error.value = null;
    try {
      const response = await window.axios.post(url, data, config);
      return response.data;
    } catch (e: any) {
      error.value = e;
      throw e;
    } finally {
      loading.value = false;
    }
}
```

`axios.post`, `axios.patch`, and `axios.delete` all accept the same
`AxiosRequestConfig` shape as `axios.put`, so the patch is mechanical.

This is a low-severity consistency issue, but it pays off the first time
a page needs cancellation and the developer doesn't have to thread a
special case through the composable.

## Triage

- Decision: `VALID`
- Root cause: `post`, `patch`, and `del` method signatures in `useApi.ts` lacked the optional `config?: any` parameter that `put` already had, making the API inconsistent and preventing future use of request cancellation (e.g., AbortController signal) with those methods.
- Fix: Added `config?: any` as the last parameter to `post(url, data?, config?)`, `patch(url, data?, config?)`, and `del(url, config?)` (axios.delete uses `(url, config)` — no data argument). Each method passes it through to the corresponding `window.axios` call.
- Verification: `npm run build` completes without errors; `php artisan test` passes 400/400 with 0 failures.
