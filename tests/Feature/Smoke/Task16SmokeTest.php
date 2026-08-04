<?php

namespace Tests\Feature\Smoke;

use App\Actions\Fortify\CreateNewUser;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Billing\PlanEntitlement;
use App\Services\TenantManager;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Manual smoke evidence for task_16 (final verification).
 *
 * Each test exercises one user journey from the task spec:
 *  - 16.6 new signup produces a 14-day trial
 *  - 16.7 cap exceed on /api/customers returns 422 with structured payload
 *  - 16.8 super-admin bypass on a basic plan with max_customers = 0
 *  - 16.9 php artisan subscriptions:expire-trials transitions a past-trial sub
 *  - 16.10 /admin/audit-log shows subscription.trial_expired with actor=null, metadata.system=true
 */
class Task16SmokeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PlanSeeder::class);
    }

    public function test_16_6_new_signup_produces_14_day_trial(): void
    {
        echo "\n=== 16.6 SMOKE: new signup produces a 14-day trial ===\n";

        TenantManager::clearCurrentTenant();

        $basic = Plan::where('slug', 'basic')->firstOrFail();
        $this->assertSame(14, $basic->trial_days, 'basic plan must have trial_days=14');
        echo "basic plan trial_days: {$basic->trial_days}\n";

        $action = app(CreateNewUser::class);
        $email = 'signup_'.Str::random(8).'@neezor.com';
        $user = $action->create([
            'name' => 'Sign Up Smoke',
            'salon_name' => 'Smoke Salão '.Str::random(6),
            'email' => $email,
            'password' => 'password',
            'password_confirmation' => 'password',
            'terms' => true,
            'form_rendered_at' => (int) round(microtime(true) * 1000) - 3000,
        ]);

        $sub = Subscription::withoutGlobalScope('organization')
            ->where('organization_id', $user->organizations()->first()->id)
            ->where('status', 'trialing')
            ->firstOrFail();

        $days = (int) round(abs($sub->trial_ends_at->diffInSeconds($sub->created_at, true)) / 86400);
        $this->assertSame(14, $days, 'fresh signup subscription must have a 14-day trial');
        echo "Fresh signup subscription trial length: {$days} days\n";
        echo "PASS\n";
    }

    public function test_16_7_cap_exceed_on_api_customers_returns_422_with_structured_payload(): void
    {
        echo "\n=== 16.7 SMOKE: cap exceed on /api/customers returns 422 with structured payload ===\n";

        $org = Organization::factory()->create();
        $user = User::factory()->create();
        $user->organizations()->attach($org, ['role' => 'admin']);
        $user->update(['current_organization_id' => $org->id]);

        // Attach a subscription to the basic plan with max_customers=0
        $plan = Plan::where('slug', 'basic')->firstOrFail();
        Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => null,
            'started_at' => Carbon::now(),
        ]);
        $plan->update(['features' => ['max_customers' => 0, 'max_professionals' => 5, 'max_users' => 3, 'max_services' => 20]]);
        echo "Tenant org: id={$org->id} with basic plan max_customers=0\n";

        $response = $this->actingAs($user)->postJson('/api/customers', [
            'name' => 'Cap Exceed Customer',
            'phone' => '11999999999',
        ]);

        echo "HTTP status: {$response->status()}\n";
        echo 'Response body: '.substr($response->getContent(), 0, 400)."\n";

        $response->assertStatus(422)
            ->assertJson([
                'error' => 'plan_limit_exceeded',
                'resource' => 'customers',
                'limit' => 0,
                'used' => 0,
            ]);

        $this->assertSame(0, Customer::where('organization_id', $org->id)->count(), 'no customer must be created');
        echo "PASS\n";
    }

    public function test_16_8_super_admin_bypass_works_with_max_customers_zero(): void
    {
        echo "\n=== 16.8 SMOKE: super-admin bypass on basic plan with max_customers=0 ===\n";

        $org = Organization::factory()->create();
        $super = User::factory()->create(['is_super_admin' => true]);
        $super->organizations()->attach($org, ['role' => 'admin']);
        $super->update(['current_organization_id' => $org->id]);

        $plan = Plan::where('slug', 'basic')->firstOrFail();
        Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'active',
            'trial_ends_at' => null,
            'started_at' => Carbon::now(),
        ]);
        $plan->update(['features' => ['max_customers' => 0, 'max_professionals' => 5, 'max_users' => 3, 'max_services' => 20]]);
        echo "Super-admin: id={$super->id}\n";
        echo "Plan: basic with max_customers=0\n";

        // Sanity: PlanEntitlement must report canAdd=true for super-admin
        TenantManager::setCurrentTenant($org);
        auth()->login($super);
        $entitlement = PlanEntitlement::for($org);
        $canAdd = $entitlement->canAdd('customers');
        echo 'PlanEntitlement::canAdd(customers) for super-admin: '.($canAdd ? 'true' : 'false')."\n";
        $this->assertTrue($canAdd, 'super-admin must bypass cap');

        $response = $this->actingAs($super)->postJson('/api/customers', [
            'name' => 'Bypass Customer',
            'phone' => '11999999999',
        ]);

        echo "HTTP status: {$response->status()}\n";

        $response->assertStatus(201);
        $this->assertSame(1, Customer::where('organization_id', $org->id)->count(), 'bypass customer must be created');
        echo "Customer created successfully (status 201)\n";
        echo "PASS\n";
    }

    public function test_16_9_subscriptions_expire_trials_transitions_past_trial(): void
    {
        echo "\n=== 16.9 SMOKE: subscriptions:expire-trials transitions past-trial sub ===\n";

        TenantManager::clearCurrentTenant();

        $org = Organization::factory()->create();
        $plan = Plan::where('slug', 'basic')->firstOrFail();
        $sub = Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'trial_ends_at' => Carbon::now()->subDay(),
            'started_at' => Carbon::now()->subDays(20),
        ]);
        echo "Subscription: id={$sub->id} status={$sub->status} trial_ends_at={$sub->trial_ends_at->toIso8601String()}\n";
        echo "Organization: id={$org->id} status={$org->status}\n";

        $auditBefore = AuditLog::where('action', 'subscription.trial_expired')->count();
        echo "Audit rows before run: {$auditBefore}\n";

        $exit = Artisan::call('subscriptions:expire-trials');
        echo "Command exit code: {$exit}\n";
        echo 'Command output: '.trim(Artisan::output())."\n";

        $sub->refresh();
        $org->refresh();
        echo "After run: subscription.status={$sub->status}, organization.status={$org->status}\n";

        $this->assertSame(0, $exit, 'command must exit 0');
        $this->assertSame('suspended', $sub->status, 'subscription must be suspended');
        $this->assertSame('suspended', $org->status, 'organization must be suspended');

        $auditAfter = AuditLog::where('action', 'subscription.trial_expired')->count();
        echo "Audit rows after run: {$auditAfter}\n";
        $this->assertSame($auditBefore + 1, $auditAfter, 'one audit row must be added');
        echo "PASS\n";
    }

    public function test_16_10_audit_log_shows_subscription_trial_expired_with_null_actor_system_metadata(): void
    {
        echo "\n=== 16.10 SMOKE: /admin/audit-log shows subscription.trial_expired with actor=null, metadata.system=true ===\n";

        TenantManager::clearCurrentTenant();

        $org = Organization::factory()->create();
        $plan = Plan::where('slug', 'basic')->firstOrFail();
        Subscription::create([
            'organization_id' => $org->id,
            'plan_id' => $plan->id,
            'status' => 'trialing',
            'trial_ends_at' => Carbon::now()->subDay(),
            'started_at' => Carbon::now()->subDays(20),
        ]);

        Artisan::call('subscriptions:expire-trials');

        $log = AuditLog::where('action', 'subscription.trial_expired')
            ->where('target_type', Organization::class)
            ->where('target_id', $org->id)
            ->latest('id')
            ->firstOrFail();

        echo "Audit log row:\n";
        echo "  id: {$log->id}\n";
        echo "  action: {$log->action}\n";
        echo '  actor_id: '.var_export($log->actor_id, true)."\n";
        echo "  target_type: {$log->target_type}\n";
        echo "  target_id: {$log->target_id}\n";
        echo '  metadata: '.json_encode($log->metadata, JSON_PRETTY_PRINT)."\n";

        $this->assertNull($log->actor_id, 'actor_id must be null');
        $this->assertTrue($log->metadata['system'] ?? false, 'metadata.system must be true');
        $this->assertSame('scheduler', $log->metadata['source'] ?? null, 'metadata.source must be scheduler');

        // Verify the row is filterable from the admin audit-log page
        $super = User::factory()->create(['is_super_admin' => true]);
        $response = $this->actingAs($super)->get('/admin/audit-log?action=subscription.trial_expired');
        $response->assertOk();
        echo "/admin/audit-log?action=subscription.trial_expired HTTP status: {$response->status()}\n";
        echo "PASS\n";
    }
}
