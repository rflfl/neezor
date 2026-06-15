---
provider: manual
pr:
round: 4
round_created_at: 2026-06-15T01:54:25Z
status: resolved
file: tests/Feature/Api/ReportsTest.php
line: 0
severity: medium
author: claude-code
provider_ref:
---

# Issue 013: Missing `test_payment_methods_responds_under_one_second` benchmark

## Review Comment

The TechSpec at `_techspec.md:187-188` calls for a benchmark test:

> `test_payment_methods_responds_under_one_second` — bound assertion (sum between 99.5 and 100.0 inclusive)

And the PRD at `_prd.md:134` states a concrete SLA:

> **Performance**: the breakdown loads in under 1 second for a 30-day range with up to 5,000 paid entries.

ADR-005 references the composite index `(organization_id, payment_status, service_date, payment_method)` as the mitigation for slow aggregations, but no test asserts that the mitigation actually works. Without the benchmark, the SLA is silently unenforced and a future change (e.g. dropping the composite index, adding a join to the new aggregation, a regression in the `BelongsToOrganization` global scope) can degrade the endpoint to 5+ seconds with no CI signal.

The new `ReportsTest` ships 10 tests covering correctness, ordering, tenant boundary, and the percentage denominator — but skips the only performance assertion the spec required. The fixture size and the 1.0s bound are both in the spec, so the test is mechanical to add.

**Suggested fix:** add a test that seeds 5,000 paid entries spread across the 5 methods over 30 days, then asserts the request completes in under 1 second. Mark the test group `slow` and guard it with an env flag (e.g. `RUN_SLOW_TESTS=1`) so PR CI is not gated on it but nightly CI exercises the SLA.

```php
public function test_payment_methods_responds_under_one_second(): void
{
    if (! env('RUN_SLOW_TESTS', false)) {
        $this->markTestSkipped('Performance benchmark; set RUN_SLOW_TESTS=1.');
    }

    DailyServiceEntry::factory()->paid()->count(5000)->create([
        'service_date' => now()->subDays(rand(0, 29))->format('Y-m-d'),
    ]);

    $start = now()->subDays(29)->format('Y-m-d');
    $end   = now()->format('Y-m-d');

    $t0 = microtime(true);
    $this->actingAs($this->user)
        ->getJson("/api/reports?start_date={$start}&end_date={$end}")
        ->assertOk();
    $this->assertLessThan(1.0, microtime(true) - $t0, 'payment_methods exceeded 1s SLA');
}
```

## Triage

- Decision: `VALID`
- Notes: The TechSpec (§187-188) and PRD (§134) explicitly require a performance benchmark test for the payment methods breakdown with 5,000 entries over 30 days and a 1-second SLA. The existing test file has 10 correctness tests but zero performance assertions. Without this test, a future regression (dropping the composite index, adding a join, etc.) could silently degrade the endpoint.

**Implementation notes:**
- Used `recycle()` with shared Customer/Professional/Service/CashRegister models to avoid creating 5,000 related models (which would make the setup itself exceed the 1s budget).
- Used `sequence()` to spread the 5,000 entries across 5 payment methods and 30 days.
- The `paid()` factory state is used for `payment_status` and `cash_register_id`, but `payment_method` is overridden in the sequence.
- The test is guarded with `RUN_SLOW_TESTS=1` env flag, skipped otherwise.
- Bound assertion: `assertLessThan(1.0, ...)` with a descriptive failure message.
