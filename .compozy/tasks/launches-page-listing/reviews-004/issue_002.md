---
provider: manual
pr:
round: 4
round_created_at: 2026-06-11T03:41:17Z
status: resolved
file: app/Http/Controllers/Api/DailyServiceEntryController.php
line: 23
severity: low
author: claude-code
provider_ref:
---

# Issue 002: Duplicated 422 response body in the date-validation block

## Review Comment

The date-validation block at the top of `DailyServiceEntryController::index` (lines 22-38) has the same 5-line 422 response body in two branches that differ only in the trigger condition:

```php
if ($request->date) {
    if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date)) {
        $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
        return response()->json([
            'message' => $msg,
            'errors' => ['date' => [$msg]],
        ], 422);
    }
    [$y, $m, $d] = explode('-', $request->date);
    if (! checkdate((int) $m, (int) $d, (int) $y)) {
        $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
        return response()->json([
            'message' => $msg,
            'errors' => ['date' => [$msg]],
        ], 422);
    }
    $query->where('service_date', Carbon::parse($request->date));
}
```

The `$msg = '...'` and the `return response()->json([...], 422);` block are character-for-character identical in both branches. The user-facing message is hard-coded twice, and the response shape is hard-coded twice. If the message is ever reworded (e.g. to drop the explicit format hint, or to be localized) the change must be made in two places, and a future contributor is likely to update only one. The test pinning the message (`assertJsonFragment(['message' => 'Parâmetro "date" inválido...'])`) would not catch the inconsistency — it would only fail whichever branch the test happened to hit.

**Fix:** extract a small private helper on the controller, or — given the controller is otherwise small — collapse both checks into a single early-return that builds the response once. Two clean alternatives:

1. Private helper method:
   ```php
   private function invalidDateResponse(): \Illuminate\Http\JsonResponse
   {
       $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
       return response()->json([
           'message' => $msg,
           'errors' => ['date' => [$msg]],
       ], 422);
   }
   ```
   Used as `return $this->invalidDateResponse();` from both branches.

2. Combined condition with a single early-return:
   ```php
   if ($request->date) {
       $valid = preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date) === 1;
       if ($valid) {
           [$y, $m, $d] = explode('-', $request->date);
           $valid = checkdate((int) $m, (int) $d, (int) $y);
       }
       if (! $valid) {
           $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
           return response()->json([
               'message' => $msg,
               'errors' => ['date' => [$msg]],
           ], 422);
       }
       $query->where('service_date', Carbon::parse($request->date));
   }
   ```

   The combined form keeps the regex and `checkdate` checks visible in the order they execute, with one place to update the response.

The combined form is preferable here because it keeps the date-validation logic inline (no jump to a private method for a 7-line check) and matches the way the rest of the controller's `index` method reads top-to-bottom.

## Triage

- Decision: `VALID`
- Notes: Applied combined condition approach (alternative 2 from the review). The regex and checkdate checks remain visible in execution order, with a single 422 response block. No test changes needed — no behavior changed, only duplication removed.
