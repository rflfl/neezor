---
provider: manual
pr:
round: 4
round_created_at: 2026-06-11T03:41:17Z
status: resolved
file: tests/Feature/Api/DailyEntryApiTest.php
line: 319
severity: medium
author: claude-code
provider_ref:
---

# Issue 001: test_rejects_semantically_invalid_dates_with_422 does not pin response shape

## Review Comment

The new test added in this round (`test_rejects_semantically_invalid_dates_with_422`, line 319) checks only the HTTP status:

```php
// test
public function test_rejects_semantically_invalid_dates_with_422()
{
    $badDates = ['2026-13-45', '2026-01-32', '2026-00-01', '0000-01-01'];

    foreach ($badDates as $bad) {
        $this->actingAs($this->user)
            ->getJson("/api/daily-service-entries?date={$bad}")
            ->assertUnprocessable();
    }
}
```

The neighbouring test for the regex-rejection branch (`test_rejects_invalid_date_format_with_422`, line 311) does pin the response shape, after the round-3 issue 002 fix:

```php
$response->assertUnprocessable()
    ->assertJsonStructure(['message', 'errors' => ['date']])
    ->assertJsonFragment(['message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']);
```

The two tests now guard two distinct branches of the same controller method (regex shape vs `checkdate` calendar validity), but only one of them asserts the contract. A future refactor that strips the `errors` key from the `checkdate` branch — or accidentally reverts it to the round-2 shape (`{ message: ... }` without `errors`) — would pass CI silently, because the calendar-validity test does not look at the body.

The round-3 review explicitly recommended pinning the shape on both branches:

> "Add a one-line assertion to `test_rejects_invalid_date_format_with_422` (and the corresponding new test) so a future change to the response shape is caught by CI"

The new test added in this round is that "corresponding new test", but the shape assertion was not carried over.

**Fix:** make the two tests symmetric. Either add the structure assertion to the new test, or share a helper. The simplest, lowest-churn change is to copy the assertion pattern across:

```php
foreach ($badDates as $bad) {
    $this->actingAs($this->user)
        ->getJson("/api/daily-service-entries?date={$bad}")
        ->assertUnprocessable()
        ->assertJsonStructure(['message', 'errors' => ['date']])
        ->assertJsonFragment(['message' => 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.']);
}
```

A cleaner long-term option is a private helper on the test class — `private function assertInvalidDateResponse(TestResponse $r): void` — that both tests call. That removes the duplication of the shape contract across the two tests and gives a single point to update if the contract evolves (for example, if the controller later adopts a `code` field for the front-end to switch on).

## Triage

- Decision: `VALID`
- Notes: The test `test_rejects_semantically_invalid_dates_with_422` (line 322) uses a loop over bad dates but only asserts `assertUnprocessable()`. The controller returns the exact same response shape for both the regex branch (line 23-28) and the checkdate branch (line 31-36) — both return `{ message, errors: { date: [...] } }` with status 422. The neighboring test `test_rejects_invalid_date_format_with_422` does pin the response shape via `assertJsonStructure` and `assertJsonFragment`. This asymmetry means a future refactor of the checkdate branch response would pass CI silently. Fix: add matching `assertJsonStructure` and `assertJsonFragment` assertions inside the loop.
