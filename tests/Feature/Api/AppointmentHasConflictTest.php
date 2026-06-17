<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppointmentHasConflictTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Customer $customer;

    protected Professional $professional;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->customer = Customer::factory()->create();
        $this->professional = Professional::factory()->create();
        $this->service = Service::factory()->create();
    }

    private function makePackage(int $sessionsTotal = 4): ServicePackagePurchase
    {
        $template = ServicePackageTemplate::factory()->create();

        return ServicePackagePurchase::factory()->create([
            'customer_id' => $this->customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => $sessionsTotal,
            'sessions_remaining' => $sessionsTotal,
        ]);
    }

    private function makeAppointment(array $overrides = []): Appointment
    {
        return Appointment::factory()->create(array_merge([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ], $overrides));
    }

    #[Test]
    public function test_has_conflict_is_false_for_non_package_appointment(): void
    {
        $appointment = $this->makeAppointment(['package_purchase_id' => null]);

        $this->assertFalse($appointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_false_when_no_other_appointment_shares_the_slot(): void
    {
        $package = $this->makePackage();
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($appointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_true_when_another_appointment_shares_professional_date_time(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertTrue($packageAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_false_for_different_professional(): void
    {
        $package = $this->makePackage();
        $otherProfessional = Professional::factory()->create();

        $this->makeAppointment([
            'professional_id' => $otherProfessional->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($packageAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_false_for_different_time(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '11:00',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($packageAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_ignores_cancelled_and_no_show_status(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'cancelled',
        ]);
        $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'no_show',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($packageAppointment->has_conflict);
    }

    #[Test]
    public function test_compute_has_conflict_ignores_soft_deleted_appointments(): void
    {
        $package = $this->makePackage();

        $softDeleted = $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);
        $softDeleted->delete();

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse(
            $packageAppointment->computeHasConflict(),
            'A soft-deleted appointment must not count as a conflict.',
        );
    }

    #[Test]
    public function test_to_array_includes_has_conflict_key(): void
    {
        $appointment = $this->makeAppointment(['package_purchase_id' => null]);
        $array = $appointment->toArray();

        $this->assertArrayHasKey('has_conflict', $array);
        $this->assertFalse($array['has_conflict']);
    }

    #[Test]
    public function test_to_array_includes_true_has_conflict_for_overlapping_package_appointment(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $array = $packageAppointment->toArray();

        $this->assertTrue($array['has_conflict']);
    }

    #[Test]
    public function test_load_has_conflict_on_empty_collection_issues_no_queries(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $result = (new Collection)->loadHasConflict();

        $queries = DB::getQueryLog();
        $this->assertCount(0, $queries);
        $this->assertCount(0, $result);
    }

    #[Test]
    public function test_load_has_conflict_skips_non_package_appointments(): void
    {
        $this->makeAppointment(['package_purchase_id' => null]);
        $this->makeAppointment(['package_purchase_id' => null]);

        $result = Appointment::all();
        $result->loadHasConflict();

        foreach ($result as $appointment) {
            $this->assertFalse($appointment->getAttributes()['has_conflict']);
        }
    }

    #[Test]
    public function test_load_has_conflict_bulk_assigns_conflict_flags(): void
    {
        $package = $this->makePackage(sessionsTotal: 3);

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $a1 = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '09:00',
            'status' => 'scheduled',
        ]);
        $a2 = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);
        $a3 = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-22',
            'starts_at' => '11:00',
            'status' => 'scheduled',
        ]);

        $result = Appointment::all();
        $result->loadHasConflict();

        $byId = $result->keyBy('id');
        $this->assertFalse($byId[$a1->id]->getAttributes()['has_conflict']);
        $this->assertTrue($byId[$a2->id]->getAttributes()['has_conflict']);
        $this->assertFalse($byId[$a3->id]->getAttributes()['has_conflict']);
    }

    #[Test]
    public function test_load_has_conflict_uses_no_more_than_one_query_for_package_appointments(): void
    {
        $package = $this->makePackage(sessionsTotal: 5);

        for ($i = 1; $i <= 5; $i++) {
            $this->makeAppointment([
                'package_purchase_id' => $package->id,
                'appointment_date' => sprintf('2026-07-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        $result = Appointment::all();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $result->loadHasConflict();

        $queries = DB::getQueryLog();
        $this->assertLessThanOrEqual(1, count($queries),
            'Expected at most 1 query for loadHasConflict, got '.count($queries));
    }

    #[Test]
    public function test_load_has_conflict_does_not_leak_across_organizations(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $otherAppointment = $this->makeAppointment([
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $this->makeAppointment([
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $result = Appointment::all();
        $result->loadHasConflict();

        $byId = $result->keyBy('id');
        $this->assertFalse($byId[$otherAppointment->id]->getAttributes()['has_conflict']);
    }

    #[Test]
    public function test_load_has_conflict_does_not_leak_across_organizations_for_package_appointment(): void
    {
        $package = $this->makePackage();

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);

        $this->makeAppointment([
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $result = Appointment::all();
        $result->loadHasConflict();

        $byId = $result->keyBy('id');
        $this->assertFalse(
            $byId[$packageAppointment->id]->getAttributes()['has_conflict'],
            'A package appointment must not be flagged as conflicting with another tenant\'s appointment.',
        );
    }

    #[Test]
    public function test_index_endpoint_includes_has_conflict_per_appointment(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments?date=2026-06-15');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(2, $data);

        $conflictValues = array_map(fn ($row) => $row['has_conflict'], $data);
        $this->assertContains(true, $conflictValues);
        $this->assertContains(false, $conflictValues);
    }

    #[Test]
    public function test_show_endpoint_includes_has_conflict(): void
    {
        $package = $this->makePackage();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $packageAppointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$packageAppointment->id}");

        $response->assertOk();
        $this->assertTrue($response->json('has_conflict'));
    }
}
