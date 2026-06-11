---
provider: manual
pr:
round: 1
round_created_at: 2026-06-11T02:43:57Z
status: resolved
file: resources/js/Pages/DailyEntries.vue
line: 53
severity: low
author: claude-code
provider_ref:
---

# Issue 004: humanMessage() falls back to axios internals via e?.message

## Review Comment

`humanMessage(e)` in `DailyEntries.vue` (lines 53-58) prefers `e.response.data.message`, then falls back to `e?.message`. For an axios error, `e.message` is a developer-oriented string such as:

- `"Request failed with status code 500"`
- `"Network Error"`
- `"timeout of 30000ms exceeded"`

These are surfaced to the user with a "detalhes: " prefix, which implies the text is meaningful to them. The end user cannot act on "Request failed with status code 500" — it is technical noise that the helper was designed (per the TechSpec risk note) to filter out.

For validation 422 responses Laravel returns `{ message: "The given data was invalid.", errors: {...} }`, so the first branch is correct there. The fallback branch is what leaks.

**Fix:** keep the helper bounded to either the server's controlled message or a clean generic copy. Drop the `e?.message` fallback or replace it with a user-safe phrase:

```ts
function humanMessage(e: any): string {
  const detail = e?.response?.data?.message;
  return detail
    ? `Não foi possível carregar os lançamentos (detalhes: ${detail}).`
    : 'Não foi possível carregar os lançamentos.';
}
```

If the server-side message is ever an array (it is not for Laravel's `ValidationException` in this format, but defensively), coerce it to a string with `String(detail)` to avoid a `[object Object]` render.

## Triage

- Decision: `VALID`
- Root cause: `e?.message` fallback leaks axios-internal developer strings (e.g. "Request failed with status code 500", "Network Error") to end users via the "detalhes:" prefix. For 422 validation errors, the first branch catches `e.response.data.message` correctly, but for other errors (500, network, timeout), the fallback surfaces non-actionable technical noise.
- Fix approach: Remove the `e?.message` fallback, keep only the server's controlled message from `e.response.data.message`. When absent, use a clean generic phrase without technical details.
- Pre-existing test failure noted: `DailyEntryApiTest::test_lancamentos_page_lists_entries_for_selected_date` fails with "Failed asserting that actual size 0 matches expected size 3". This is in `tests/Feature/Api/DailyEntryApiTest.php` (uncommitted from prior task), unrelated to this fix.
- Verification: PHP test suite shows 559 passed, 14 failed (13 pre-existing + 1 unrelated pre-existing test). No regression from this frontend-only change.
