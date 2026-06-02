# TechSpec: LGPD Legal Pages

## Executive Summary

This implementation enables Jetstream's `termsAndPrivacyPolicyFeature`, creates a `consent_logs` audit trail table and a `config` key-value table for document versioning, adds a Vue re-consent banner with a server-side middleware fallback, and delivers a "Meus Dados" self-service page for data export and correction.

**Primary trade-off:** Using a `config` database table for version storage adds a database dependency but allows non-technical updates to legal document versions without code deployment. Using a dual Vue+middleware approach for re-consent adds complexity but provides both smooth UX and server-side enforcement.

## System Architecture

### Component Overview

| Component | Type | Purpose |
|-----------|------|---------|
| `ConsentLog` | Eloquent Model | Audit trail: every acceptance event (who, when, IP, version) |
| `Config` | Eloquent Model | Key-value store for `terms_version` and `policy_version` |
| `ConfigService` | Service Class | Typed access to config values (`currentTermsVersion()`, `currentPolicyVersion()`) |
| `LegalService` | Service Class | Consent checking: `userNeedsReconsent()`, `recordConsent()`, `latestConsent()` |
| `AppReconsentBanner.vue` | Vue Component | Reusable banner/overlay component injected in `AppLayout` |
| `EnsureReconsentMiddleware` | HTTP Middleware | Server-side enforcement: blocks access if user has not re-accepted updated terms |
| `ReconsentController` | API Controller | Handles re-consent POST: records new consent, clears session flag |
| `MyData.vue` | Inertia Page | "Meus Dados" self-service page: data correction form + export buttons |
| `DataExportController` | API Controller | Generates JSON and CSV exports of user profile + organization membership |
| `ConsentSeeder` | Seeder | Seeds initial `terms_version = 1.0.0` and `policy_version = 1.0.0` |

**Data flow:**
1. Registration → `CreateNewUser` creates user → `LegalService::recordConsent()` writes two `consent_logs` rows (terms + policy) → user redirected to dashboard
2. On every authenticated request → `HandleInertiaRequests` calls `LegalService::userNeedsReconsent()` → injects `needs_reconsent` into Inertia props
3. If `needs_reconsent` → `AppReconsentBanner` renders → user re-accepts → `ReconsentController` records new consent
4. If blocking state → `EnsureReconsentMiddleware` redirects to `/consent-required` Inertia page

## Implementation Design

### Core Interfaces

**LegalService — consent checking and recording:**

```php
class LegalService
{
    public function recordConsent(User $user, ?int $organizationId, Request $request): void;
    public function latestConsent(User $user, string $type): ?ConsentLog;
    public function userNeedsReconsent(User $user): bool;
    public function currentTermsVersion(): string;
    public function currentPolicyVersion(): string;
}
```

**ConfigService — typed version access:**

```php
class ConfigService
{
    public function get(string $key): ?string;
    public function set(string $key, string $value): void;
    public function currentTermsVersion(): string;
    public function currentPolicyVersion(): void;
}
```

### Data Models

**consent_logs migration:**

```php
Schema::create('consent_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->constrained()->cascadeOnDelete();
    $table->foreignId('organization_id')->nullable()->constrained()->nullOnDelete();
    $table->enum('consent_type', ['terms', 'policy']);
    $table->string('version'); // semver, e.g., '1.0.0'
    $table->string('ip_address', 45)->nullable();
    $table->text('user_agent')->nullable();
    $table->timestamp('accepted_at');
    $table->timestamps();

    $table->index(['user_id', 'consent_type']);
    $table->index(['user_id', 'accepted_at']);
});
```

**config migration:**

```php
Schema::create('config', function (Blueprint $table) {
    $table->id();
    $table->string('key')->unique();
    $table->string('value');
    $table->timestamps();
});
```

**ConsentLog model:**

```php
class ConsentLog extends Model
{
    use BelongsToOrganization;

    protected $fillable = [
        'user_id', 'organization_id', 'consent_type',
        'version', 'ip_address', 'user_agent', 'accepted_at',
    ];

    protected $casts = ['accepted_at' => 'datetime'];
}
```

### API Endpoints

| Method | Path | Controller | Purpose |
|--------|------|------------|---------|
| GET | `/consent-required` | Inertia page | Blocked page shown when user must re-accept |
| POST | `/api/consent/reconsent` | `ReconsentController@store` | Records new consent, clears session flag |
| GET | `/api/my-data` | `MyDataController@show` | Returns user profile + organization membership as JSON |
| POST | `/api/my-data/export` | `MyDataController@export` | Streams JSON or CSV export file |
| PUT | `/api/my-data` | `MyDataController@update` | Updates user profile (name, phone, document) |

## Integration Points

- **Jetstream**: Uncomment `Features::termsAndPrivacyPolicy()` in `config/jetstream.php`. This registers `/terms-of-service` and `/privacy-policy` routes and enables the registration checkbox.
- **Inertia/Middleware**: `HandleInertiaRequests::share()` injects `needs_reconsent` and `reconsent_deadline` into all authenticated page props.
- **TenantMiddleware**: `EnsureReconsentMiddleware` runs after `TenantMiddleware` in the `auth.web` pipeline.
- **Markdown rendering**: Jetstream's existing `TermsOfServiceController` and `PrivacyPolicyController` handle markdown-to-HTML rendering via `Str::markdown()`. No changes needed.
- **Markdown files**: Create `resources/markdown/pt-BR/terms.md` and `policy.md` with full LGPD-compliant Portuguese content.

## Impact Analysis

| Component | Impact | Description | Required Action |
|-----------|--------|-------------|-----------------|
| `config/jetstream.php` | Modified | Enable `termsAndPrivacyPolicy()` feature | Uncomment line |
| `app/Actions/Fortify/CreateNewUser.php` | Modified | Hook consent logging after user creation | Add `LegalService::recordConsent()` call |
| `app/Http/Middleware/HandleInertiaRequests.php` | Modified | Inject `needs_reconsent` prop | Add `LegalService::userNeedsReconsent()` check |
| `app/Http/Kernel.php` | Modified | Register `EnsureReconsentMiddleware` | Add to `auth.web` middleware group |
| `resources/js/Layouts/AppLayout.vue` | Modified | Add `AppReconsentBanner` component | Import and mount globally |
| `resources/js/Pages/Welcome.vue` | Modified | Fix footer links | Replace `href="#"` with real routes |
| `resources/markdown/terms.md` | Replaced | Full Portuguese terms content | Write with legal team |
| `resources/markdown/policy.md` | Replaced | Full Portuguese privacy policy | Write with legal team |
| `resources/markdown/pt-BR/terms.md` | New | Localized Portuguese terms | Create dir + file |
| `resources/markdown/pt-BR/policy.md` | New | Localized Portuguese policy | Create dir + file |
| `app/Models/ConsentLog.php` | New | Consent audit model | Create |
| `app/Models/Config.php` | New | Config key-value model | Create |
| `app/Services/LegalService.php` | New | Consent logic service | Create |
| `app/Services/ConfigService.php` | New | Config access service | Create |
| `app/Http/Controllers/MyDataController.php` | New | Data rights controller | Create |
| `app/Http/Controllers/ReconsentController.php` | New | Re-consent handler | Create |
| `app/Http/Middleware/EnsureReconsentMiddleware.php` | New | Server-side blocking | Create |
| `resources/js/Components/AppReconsentBanner.vue` | New | Re-consent UI | Create |
| `resources/js/Pages/ConsentRequired.vue` | New | Blocked page | Create |
| `resources/js/Pages/MyData.vue` | New | Meus Dados page | Create |
| Database migrations | New | `consent_logs`, `config` tables | Create |
| Database seeders | Modified | Seed initial versions | Add `ConsentSeeder` |

## Testing Approach

### Unit Tests

- `LegalServiceTest`: Test `userNeedsReconsent()` — with current version, older version, no consent record
- `LegalServiceTest`: Test `recordConsent()` — verifies both terms and policy entries created
- `ConfigServiceTest`: Test `get()` / `set()` / `currentTermsVersion()`
- `ConsentLog` model: Test relationship to User

### Integration / Feature Tests

- `RegistrationTest`: Verify two `consent_logs` rows created on registration (terms + policy)
- `ConsentFlowTest`: Test re-consent banner appears for outdated consent, POST to `/api/consent/reconsent` creates new records
- `DataExportTest`: Test `/api/my-data` returns correct JSON, test `/api/my-data/export` streams both formats
- `DataCorrectionTest`: Test PUT `/api/my-data` updates user fields correctly
- `ReconsentMiddlewareTest`: Test blocked user is redirected when terms change and deadline passed

## Development Sequencing

### Build Order

1. **Database migrations** — no dependencies. Creates `consent_logs` and `config` tables.
2. **Models + Services** — depends on step 1. Create `ConsentLog`, `Config` models, `LegalService`, `ConfigService`.
3. **Enable Jetstream feature** — depends on step 2. Uncomment `Features::termsAndPrivacyPolicy()` in `config/jetstream.php`. Jetstream registers routes automatically.
4. **Legal markdown content** — depends on step 3. Write `resources/markdown/pt-BR/terms.md` and `policy.md` (and fallback `terms.md`, `policy.md`). Run `ConsentSeeder` to set initial versions.
5. **Consent logging on registration** — depends on step 2. Modify `CreateNewUser` to call `LegalService::recordConsent()` after user creation.
6. **Footer links** — depends on step 3. Replace `href="#"` in `Welcome.vue` with `route('terms.show')` and `route('policy.show')`.
7. **Inertia re-consent prop** — depends on step 2. Modify `HandleInertiaRequests` to inject `needs_reconsent` and `reconsent_deadline`.
8. **Re-consent Vue component** — depends on step 7. Create `AppReconsentBanner.vue` and mount in `AppLayout.vue`. Create `ConsentRequired.vue` page.
9. **EnsureReconsentMiddleware** — depends on step 7. Create middleware, register in `Kernel.php` after `TenantMiddleware`.
10. **Re-consent API endpoint** — depends on step 2, step 7. Create `ReconsentController` and `POST /api/consent/reconsent` route.
11. **My Data page** — depends on step 2. Create `MyData.vue` page, `MyDataController`, and API routes.
12. **Update existing tests** — depends on all above. Ensure `RegistrationTest` and auth tests still pass.
13. **Feature tests** — depends on all above. Write `ConsentFlowTest`, `DataExportTest`, `DataCorrectionTest`.

### Technical Dependencies

- **Organization creation during registration** (known gap): The current `CreateNewUser` does not create an Organization. Consent logging should record `organization_id` after this is fixed. Track as a separate task.
- **Redis for session caching**: `EnsureReconsentMiddleware` uses session/cache to store re-consent status. Works without Redis (falls back to DB), but Redis is recommended for performance.

## Monitoring and Observability

- **Consent events**: Log `consent.recorded` events with `user_id`, `consent_type`, `version` via Laravel's logger at `info` level
- **Consent metrics**: Track `consent_logs.created` count per day as a custom metric
- **Re-consent rate**: Percentage of users who re-accept within the 7-day grace period
- **Data export usage**: Count of `/api/my-data/export` requests per day

## Technical Considerations

### Key Decisions

| Decision | Choice | Rationale | Trade-off |
|----------|--------|-----------|-----------|
| Consent storage | Single table with `consent_type` enum | Complete audit trail, supports both document types, flexible | One additional model/table |
| Version storage | `config` database table | Non-technical updates without deployment | Database dependency |
| Re-consent mechanism | Vue component + middleware | Smooth UX + server-side enforcement | More moving parts |
| Export scope | User profile + org membership only | Focused on data subject, fast, clear ownership | Excludes business data |
| Markdown localization | `resources/markdown/pt-BR/` directory | Jetstream supports locale subdirectories automatically | Fallback to root files must exist |

### Known Risks

- **Legal document accuracy**: Content must be reviewed by a Brazilian privacy lawyer. Starting legal review in parallel with implementation (Step 4 can run concurrently with Steps 1-3).
- **Existing users with no consent record**: On first deploy, all existing authenticated users will trigger re-consent on their next login (the middleware will see no consent_logs entry). This is the intended behavior — legacy users must accept new terms.
- **Organization ID in consent_logs**: Currently, registration does not create an Organization (known gap). Consent logs will have `organization_id = null` until this is fixed. The `ConsentSeeder` should seed initial versions; existing users will need a separate migration to backfill `organization_id` once org creation is added to registration.

## Architecture Decision Records

- [ADR-001: Full compliance suite approach](adrs/adr-001.md) — One-release delivery of all components
- [ADR-002: Direct relationship scope](adrs/adr-002.md) — Legal documents cover only Neezor ↔ salon owner relationship
- [ADR-003: Self-service data rights](adrs/adr-003.md) — Full self-service via dashboard rather than email-only
- [ADR-004: Mandatory re-consent with gentle block](adrs/adr-004.md) — 7-day grace period then soft block
- [ADR-005: Consent logging data model](adrs/adr-005.md) — Single `consent_logs` table with `consent_type` enum
- [ADR-006: Terms version storage](adrs/adr-006.md) — Config database table for version values
- [ADR-007: Re-consent flow implementation](adrs/adr-007.md) — Vue component + middleware dual-layer approach
- [ADR-008: Data export scope](adrs/adr-008.md) — User profile + organization membership only, JSON + CSV
