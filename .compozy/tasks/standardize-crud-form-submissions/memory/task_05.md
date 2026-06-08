# Task Memory: task_05.md

Keep only task-local execution context here. Do not duplicate facts that are obvious from the repository, task file, PRD documents, or git history.

## Objective Snapshot

Refactor ConsentRequired.vue — replace `router.post('/api/consent/reconsent')` with `await api.post('/consent/reconsent')`. Page uses local `isSubmitting`/`showSuccess`/`showError` refs (no `useForm`). Only the HTTP call line needs to change.

## Important Decisions

- `router.visit('/dashboard')` is kept (used in success timeout). `router` import stays.
- `Link` import removed from `@inertiajs/vue3` — not used in template.
- No `finally` block: `isSubmitting` stays `true` on success (button disabled until redirect, matching original behavior), reset to `false` only in `catch`.

## Learnings

- ConsentRequired.vue is the lightest refactor in Wave 1 — only 1 HTTP call, no `useForm`.

## Files / Surfaces

- `resources/js/Pages/ConsentRequired.vue` — modified (add useApi import, replace router.post, remove Link import)

## Errors / Corrections

None.

## Ready for Next Run

Task complete. No new files added. No backend changes. git diff shows 1 file modified.
