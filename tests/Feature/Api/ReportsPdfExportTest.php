<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\Api\ReportsController;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsPdfExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_requires_authentication(): void
    {
        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $this->getJson("/api/reports/pdf?start_date={$startDate}&end_date={$endDate}")
            ->assertUnauthorized();
    }

    public function test_returns_a_pdf_with_correct_headers_and_filename(): void
    {
        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->get("/api/reports/pdf?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString(
            "relatorio-{$startDate}_{$endDate}.pdf",
            $response->headers->get('content-disposition'),
        );
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_renders_without_error_when_period_has_no_data(): void
    {
        $startDate = now()->startOfMonth()->format('Y-m-d');
        $endDate = now()->endOfMonth()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->get("/api/reports/pdf?start_date={$startDate}&end_date={$endDate}");

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_rejects_invalid_date_range(): void
    {
        $this->actingAs($this->user)
            ->getJson('/api/reports/pdf?start_date=not-a-date&end_date=2026-01-31')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['start_date']);
    }

    public function test_pdf_data_source_only_reflects_current_tenants_data(): void
    {
        // dompdf FlateDecode-compresses content streams, so asserting on raw response bytes
        // can't verify tenant scoping. Instead, verify the aggregation method the pdf() action
        // renders from — same buildSummary() the JSON endpoint uses and already trusts
        // BelongsToOrganization for (see ReportsTest::test_payment_methods_respects_tenant_boundary).
        $customer = Customer::factory()->create();
        $professional = Professional::factory()->create();
        $service = Service::factory()->create(['price' => 100]);

        DailyServiceEntry::factory()->paid()->create([
            'customer_id' => $customer->id,
            'professional_id' => $professional->id,
            'service_id' => $service->id,
            'gross_amount' => 100,
            'service_date' => now()->format('Y-m-d'),
        ]);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        $otherCustomer = Customer::factory()->create(['organization_id' => $otherOrg->id]);
        $otherProfessional = Professional::factory()->create(['organization_id' => $otherOrg->id]);
        $otherService = Service::factory()->create(['organization_id' => $otherOrg->id, 'price' => 9999]);
        DailyServiceEntry::factory()->paid()->create([
            'organization_id' => $otherOrg->id,
            'customer_id' => $otherCustomer->id,
            'professional_id' => $otherProfessional->id,
            'service_id' => $otherService->id,
            'gross_amount' => 9999,
            'service_date' => now()->format('Y-m-d'),
        ]);
        TenantManager::setCurrentTenant($this->organization);

        $startDate = now()->startOfMonth();
        $endDate = now()->endOfMonth();

        $controller = new ReportsController;
        $method = new \ReflectionMethod($controller, 'buildSummary');
        $method->setAccessible(true);
        $summary = $method->invoke($controller, $startDate, $endDate);

        $this->assertEquals(100.0, (float) $summary['period']['revenue']);
    }
}
