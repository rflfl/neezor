# LESSONS — auto-maintained by scripts/lessons.py

> Machine-owned. Do NOT hand-edit. Changes are overwritten on the next `lessons.py` write.
> Canonical state lives in `.specs/lessons.json`. Edit lessons only via the script.
> promote_threshold=2 distinct features · window_days=45 · quarantine_threshold=2

## Confirmed (load these at Specify/Design)

Corroborated across multiple features. Safe to apply as guidance.

_none_

## Candidates (under observation — do NOT load as guidance yet)

Seen once or not yet corroborated. Tracked, not trusted.

### L-001 — Measure retention age when each removal finishes so successful late cleanup cannot hide a crossed deadline.
- signal: `ac_gap` · recurrence: 1 feature(s) · scope: `imports` · harmful: 0
- features: salon-activation
- evidence: .specs/features/salon-activation/validation-t23.md (imports)
- last seen: 2026-12-16T13:43:26Z

### L-002 — Test partial orphan cleanup with changed filesystem timestamps and preserve the original upload receipt across retries.
- signal: `ac_gap` · recurrence: 1 feature(s) · scope: `imports` · harmful: 0
- features: salon-activation
- evidence: .specs/features/salon-activation/validation-t23.md (imports)
- last seen: 2026-12-16T13:43:26Z

### L-003 — Assert exact classification and field reason codes for duplicate and invalid rows in import preview responses.
- signal: `ac_gap` · recurrence: 1 feature(s) · scope: `imports` · harmful: 0
- features: salon-activation
- evidence: .specs/features/salon-activation/validation-t24.md (imports)
- last seen: 2026-12-16T13:51:50Z

## Quarantined (failed when applied — ignore)

A confirmed lesson that recurred alongside failure. Kept for the maintainer to review.

_none_
