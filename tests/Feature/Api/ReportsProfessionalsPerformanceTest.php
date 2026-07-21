<?php

namespace Tests\Feature\Api;

use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsProfessionalsPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    private function period(): array
    {
        return [
            now()->startOfMonth()->format('Y-m-d'),
            now()->endOfMonth()->format('Y-m-d'),
        ];
    }

    public function test_returns_revenue_commission_services_and_avg_ticket_per_professional(): void
    {
        $professional = Professional::factory()->create(['name' => 'Ana']);

        DailyServiceEntry::factory()->paid()->count(2)->create([
            'professional_id' => $professional->id,
            'gross_amount' => 100.00,
            'professional_amount' => 40.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertJsonStructure([
            '*' => ['id', 'name', 'revenue', 'commission', 'services_count', 'avg_ticket', 'top_services'],
        ]);

        $row = collect($response->json())->firstWhere('id', $professional->id);
        $this->assertEquals('Ana', $row['name']);
        $this->assertEquals(200.0, $row['revenue']);
        $this->assertEquals(80.0, $row['commission']);
        $this->assertEquals(2, $row['services_count']);
        $this->assertEquals(100.0, $row['avg_ticket']);
    }

    public function test_excludes_pending_entries(): void
    {
        $professional = Professional::factory()->create();

        DailyServiceEntry::factory()->pending()->create([
            'professional_id' => $professional->id,
            'gross_amount' => 100.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $professional->id);
        $this->assertEquals(0, $row['services_count']);
        $this->assertEquals(0.0, $row['revenue']);
    }

    public function test_includes_active_professionals_with_zero_entries_in_period(): void
    {
        $professional = Professional::factory()->create(['active' => true]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $professional->id);
        $this->assertNotNull($row);
        $this->assertEquals(0.0, $row['revenue']);
        $this->assertEquals(0.0, $row['commission']);
        $this->assertEquals(0, $row['services_count']);
        $this->assertEquals(0.0, $row['avg_ticket']);
        $this->assertEquals([], $row['top_services']);
    }

    public function test_excludes_inactive_professionals(): void
    {
        $professional = Professional::factory()->create(['active' => false]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $professional->id);
        $this->assertNull($row);
    }

    public function test_orders_by_revenue_descending(): void
    {
        $lowProfessional = Professional::factory()->create(['name' => 'Low']);
        $highProfessional = Professional::factory()->create(['name' => 'High']);

        DailyServiceEntry::factory()->paid()->create([
            'professional_id' => $lowProfessional->id,
            'gross_amount' => 50.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'professional_id' => $highProfessional->id,
            'gross_amount' => 500.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $names = collect($response->json())->pluck('name')->toArray();

        $this->assertEquals('High', $names[0]);
    }

    public function test_top_services_ranks_by_count_desc_limited_to_five(): void
    {
        $professional = Professional::factory()->create();
        $popularService = Service::factory()->create(['name' => 'Corte']);
        $rareService = Service::factory()->create(['name' => 'Escova']);

        DailyServiceEntry::factory()->paid()->count(3)->create([
            'professional_id' => $professional->id,
            'service_id' => $popularService->id,
            'gross_amount' => 60.00,
            'service_date' => now()->format('Y-m-d'),
        ]);
        DailyServiceEntry::factory()->paid()->count(1)->create([
            'professional_id' => $professional->id,
            'service_id' => $rareService->id,
            'gross_amount' => 40.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $row = collect($response->json())->firstWhere('id', $professional->id);
        $topServices = $row['top_services'];

        $this->assertLessThanOrEqual(5, count($topServices));
        $this->assertEquals('Corte', $topServices[0]['name']);
        $this->assertEquals(3, $topServices[0]['count']);
        $this->assertEquals(180.0, $topServices[0]['total']);
        $this->assertEquals('Escova', $topServices[1]['name']);
    }

    public function test_respects_tenant_boundary(): void
    {
        $otherOrg = Organization::factory()->create();
        $otherProfessional = Professional::factory()->create([
            'organization_id' => $otherOrg->id,
            'name' => 'Outro Salão',
        ]);
        DailyServiceEntry::factory()->paid()->create([
            'professional_id' => $otherProfessional->id,
            'organization_id' => $otherOrg->id,
            'gross_amount' => 999.00,
            'service_date' => now()->format('Y-m-d'),
        ]);

        [$startDate, $endDate] = $this->period();

        $response = $this->actingAs($this->user)
            ->getJson("/api/reports/professionals-performance?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $names = collect($response->json())->pluck('name')->toArray();
        $this->assertNotContains('Outro Salão', $names);
    }

    public function test_rejects_invalid_date_range(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/reports/professionals-performance?start_date=not-a-date&end_date=2026-01-31');

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['start_date']);
    }
}
