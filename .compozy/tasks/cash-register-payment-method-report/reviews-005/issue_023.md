---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: app/Support/DateRange.php
line: 28
severity: low
author: claude-code
provider_ref:
---

# Issue 023: `DateRange::parseOrFail` 500s on `?start_date[]=…` array-valued query params

## Review Comment

`isValidDate(string $date)` is strictly typed. With a request like `?start_date[]=2026-01-01&end_date=2026-01-31`, the truthy checks at the top of `parseOrFail` evaluate the array as truthy (non-empty) and the one-sided guard does not reject it (both halves of the XOR are false for `truthy && truthy`). The code falls through to `isValidDate($request->start_date)`, which throws `TypeError: isValidDate(): Argument #1 ($date) must be of type string, array given` — Laravel surfaces this as HTTP 500.

Verified locally with a hand-built `$_GET`:
```
array(1) { [0]=> string(10) "2026-01-01" }
string(10) "2026-01-31"
one-sided check: false
TypeError: isValidDate(): Argument #1 ($date) must be of type string, array given
```

The Laravel validation framework (`$request->validate([...])`) would have rejected this at the boundary because the `string` rule auto-coerces and rejects arrays. Raw property access on `Request` does not — `Request::input('start_date')` returns whatever PHP parsed from the query string, and `?start_date[]=…` parses to an array.

This is the same class of bug round-4 issue 012 fixed for the `start_date=garbage` case (500 → 422). The fix needs the same defensive coercion for array inputs.

**Suggested fix:** coerce with `$request->string('start_date')` (which returns an `Illuminate\Support\Stringable` and is array-safe) or add an `is_string` early-bail before the type-strict `isValidDate` call:

```php
$start = $request->start_date;
$end   = $request->end_date;

if (($start && !$end) || (!$start && $end)) {
    return response()->json([
        'message' => 'Os parâmetros "start_date" e "end_date" devem ser informados juntos.',
        'errors' => ['start_date' => 'Informe start_date e end_date juntos, ou nenhum dos dois.'],
    ], 422);
}

if (! is_string($start) || ! is_string($end)) {
    return response()->json([
        'message' => 'Os parâmetros "start_date" e "end_date" devem ser strings.',
        'errors' => ['start_date' => 'Parâmetros inválidos.'],
    ], 422);
}
```

A test should accompany the fix to lock in the new behaviour:

```php
public function test_rejects_array_valued_date_params(): void
{
    $response = $this->actingAs($this->user)
        ->getJson('/api/reports?start_date[]=2026-01-01&end_date=2026-01-31');

    $response->assertStatus(422);
}
```

If the round-5 fix to issue 018 is applied (throw `ValidationException` instead of returning `JsonResponse`), the response body should be `throw ValidationException::withMessages(['start_date' => ['Parâmetros inválidos.']]);` and the test asserts `assertJsonValidationErrors(['start_date'])` as for the other rejection tests.

## Triage

- Decision: `VALID`
- Notes: The issue is valid. `$request->start_date` returns an array when `?start_date[]=…` is used, causing TypeError 500 in `isValidDate(string $date)`. Fixed by adding `is_string()` checks after both-empty guard and before `isValidDate()` calls, throwing `ValidationException` (422). Test added in `ReportsTest::test_rejects_array_valued_date_params`. All 26 tests pass.
