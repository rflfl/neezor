<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AppointmentApiTest extends TestCase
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
        $this->service = Service::factory()->create([
            'price' => 100,
            'professional_percentage' => 40,
            'salon_percentage' => 60,
            'duration_minutes' => 60,
        ]);
    }

    // test
    public function test_lists_appointments_for_authenticated_user()
    {
        Appointment::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments');

        $response->assertOk()
            ->assertJsonCount(3, 'data');
    }

    // test
    public function test_creates_an_appointment_with_auto_calculated_commission()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated()
            ->assertJsonFragment([
                'service_price' => '100.00',
                'professional_amount' => '40.00',
                'salon_amount' => '60.00',
                'status' => 'scheduled',
            ]);

        $this->assertDatabaseHas('appointments', [
            'customer_id' => $this->customer->id,
            'service_price' => 100,
            'professional_amount' => 40,
            'salon_amount' => 60,
        ]);
    }

    // test
    public function test_calculates_ends_at_based_on_service_duration()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated()
            ->assertJsonFragment(['ends_at' => '11:00']);
    }

    // test
    public function test_single_appointment_create_with_sessions_count_1_works()
    {
        $data = [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => today()->format('Y-m-d'),
            'starts_at' => '10:00',
        ];

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $data);

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'customer_id',
                'professional_id',
                'service_id',
                'appointment_date',
                'starts_at',
                'ends_at',
                'status',
                'service_price',
                'professional_percentage',
                'professional_amount',
                'salon_amount',
                'session_number',
                'sessions_total',
                'has_conflict',
                'is_first_session',
            ]);

        $this->assertNull($response->json('session_number'));
        $this->assertNull($response->json('sessions_total'));
        $this->assertFalse($response->json('has_conflict'));
        $this->assertFalse($response->json('is_first_session'));
        $this->assertNull($response->json('series_id'));
        $this->assertDatabaseCount('appointments', 1);
    }

    // test
    public function test_filters_appointments_by_date()
    {
        $today = today()->format('Y-m-d');
        $yesterday = today()->subDay()->format('Y-m-d');

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $today,
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $yesterday,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?date={$today}");

        $response->assertOk();
        $this->assertCount(1, $response->json('data'));
    }

    // test
    public function test_updates_appointment_status()
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'status' => 'completed',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['status' => 'completed']);
    }

    // test
    public function test_rejects_invalid_status()
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'status' => 'invalid_status',
            ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    // test
    public function test_recalculates_commission_when_service_changes()
    {
        $newService = Service::factory()->create([
            'price' => 200,
            'professional_percentage' => 50,
            'salon_percentage' => 50,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_amount' => 40,
            'salon_amount' => 60,
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'service_id' => $newService->id,
            ]);

        $response->assertOk()
            ->assertJsonFragment([
                'service_price' => '200.00',
                'professional_amount' => '100.00',
                'salon_amount' => '100.00',
            ]);
    }

    // test
    public function test_update_recalculates_ends_at_when_service_duration_changes()
    {
        $shortService = Service::factory()->create(['duration_minutes' => 30]);
        $longService = Service::factory()->create(['duration_minutes' => 90]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $longService->id,
            'starts_at' => '10:00',
            'ends_at' => '11:30',
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'service_id' => $shortService->id,
            ]);

        $response->assertOk()
            ->assertJsonFragment(['ends_at' => '10:30']);
    }

    // test
    public function test_update_shifts_ends_at_when_starts_at_changes()
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'starts_at' => '10:00',
            'ends_at' => '11:00',
        ]);

        $response = $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'starts_at' => '13:30',
            ]);

        $response->assertOk()
            ->assertJsonFragment(['ends_at' => '14:30']);
    }

    // test
    public function test_update_preserves_status_when_service_changes()
    {
        $newService = Service::factory()->create([
            'price' => 200,
            'professional_percentage' => 50,
            'salon_percentage' => 50,
            'duration_minutes' => 60,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'service_id' => $newService->id,
            ])
            ->assertOk();

        $this->assertSame('confirmed', $appointment->fresh()->status,
            'PATCH that does not mention status must not overwrite the persisted status.');
    }

    // test
    public function test_update_preserves_status_when_starts_at_changes()
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'status' => 'in_progress',
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'starts_at' => '14:00',
            ])
            ->assertOk();

        $this->assertSame('in_progress', $appointment->fresh()->status,
            'PATCH that changes starts_at must not overwrite the persisted status.');
    }

    // test
    public function test_update_persists_requested_status_alongside_service_change()
    {
        $newService = Service::factory()->create([
            'price' => 200,
            'professional_percentage' => 50,
            'salon_percentage' => 50,
            'duration_minutes' => 60,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'service_id' => $newService->id,
                'status' => 'in_progress',
            ])
            ->assertOk();

        $this->assertSame('in_progress', $appointment->fresh()->status,
            'PATCH that requests a new status alongside a service change must persist the requested status.');
    }

    public function test_update_with_service_change_issues_single_update_statement(): void
    {
        $newService = Service::factory()->create([
            'price' => 200,
            'professional_percentage' => 50,
            'salon_percentage' => 50,
            'duration_minutes' => 60,
        ]);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->putJson("/api/appointments/{$appointment->id}", [
            'service_id' => $newService->id,
        ])->assertOk();

        $updateCount = collect(DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/^update\s+"?appointments"?/i', $q['query']) === 1)
            ->count();

        $this->assertSame(1, $updateCount,
            'PATCH that changes service_id must issue exactly one UPDATE on appointments, got '.$updateCount);
    }

    public function test_update_with_starts_at_change_issues_single_update_statement(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'starts_at' => '10:00',
            'ends_at' => '11:00',
            'status' => 'confirmed',
        ]);

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->putJson("/api/appointments/{$appointment->id}", [
            'starts_at' => '14:00',
        ])->assertOk();

        $updateCount = collect(DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/^update\s+"?appointments"?/i', $q['query']) === 1)
            ->count();

        $this->assertSame(1, $updateCount,
            'PATCH that changes starts_at must issue exactly one UPDATE on appointments, got '.$updateCount);
    }

    public function test_update_with_status_only_change_issues_single_update_statement(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->putJson("/api/appointments/{$appointment->id}", [
            'status' => 'completed',
        ])->assertOk();

        $updateCount = collect(DB::getQueryLog())
            ->filter(fn ($q) => preg_match('/^update\s+"?appointments"?/i', $q['query']) === 1)
            ->count();

        $this->assertSame(1, $updateCount,
            'PATCH that only changes status must issue exactly one UPDATE on appointments, got '.$updateCount);
    }

    public function test_update_on_series_appointment_does_not_trigger_per_response_session_or_conflict_queries(): void
    {
        $seriesId = (string) Str::orderedUuid();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $target = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $third = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-15',
            'starts_at' => '10:00',
        ]);

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $this->putJson("/api/appointments/{$target->id}", [
            'status' => 'confirmed',
        ])->assertOk()
            ->assertJsonFragment([
                'session_number' => 2,
                'sessions_total' => 3,
                'has_conflict' => false,
            ]);

        $queries = DB::getQueryLog();

        $sessionNumberQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'select "id" from "appointments"')
                && str_contains($q['query'], 'order by "appointment_date" asc, "starts_at" asc, "id" asc'))
            ->count();

        $hasConflictQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'from "appointments"')
                && str_contains($q['query'], 'where "professional_id" = ?')
                && str_contains($q['query'], 'where "id" != ?'))
            ->count();

        $this->assertSame(0, $sessionNumberQueries,
            'PATCH response on a series appointment must not run the session_number accessor query, got '
                .$sessionNumberQueries.' ('.json_encode(array_map(fn ($q) => $q['query'], $queries)).')');

        $this->assertSame(0, $hasConflictQueries,
            'PATCH response on a series appointment must not run computeHasConflict, got '.$hasConflictQueries);
    }

    // test
    public function test_deletes_an_appointment()
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $this->actingAs($this->user)
            ->deleteJson("/api/appointments/{$appointment->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('appointments', ['id' => $appointment->id]);
    }

    public function test_index_includes_daily_service_entry_relation(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $entry = DailyServiceEntry::factory()->create([
            'appointment_id' => $appointment->id,
        ]);

        $appointment->update(['daily_service_entry_id' => $entry->id]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments');

        $response->assertOk();
        $this->assertArrayHasKey('daily_service_entry', $response->json('data.0'));
        $this->assertNotNull($response->json('data.0.daily_service_entry'));
        $this->assertEquals($entry->id, $response->json('data.0.daily_service_entry.id'));
    }

    public function test_show_includes_daily_service_entry_relation(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $entry = DailyServiceEntry::factory()->create([
            'appointment_id' => $appointment->id,
        ]);

        $appointment->update(['daily_service_entry_id' => $entry->id]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$appointment->id}");

        $response->assertOk();
        $this->assertArrayHasKey('daily_service_entry', $response->json());
        $this->assertNotNull($response->json('daily_service_entry'));
        $this->assertEquals($entry->id, $response->json('daily_service_entry.id'));
    }

    public function test_show_returns_null_daily_service_entry_when_not_linked(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$appointment->id}");

        $response->assertOk();
        $this->assertArrayHasKey('daily_service_entry', $response->json());
        $this->assertNull($response->json('daily_service_entry'));
    }

    public function test_index_does_not_n_plus_1_daily_service_entry_queries(): void
    {
        $appointments = Appointment::factory()->count(5)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        foreach ($appointments as $app) {
            $entry = DailyServiceEntry::factory()->create([
                'appointment_id' => $app->id,
            ]);
            $app->update(['daily_service_entry_id' => $entry->id]);
        }

        $this->actingAs($this->user);

        DB::enableQueryLog();

        $response = $this->getJson('/api/appointments');

        $response->assertOk();

        $queries = DB::getQueryLog();
        $dailyServiceEntryQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'daily_service_entries'))
            ->count();

        $this->assertLessThanOrEqual(2, $dailyServiceEntryQueries,
            'Expected at most 2 daily_service_entries queries (1 for count + 1 for data), got '.$dailyServiceEntryQueries
        );
    }

    public function test_index_includes_session_number_and_sessions_total_for_series_appointments(): void
    {
        $seriesId = (string) Str::orderedUuid();

        $linked1 = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-01',
            'starts_at' => '09:00',
        ]);

        $linked2 = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '09:00',
        ]);

        $unlinked = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments');

        $response->assertOk();

        $data = collect($response->json('data'))->keyBy('id');

        $this->assertArrayHasKey('session_number', $data[$linked1->id]);
        $this->assertArrayHasKey('sessions_total', $data[$linked1->id]);
        $this->assertSame(1, $data[$linked1->id]['session_number']);
        $this->assertSame(2, $data[$linked1->id]['sessions_total']);

        $this->assertSame(2, $data[$linked2->id]['session_number']);
        $this->assertSame(2, $data[$linked2->id]['sessions_total']);

        $this->assertNull($data[$unlinked->id]['session_number']);
        $this->assertNull($data[$unlinked->id]['sessions_total']);
    }

    public function test_index_filters_by_date_and_returns_session_metadata(): void
    {
        $seriesId = (string) Str::orderedUuid();

        $target = '2026-07-15';

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => $target,
            'starts_at' => '10:00',
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => $target,
            'starts_at' => '11:00',
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $target,
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => '2026-07-16',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?date={$target}");

        $response->assertOk();
        $this->assertCount(3, $response->json('data'));

        foreach ($response->json('data') as $row) {
            $this->assertArrayHasKey('session_number', $row);
            $this->assertArrayHasKey('sessions_total', $row);
        }
    }

    public function test_show_includes_session_number_and_sessions_total_for_series_appointment(): void
    {
        $seriesId = (string) Str::orderedUuid();

        $first = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-01',
            'starts_at' => '10:00',
        ]);

        $second = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-06-08',
            'starts_at' => '10:00',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$second->id}");

        $response->assertOk();
        $this->assertSame(2, $response->json('session_number'));
        $this->assertSame(2, $response->json('sessions_total'));

        $responseFirst = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$first->id}");

        $responseFirst->assertOk();
        $this->assertSame(1, $responseFirst->json('session_number'));
        $this->assertSame(2, $responseFirst->json('sessions_total'));
    }

    public function test_show_includes_null_session_fields_for_non_series_appointment(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments/{$appointment->id}");

        $response->assertOk();
        $this->assertArrayHasKey('session_number', $response->json());
        $this->assertArrayHasKey('sessions_total', $response->json());
        $this->assertNull($response->json('session_number'));
        $this->assertNull($response->json('sessions_total'));
    }

    public function test_index_for_empty_date_returns_200_with_empty_data_and_no_extra_session_queries(): void
    {
        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson('/api/appointments?date=2099-12-31');

        $response->assertOk();
        $this->assertSame([], $response->json('data'));

        $queries = DB::getQueryLog();
        $sessionQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'series_id')
                && str_contains($q['query'], 'in ('))
            ->count();

        $this->assertSame(0, $sessionQueries,
            'Empty list should not trigger session_number queries, got '.$sessionQueries);
    }

    public function test_index_for_20_appointments_across_2_series_adds_exactly_2_extra_session_queries(): void
    {
        $seriesA = (string) Str::orderedUuid();
        $seriesB = (string) Str::orderedUuid();

        for ($i = 1; $i <= 10; $i++) {
            Appointment::factory()->create([
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'series_id' => $seriesA,
                'appointment_date' => sprintf('2026-08-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        for ($i = 1; $i <= 10; $i++) {
            Appointment::factory()->create([
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'series_id' => $seriesB,
                'appointment_date' => sprintf('2026-09-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        $this->actingAs($this->user);

        DB::enableQueryLog();
        DB::flushQueryLog();

        $response = $this->getJson('/api/appointments?date_from=2026-08-01&date_to=2026-09-30');

        $response->assertOk();
        $this->assertCount(20, $response->json('data'));

        $queries = DB::getQueryLog();
        $sessionGroupQueries = collect($queries)
            ->filter(fn ($q) => str_contains($q['query'], 'appointments')
                && str_contains($q['query'], 'series_id')
                && str_contains($q['query'], 'in ('))
            ->count();

        $this->assertSame(2, $sessionGroupQueries,
            'Expected exactly 2 appointments whereIn group queries for series (one for ordering, one for totals), got '.$sessionGroupQueries);
    }

    public function test_index_filters_by_customer_id(): void
    {
        $otherCustomer = Customer::factory()->create();

        Appointment::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);
        Appointment::factory()->create([
            'customer_id' => $otherCustomer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?customer_id={$this->customer->id}");

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(2, $data);

        foreach ($data as $row) {
            $this->assertEquals($this->customer->id, $row['customer_id']);
        }
    }

    public function test_index_filters_by_series_id(): void
    {
        $seriesA = (string) Str::orderedUuid();
        $seriesB = (string) Str::orderedUuid();

        Appointment::factory()->count(3)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesA,
        ]);

        Appointment::factory()->count(2)->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesB,
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?series_id={$seriesA}");

        $response->assertOk();
        $data = $response->json('data');
        $this->assertCount(3, $data);

        foreach ($data as $row) {
            $this->assertEquals($seriesA, $row['series_id']);
        }
    }

    public function test_index_filters_by_series_id_ignores_other_series_sessions(): void
    {
        $seriesA = (string) Str::orderedUuid();
        $seriesB = (string) Str::orderedUuid();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesB,
            'appointment_date' => '2099-12-31',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?series_id={$seriesA}&date_from=2099-01-01&date_to=2099-12-31");

        $response->assertOk();
        $this->assertCount(0, $response->json('data'));
    }

    public function test_index_rejects_contradictory_date_and_date_from_filters(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments?date=2026-06-15&date_from=2026-06-16');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date']);
    }

    public function test_index_rejects_contradictory_today_and_date_to_filters(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments?today=1&date_to=2099-12-31');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date']);
    }

    public function test_index_rejects_date_from_without_date_to(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments?date_from=2026-06-15');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date_from']);
    }

    public function test_index_rejects_date_to_without_date_from(): void
    {
        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments?date_to=2026-06-30');

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['date_from']);
    }

    public function test_store_rejects_customer_id_from_another_organization(): void
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);
        $otherCustomer = Customer::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', [
                'customer_id' => $otherCustomer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'appointment_date' => today()->format('Y-m-d'),
                'starts_at' => '10:00',
            ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_update_rejects_customer_id_from_another_organization(): void
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);
        $otherCustomer = Customer::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'customer_id' => $otherCustomer->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['customer_id']);

        $this->assertSame($this->customer->id, $appointment->fresh()->customer_id,
            'Cross-tenant customer_id must not be persisted by an update.');
    }

    public function test_update_rejects_professional_id_from_another_organization(): void
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);
        $otherProfessional = Professional::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'professional_id' => $otherProfessional->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['professional_id']);

        $this->assertSame($this->professional->id, $appointment->fresh()->professional_id,
            'Cross-tenant professional_id must not be persisted by an update.');
    }

    public function test_update_rejects_service_id_from_another_organization(): void
    {
        $otherOrganization = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrganization);
        $otherService = Service::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $this->actingAs($this->user)
            ->putJson("/api/appointments/{$appointment->id}", [
                'service_id' => $otherService->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service_id']);

        $this->assertSame($this->service->id, $appointment->fresh()->service_id,
            'Cross-tenant service_id must not be persisted by an update.');
    }
}
