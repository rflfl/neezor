---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: app/Support/DateRange.php
line: 11
severity: high
author: claude-code
provider_ref:
---

# Issue 018: `DateRange::parseOrFail` returns `array|JsonResponse` instead of throwing

## Review Comment

`DateRange::parseOrFail` (line 11) is declared `: array|JsonResponse` and constructs 422 `JsonResponse` objects on validation failure. The only call site (`ReportsController.php:24-28`) has to write:

```php
$dates = DateRange::parseOrFail($request);
if ($dates instanceof JsonResponse) {
    return $dates;
}
[$startDate, $endDate] = $dates;
```

This is the only "parse or fail" helper in the codebase that returns an HTTP response. The rest of the project follows the Laravel convention of throwing `ValidationException::withMessages([...])` and letting the framework render the 422 — see `app/Http/Controllers/Api/DailyServiceEntryController.php:130,136` and the `FormRequest` validation pattern used throughout.

The union return type has three concrete problems:

1. **Fragile call sites.** A future caller that forgets the `instanceof` check will try to destructure a `JsonResponse` as `array`, producing a `TypeError` at runtime and HTTP 500 to the client. There is no static type hint that prevents it.
2. **Inconsistent error shape.** `response()->json([...], 422)` returns `{message, errors: {field: "single string"}}`. `ValidationException`'s default JSON shape is `{message, errors: {field: ["string", ...]}}` — the field value is an array of messages. The current tests pass `assertJsonValidationErrors` because that helper only checks key presence, but a future consumer expecting the standard Laravel shape (e.g. `vee-validate` on the front-end) will silently mis-parse the body.
3. **No way to chain.** A helper that throws composes with other validators; a helper that returns a response short-circuits the controller flow. If a future feature needs to validate date range *and* a third parameter, the caller has to merge two `JsonResponse` objects by hand.

**Suggested fix:** rewrite the helper to throw and drop the union type.

```php
public static function parseOrFail(Request $request): array
{
    if (($request->start_date xor $request->end_date)) {
        throw ValidationException::withMessages([
            'start_date' => ['Informe start_date e end_date juntos, ou nenhum dos dois.'],
        ]);
    }
    if (! $request->start_date) {
        return [Carbon::today()->startOfMonth(), Carbon::today()->endOfMonth()];
    }
    $errors = [];
    if (! self::isValidDate($request->start_date)) {
        $errors['start_date'] = 'Parâmetro "start_date" inválido. Use o formato YYYY-MM-DD.';
    }
    if (! self::isValidDate($request->end_date)) {
        $errors['end_date'] = 'Parâmetro "end_date" inválido. Use o formato YYYY-MM-DD.';
    }
    if (empty($errors) && $request->end_date < $request->start_date) {
        $errors['end_date'] = 'A data final deve ser maior ou igual à data inicial.';
    }
    if ($errors) {
        throw ValidationException::withMessages($errors);
    }
    return [
        Carbon::parse($request->start_date)->startOfDay(),
        Carbon::parse($request->end_date)->endOfDay(),
    ];
}
```

The controller collapses to `[$startDate, $endDate] = DateRange::parseOrFail($request);` — the existing 6 `ReportsTest` cases (invalid format, Feb 30, start > end, one-sided, no-date default) continue to assert 422 + key presence, because Laravel's exception handler converts the thrown exception to the standard JSON shape.

The `$request->end_date < $request->start_date` comparison uses string ordering on `YYYY-MM-DD` values, which is the same as chronological ordering for that format — leave as-is.

## Triage

- Decision: `valid`
- Notes: The issue correctly identifies that returning `JsonResponse` instead of throwing `ValidationException` is fragile, inconsistent with project conventions (see `DailyServiceEntryController`, `FormRequest` patterns), and produces non-standard error shapes (string vs array under `errors.*`). The suggested fix was implemented: `parseOrFail` now throws `ValidationException::withMessages()` (return type narrowed to `: array`), and `ReportsController::__invoke` destructures directly without the `instanceof` guard. All 16 ReportsTest tests pass, including the 6 date validation cases that assert 422 + `assertJsonValidationErrors`.
