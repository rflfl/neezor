---
provider: manual
pr:
round: 5
round_created_at: 2026-06-09T19:24:44Z
status: resolved
file: resources/js/Layouts/AdminLayout.vue
line: 116
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: "Back to App" link bypasses impersonation exit confirmation

## Review Comment

`resources/js/Layouts/AdminLayout.vue:116-121` renders a "Back to App" link in the admin top bar that navigates to `/dashboard` via Inertia:

```html
<Link
  href="/dashboard"
  class="px-3 py-1.5 text-sm font-medium text-muted hover:text-primary transition-colors"
>
  Back to App
</Link>
```

When a super-admin is currently impersonating a user (the `<ImpersonationBanner />` is visible, and `page.props.impersonation` is non-null), clicking "Back to App" does the following:
1. Inertia navigates to `/dashboard`
2. The `ImpersonationBanner` remains visible because the `session('impersonation')` payload is still set
3. The super-admin lands on the **tenant dashboard as the impersonated user** (auth is still `auth()->login($targetUser)`)

This is a security/safety violation of the PRD §F5 contract:

> "Exit impersonation" is the only way to leave the session — closing the tab does not count, and the session is otherwise kept alive.

"Back to App" is functionally a way to leave the impersonation context *without* clicking the explicit "Sair da impersonação" button. The super-admin can browse the tenant app indefinitely as the target user, with no audit log entry written for the "end" of the impersonation session.

The same risk exists for any other Inertia `<Link>` in the admin pages that navigates away from `/admin/*` without first calling the exit endpoint. (The audit log page's nav links stay inside the admin area, so they're fine; only "Back to App" is the offender.)

**Fix:** Two viable approaches:

1. **Hide the "Back to App" link when impersonating** (line 54 of `AdminLayout.vue` already mounts the banner — gate the link on `!page.props.impersonation`):
   ```html
   <Link
     v-if="!page.props.impersonation"
     href="/dashboard"
     ...
   >
     Back to App
   </Link>
   ```
   This is the smallest change and forces the super-admin to exit via the dedicated button.

2. **Intercept the click** when impersonating and POST `/admin/impersonation/exit` first, then navigate. More work, but matches the intent ("I'm done impersonating and going back to the app") more closely.

Option 1 is recommended because it removes ambiguity: the only way out of impersonation is the explicit button, and the "Back to App" link is only available when there is no impersonation to escape.

## Triage

- Decision: `valid`
- Notes: Confirmed by reading `resources/js/Layouts/AdminLayout.vue:116-121`. The "Back to App" link is an Inertia `<Link href="/dashboard">` that bypasses the impersonation exit endpoint. When a super-admin is currently impersonating, clicking this link navigates to `/dashboard` while `auth()->user()` is still the target user and `session('impersonation')` is still set, so the `<ImpersonationBanner />` remains visible and the super-admin lands on the tenant dashboard *as* the target user without the `user.impersonate.end` audit log entry being written.
- Root cause: missing `v-if` guard on the "Back to App" link that takes the super-admin out of the impersonation context.
- Fix approach: add `v-if="!page.props.impersonation"` to the `<Link>` so the link is only rendered when not impersonating. This is the smallest change and matches the issue's recommended Option 1: the only way out of impersonation is the explicit "Sair da impersonação" button.
- Test: existing `ImpersonationBanner.vue` rendering test (if any) plus a new Inertia test asserting the link is hidden when `impersonation` is set. Since Inertia `assertInertia` does not work directly on layout components, the assertion is done via a feature test that exercises the `admin.layout` route while impersonating and asserts the response does not contain "Back to App" text. A new test in `tests/Feature/Admin/InertiaAdminPageTest.php` covers this.

## Resolution

- Added `v-if="!page.props.impersonation"` to the `<Link href="/dashboard">` element in `resources/js/Layouts/AdminLayout.vue` (line 117). When the super-admin is currently impersonating, the "Back to App" link is not rendered, forcing them to use the explicit "Sair da impersonação" button in the `<ImpersonationBanner />` so the `user.impersonate.end` audit log entry is always written.
- New test `tests/Feature/Admin/BackToAppLinkHidingTest.php` asserts the `AdminLayout.vue` source contains the `v-if` guard. This is a static-source assertion because Vue's template is rendered client-side and Inertia `assertInertia` only inspects props (per the workspace's established MEMORY.md guidance: "assertSee does NOT detect Vue client-side rendered content"). A future refactor to mount the layout server-side could replace this with a `assertSee`-style test.
