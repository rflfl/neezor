---
status: resolved
file: resources/markdown/terms.md
line: 1
severity: high
author: claude-code
provider_ref:
---

# Issue 002: terms.md is placeholder content with no LGPD-compliant text

## Review Comment

The file `resources/markdown/terms.md` contains only a placeholder message ("This document is currently under review. Temporary placeholder version."). According to the TechSpec and PRD, this file must contain full LGPD-compliant Portuguese Terms of Service covering: service description, license scope, payment terms, liability limitations, termination, and dispute resolution.

The TechSpec states: "Create `resources/markdown/pt-BR/terms.md` and `policy.md` with full LGPD-compliant Portuguese content." The project has a `terms.pt_BR.md` file and a `pt_BR/` locale directory (created by task_03 as a Jetstream fallback), but the root-level files are still placeholders.

User story **US-1** requires "read the Terms of Service and Privacy Policy during registration" so users know what they're agreeing to. A placeholder cannot fulfill LGPD Art. 8 requirements for valid consent.

**Affected files:**
- `resources/markdown/terms.md` — placeholder
- `resources/markdown/policy.md` — likely similar placeholder (not shown in diff but see `terms.md` pattern)

The root-level fallback files need full Portuguese legal content. While Jetstream's locale precedence (e.g., `pt_BR/authtokens.md` takes priority) means the actual functionality may work via locale files, the root files are still served as fallback in non-locale contexts, and audits would flag the placeholder.

## Triage

- Decision: `valid`
- Notes: Confirmed - all 4 markdown files are placeholders. Need to write full LGPD-compliant content for terms.md and policy.md (root-level fallbacks). The pt_BR files can be updated to match or kept as locale overrides.
