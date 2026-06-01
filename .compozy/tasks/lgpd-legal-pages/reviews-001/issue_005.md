---
status: resolved
file: resources/js/Pages/ConsentRequired.vue
line: 46
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: ConsentRequired.vue renders AppReconsentBanner twice

## Review Comment

`ConsentRequired.vue` mounts `AppReconsentBanner` at line 48 — but it also extends `AppLayout.vue`, which already mounts `AppReconsentBanner` at lines 53-57. When a blocked user is redirected to `/consent-required`, the AppLayout renders the banner once, and ConsentRequired renders it again as a separate component. The result is that two identical banners appear simultaneously.

The `ConsentRequired.vue` also has its own `acceptTerms()` function and shows its own blocking overlay. But since the router redirected here after the middleware blocked the user, the user's session should already be in blocking state. The redundant banner from AppLayout is visible behind ConsentRequired's own blocking UI.

The fix: `ConsentRequired.vue` should NOT mount `AppReconsentBanner` because AppLayout already does it. The page already handles the blocking state independently via `isSubmitting`, `showSuccess`, and `showError`. Remove the `<AppReconsentBanner>` component import and usage from `ConsentRequired.vue` and rely solely on the page's own blocking overlay and accept button.

## Triage

- Decision: `valid`
- Notes: Confirmed - ConsentRequired.vue uses AppLayout.vue which already renders AppReconsentBanner. The double banner issue is real. Fix: remove AppReconsentBanner import and usage from ConsentRequired.vue (lines 5 and 48-51).
