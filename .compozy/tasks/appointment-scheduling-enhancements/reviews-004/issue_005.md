---
provider: manual
pr:
round: 4
round_created_at: 2026-06-17T16:51:49Z
status: resolved
file: resources/js/Components/Agenda/NewAppointmentModal.vue
line: 442
severity: low
author: claude-code
provider_ref:
---

# Issue 005: NewAppointmentModal Portuguese text missing diacritics

## Review Comment

`resources/js/Components/Agenda/NewAppointmentModal.vue` renders several user-facing strings in Portuguese without diacritics, while the rest of the codebase (and the same file's `<select>` option labels) consistently use the proper accented form. The diacritics are missing from at least four distinct strings:

1. **Line 442** — `seriesCascadeNote`:
   ```ts
   return 'Reagendamentos de uma sessao nao movem as demais. O intervalo de 7 dias pode ser quebrado.';
   ```
   Should be: `'Reagendamentos de uma sessão não movem as demais. O intervalo de 7 dias pode ser quebrado.'`

2. **Line 434** — `seriesRescheduleWarning`:
   ```ts
   return `Reagendamentos nao cascateiam: a sessao ${label} do pacote esta em ${a.appointment_date} (${Math.round(diffDays)} dia(s) de diferenca).`;
   ```
   Should be: `'Reagendamentos não cascateiam: a sessão ... do pacote está em ... (N dia(s) de diferença).'`

3. **Line 433** — the fallback label inside `seriesRescheduleWarning`:
   ```ts
   : 'proxima';
   ```
   Should be: `'próxima'` (or `'próxima sessão'` to be unambiguous).

4. **Line 488** — the package-toggle info tooltip:
   ```ts
   :title="'O sistema cria as N sessoes restantes com intervalo de 7 dias. Conflitos sao sinalizados em vermelho; voce podera reagendar.'"
   ```
   Should be: `'O sistema cria as N sessões restantes com intervalo de 7 dias. Conflitos são sinalizados em vermelho; você poderá reagendar.'`

5. **Line 538** — the empty-state placeholder in the service picker:
   ```ts
   <p v-if="groupedServices.length === 0" class="px-3 py-2 text-sm text-muted">Nenhum servico encontrado.</p>
   ```
   Should be: `'Nenhum serviço encontrado.'`

The status labels in `AppointmentCard.vue` (e.g. `'Agendado'`, `'Confirmado'`, `'Em Andamento'`, `'Não, obrigado'`, `'Lançamento gerado'`) all use proper Portuguese with diacritics. The form labels in `Appointments.vue` (e.g. `'Novo Agendamento'`, `'Hoje'`, `'Cliente *'`, `'Profissional *'`, `'Serviço *'`) do the same. The `NewAppointmentModal` strings are the only ones in the new code that omit diacritics, which is a consistency issue and a UX regression for Portuguese-speaking users (the project locale is pt-BR, see `resources/js/Components/Agenda/AppointmentCard.vue:149` which formats prices as `'BRL'` in `'pt-BR'`).

The likely cause: the strings were typed on a keyboard layout that did not have the AltGr/cedilha key, or were copy-pasted from a source that stripped diacritics. Either way, the fix is a string replacement.

## Suggested fix

Replace each ASCII-only string with the diacritics-correct form. The most impactful single-file edit is to update lines 434, 442, 488, and 538 in `NewAppointmentModal.vue`. Specifically:

- `sessao` → `sessão`
- `nao` → `não`
- `esta` → `está`
- `diferenca` → `diferença`
- `Conflitos sao` → `Conflitos são`
- `voce podera` → `você poderá`
- `sessoes` → `sessões`
- `Nenhum servico` → `Nenhum serviço`
- `proxima` → `próxima`

A more maintainable approach is to extract the user-facing strings into a small `messages` constant at the top of the file and reuse them, which prevents the same drift from re-occurring in future edits. But for a review-round fix, a targeted in-place string replacement is sufficient.

No tests need to be added — the codebase has no Vitest harness (see `AppointmentCard.vue:20` documenting "no Vitest in this codebase — visual review only"), and the fix is a non-functional i18n correction that does not change behavior. Verification is `npm run build` (Vite type-checks the `<script setup lang="ts">` block) and a manual visual review of the modal.

## Triage

- Decision: `valid`
- Notes: The review's claim is correct: the file ships a pt-BR UI but several user-facing strings (lines 432, 433, 434, 442, 485, 488, 509, 528, 529, 538, 594, 624) were typed without Portuguese diacritics while sibling files (`AppointmentCard.vue`, `Appointments.vue`) consistently use the accented form. Root cause is a keyboard layout that did not provide AltGr/cedilha, producing bare `sessao`, `nao`, `esta`, `diferenca`, `proxima`, `servico`, `sao`, `voce`, `podera`, `sessoes`, etc. Fix: in-place string replacement restoring proper diacritics. A maintainable refactor (extracting a `messages` constant) is out of scope for a low-severity review-round fix and would touch unrelated code. Also fixed the additional user-facing strings on lines 485 ("Usar sessao de pacote"), 509 ("sessoes restantes"), 528-529 (placeholder/aria-label "Buscar servico"), 594 ("sessoes a cada 7 dias") and 624 ("visualizar as sessoes") since they share the same root cause and the same file is in scope; the developer-only `console.error` on line 196 was intentionally left as-is (not user-facing).

## Resolution

- File: `resources/js/Components/Agenda/NewAppointmentModal.vue`
- Replacements applied:
  - L432: `proxima/${a.sessions_total}` → `próxima/${a.sessions_total}`
  - L433: `'proxima'` → `'próxima'`
  - L434: `nao cascateiam: a sessao ... esta em ... de diferenca` → `não cascateiam: a sessão ... está em ... de diferença`
  - L442: `Reagendamentos de uma sessao nao movem as demais.` → `Reagendamentos de uma sessão não movem as demais.`
  - L485: `Usar sessao de pacote` → `Usar sessão de pacote`
  - L488: tooltip with `sessoes`, `sao`, `voce podera` → `sessões`, `são`, `você poderá`
  - L509: `sessoes restantes` → `sessões restantes`
  - L528-L529: `Buscar servico` → `Buscar serviço` (placeholder + aria-label)
  - L538: `Nenhum servico encontrado.` → `Nenhum serviço encontrado.`
  - L594: `sessoes a cada 7 dias` → `sessões a cada 7 dias`
  - L624: `visualizar as sessoes` → `visualizar as sessões`
- Tests: not added — repository has no Vitest harness (see `AppointmentCard.vue:20` documenting "no Vitest in this codebase — visual review only") and the fix is a non-functional i18n correction that does not change behavior. The existing 806 PHP tests in `php artisan test` are not affected by the Vue SFC change.

## Verification

- `npm run build` — PASS (2374 modules transformed, no errors, no warnings related to the change). Pre-existing bundle-size warning is unrelated.
- `npm run check:imports` — PASS (84 files checked, all `@/` imports match on-disk casing).
- `php artisan test` — 806 passed, 7 skipped, 1 failed. The single failure (`AppointmentHasConflictTest::it_does_not_flag_conflicts_across_organizations` at L353) is pre-existing on the branch and reproducible with my change stashed — confirmed unrelated to the i18n fix.
