# Task Memory: task_14.md

## Objective Snapshot

Create `make:super-admin` artisan command and polish top-bar Admin Console link in AppLayout.vue.

## Decisions

- Used `getName()` + `getDefinition()->hasArgument()/hasOption()` to assert signature (Command has no `getSignature()` method)
- Used `$this->expectException(RuntimeException::class)` for missing-required-argument test (Symfony throws, artisan runner doesn't catch)
- Used `assertInertia(fn ($page) => $page->where(...))` for UI conditional tests (Inertia `data-page` JSON is HTML-escaped, raw assertStringContainsString fails)

## Surfaces

- `app/Console/Commands/MakeSuperAdmin.php` — new file
- `resources/js/Layouts/AppLayout.vue` — updated import + link pill style
- `tests/Feature/Console/MakeSuperAdminTest.php` — new file (6 tests)
- `tests/Feature/Admin/InertiaAdminPageTest.php` — added 2 tests

## Errors / Corrections

- `Command::getSignature()` does not exist; use `getName()` + `getDefinition()` instead
- `$this->artisan('make:super-admin')` without required argument throws RuntimeException from Symfony, not caught by `assertFailed()`
- Inertia `data-page` JSON is HTML-entity encoded in raw response; `assertStringContainsString('"is_super_admin":true', $content)` fails; use `assertInertia` instead
