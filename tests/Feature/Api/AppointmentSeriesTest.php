<?php

namespace Tests\Feature\Api;

use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class AppointmentSeriesTest extends TestCase
{
    use RefreshDatabase;

    protected ?Organization $organization = null;

    protected User $user;

    protected Customer $customer;

    protected Professional $professional;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->organization = Organization::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->professional = Professional::factory()->create();
        $this->service = Service::factory()->create([
            'price' => 100,
            'professional_percentage' => 40,
            'salon_percentage' => 60,
            'duration_minutes' => 60,
        ]);
    }

    #[Test]
    public function test_creates_n_sessions_atomically_for_package_purchase()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated()
            ->assertJsonCount(4, 'data')
            ->assertJsonCount(4, 'conflicts');

        foreach ($response->json('conflicts') as $conflict) {
            $this->assertFalse($conflict['has_conflict']);
        }

        $this->assertDatabaseCount('appointments', 4);
        $this->assertDatabaseCount('service_package_usages', 1);

        $purchase->refresh();
        $this->assertEquals(3, $purchase->sessions_remaining);

        $usage = ServicePackageUsage::first();
        $this->assertEquals($purchase->id, $usage->package_purchase_id);
        $this->assertEquals($response->json('data.0.id'), $usage->appointment_id);
    }

    #[Test]
    public function test_writes_package_purchase_id_on_all_created_appointments()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        $data = $response->json('data');
        foreach ($data as $row) {
            $this->assertEquals($purchase->id, $row['package_purchase_id']);
            $this->assertTrue($row['package_session_used']);
        }

        $this->assertDatabaseHas('appointments', [
            'package_purchase_id' => $purchase->id,
            'package_session_used' => true,
        ]);
    }

    #[Test]
    public function test_response_shape_includes_data_and_conflicts_keys()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 3,
            'sessions_remaining' => 3,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');
        $session2Date = Carbon::parse($session1Date)->addDays(7)->toDateString();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'customer_id',
                        'professional_id',
                        'service_id',
                        'appointment_date',
                        'starts_at',
                        'status',
                        'service_price',
                        'professional_percentage',
                        'professional_amount',
                        'salon_amount',
                        'package_purchase_id',
                        'package_session_used',
                        'session_number',
                        'sessions_total',
                        'has_conflict',
                    ],
                ],
                'conflicts' => [
                    '*' => ['session_index', 'appointment_id', 'has_conflict', 'reason'],
                ],
            ]);

        $data = $response->json('data');
        $this->assertCount(3, $data);
        $this->assertCount(3, $response->json('conflicts'));

        $this->assertFalse($data[0]['has_conflict']);
        $this->assertTrue($data[1]['has_conflict'], 'session 2 row must carry has_conflict=true when its slot is taken');
        $this->assertFalse($data[2]['has_conflict']);
    }

    #[Test]
    public function test_sessions_are_scheduled_7_days_apart()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        $data = $response->json('data');
        $expectedDates = [
            Carbon::parse($session1Date)->toDateString(),
            Carbon::parse($session1Date)->addDays(7)->toDateString(),
            Carbon::parse($session1Date)->addDays(14)->toDateString(),
            Carbon::parse($session1Date)->addDays(21)->toDateString(),
        ];

        foreach ($data as $index => $row) {
            $this->assertEquals(
                $expectedDates[$index],
                Carbon::parse($row['appointment_date'])->toDateString()
            );
            $this->assertEquals('10:00', $row['starts_at']);
            $this->assertEquals($index + 1, $row['session_number']);
        }
    }

    #[Test]
    public function test_series_creation_is_atomic_on_failure()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $callCount = 0;
        Appointment::creating(function (Appointment $appointment) use (&$callCount, $purchase) {
            if ((int) $appointment->package_purchase_id !== (int) $purchase->id) {
                return;
            }
            $callCount++;
            if ($callCount === 3) {
                throw new RuntimeException('Forced failure on 3rd session');
            }
        });

        $session1Date = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $this->assertContains($response->getStatusCode(), [500, 422]);
        $this->assertEquals(3, $callCount, 'The 3rd create call should have been attempted and failed');

        $this->assertDatabaseCount('appointments', 0);
        $this->assertDatabaseCount('service_package_usages', 0);

        $purchase->refresh();
        $this->assertEquals(4, $purchase->sessions_remaining, 'sessions_remaining must not have been decremented');
    }

    #[Test]
    public function test_creates_conflict_flag_for_overlapping_professional_slot()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 3,
            'sessions_remaining' => 3,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');
        $session2Date = Carbon::parse($session1Date)->addDays(7)->toDateString();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        $conflicts = $response->json('conflicts');
        $this->assertCount(3, $conflicts);

        $this->assertFalse($conflicts[0]['has_conflict']);
        $this->assertTrue($conflicts[1]['has_conflict'], 'session 2 should be flagged as conflicting');
        $this->assertEquals('professional_slot_occupied', $conflicts[1]['reason']);
        $this->assertFalse($conflicts[2]['has_conflict']);
    }

    #[Test]
    public function test_does_not_flag_conflict_for_different_professional()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 3,
            'sessions_remaining' => 3,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');
        $session2Date = Carbon::parse($session1Date)->addDays(7)->toDateString();

        $otherProfessional = Professional::factory()->create();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $otherProfessional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        foreach ($response->json('conflicts') as $conflict) {
            $this->assertFalse($conflict['has_conflict']);
        }
    }

    #[Test]
    public function test_does_not_flag_conflict_for_cancelled_or_no_show_appointment()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 3,
            'sessions_remaining' => 3,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');
        $session2Date = Carbon::parse($session1Date)->addDays(7)->toDateString();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'cancelled',
        ]);
        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'no_show',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        foreach ($response->json('conflicts') as $conflict) {
            $this->assertFalse($conflict['has_conflict']);
        }
    }

    #[Test]
    public function test_returns_422_when_package_purchase_belongs_to_different_customer()
    {
        $otherCustomer = Customer::factory()->create();
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $otherCustomer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_package_purchase_has_no_sessions_remaining()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 0,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_package_purchase_has_zero_sessions_total()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 0,
            'sessions_remaining' => 1,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertDatabaseCount('appointments', 0);
        $this->assertDatabaseCount('service_package_usages', 0);
    }

    #[Test]
    public function test_returns_422_when_package_purchase_belongs_to_another_org()
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $otherTemplate = ServicePackageTemplate::factory()->create();
        $otherPurchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $otherTemplate->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $otherPurchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_auto_schedule_true_without_package_purchase_id()
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);
    }

    #[Test]
    public function test_returns_422_when_service_id_belongs_to_another_org()
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $otherService = Service::factory()->create([
            'price' => 200,
            'professional_percentage' => 50,
            'salon_percentage' => 50,
            'duration_minutes' => 60,
        ]);

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $otherService->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['service_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_professional_id_belongs_to_another_org()
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $otherProfessional = Professional::factory()->create();

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $otherProfessional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['professional_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_customer_id_belongs_to_another_org()
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $otherCustomer = Customer::factory()->create();

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $otherCustomer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $otherCustomer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_returns_422_when_package_purchase_id_belongs_to_another_org_via_exists_rule()
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $otherTemplate = ServicePackageTemplate::factory()->create();
        $otherPurchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $otherTemplate->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $otherPurchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_appointment_created_event_fires_once_per_session()
    {
        Event::fake([AppointmentCreated::class]);

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        Event::assertDispatchedTimes(AppointmentCreated::class, 4);
    }

    #[Test]
    public function test_store_series_issues_load_has_conflict_macro_exactly_once_per_series()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        $queries = DB::getQueryLog();
        $conflictMacroQueries = array_filter($queries, function (array $query) {
            $sql = strtolower($query['query']);

            return str_contains($sql, 'from "appointments" as "o"')
                && str_contains($sql, 'exists (select 1 from "appointments" as "o"');
        });

        $this->assertCount(
            1,
            $conflictMacroQueries,
            'storeSeries must run the loadHasConflict Collection macro exactly once for the whole series, not once per session.'
        );

        DB::disableQueryLog();
    }

    #[Test]
    public function test_store_series_eager_loads_relations_on_the_collection_not_per_session()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 6,
            'sessions_remaining' => 6,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        $queries = DB::getQueryLog();

        $isEagerLoad = fn (string $sql): bool => str_contains($sql, '"id" in (')
            && ! str_contains($sql, 'limit 1');

        $eagerLoadCustomers = array_filter($queries, fn (array $q) => $isEagerLoad(strtolower($q['query'])) && str_contains(strtolower($q['query']), 'from "customers"'));
        $eagerLoadProfessionals = array_filter($queries, fn (array $q) => $isEagerLoad(strtolower($q['query'])) && str_contains(strtolower($q['query']), 'from "professionals"'));
        $eagerLoadServices = array_filter($queries, fn (array $q) => $isEagerLoad(strtolower($q['query'])) && str_contains(strtolower($q['query']), 'from "services"'));

        $this->assertCount(1, $eagerLoadCustomers, 'Eager-loading customers must use a single query for the whole series, not one per session');
        $this->assertCount(1, $eagerLoadProfessionals, 'Eager-loading professionals must use a single query for the whole series, not one per session');
        $this->assertCount(1, $eagerLoadServices, 'Eager-loading services must use a single query for the whole series, not one per session');

        DB::disableQueryLog();
    }

    #[Test]
    public function test_returns_422_when_use_session_race_depletes_sessions_remaining_to_zero()
    {
        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
        ]);

        $createdCount = 0;
        Appointment::created(function (Appointment $appointment) use (&$createdCount, $purchase) {
            if ((int) $appointment->package_purchase_id !== (int) $purchase->id) {
                return;
            }
            $createdCount++;
            if ($createdCount === 4) {
                DB::table('service_package_purchases')
                    ->where('id', $purchase->id)
                    ->update(['sessions_remaining' => 0]);
            }
        });

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        $this->assertEquals(4, $createdCount, 'All 4 appointments should have been attempted before useSession runs');

        $this->assertDatabaseCount('appointments', 0);
        $this->assertDatabaseCount('service_package_usages', 0);

        $purchase->refresh();
        $this->assertEquals(1, $purchase->sessions_remaining, 'sessions_remaining must roll back to its pre-request value when the series transaction aborts');
    }

    #[Test]
    public function test_store_series_emits_info_log_event_on_success()
    {
        Log::spy();

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 4,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context) use ($purchase) {
            return $message === 'appointment.series_created'
                && $context['appointment_count'] === 4
                && $context['conflicts_count'] === 0
                && $context['package_purchase_id'] === $purchase->id
                && $context['organization_id'] === $this->organization->id;
        });
    }

    #[Test]
    public function test_store_series_emits_info_log_with_conflicts_count_when_conflicts_present()
    {
        Log::spy();

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 3,
            'sessions_remaining' => 3,
        ]);

        $session1Date = now()->addDay()->format('Y-m-d');
        $session2Date = Carbon::parse($session1Date)->addDays(7)->toDateString();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $session2Date,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => $session1Date,
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertCreated();

        Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context) use ($purchase) {
            return $message === 'appointment.series_created'
                && $context['appointment_count'] === 3
                && $context['conflicts_count'] === 1
                && $context['package_purchase_id'] === $purchase->id
                && $context['organization_id'] === $this->organization->id;
        });
    }

    #[Test]
    public function test_store_series_emits_warning_log_event_on_use_session_race()
    {
        Log::spy();

        $template = ServicePackageTemplate::factory()->create();
        $purchase = ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => 4,
            'sessions_remaining' => 1,
        ]);

        $createdCount = 0;
        Appointment::created(function (Appointment $appointment) use (&$createdCount, $purchase) {
            if ((int) $appointment->package_purchase_id !== (int) $purchase->id) {
                return;
            }
            $createdCount++;
            if ($createdCount === 4) {
                DB::table('service_package_purchases')
                    ->where('id', $purchase->id)
                    ->update(['sessions_remaining' => 0]);
            }
        });

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => now()->addDay()->format('Y-m-d'),
                'starts_at' => '10:00',
                'package_purchase_id' => $purchase->id,
                'auto_schedule' => true,
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['package_purchase_id']);

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context) use ($purchase) {
            return $message === 'appointment.series_creation_blocked'
                && $context['package_purchase_id'] === $purchase->id
                && $context['organization_id'] === $this->organization->id
                && is_string($context['reason'])
                && $context['reason'] !== '';
        });

        Log::shouldNotHaveReceived('info');
    }
}
