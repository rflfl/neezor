<?php

namespace Tests\Feature\Api;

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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AppointmentSessionNumberTest extends TestCase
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
    public function test_appointment_has_package_purchase_relationship(): void
    {
        $package = $this->makePackage();
        $appointment = $this->makeAppointment(['package_purchase_id' => $package->id]);

        $this->assertInstanceOf(
            ServicePackagePurchase::class,
            $appointment->packagePurchase,
        );
        $this->assertSame($package->id, $appointment->packagePurchase->id);
    }

    #[Test]
    public function test_appointment_has_package_usages_relationship(): void
    {
        $package = $this->makePackage();
        $appointment = $this->makeAppointment(['package_purchase_id' => $package->id]);

        $usage = ServicePackageUsage::factory()->create([
            'package_purchase_id' => $package->id,
            'appointment_id' => $appointment->id,
        ]);

        $this->assertInstanceOf(Collection::class, $appointment->packageUsages);
        $this->assertCount(1, $appointment->packageUsages);
        $this->assertTrue($appointment->packageUsages->contains($usage));
    }

    #[Test]
    public function test_session_number_is_null_when_package_purchase_id_is_null(): void
    {
        $appointment = $this->makeAppointment(['package_purchase_id' => null]);

        $this->assertNull($appointment->session_number);
        $this->assertNull($appointment->sessions_total);
    }

    #[Test]
    public function test_session_number_returns_chronological_position_for_linked_package(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);

        $first = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $second = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $third = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
        ]);

        $fourth = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-22',
            'starts_at' => '10:00',
        ]);

        $this->assertSame(1, $first->refresh()->session_number);
        $this->assertSame(2, $second->refresh()->session_number);
        $this->assertSame(3, $third->refresh()->session_number);
        $this->assertSame(4, $fourth->refresh()->session_number);

        $this->assertSame(4, $first->sessions_total);
        $this->assertSame(4, $second->sessions_total);
    }

    #[Test]
    public function test_session_number_uses_id_tiebreaker_when_date_and_time_match(): void
    {
        $package = $this->makePackage(sessionsTotal: 3);

        $earlier = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $later = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $earliestId = min($earlier->id, $later->id);
        $latestId = max($earlier->id, $later->id);

        $earlierModel = Appointment::find($earliestId);
        $laterModel = Appointment::find($latestId);

        $this->assertSame(1, $earlierModel->session_number);
        $this->assertSame(2, $laterModel->session_number);
    }

    #[Test]
    public function test_session_number_renumbers_after_reschedule(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);

        $first = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $second = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $third = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
        ]);

        $fourth = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-22',
            'starts_at' => '10:00',
        ]);

        $this->assertSame(2, $second->session_number);

        $second->update(['appointment_date' => '2026-06-29']);

        $this->assertSame(1, $first->refresh()->session_number);
        $this->assertSame(2, $third->refresh()->session_number);
        $this->assertSame(3, $fourth->refresh()->session_number);
        $this->assertSame(4, $second->refresh()->session_number);
    }

    #[Test]
    public function test_sessions_total_returns_purchase_total(): void
    {
        $package = $this->makePackage(sessionsTotal: 6);
        $appointment = $this->makeAppointment(['package_purchase_id' => $package->id]);

        $this->assertSame(6, $appointment->sessions_total);
    }

    #[Test]
    public function test_sessions_total_is_null_when_purchase_is_missing(): void
    {
        $appointment = Appointment::factory()->make([
            'package_purchase_id' => 999999,
        ]);

        $this->assertNull($appointment->sessions_total);
    }

    #[Test]
    public function test_to_array_includes_session_number_and_sessions_total_keys(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $array = $appointment->toArray();

        $this->assertArrayHasKey('session_number', $array);
        $this->assertArrayHasKey('sessions_total', $array);
        $this->assertSame(1, $array['session_number']);
        $this->assertSame(4, $array['sessions_total']);
    }

    #[Test]
    public function test_to_array_includes_null_session_fields_for_non_package_appointments(): void
    {
        $appointment = $this->makeAppointment(['package_purchase_id' => null]);
        $array = $appointment->toArray();

        $this->assertArrayHasKey('session_number', $array);
        $this->assertArrayHasKey('sessions_total', $array);
        $this->assertNull($array['session_number']);
        $this->assertNull($array['sessions_total']);
    }

    #[Test]
    public function test_load_session_numbers_on_empty_collection_issues_no_queries(): void
    {
        DB::enableQueryLog();
        DB::flushQueryLog();

        $result = (new Collection)->loadSessionNumbers();

        $queries = DB::getQueryLog();
        $this->assertCount(0, $queries);
        $this->assertCount(0, $result);
    }

    #[Test]
    public function test_load_session_numbers_on_collection_with_no_package_appointments_issues_no_queries(): void
    {
        $this->makeAppointment(['package_purchase_id' => null]);
        $this->makeAppointment(['package_purchase_id' => null]);

        $result = Appointment::all();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $result->loadSessionNumbers();

        $queries = DB::getQueryLog();
        $this->assertCount(0, $queries);
        $this->assertCount(2, $result);
    }

    #[Test]
    public function test_load_session_numbers_on_20_appointments_across_2_packages_issues_exactly_2_extra_queries(): void
    {
        $packageA = $this->makePackage(sessionsTotal: 10);
        $packageB = $this->makePackage(sessionsTotal: 10);

        for ($i = 1; $i <= 10; $i++) {
            $this->makeAppointment([
                'package_purchase_id' => $packageA->id,
                'appointment_date' => sprintf('2026-06-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        for ($i = 1; $i <= 10; $i++) {
            $this->makeAppointment([
                'package_purchase_id' => $packageB->id,
                'appointment_date' => sprintf('2026-07-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        $result = Appointment::orderBy('id')->get();

        DB::enableQueryLog();
        DB::flushQueryLog();

        $result->loadSessionNumbers();

        $queries = DB::getQueryLog();
        $this->assertCount(2, $queries, 'Expected 2 extra queries for loadSessionNumbers, got '.count($queries));
        $this->assertCount(20, $result);
    }

    #[Test]
    public function test_session_number_accessor_short_circuits_when_precomputed_attribute_is_set(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);

        $appointment->setAttribute('session_number', 7);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(7, $appointment->session_number);

        $this->assertCount(
            0,
            DB::getQueryLog(),
            'session_number accessor must not query the database when the attribute is precomputed',
        );
    }

    #[Test]
    public function test_sessions_total_accessor_short_circuits_when_precomputed_attribute_is_set(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);

        $appointment->setAttribute('sessions_total', 9);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->assertSame(9, $appointment->sessions_total);

        $this->assertCount(
            0,
            DB::getQueryLog(),
            'sessions_total accessor must not lazy-load packagePurchase when the attribute is precomputed',
        );
    }

    #[Test]
    public function test_session_number_accessor_recomputes_when_precomputed_value_is_null(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);

        $appointment->setAttribute('session_number', null);

        $this->assertSame(1, $appointment->session_number);
    }

    #[Test]
    public function test_to_array_does_not_query_session_accessors_when_values_are_precomputed(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);

        $appointment->setAttribute('session_number', 3);
        $appointment->setAttribute('sessions_total', 4);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $arr = $appointment->toArray();

        $queries = DB::getQueryLog();
        $this->assertSame(3, $arr['session_number']);
        $this->assertSame(4, $arr['sessions_total']);

        $sessionQueries = array_filter(
            $queries,
            fn ($q) => str_contains($q['query'], 'order by "appointment_date" asc, "starts_at" asc, "id" asc')
                || str_contains($q['query'], 'service_package_purchases'),
        );

        $this->assertCount(
            0,
            $sessionQueries,
            'session_number/sessions_total accessors must not re-query when precomputed. Queries: '
                .json_encode(array_map(fn ($q) => $q['query'], $sessionQueries)),
        );
    }

    #[Test]
    public function test_load_session_numbers_assigns_correct_positions(): void
    {
        $packageA = $this->makePackage(sessionsTotal: 3);
        $packageB = $this->makePackage(sessionsTotal: 2);

        $a1 = $this->makeAppointment([
            'package_purchase_id' => $packageA->id,
            'appointment_date' => '2026-06-01',
        ]);
        $a2 = $this->makeAppointment([
            'package_purchase_id' => $packageA->id,
            'appointment_date' => '2026-06-08',
        ]);
        $a3 = $this->makeAppointment([
            'package_purchase_id' => $packageA->id,
            'appointment_date' => '2026-06-15',
        ]);

        $b1 = $this->makeAppointment([
            'package_purchase_id' => $packageB->id,
            'appointment_date' => '2026-07-01',
        ]);
        $b2 = $this->makeAppointment([
            'package_purchase_id' => $packageB->id,
            'appointment_date' => '2026-07-08',
        ]);

        $result = Appointment::orderBy('id')->get();
        $result->loadSessionNumbers();
        $byId = $result->keyBy('id');

        $this->assertSame(1, $byId[$a1->id]->getAttributes()['session_number']);
        $this->assertSame(2, $byId[$a2->id]->getAttributes()['session_number']);
        $this->assertSame(3, $byId[$a3->id]->getAttributes()['session_number']);
        $this->assertSame(1, $byId[$b1->id]->getAttributes()['session_number']);
        $this->assertSame(2, $byId[$b2->id]->getAttributes()['session_number']);

        $this->assertSame(3, $byId[$a1->id]->getAttributes()['sessions_total']);
        $this->assertSame(2, $byId[$b1->id]->getAttributes()['sessions_total']);
    }

    #[Test]
    public function test_load_session_numbers_skips_non_package_appointments(): void
    {
        $package = $this->makePackage(sessionsTotal: 2);
        $linked = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);
        $unlinked = $this->makeAppointment(['package_purchase_id' => null]);

        Appointment::orderBy('id')->get()->loadSessionNumbers();

        $this->assertSame(1, $linked->fresh()->session_number);
        $this->assertNull($unlinked->fresh()->session_number);
        $this->assertNull($unlinked->fresh()->sessions_total);
    }

    #[Test]
    public function test_cross_tenant_isolation_does_not_count_other_org_appointments(): void
    {
        $package = $this->makePackage(sessionsTotal: 3);

        $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-01',
        ]);
        $second = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-08',
        ]);
        $third = $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-06-15',
        ]);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);

        $this->makeAppointment([
            'package_purchase_id' => $package->id,
            'appointment_date' => '2026-05-25',
        ]);

        TenantManager::setCurrentTenant($this->organization);

        $this->assertSame(2, $second->refresh()->session_number);
        $this->assertSame(3, $third->refresh()->session_number);
    }

    #[Test]
    public function test_cross_tenant_isolation_sessions_total_does_not_leak(): void
    {
        $package = $this->makePackage(sessionsTotal: 4);
        $appointment = $this->makeAppointment(['package_purchase_id' => $package->id]);

        $this->assertSame(4, $appointment->sessions_total);

        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);

        $appointmentFromOtherOrg = Appointment::factory()->create([
            'package_purchase_id' => null,
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $this->assertNull($appointmentFromOtherOrg->sessions_total);
    }
}
