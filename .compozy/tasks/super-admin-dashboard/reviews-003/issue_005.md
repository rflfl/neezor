---
provider: manual
pr:
round: 3
round_created_at: 2026-06-09T16:29:32Z
status: resolved
file: app/Services/Admin/PlatformMetricsService.php
line: 37
severity: medium
author: claude-code
provider_ref:
---

# Issue 005: `invalidate()` and `snapshot()` race on `admin.metrics.custom_keys` — concurrent snapshot leaks custom range keys past invalidate

## Review Comment

`PlatformMetricsService` uses `admin.metrics.custom_keys` as a list to remember which custom range cache keys were generated, so `invalidate()` can clear them too. The read-then-write sequence is not atomic:

`invalidate()` (lines 37-47):

```php
public function invalidate(): void
{
    $knownKeys = ['7d', '30d', '90d'];
    $customKeys = Cache::get('admin.metrics.custom_keys', []); // (1) read
    Cache::forget('admin.metrics.custom_keys');                  // (2) clear list
    foreach (array_merge($knownKeys, $customKeys) as $key) {
        Cache::forget('admin.metrics.'.$key);                    // (3) clear each
    }
}
```

`snapshot()` (lines 12-22):

```php
public function snapshot(string $range): array
{
    $rangeKey = $this->normalizeRange($range);
    if (!in_array($range, ['7d', '30d', '90d'], true)) {
        $customKeys = Cache::get('admin.metrics.custom_keys', []); // (4) read list
        if (!in_array($rangeKey, $customKeys, true)) {
            $customKeys[] = $rangeKey;
            Cache::forever('admin.metrics.custom_keys', $customKeys); // (5) write list
        }
    }
    return Cache::remember('admin.metrics.'.$rangeKey, 60, function () use ($range) { ... });
}
```

Race scenarios:

1. Request A calls `invalidate()`. Step (1) reads the current list (say `['2026-01_2026-06']`).
2. Request B calls `snapshot('2026-02_2026-07')` *between* steps (1) and (4) and *before* step (2) runs. Step (4) reads the same list `['2026-01_2026-06']` and appends the new key. Step (5) writes `['2026-01_2026-06', '2026-02_2026-07']`. 
3. Request A runs step (2) `Cache::forget('admin.metrics.custom_keys')` — this deletes the *new* list including the just-appended key. 
4. Request A's `Cache::forget('admin.metrics.2026-02_2026-07')` does not run because the new key wasn't in the read list.
5. The new custom range stays alive for 60 seconds, but its tracking key is gone. Future invalidate calls cannot clear it.

Even if the snapshot is exactly concurrent with `Cache::remember('admin.metrics.2026-02_2026-07', 60, ...)` running before step (3), the result is the same: stale custom range.

This is a contract violation against the TechSpec §"PlatformMetricsService::snapshot" which promises: "`invalidate()` method called by any state-changing action that affects the metrics (suspend, change plan, new signup) so the next dashboard load is fresh."

## Suggested fix

Use a single atomic primitive. Two viable approaches:

**(a) Use a `Cache::lock()`** around the read-modify-write on both `snapshot()` (when adding a custom key) and `invalidate()` (when reading the list and clearing). The lock is short-lived (microseconds), so the performance cost is negligible.

**(b) Stop using a separate "tracking" list** and instead switch to cache tags (if the configured driver supports them, e.g., Redis). Tag every custom range with `admin.metrics.custom` and call `Cache::tags(['admin.metrics.custom'])->flush()` from `invalidate()`. The `7d`/`30d`/`90d` keys are short and well-known, so they can be cleared individually.

**(c) Fall back to a `Cache::increment` counter** to assign each custom range a unique epoch-bucketed key, and `Cache::forget` only keys in the current bucket on `invalidate()`. This bounds staleness to one bucket interval, not unbounded, while keeping the implementation simple.

Option (a) is the smallest change to the existing code and works with any cache driver.


## Triage

- Decision: `valid`
- Notes: Confirmed. The `invalidate()` and `snapshot()` methods of `PlatformMetricsService` (`app/Services/Admin/PlatformMetricsService.php`) race on the `admin.metrics.custom_keys` cache key.
  - `snapshot()` (lines 12-22) reads the list with `Cache::get`, appends, then writes the list with `Cache::forever`.
  - `invalidate()` (lines 37-47) reads the list with `Cache::get`, then calls `Cache::forget('admin.metrics.custom_keys')` and forgets each tracked key.
- Concrete race:
  1. Request A's `invalidate()` reads `[a, b]`.
  2. Request B's `snapshot('c')` reads `[a, b]`, appends `c`, writes `[a, b, c]`.
  3. Request A's `Cache::forget('admin.metrics.custom_keys')` deletes the new list `[a, b, c]`, including the tracking entry for `c`.
  4. `admin.metrics.c` is never explicitly forgotten and outlives the invalidation.
- Fix approach: Wrap the read-modify-write of `admin.metrics.custom_keys` in both `snapshot()` (append path) and `invalidate()` (read+clear path) with `Cache::lock('admin.metrics.custom_keys.lock', 5)`. The lock is short-lived (microseconds in normal operation), and works with any cache driver. Use the block-style lock: `Cache::lock(...)->block(5, function () { … })`. After the lock is released, both sides see a consistent state.
