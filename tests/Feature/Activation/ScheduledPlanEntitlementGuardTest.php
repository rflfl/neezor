<?php

namespace Tests\Feature\Activation;

use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ScheduledPlanEntitlementGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_change_updates_plan_fallback_period_and_audit_without_price_change(): void
    {
        $this->travelTo(now()->startOfSecond());
        $before = TenantManager::getCurrentTenant();
        $old = Plan::factory()->create(['slug' => 'old']);
        $next = Plan::factory()->create(['slug' => 'next', 'price_cents' => 12345]);
        $org = Organization::factory()->create(['plan' => 'old']);
        $sub = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $old->id, 'status' => 'active', 'scheduled_plan_id' => $next->id, 'scheduled_plan_starts_at' => now()->subMinute()]);
        $this->artisan('subscriptions:apply-scheduled-plan-changes')->assertExitCode(0);
        $sub->refresh();
        $this->assertSame($next->id, $sub->plan_id);
        $this->assertNull($sub->scheduled_plan_id);
        $this->assertNull($sub->scheduled_plan_starts_at);
        $this->assertSame('next', $org->fresh()->plan);
        $this->assertSame(now()->toDateTimeString(), $sub->current_period_start->toDateTimeString());
        $this->assertSame(now()->addMonth()->toDateTimeString(), $sub->current_period_end->toDateTimeString());
        $this->assertSame(12345, $next->fresh()->price_cents);
        $audit = AuditLog::where('action', 'subscription.scheduled_plan_applied')->firstOrFail();
        $this->assertSame(['system' => true, 'source' => 'scheduler', 'from_plan' => 'old', 'to_plan' => 'next', 'scheduled_plan_starts_at' => now()->subMinute()->toIso8601String()], $audit->metadata);
        $this->assertSame($before, TenantManager::getCurrentTenant());
    }

    public static function candidateChanges(): array
    {
        return [['postpone'], ['clear']];
    }

    #[DataProvider('candidateChanges')]
    public function test_candidate_changed_after_selection_is_not_applied(string $change): void
    {
        $old = Plan::factory()->create();
        $next = Plan::factory()->create();
        $org = Organization::factory()->create(['plan' => $old->slug]);
        $sub = Subscription::factory()->create(['organization_id' => $org->id, 'plan_id' => $old->id, 'scheduled_plan_id' => $next->id, 'scheduled_plan_starts_at' => now()->subMinute()]);
        $changed = false;
        $future = now()->addDay()->startOfSecond();
        DB::listen(function ($event) use (&$changed, $sub, $future, $change): void {
            if (! $changed && str_starts_with($event->sql, 'select') && str_contains($event->sql, 'scheduled_plan_starts_at') && str_contains($event->sql, 'is not null')) {
                $changed = true;
                DB::table('subscriptions')->where('id', $sub->id)->update($change === 'clear' ? ['scheduled_plan_id' => null, 'scheduled_plan_starts_at' => null] : ['scheduled_plan_starts_at' => $future]);
            }
        });
        $this->artisan('subscriptions:apply-scheduled-plan-changes')->assertExitCode(0);
        $this->assertTrue($changed);
        $this->assertSame($old->id, $sub->fresh()->plan_id);
        $this->assertSame($change === 'clear' ? null : $next->id, $sub->fresh()->scheduled_plan_id);
        $this->assertSame($change === 'clear' ? null : $future->toDateTimeString(), $sub->fresh()->scheduled_plan_starts_at?->toDateTimeString());
        $this->assertSame($old->slug, $org->fresh()->plan);
        $this->assertSame(0, AuditLog::where('action', 'subscription.scheduled_plan_applied')->count());
    }
}
