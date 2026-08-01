<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    private function makeSeries(?string $seriesId = null): string
    {
        return $seriesId ?? (string) Str::orderedUuid();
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
    public function test_has_conflict_is_false_for_non_series_appointment(): void
    {
        $appointment = $this->makeAppointment();

        $this->assertFalse($appointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_false_when_no_other_appointment_shares_the_slot(): void
    {
        $seriesId = $this->makeSeries();
        $appointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($appointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_true_when_another_appointment_shares_professional_date_time(): void
    {
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertTrue($seriesAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_true_for_partial_overlap_with_different_starts_at(): void
    {
        // $this->service has a random duration (30/45/60/90/120) — fix it here so the expected
        // overlap windows below are deterministic instead of flaky across test runs.
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $seriesId = $this->makeSeries();

        // 10:00-11:00
        $this->makeAppointment([
            'service_id' => $service->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        // 10:30-11:30 — overlaps the first by 30 minutes, but starts_at differs
        $seriesAppointment = $this->makeAppointment([
            'service_id' => $service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:30',
        ]);

        $this->assertTrue(
            $seriesAppointment->has_conflict,
            'Partial time overlap must be detected even when starts_at differs.',
        );
    }

    #[Test]
    public function test_has_conflict_is_false_for_adjacent_non_overlapping_appointments(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $seriesId = $this->makeSeries();

        // 10:00-11:00
        $this->makeAppointment([
            'service_id' => $service->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        // 11:00-12:00 — starts exactly when the other ends, no real overlap
        $seriesAppointment = $this->makeAppointment([
            'service_id' => $service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '11:00',
        ]);

        $this->assertFalse(
            $seriesAppointment->has_conflict,
            'Back-to-back appointments touching at the boundary must not count as overlapping.',
        );
    }

    #[Test]
    public function test_load_has_conflict_detects_partial_overlap_in_bulk(): void
    {
        $service = Service::factory()->create(['duration_minutes' => 60]);
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'service_id' => $service->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $overlapping = $this->makeAppointment([
            'service_id' => $service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:30',
            'status' => 'scheduled',
        ]);

        // Starts exactly when $overlapping ends (11:30) — must not overlap with it, nor with the
        // first appointment (10:00-11:00, already over by then).
        $adjacent = $this->makeAppointment([
            'service_id' => $service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '11:30',
            'status' => 'scheduled',
        ]);

        $result = Appointment::all();
        $result->loadHasConflict();

        $byId = $result->keyBy('id');
        $this->assertTrue($byId[$overlapping->id]->getAttributes()['has_conflict']);
        $this->assertFalse($byId[$adjacent->id]->getAttributes()['has_conflict']);
    }

    #[Test]
    public function test_has_conflict_is_false_for_different_professional(): void
    {
        $seriesId = $this->makeSeries();
        $otherProfessional = Professional::factory()->create();

        $this->makeAppointment([
            'professional_id' => $otherProfessional->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($seriesAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_is_false_for_different_time(): void
    {
        // $this->service has a random duration (30-120min) — fix it here so these two slots
        // (1 hour apart) are deterministically non-overlapping, regardless of what the random
        // duration would otherwise have been.
        $service = Service::factory()->create(['duration_minutes' => 30]);
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'service_id' => $service->id,
            'appointment_date' => '2026-06-08',
            'starts_at' => '11:00',
        ]);

        $seriesAppointment = $this->makeAppointment([
            'service_id' => $service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($seriesAppointment->has_conflict);
    }

    #[Test]
    public function test_has_conflict_ignores_cancelled_and_no_show_status(): void
    {
        $seriesId = $this->makeSeries();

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

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse($seriesAppointment->has_conflict);
    }

    #[Test]
    public function test_compute_has_conflict_ignores_soft_deleted_appointments(): void
    {
        $seriesId = $this->makeSeries();

        $softDeleted = $this->makeAppointment([
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);
        $softDeleted->delete();

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $this->assertFalse(
            $seriesAppointment->computeHasConflict(),
            'A soft-deleted appointment must not count as a conflict.',
        );
    }

    #[Test]
    public function test_to_array_includes_has_conflict_key(): void
    {
        $appointment = $this->makeAppointment();
        $array = $appointment->toArray();

        $this->assertArrayHasKey('has_conflict', $array);
        $this->assertFalse($array['has_conflict']);
    }

    #[Test]
    public function test_to_array_includes_true_has_conflict_for_overlapping_series_appointment(): void
    {
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $array = $seriesAppointment->toArray();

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
    public function test_load_has_conflict_skips_non_series_appointments(): void
    {
        $this->makeAppointment();
        $this->makeAppointment();

        $result = Appointment::all();
        $result->loadHasConflict();

        foreach ($result as $appointment) {
            $this->assertFalse($appointment->getAttributes()['has_conflict']);
        }
    }

    #[Test]
    public function test_load_has_conflict_bulk_assigns_conflict_flags(): void
    {
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $a1 = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-01',
            'starts_at' => '09:00',
            'status' => 'scheduled',
        ]);
        $a2 = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);
        $a3 = $this->makeAppointment([
            'series_id' => $seriesId,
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
    public function test_load_has_conflict_uses_no_more_than_one_query_for_series_appointments(): void
    {
        $seriesId = $this->makeSeries();

        for ($i = 1; $i <= 5; $i++) {
            $this->makeAppointment([
                'series_id' => $seriesId,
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
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'series_id' => $seriesId,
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
    public function test_load_has_conflict_does_not_leak_across_organizations_for_series_appointment(): void
    {
        $seriesId = $this->makeSeries();

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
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
            $byId[$seriesAppointment->id]->getAttributes()['has_conflict'],
            'A series appointment must not be flagged as conflicting with another tenant\'s appointment.',
        );
    }

    #[Test]
    public function test_index_endpoint_includes_has_conflict_per_appointment(): void
    {
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $this->makeAppointment([
            'series_id' => $seriesId,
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
        $seriesId = $this->makeSeries();

        $this->makeAppointment([
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $seriesAppointment = $this->makeAppointment([
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$seriesAppointment->id}");

        $response->assertOk();
        $this->assertTrue($response->json('has_conflict'));
    }
}
