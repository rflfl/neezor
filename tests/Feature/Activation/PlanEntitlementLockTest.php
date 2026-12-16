<?php

namespace Tests\Feature\Activation;

use App\Http\Controllers\Admin\Billing\PlanController;
use App\Http\Requests\Admin\Billing\UpdatePlanRequest;
use App\Models\AuditLog;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlanEntitlementLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_cap_update_rereads_plan_and_only_queries_plan_and_audit(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        $plan = Plan::factory()->create(['name' => 'stale', 'price_cents' => 12000]);
        DB::table('plans')->where('id', $plan->id)->update(['name' => 'current']);
        $request = \Mockery::mock(UpdatePlanRequest::class);
        $request->shouldReceive('validated')->once()->andReturn(['features' => ['max_services' => 8]]);
        DB::enableQueryLog();
        app(PlanController::class)->update($request, $plan);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        $sql = strtolower(implode(' ', array_column($queries, 'query')));
        $this->assertStringNotContainsString('organizations', $sql);
        $this->assertStringNotContainsString('subscriptions', $sql);
        $this->assertSame(8, $plan->fresh()->features->max_services);
        $this->assertNull($plan->fresh()->features->max_customers);
        $this->assertSame(12000, $plan->fresh()->price_cents);
        $audit = AuditLog::where('action', 'plan.update')->firstOrFail();
        $this->assertSame('current', $audit->metadata['before']['name']);
        $this->assertSame(8, $audit->metadata['after']['features']['max_services']);
        $this->assertNull($audit->metadata['after']['features']['max_customers']);
    }

    public function test_mrr_validation_uses_locked_current_price(): void
    {
        $this->actingAs(User::factory()->superAdmin()->create());
        config(['billing.mrr_change_threshold' => 0.1]);
        $plan = Plan::factory()->create(['price_cents' => 10000]);
        Subscription::factory()->create(['plan_id' => $plan->id, 'status' => 'active']);
        DB::table('plans')->where('id', $plan->id)->update(['price_cents' => 20000]);
        $request = \Mockery::mock(UpdatePlanRequest::class);
        $request->shouldReceive('validated')->once()->andReturn(['price_cents' => 21000]);
        app(PlanController::class)->update($request, $plan);
        $this->assertSame(21000, $plan->fresh()->price_cents);
        $audit = AuditLog::where('action', 'plan.update')->firstOrFail();
        $this->assertSame(20000, $audit->metadata['before']['price_cents']);
        $this->assertSame(21000, $audit->metadata['after']['price_cents']);
    }
}
