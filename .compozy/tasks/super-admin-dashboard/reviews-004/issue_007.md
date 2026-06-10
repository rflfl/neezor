---
provider: manual
pr:
round: 4
round_created_at: 2026-06-09T18:20:32Z
status: resolved
file: resources/js/Components/Admin/ImpersonationBanner.vue
line: 33
severity: medium
author: claude-code
provider_ref:
---

# Issue 007: Impersonation banner is in English and lacks screen-reader semantics

## Review Comment

`resources/js/Components/Admin/ImpersonationBanner.vue` is the persistent banner rendered
on every page while a super-admin is impersonating a user. It is one of the most
visible UI elements in the console. The PRD §"UX and accessibility considerations"
specifies:

> The admin area is in Portuguese (pt-BR) to match the rest of the Neezor UI, with
> English fallback for technical labels.

The banner text is fully English (lines 32-38):

```html
<span class="truncate">
  You are impersonating
  <strong>{{ page.props.impersonation.target_user_name }}</strong>
  (<span class="font-mono text-xs">{{ page.props.impersonation.target_user_email }}</span>)
  on <strong>{{ page.props.impersonation.organization_name }}</strong>.
  Reason: <em>{{ page.props.impersonation.reason }}</em>
</span>
<button type="button" …>
  Exit impersonation
</button>
```

The rest of the admin console is mostly pt-BR after the round 3 fix: `Tenants/Show.vue`
labels are pt-BR ("Suspender", "Reativar", "Alterar Plano"), `TenantActionModal.vue`
messages are pt-BR ("A razão deve ter no mínimo 5 caracteres."), and `Help.vue` body
text is pt-BR. Only the impersonation banner — the single most important safety UI
during a support session — is English.

The banner is also missing a `role="alert"` and `aria-live` so screen-reader users are
notified when the impersonation state appears. The PRD §F5 says the banner is
"impossible to dismiss without exiting" and "high-contrast and persistent" — these
properties are visual only. A blind or low-vision user navigating with a screen
reader would have no audio indication of the impersonation state.

## Suggested fix

Two changes:

1. Translate the banner text to pt-BR, matching the rest of the admin console. Keep
   technical labels (URLs, "actor_id", etc.) in English per the PRD guidance.

   ```html
   <span class="truncate">
     Você está impersonando
     <strong>{{ page.props.impersonation.target_user_name }}</strong>
     (<span class="font-mono text-xs">{{ page.props.impersonation.target_user_email }}</span>)
     em <strong>{{ page.props.impersonation.organization_name }}</strong>.
     Motivo: <em>{{ page.props.impersonation.reason }}</em>
   </span>
   <button type="button" …>
     Sair da impersonação
   </button>
   ```

2. Add screen-reader semantics so the state change is announced:

   ```html
   <div
     v-if="page.props.impersonation"
     role="alert"
     aria-live="assertive"
     class="…"
   >
   ```

   `role="alert"` with `aria-live="assertive"` ensures screen readers announce the
   banner when it appears; this is critical for the LGPD and security posture of
   the impersonation feature.


## Triage

- Decision: `valid`
- Notes: Confirmed. The banner template (lines 32-38) is fully English: "You are impersonating ... on ... Reason: ...", button "Exit impersonation". The other admin console pages (Tenants/Show.vue, TenantActionModal.vue) were translated to pt-BR during the round 3 fix, leaving the impersonation banner — the most security-sensitive UI element during a support session — as the only English-only page. Screen-reader semantics (`role="alert"`, `aria-live`) are missing.
- Fix approach:
  1. Translated the banner text and the button label to pt-BR ("Você está impersonando ... em ... Motivo: ...", "Sair da impersonação"), matching the rest of the admin console. Technical fields (emails, names, organization name) remain as-is.
  2. Added `role="alert"` and `aria-live="assertive"` to the outer `<div>` so screen readers announce the impersonation state when the banner appears.
- Tests: No automated test was added (UI/accessibility is verified via the manual PRD §"UX and accessibility considerations" review and `npm run check:imports`).
