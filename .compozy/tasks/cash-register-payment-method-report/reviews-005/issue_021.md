---
provider: manual
pr:
round: 5
round_created_at: 2026-06-15T02:23:39Z
status: resolved
file: tests/Feature/Api/ReportsTest.php
line: 426
severity: medium
author: claude-code
provider_ref:
---

# Issue 021: `env('RUN_SLOW_TESTS')` boolean coercion runs the benchmark when set to `"false"`

## Review Comment

`test_payment_methods_responds_under_one_second` (line 424-456) gates the 5,000-row benchmark behind an env var:

```php
if (! env('RUN_SLOW_TESTS', false)) {
    $this->markTestSkipped('Performance benchmark; set RUN_SLOW_TESTS=1.');
}
```

The intent is "skip unless the operator explicitly opts in with `RUN_SLOW_TESTS=1`." The implementation is broken for several common shell values:

- `RUN_SLOW_TESTS=1`  → `env()` returns `"1"`, `! "1"` is `false`, **test runs** ✓
- `RUN_SLOW_TESTS=0`  → `env()` returns `"0"`, `! "0"` is `true`, **test skips** ✓
- `RUN_SLOW_TESTS=true`  → `env()` returns `"true"`, `! "true"` is `false`, **test runs** ✓
- `RUN_SLOW_TESTS=false`  → `env()` returns `"false"`, `! "false"` is `false`, **test runs** ✗ (operator expected "skip")
- `RUN_SLOW_TESTS=` (empty)  → `env()` returns `""`, `! ""` is `true`, **test skips** ✓
- `RUN_SLOW_TESTS=yes`  → `env()` returns `"yes"`, `! "yes"` is `false`, **test runs** (probably fine but undocumented)

Verified locally:
```
$ php -r 'var_dump(! "0");'     # bool(true)
$ php -r 'var_dump(! "false");' # bool(false)
$ php -r 'var_dump(! "1");'     # bool(false)
$ php -r 'var_dump(! "");'      # bool(true)
```

The "false" case is the real problem: an operator on nightly CI who wants to *opt out* of the slow test by setting `RUN_SLOW_TESTS=false` will get the opposite of what they want — the test runs, 5,000 rows are inserted, and the 1-second SLA is asserted. The same operator with `RUN_SLOW_TESTS=0` correctly skips. The two forms of "off" must agree, and they don't.

The second argument `env('RUN_SLOW_TESTS', false)` is also misleading: `env()` returns `string|false` in Laravel (not `bool`), so the default `false` is the same as `env('RUN_SLOW_TESTS')` returning `false` for an unset variable. The string-typed behavior the code relies on is the same either way, but the default value is confusing.

**Suggested fix:** strict equality with `"1"`, which is the Laravel idiom for env-gated features and matches the test's own skip message ("set `RUN_SLOW_TESTS=1`"):

```php
if (env('RUN_SLOW_TESTS') !== '1') {
    $this->markTestSkipped('Performance benchmark; set RUN_SLOW_TESTS=1.');
}
```

This is unambiguous: any value other than the literal string `"1"` skips. `0`, `false`, `""`, `null`, `yes`, unset — all skip. Only `RUN_SLOW_TESTS=1` runs. The skip message already tells the operator what to do.

Optionally, document the supported values in the test docblock so a future operator reading the test does not have to trace the env-handling logic.

## Triage

- Decision: `VALID`
- Notes: `env('RUN_SLOW_TESTS', false)` returns a string. Using `!` on a non-empty string `"false"` coerces to `false`, so `RUN_SLOW_TESTS=false` runs the benchmark instead of skipping it. Fixed by using strict comparison `env('RUN_SLOW_TESTS') !== '1'`, which is the idiomatic Laravel pattern: only the literal string `"1"` enables the test; everything else (including `"false"`, `"0"`, unset, empty, etc.) skips it.
