---
provider: manual
pr:
round: 1
round_created_at: 2026-06-17T03:11:57Z
status: resolved
file: resources/js/Pages/Appointments.vue
line: 520
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: seriesRescheduleWarning has a no-op replace and produces "/3" when session_number is null

## Review Comment

In `Appointments.vue:520-521`, the warning label is built as:

```js
const label = `${a.session_number || ''}/${a.sessions_total || ''}`.replace(/^\//, '/');
```

Two problems:

1. **The `replace` is a no-op.** `'/^\//, '/'` matches a leading `/` and replaces it with `/` — the same character. This looks like a leftover from a refactor; the author likely intended `replace(/^\//, '')` to strip the leading slash when `session_number` is missing.
2. **As a result, when `session_number` is `null` but `sessions_total` is set (e.g. the rescheduled session was just created and the badge hasn't been computed yet, or the cached appointment list is stale), the label becomes `/3` and the warning text reads `"a sessao /3 do pacote esta em ..."` — visibly malformed to the receptionist.

## Suggested fix

Either fix the replace and guard the null case:

```js
const sessionPart = a.session_number ? `${a.session_number}/${a.sessions_total}` : `?/${a.sessions_total ?? '?'}`;
const label = sessionPart.replace(/^\//, '');
```

or drop the replace and build the label directly:

```js
const label = a.session_number && a.sessions_total
    ? `${a.session_number}/${a.sessions_total}`
    : 'próxima';
```

Add a unit/component test that triggers the warning with a stale `packageSeriesSessions` value where one row has `session_number: null` and asserts the rendered text contains neither `/3` nor a leading `/`.

## Triage

- Decision: `invalid`
- Notes: Inspected `resources/js/Pages/Appointments.vue:504-529` at HEAD (commit `eb494331`). The no-op `.replace(/^\//, '/')` is already gone; the current code branches on `a.session_number && a.sessions_total` and falls back to `proxima/${a.sessions_total}` or `proxima` so the warning can no longer render `/3` or any other leading-slash label. The fix was landed earlier in commit `eb494331` ("fix(appointments): tighten pending*Id refs to number | null"), which also resolved reviews-001 issue_007. The bug described in this review no longer exists in the codebase, so no further code change is required for this issue. Marking resolved (invalid) per the workflow.


