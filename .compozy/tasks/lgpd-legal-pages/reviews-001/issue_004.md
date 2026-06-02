---
status: resolved
file: app/Services/LegalService.php
line: 54
severity: medium
author: claude-code
provider_ref:
---

# Issue 004: LegalService delegates to itself, creating a circular dependency

## Review Comment

`LegalService::currentTermsVersion()` and `LegalService::currentPolicyVersion()` methodlessly delegate to `ConfigService::currentTermsVersion()` and `ConfigService::currentPolicyVersion()`. LegalService wraps ConfigService but adds no logic.

This creates unnecessary indirection: any code that needs current terms/policy version has two options (`LegalService::currentTermsVersion()` or `ConfigService::currentTermsVersion()`), and `LegalService` becomes a facade with zero responsibility. The TechSpec defines `LegalService` as the consent-checking and recording service — version retrieval should stay in `ConfigService`.

Compare ADR-006 rationale: "Config database table for version values." The `ConfigService` encapsulates this choice. Having `LegalService` re-export its methods dilutes the separation of concerns.

If multiple services will call `currentTermsVersion()` directly (which is fine — ConfigService is a stateless utility), removing the delegation from LegalService simplifies the call chain. Alternatively, if the intent is for LegalService to be the single entry point for legal-related operations, then it should encapsulate and not merely delegate.

## Triage

- Decision: `valid`
- Notes: Confirmed via grep - no code calls `LegalService::currentTermsVersion()` or `LegalService::currentPolicyVersion()`. The delegation methods are dead code. ConfigService is the authoritative source for version values (per ADR-006). Removing the delegation simplifies the call chain. Fix: remove lines 54-62 from LegalService.php.
