---
provider: manual
pr:
round: 2
round_created_at: 2026-06-09T15:30:00Z
status: open
file: resources/js/Components/Admin/ImpersonationModal.vue
line: 40
severity: critical
author: claude-code
provider_ref:
---

# Issue 001: CSRF token reads from `window.csrfToken` which is never set

## Review Comment

`ImpersonationModal.vue` at line 40 uses raw `fetch()` and sends the CSRF token via:

```ts
headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': (window as any).csrfToken },
```

However, **nothing in the application sets `window.csrfToken`**. Laravel stores the CSRF token in `<meta name="csrf-token">` in the document head, and Axios (configured by `bootstrap.js`) reads it automatically. But `ImpersonationModal.vue` bypasses Axios with native `fetch()`, so `(window as any).csrfToken` is `undefined`.

The result: every impersonation link generation request will send `X-CSRF-TOKEN: undefined`, which does not match the server-side session token, causing a **419 CSRF token mismatch** error in production.

Note that the app already has a correct pattern — `useApi.js` (`resources/js/composables/useApi.js:14`) reads from `document.head.querySelector('meta[name="csrf-token"]')?.content`. The modal should either:
1. Read from the meta tag directly instead of `window.csrfToken`, or
2. Use the Inertia `router` (already imported) for the request, or
3. Use `window.axios` like the rest of the app.

## Triage

- Decision: `VALID`
- Root cause: `ImpersonationModal.vue` relies on `window.csrfToken` which is never populated anywhere in the Laravel/Jetstream frontend pipeline. Laravel only writes the token into `<meta name="csrf-token">`.
- Fix approach: Replace `(window as any).csrfToken` with a meta-tag read, or delegate the request to `window.axios` so CSRF is handled automatically.
- Files affected:
  - `resources/js/Components/Admin/ImpersonationModal.vue:40`
