<?php

namespace Tests\Feature\Api;

use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Support\PaymentMethod;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_payment_methods_groups_by_payment_method(): void
    {
        DailyServiceEntry::factory()->paid()->count(3)->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(2)->create([
            'payment_method' => 'cash',
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(1)->create([
            'payment_method' => 'credit',
            'gross_amount' => 200.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertJsonStructure([
            'payment_methods' => [
                '*' => ['method', 'label', 'count', 'total', 'percentage'],
            ],
        ]);

        $methods = $response->json('payment_methods');
        $this->assertCount(5, $methods);

        $pix = collect($methods)->firstWhere('method', 'pix');
        $this->assertEquals(3, $pix['count']);
        $this->assertEquals(300.00, $pix['total']);

        $cash = collect($methods)->firstWhere('method', 'cash');
        $this->assertEquals(2, $cash['count']);
        $this->assertEquals(100.00, $cash['total']);

        $credit = collect($methods)->firstWhere('method', 'credit');
        $this->assertEquals(1, $credit['count']);
        $this->assertEquals(200.00, $credit['total']);

        $debit = collect($methods)->firstWhere('method', 'debit');
        $this->assertEquals(0, $debit['count']);
        $this->assertEquals(0.00, $debit['total']);

        $mixed = collect($methods)->firstWhere('method', 'mixed');
        $this->assertEquals(0, $mixed['count']);
        $this->assertEquals(0.00, $mixed['total']);
    }

    public function test_payment_methods_excludes_pending_entries(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->pending()->create([
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $totalCount = collect($methods)->sum('count');
        $this->assertEquals(1, $totalCount);
    }

    public function test_payment_methods_excludes_null_method(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->create([
            'payment_status' => 'paid',
            'payment_method' => null,
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $totalCount = collect($methods)->sum('count');
        $this->assertEquals(1, $totalCount);
    }

    public function test_payment_methods_respects_date_range(): void
    {
        $lastMonth = now()->subMonth();

        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 50.00,
            'service_date' => $lastMonth->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $pix = collect($methods)->firstWhere('method', 'pix');
        $this->assertEquals(1, $pix['count']);
        $this->assertEquals(100.00, $pix['total']);
    }

    public function test_payment_methods_respects_tenant_boundary(): void
    {
        $otherOrg = Organization::factory()->create();

        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'credit',
            'gross_amount' => 200.00,
            'service_date' => now()->format('Y-m-d'),
            'organization_id' => $otherOrg->id,
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $pix = collect($methods)->firstWhere('method', 'pix');
        $this->assertEquals(1, $pix['count']);

        $credit = collect($methods)->firstWhere('method', 'credit');
        $this->assertEquals(0, $credit['count']);
    }

    public function test_payment_methods_includes_zero_count_methods(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'cash',
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $this->assertCount(5, $methods);

        $debit = collect($methods)->firstWhere('method', 'debit');
        $this->assertNotNull($debit);
        $this->assertEquals(0, $debit['count']);
        $this->assertEquals(0.00, $debit['total']);
        $this->assertEquals(0.0, $debit['percentage']);
    }

    public function test_payment_methods_orders_by_total_desc(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'credit',
            'gross_amount' => 200.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'cash',
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $totals = collect($methods)->pluck('total')->toArray();
        for ($i = 0; $i < count($totals) - 1; $i++) {
            $this->assertGreaterThanOrEqual($totals[$i + 1], $totals[$i]);
        }

        $this->assertEquals('mixed', $methods[4]['method']);
        $this->assertEquals(0.00, $methods[4]['total']);
    }

    public function test_payment_methods_percentages_sum_to_within_one_percent(): void
    {
        DailyServiceEntry::factory()->paid()->count(3)->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(2)->create([
            'payment_method' => 'cash',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(1)->create([
            'payment_method' => 'credit',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        $sum = collect($methods)->sum('percentage');
        $this->assertGreaterThanOrEqual(99.0, $sum);
        $this->assertLessThanOrEqual(101.0, $sum);
    }

    public function test_payment_methods_percentages_sum_to_one_hundred_with_null_method_entries(): void
    {
        DailyServiceEntry::factory()->paid()->count(3)->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(2)->create([
            'payment_method' => 'cash',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->create([
            'payment_status' => 'paid',
            'payment_method' => null,
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        // Only methods with data are pix (300) and cash (200); credit/debit/mixed are 0
        $pix = collect($methods)->firstWhere('method', 'pix');
        $cash = collect($methods)->firstWhere('method', 'cash');

        $this->assertEquals(300.0, $pix['total']);
        $this->assertEquals(200.0, $cash['total']);

        // Percentage should be relative to method totals (500), not period total (550)
        $this->assertEquals(60.0, $pix['percentage']);
        $this->assertEquals(40.0, $cash['percentage']);

        $sum = collect($methods)->sum('percentage');
        $this->assertGreaterThanOrEqual(99.0, $sum);
        $this->assertLessThanOrEqual(101.0, $sum);
    }

    public function test_payment_methods_uses_pt_br_labels(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'payment_method' => 'pix',
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $methods = $response->json('payment_methods');

        foreach ($methods as $row) {
            $this->assertEquals(PaymentMethod::LABELS[$row['method']], $row['label']);
        }
    }

    public function test_rejects_invalid_start_date_format(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date=not-a-date&end_date=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    public function test_rejects_invalid_end_date_format(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date=2026-01-01&end_date=31/01/2026');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_date']);
    }

    public function test_rejects_start_after_end(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date=2026-06-01&end_date=2026-05-01');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_date']);
    }

    public function test_rejects_one_sided_date_range(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date=2026-01-01');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    public function test_rejects_array_valued_date_params(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date[]=2026-01-01&end_date[]=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }

    public function test_returns_ok_without_dates(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports');

        $response->assertOk();
        $response->assertJsonStructure([
            'payment_methods' => ['*' => ['method', 'label', 'count', 'total', 'percentage']],
        ]);
    }

    public function test_rejects_february_30(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports?start_date=2026-02-01&end_date=2026-02-30');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['end_date']);
    }

    public function test_payment_methods_responds_under_one_second(): void
    {
        if (env('RUN_SLOW_TESTS') !== '1') {
            $this->markTestSkipped('Performance benchmark; set RUN_SLOW_TESTS=1.');
        }

        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create();

        DailyServiceEntry::factory()
            ->paid()
            ->count(5000)
            ->recycle($customer)
            ->recycle($professional)
            ->recycle($service)
            ->sequence(fn ($seq) => [
                'payment_method' => PaymentMethod::ALL[$seq->index % 5],
                'service_date' => now()->subDays($seq->index % 30)->format('Y-m-d'),
            ])
            ->create();

        $startDate = now()->subDays(29)->format('Y-m-d');
        $endDate = now()->format('Y-m-d');

        $t0 = microtime(true);
        $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}")
            ->assertOk();
        $this->assertLessThan(1.0, microtime(true) - $t0, 'payment_methods exceeded 1s SLA');
    }

    public function test_reports_endpoint_returns_200(): void
    {
        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertJsonStructure([
            'cash_transactions' => ['income', 'expense', 'withdrawal', 'supply'],
        ]);
    }

    public function test_reports_includes_cash_transaction_totals_by_type(): void
    {
        CashTransaction::factory()->create([
            'type' => 'supply',
            'amount' => 100.00,
            'created_at' => now(),
        ]);
        CashTransaction::factory()->create([
            'type' => 'expense',
            'amount' => 50.00,
            'created_at' => now(),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertJson([
            'cash_transactions' => [
                'income' => 0,
                'expense' => 50.0,
                'withdrawal' => 0,
                'supply' => 100.0,
            ],
        ]);
    }

    public function test_reports_cash_transactions_are_zero_when_none_in_period(): void
    {
        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertJson([
            'cash_transactions' => [
                'income' => 0,
                'expense' => 0,
                'withdrawal' => 0,
                'supply' => 0,
            ],
        ]);
    }

    public function test_reports_profit_formula_unchanged_by_cash_transactions(): void
    {
        DailyServiceEntry::factory()->paid()->create([
            'gross_amount' => 100.00,
            'professional_amount' => 40.00,
            'salon_amount' => 60.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        CashTransaction::factory()->create([
            'type' => 'income',
            'amount' => 500.00,
            'created_at' => now(),
        ]);

        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $this->assertEquals(60.0, $response->json('period.profit'));
    }
}
