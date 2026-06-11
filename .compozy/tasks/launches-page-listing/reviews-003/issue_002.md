---
provider: manual
pr:
round: 3
round_created_at: 2026-06-11T03:23:37Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 24
severity: medium
author: claude-code
provider_ref:
---

# Issue 002: New 422 response shape diverges from the project's { message, errors } pattern

## Review Comment

The round-2 fix returns a 422 with only a `message` field:

```php
return response()->json([
    'message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.',
], 422);
```

Every other 422 response in this same controller, and in the wider `app/Http/Controllers/Api/` directory, follows a different shape that includes an `errors` map keyed by the offending field:

```php
// app/Http/Controllers/Api/DailyServiceEntryController.php:73-77 (cash register closed)
return response()->json([
    'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
    'errors' => ['cash_register' => ['Não há caixa aberto']],
    'cash_register_state' => $status,
], 422);
```

Other controllers use the same shape — `CashRegisterController` (4 occurrences), `ServiceController` (2), `ServiceCategoryController` (1), `ExpenseCategoryController` (1), `CashTransactionController` (3), `ServicePackagePurchaseController` (1), `DailyServiceEntryController` (2, including the snippet above). The new response is the only 422 in the API tree that omits `errors`.

A client that integrates against the project — the Inertia/Vue front-end via the `useApi` composable, future mobile apps, integration tests — naturally branches on `response.data.errors` for field-level feedback (the same page that the Lançamentos fix touched reads `e.response?.data?.errors` in `saveEntry` at line 155 to populate its form error state). With the new shape, the field-level path is missing: the front-end has to parse `message` to recover the field name, which is brittle. The same front-end already handles this case correctly for the cash-register response — inconsistency makes that harder, not easier.

The round-2 review's suggested snippet intentionally included only `message` (mirroring what was asked), so this is a follow-on consistency issue, not a flaw in the fix that was applied.

**Fix:** align the new 422 with the project pattern. The same field, the same message, the same list-of-strings shape:

```php
if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date)) {
    $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
    return response()->json([
        'message' => $msg,
        'errors' => ['date' => [$msg]],
    ], 422);
}
```

If the round-3 issue 001 also lands (recommended), use the same shape on the calendar-validity branch:

```php
'errors' => ['date' => ['Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']],
```

Add a one-line assertion to `test_rejects_invalid_date_format_with_422` (and the corresponding new test) so a future change to the response shape is caught by CI:

```php
->assertJsonStructure(['message', 'errors' => ['date']]);
```

## Triage

- Decision: `valid`
- Root cause: Round-2 fix introduced a 422 response with only `message`, omitting the `errors` key required by the project pattern.
- Fix: Added `errors => ['date' => [$msg]]` to the response at DailyServiceEntryController.php:24-27, matching the shape used by all other 422 responses in the controller and API tree.
- Test: Added `assertJsonStructure(['message', 'errors' => ['date']])` to `test_rejects_invalid_date_format_with_422` in DailyEntryApiTest.php:316-317.
- Verification: Full test suite — 574 passed, 4 skipped (pre-existing Jetstream API token tests), 0 failures.
