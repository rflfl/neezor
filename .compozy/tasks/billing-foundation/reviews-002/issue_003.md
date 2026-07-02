---
provider: manual
pr:
round: 2
round_created_at: "2026-06-19T22:58:08Z"
status: resolved
file: app/Services/Billing/ManualBillingProvider.php
line: 151
severity: medium
author: claude-code
provider_ref:
---

# Issue 013: setStatus accepts arbitrary status string, no enum or whitelist

## Review Comment

`ManualBillingProvider::setStatus` accepts any string for `$status` and
writes it directly to both `subscriptions.status` and
`organizations.status` inside a single transaction:

```php
public function setStatus(Organization $organization, string $status): Subscription
{
    return DB::transaction(function () use ($organization, $status) {
        $subscription = $this->getCurrentSubscription($organization);
        if (! $subscription) {
            throw new NoActiveSubscriptionException;
        }
        $subscription->update(['status' => $status]);
        $organization->update(['status' => $status]);
        return $subscription->fresh();
    });
}
```

The `subscriptions.status` and `organizations.status` columns are typed as
`string` in their casts (`Subscription::$casts` and `Organization::$casts`),
so a typo (e.g. `'suspendd'`) is silently accepted and persisted. The
`status` enum in this codebase is implicit: `'active'`, `'trialing'`,
`'suspended'`, `'canceled'`, `'past_due'`. A bad value then propagates: the
trial-expiration scheduler's `expiringTrial` scope only matches
`status = 'trialing'`, so a `'suspendd'` row would be invisible to both the
scheduler and the entitlement checks.

The only current caller is `ExpireTrialsCommand` which hard-codes
`'suspended'`, so the bug is latent. But the `BillingProvider` interface is
the public surface that Phase 2 (Asaas/Stripe) will implement, and the
Phase 2 webhook handler will call `setStatus` with values from the PSP
(`'past_due'`, `'canceled'`, etc.). A misbehaving webhook payload would
quietly write a garbage status to both tables.

Suggested fix: introduce a `BackedEnum` (or a `SubscriptionStatus` /
`OrganizationStatus` PHP 8.1 enum) and declare the parameter as
`SubscriptionStatus $status`. The call site `->setStatus($org, 'suspended')`
becomes a static type error caught at compile time (PHPStan/Psalm) or at
runtime (TypeError). The Asaas webhook handler then has to map PSP strings
to the enum, which is the right place for that translation.

## Triage

- Decision: `valid`
- Notes:
  - **Root cause confirmed.** `ManualBillingProvider::setStatus(Organization $organization, string $status)` (ManualBillingProvider.php:151) accepts any string. Both `Organization::$casts` and `Subscription::$casts` declare `'status' => 'string'`, so a typo (`'suspendd'`, `'active '` with whitespace, etc.) is silently persisted to both `subscriptions.status` and `organizations.status` inside a single transaction. The interface (`BillingProvider::setStatus`) carries the same weak signature (BillingProvider.php:27), and the Phase 2 stubs (`AsaasBillingProvider.php:48`, `StripeBillingProvider.php:48`) inherit it. A future PSP webhook payload would propagate garbage to both tables, breaking `Subscription::scopeExpiredTrial` (`Subscription::scopeExpiredTrial` matches `status = 'trialing'` only) and any entitlement check downstream.
  - **Why this is in scope for ManualBillingProvider fix.** The `BillingProvider` interface is the Phase 2 boundary; introducing an enum now means Phase 2 webhook handlers will be forced to map PSP strings to the enum at the right layer (translator), preventing the same class of bug. Manual provider is the only non-throwing implementation, so it must be the one hardened in this round.
  - **Two value sets exist.** `subscriptions.status` (`trialing`, `active`, `suspended`, `canceled`, `past_due`) and `organizations.status` (`active`, `trial`, `suspended`) are different. A single enum would be wrong. Fix: introduce two string-backed enums (`App\Enums\Billing\SubscriptionStatus`, `App\Enums\Billing\OrganizationStatus`), narrow `BillingProvider::setStatus` to `SubscriptionStatus`, and translate inside the implementation when writing the `organizations` row (mapping `trialing` → `trial`, `active` → `active`, `suspended` → `suspended`; `canceled`/`past_due` map to `suspended` since the org's mirror status is always one of `active|trial|suspended`).
  - **Callers to update:** `ExpireTrialsCommand::handle` (ExpireTrialsCommand.php:34) currently passes the literal string `'suspended'`; this becomes a compile-time error after the interface changes, so the call site must be updated to `SubscriptionStatus::Suspended`. `TenantController::changeStatus` (TenantController.php:216) reads the validated status from `ChangeStatusRequest`, which already has `Rule::in(['active', 'trial', 'suspended'])` (ChangeStatusRequest.php:18) — these are the `OrganizationStatus` values, so the controller must map the validated string → `SubscriptionStatus` for the call. The translation helper belongs near the enum.
  - **Out-of-scope file touched:** `BillingProvider` interface (signature change) and `AsaasBillingProvider` / `StripeBillingProvider` stubs (signature change for type consistency) and `ExpireTrialsCommand` / `TenantController` (call sites) — these are unavoidable to keep the boundary type-safe; documented in Triage.
  - **Fix approach:** add enums + translation; tighten `BillingProvider::setStatus`; harden `ManualBillingProvider::setStatus`; align stubs; update call sites; add unit tests covering (a) valid status updates, (b) enum translation for organization mirror, (c) enum-typed exception when invalid (PHP `TypeError` if someone bypasses our translation by passing a string into a `SubscriptionStatus`-typed parameter, and the translation helper rejecting unknown organization statuses).
- Status: `valid`

## Resolution

Implemented:

- `App\Enums\Billing\SubscriptionStatus` (string-backed) with `Trialing`, `Active`, `Suspended`, `Canceled`, `PastDue`; includes `mirror()` translating to `OrganizationStatus` (`Trialing→Trial`, `Active→Active`, `Suspended|Canceled|PastDue→Suspended`).
- `App\Enums\Billing\OrganizationStatus` (string-backed) with `Active`, `Trial`, `Suspended`; includes `toSubscriptionStatus()` for the admin controller's reverse mapping.
- `BillingProvider::setStatus` interface signature narrowed to `SubscriptionStatus $status`.
- `ManualBillingProvider::setStatus` now accepts `SubscriptionStatus` and writes `$status->value` to `subscriptions.status` and `$status->mirror()->value` to `organizations.status`. Compile-time type checking means arbitrary strings (e.g. `'suspendd'`) can no longer reach the database.
- `AsaasBillingProvider` / `StripeBillingProvider` stubs aligned to the new signature (still throw `BadMethodCallException` for Phase 2).
- `ExpireTrialsCommand` updated to pass `SubscriptionStatus::Suspended` instead of the string literal.
- `TenantController::changeStatus` updated to translate the validated `OrganizationStatus` string into a `SubscriptionStatus` via the new `toSubscriptionStatus()` method.

Tests added in `tests/Unit/Services/Billing/ManualBillingProviderTest.php` covering:
- setStatus persists the subscription status.
- setStatus mirrors the organization status.
- setStatus translates `Trialing → trial`, `Canceled → suspended`, `PastDue → suspended` for the org row.
- setStatus throws when no subscription exists.
- Reflection-based test asserting the parameter is typed as `SubscriptionStatus`, not `string`.
- `OrganizationStatus::toSubscriptionStatus()` and `SubscriptionStatus::mirror()` translation tables.

## Pre-existing observations (not introduced by this fix)

- `pint --test` reports `braces_position` / `statement_indentation` / `single_line_empty_body` issues inside `app/Http/Controllers/Admin/TenantController.php` (the `extendTrial` try/catch block). Confirmed via `git stash` that these issues exist on the base branch and are unrelated to the change introduced here. Left untouched per batch scope rules.
