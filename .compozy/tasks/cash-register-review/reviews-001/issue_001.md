---
provider: manual
pr:
round: 1
round_created_at: 2026-06-15T16:00:04Z
status: resolved
file: .compozy/tasks/cash-register-review/_techspec.md
line: 0
severity: high
author: claude-code
provider_ref:
---

# Issue 001: FormRequest lacks server-side `min:5` for stale `closing_note`

## Review Comment

The PRD F1 states the stale-close justification is "a free-text justification (5–500 characters)". The TechSpec "Core Interfaces" section and `task_01.md` (Requirements and Subtask 1.2) implement only `string|max:500` plus a `required` flag for stale — no `min:5`. The 5-character minimum is enforced only in the client-side modal validation (T05 Subtask 5.4).

Consequences:
- `task_01.md` test `test_stale_register_with_short_note_returns_422` (which posts a 4-character `closing_note` directly to the API) will FAIL, because the FormRequest accepts any non-empty string up to 500 chars for stale.
- A non-modal client (curl, postman, or a future integration) can submit a 1-character justification for a stale register and the server will accept it, defeating the audit trail's "meaningful justification" guarantee.
- The TechSpec's own code example (`['string', 'max:500', $isStale ? 'required' : 'nullable']`) does not match the PRD's business rule.

Fix: change the FormRequest's `closing_note` rule to:
```php
'closing_note' => [
    'string',
    'max:500',
    $isStale ? 'required|min:5' : 'nullable',
],
```
Update the TechSpec "Core Interfaces" snippet and `task_01.md` Requirement 1.2 to reflect `min:5` for stale.

## Triage

- Decision: `VALID`
- Notes: The actual `CloseCashRegisterRequest.php` already implements `min:5` at line 28. The TechSpec document has a stale code snippet at line 107 that shows `$isStale ? 'required' : 'nullable'` without `min:5`. No PHP code changes needed — only the TechSpec document requires updating. `task_01.md` does not exist in the repository.
