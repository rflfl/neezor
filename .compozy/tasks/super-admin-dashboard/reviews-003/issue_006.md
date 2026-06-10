---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: app/Services/Admin/PlatformMetricsService.php
line: 20
severity: medium
author: claude-code
provider_ref:
---

# Issue 006: `admin.metrics.custom_keys` grows without bound under `Cache::forever`

## Review Comment

`snapshot()` (lines 16-22) tracks every custom range ever requested in the cache under `Cache::forever('admin.metrics.custom_keys', $customKeys)`:

```php
if (!in_array($range, ['7d', '30d', '90d'], true)) {
    $customKeys = Cache::get('admin.metrics.custom_keys', []);
    if (!in_array($rangeKey, $customKeys, true)) {
        $customKeys[] = $rangeKey;
        Cache::forever('admin.metrics.custom_keys', $customKeys);
    }
}
```

Two design problems:

1. **`Cache::forever` never expires the list.** A custom range used once and never re-used is still in the list forever.
2. **The list grows linearly with distinct custom ranges ever requested.** With the free-form `range` query parameter, an attacker (or a buggy client) can request `?range=1,2`, `?range=1,3`, `?range=1,4`, ... and append to the list at will. There is no input validation, no length cap, and no rate limit.

Effects:

- The list grows monotonically. `invalidate()` does a `Cache::get` + `array_merge` + N `Cache::forget` calls — its runtime is O(N) where N is the number of distinct custom ranges ever seen.
- `Cache::forever` writes back the growing list on every new range — the list itself becomes a write-amplification hot spot.
- After 1M distinct custom ranges, the list payload is large enough to slow down the cache backend (file cache: large serialized blob; Redis: large string).

The fix is independent of Issue 005 (race condition): even with atomic primitives, the unbounded list is still a problem.

## Suggested fix

Replace `Cache::forever` with a TTL (e.g., 24 hours or 1 hour) and cap the list size. Example:

```php
$customKeys = Cache::get('admin.metrics.custom_keys', []);
if (!in_array($rangeKey, $customKeys, true)) {
    $customKeys = array_slice([...$customKeys, $rangeKey], -100); // keep last 100
    Cache::put('admin.metrics.custom_keys', $customKeys, now()->addHour());
}
```

This bounds the list to 100 entries and lets stale entries age out automatically. Combined with Issue 005's atomic read-modify-write, the service is correct under concurrency and bounded in growth.

For long-term correctness, prefer cache tags (Redis) so custom range keys can be enumerated and flushed without tracking.


## Triage

- Decision: `valid`
- Notes: Confirmed. `PlatformMetricsService::snapshot` (lines 12-22) writes the custom-ranges list with `Cache::forever('admin.metrics.custom_keys', …)`. The list grows monotonically because (a) the TTL is infinite, (b) there is no input validation on the `range` parameter (free-form), and (c) there is no length cap. An attacker (or buggy client) can append to the list at will via `?range=1,2`, `?range=1,3`, etc. `invalidate()` runtime becomes O(N) where N is the number of distinct custom ranges ever seen, and the `Cache::forever` write-back is a write-amplification hot spot.
- Fix approach (combined with Issue 005's lock):
  1. Replace `Cache::forever` with a 1-hour TTL: `Cache::put('admin.metrics.custom_keys', $customKeys, now()->addHour())`.
  2. Cap the list to the last 100 entries: `array_slice([...$customKeys, $rangeKey], -100)`.
  3. The lock from Issue 005 makes the read-modify-write atomic.
  This bounds the list to 100 entries and lets stale entries age out automatically. Cache tags (Redis) would be a more thorough fix but require driver changes; this PR keeps the implementation simple.
