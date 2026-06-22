<?php

namespace Tests\Feature\Api;

use App\Events\AppointmentCreated;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class MultiSessionAppointmentTest extends TestCase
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

    private function seriesPayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => now()->addDay()->format('Y-m-d'),
            'starts_at' => '10:00',
        ], $overrides);
    }

    #[Test]
    public function test_creates_3_sessions_with_sessions_count_3(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated()
            ->assertJsonCount(3, 'data')
            ->assertJsonCount(3, 'conflicts');

        $this->assertDatabaseCount('appointments', 3);
    }

    #[Test]
    public function test_sessions_are_7_days_apart(): void
    {
        $start = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        $data = $response->json('data');
        $this->assertSame($start, Carbon::parse($data[0]['appointment_date'])->toDateString());
        $this->assertSame(Carbon::parse($start)->addDays(7)->toDateString(), Carbon::parse($data[1]['appointment_date'])->toDateString());
        $this->assertSame(Carbon::parse($start)->addDays(14)->toDateString(), Carbon::parse($data[2]['appointment_date'])->toDateString());
    }

    #[Test]
    public function test_all_sessions_share_same_series_id_uuid(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        $seriesIds = array_map(fn ($row) => $row['series_id'], $response->json('data'));
        $this->assertCount(3, $seriesIds);
        $uniqueSeriesIds = array_unique($seriesIds);
        $this->assertCount(1, $uniqueSeriesIds);

        $seriesId = array_values($uniqueSeriesIds)[0];
        $this->assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $seriesId,
        );
    }

    #[Test]
    public function test_session_numbers_are_1_2_3_in_date_order(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        $data = $response->json('data');
        $this->assertSame(1, $data[0]['session_number']);
        $this->assertSame(2, $data[1]['session_number']);
        $this->assertSame(3, $data[2]['session_number']);
    }

    #[Test]
    public function test_sessions_total_is_3_for_all_sessions_in_series(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        foreach ($response->json('data') as $row) {
            $this->assertSame(3, $row['sessions_total']);
        }
    }

    #[Test]
    public function test_single_appointment_has_null_session_number_and_sessions_total(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload());

        $response->assertCreated();

        $this->assertNull($response->json('session_number'));
        $this->assertNull($response->json('sessions_total'));
        $this->assertNull($response->json('series_id'));
        $this->assertFalse($response->json('is_first_session'));
        $this->assertFalse($response->json('has_conflict'));
    }

    #[Test]
    public function test_sessions_count_1_behaves_like_no_sessions_count_field(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 1]));

        $response->assertCreated();

        $this->assertNull($response->json('session_number'));
        $this->assertNull($response->json('sessions_total'));
        $this->assertNull($response->json('series_id'));
        $this->assertDatabaseCount('appointments', 1);
    }

    #[Test]
    public function test_sessions_count_2_creates_2_appointments(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 2]));

        $response->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonCount(2, 'conflicts');

        $this->assertDatabaseCount('appointments', 2);
    }

    #[Test]
    public function test_sessions_count_0_returns_422(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 0]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sessions_count']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_sessions_count_53_returns_422(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 53]));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sessions_count']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_sessions_count_string_returns_422(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 'abc']));

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sessions_count']);

        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_conflict_with_existing_appointment_creates_all_and_flags_in_conflicts(): void
    {
        $start = now()->addDay()->format('Y-m-d');
        $conflictDate = Carbon::parse($start)->addDays(7)->toDateString();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $conflictDate,
            'starts_at' => '10:00',
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        $this->assertDatabaseCount('appointments', 4);

        $conflicts = $response->json('conflicts');
        $this->assertFalse($conflicts[0]['has_conflict']);
        $this->assertTrue($conflicts[1]['has_conflict']);
        $this->assertFalse($conflicts[2]['has_conflict']);
    }

    #[Test]
    public function test_no_conflict_returns_empty_conflicts_array_with_all_false(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertCreated();

        $conflicts = $response->json('conflicts');
        $this->assertCount(3, $conflicts);
        foreach ($conflicts as $conflict) {
            $this->assertFalse($conflict['has_conflict']);
            $this->assertNull($conflict['reason']);
        }
    }

    #[Test]
    public function test_response_shape_for_series_has_data_and_conflicts_keys(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 2]));

        $response->assertCreated()
            ->assertJsonStructure([
                'data' => [
                    '*' => [
                        'id',
                        'series_id',
                        'session_number',
                        'sessions_total',
                        'has_conflict',
                        'is_first_session',
                    ],
                ],
                'conflicts' => [
                    '*' => ['session_index', 'appointment_id', 'has_conflict', 'reason'],
                ],
            ]);
    }

    #[Test]
    public function test_response_shape_for_single_appointment_has_no_data_key(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload());

        $response->assertCreated()
            ->assertJsonStructure([
                'id',
                'customer_id',
                'session_number',
                'sessions_total',
                'has_conflict',
                'is_first_session',
            ])
            ->assertJsonMissingPath('data')
            ->assertJsonMissingPath('conflicts');
    }

    #[Test]
    public function test_each_session_emits_appointment_created_event(): void
    {
        Event::fake([AppointmentCreated::class]);

        $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]))
            ->assertCreated();

        Event::assertDispatchedTimes(AppointmentCreated::class, 3);
    }

    #[Test]
    public function test_atomic_failure_rolls_back_all_appointments(): void
    {
        $callCount = 0;
        Appointment::creating(function (Appointment $appointment) use (&$callCount) {
            if (! $appointment->series_id) {
                return;
            }
            $callCount++;
            if ($callCount === 2) {
                throw new \RuntimeException('Forced failure on 2nd session');
            }
        });

        $response = $this->actingAs($this->user)
            ->postJson('/api/appointments', $this->seriesPayload(['sessions_count' => 3]));

        $response->assertStatus(422);
        $this->assertDatabaseCount('appointments', 0);
    }

    #[Test]
    public function test_series_id_filter_returns_only_that_series(): void
    {
        $seriesA = (string) Str::orderedUuid();
        $seriesB = (string) Str::orderedUuid();

        for ($i = 1; $i <= 3; $i++) {
            Appointment::factory()->create([
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'series_id' => $seriesA,
                'appointment_date' => sprintf('2026-08-%02d', $i),
                'starts_at' => '10:00',
            ]);
        }

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesB,
            'appointment_date' => '2026-09-01',
            'starts_at' => '10:00',
        ]);

        $response = $this->actingAs($this->user)
            ->getJson("/api/appointments?series_id={$seriesA}");

        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(3, $data);
        foreach ($data as $row) {
            $this->assertSame($seriesA, $row['series_id']);
        }
    }

    #[Test]
    public function test_index_includes_session_metadata_for_all_appointments(): void
    {
        $seriesId = (string) Str::orderedUuid();

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'series_id' => $seriesId,
            'appointment_date' => '2026-08-01',
            'starts_at' => '10:00',
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $response = $this->actingAs($this->user)
            ->getJson('/api/appointments');

        $response->assertOk();

        $data = $response->json('data');
        $this->assertCount(2, $data);

        foreach ($data as $row) {
            $this->assertArrayHasKey('session_number', $row);
            $this->assertArrayHasKey('sessions_total', $row);
            $this->assertArrayHasKey('has_conflict', $row);
            $this->assertArrayHasKey('is_first_session', $row);
        }
    }
}
