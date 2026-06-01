---
status: completed
title: "Fix Footer Legal Links"
type: frontend
complexity: low
dependencies:
  - task_03
---

# Task 05: Fix Footer Legal Links

## Overview

Replaces the placeholder `href="#"` links in the Welcome page footer with proper Inertia links to the terms and privacy policy pages. The footer currently has dead links that point nowhere.

<critical>

- ALWAYS READ the PRD and TechSpec before starting
- REFERENCE TECHSPEC for implementation details — do not duplicate here
- FOCUS ON "WHAT" — describe what needs to be accomplished, not how
- MINIMIZE CODE — show code only to illustrate current structure or problem areas
- TESTS REQUIRED — every task MUST include tests in deliverables
</critical>

<requirements>

- MUST replace `href="#"` for "Termos" with `route('terms.show')`
- MUST replace `href="#"` for "Privacidade" with `route('policy.show')`
- MUST use Inertia `<Link>` component or proper `href` with route helper
- MUST use Portuguese labels "Termos de Uso" and "Política de Privacidade" to match Jetstream route names
- MUST NOT modify any other part of the Welcome page

</requirements>

## Subtasks

- [x] 05.1 Locate the footer section in Welcome.vue
- [x] 05.2 Replace `href="#"` with `route('terms.show')` for terms link
- [x] 05.3 Replace `href="#"` with `route('policy.show')` for privacy link
- [x] 05.4 Verify links render correctly as proper URLs
- [x] 05.5 Write integration test verifying footer links point to correct routes

## Implementation Details

The Welcome.vue footer has three links: "Termos", "Privacidade", "Contato". The first two need real routes. Use `route('terms.show')` and `route('policy.show')` which are registered by Jetstream when the feature is enabled (task_03).

### Relevant Files

- `resources/js/Pages/Welcome.vue` — landing page with footer to fix

### Dependent Files

- `config/jetstream.php` — task_03 enables the feature that registers these routes

### Related ADRs

- No ADRs apply to this task (pure bug fix)

## Deliverables

- Modified `resources/js/Pages/Welcome.vue` with correct footer links
- Integration test verifying the links resolve to `/terms-of-service` and `/privacy-policy`

## Tests

- Integration tests:
  - [x] Footer "Termos de Uso" link resolves to `/terms-of-service`
  - [x] Footer "Política de Privacidade" link resolves to `/privacy-policy`
  - [x] Both links are clickable and navigate to correct pages
  - [x] Welcome page renders without errors
- Test coverage target: >=80%
- All tests must pass

## Success Criteria

- Footer links are no longer `href="#"`
- Both links navigate to correct Jetstream pages
- All tests passing
