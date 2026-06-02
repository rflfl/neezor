---
status: resolved
file: app/Http/Middleware/EnsureReconsentMiddleware.php
line: 48
severity: medium
author: claude-code
provider_ref:
---

# Issue 003: 5-minute cache staleness allows grace period bypass

## Review Comment

The `isBlockedForWeb()` method uses `Cache::remember()` with a 300-second (5-minute) TTL to cache the blocked status. The 7-day grace period is checked via `now()->greaterThan($latestTerms->accepted_at->addDays(7))`. If a user accepts the terms on the last day of the grace period, the middleware's cached result will remain `false` (user not blocked) for up to 5 additional minutes — giving a window where the user is technically in blocking state but未被 blocked.

More importantly, after a user accepts new terms, the middleware caches `isBlockedForWeb` = false for 5 minutes. If an admin publishes a new terms version during that window, the user won't see the re-consent banner until the cache expires.

The cache is meant to avoid repeated DB queries, but 5 minutes is an arbitrary TTL that creates a staleness window. Consider using Cache tags (if Redis is available) to invalidate on terms version change, or reducing the TTL to a shorter interval (e.g., 60 seconds).

## Triage

- Decision: `valid`
- Notes: Valid concern. 5-minute cache creates a staleness window where users can bypass reconsent prompt after accepting terms. Fix: reduce TTL from 300s to 60s in both isBlockedForWeb and isBlockedForApi. This is a reasonable tradeoff between DB load and cache staleness.
