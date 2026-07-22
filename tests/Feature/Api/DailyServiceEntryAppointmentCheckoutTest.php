<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Http\Controllers\Api\DailyServiceEntryController;
use App\Services\TenantManager;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class DailyServiceEntryAppointmentCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected Organization $otherOrganization;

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
        ]);

        $this->otherOrganization = Organization::factory()->create();
    }

    private function basePayload(array $overrides = []): array
    {
        return array_merge([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_date' => today()->format('Y-m-d'),
            'gross_amount' => 100.00,
            'professional_percentage' => 40,
            'payment_status' => 'pending',
        ], $overrides);
    }

    public function test_store_with_appointment_id_persists_link_and_original_price_snapshot(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'pending',
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'appointment_id' => $appointment->id,
                'original_appointment_price' => '100.00',
            ]);

        $this->assertDatabaseHas('daily_service_entries', [
            'appointment_id' => $appointment->id,
            'original_appointment_price' => '100.00',
        ]);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'daily_service_entry_id' => $response->json('id'),
        ]);
    }

    public function test_store_original_appointment_price_snapshots_appointment_not_service(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 87.50,
            'professional_percentage' => 40,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'gross_amount' => 80.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'gross_amount' => '80.00',
                'original_appointment_price' => '87.50',
            ]);
    }

    public function test_store_rejects_appointment_id_with_status_scheduled(): void
    {
        $appointment = Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'status' => 'scheduled',
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
            ]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['appointment_id']);
    }

    public function test_store_rejects_appointment_id_for_each_non_completed_status(): void
    {
        $statuses = ['scheduled', 'confirmed', 'in_progress', 'cancelled', 'no_show'];

        foreach ($statuses as $status) {
            $appointment = Appointment::factory()->create([
                'customer_id' => $this->customer->id,
                'professional_id' => $this->professional->id,
                'service_id' => $this->service->id,
                'status' => $status,
            ]);

            $response = $this->actingAs($this->user)
                ->postJson('/api/daily-service-entries', $this->basePayload([
                    'appointment_id' => $appointment->id,
                ]));

            $response->assertUnprocessable()
                ->assertJsonValidationErrors(['appointment_id']);
        }
    }

    public function test_store_rejects_appointment_id_from_other_organization(): void
    {
        TenantManager::setCurrentTenant($this->otherOrganization);
        $foreignAppointment = Appointment::factory()->completed()->create([
            'customer_id' => Customer::factory()->create(['organization_id' => $this->otherOrganization->id]),
            'professional_id' => Professional::factory()->create(['organization_id' => $this->otherOrganization->id]),
            'service_id' => Service::factory()->create(['organization_id' => $this->otherOrganization->id]),
            'service_price' => 100,
        ]);
        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $foreignAppointment->id,
            ]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['appointment_id']);
    }

    public function test_store_without_appointment_id_still_works_and_keeps_snapshot_null(): void
    {
        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload());

        $response->assertCreated()
            ->assertJsonPath('appointment_id', null)
            ->assertJsonPath('original_appointment_price', null);
    }

    public function test_store_with_appointment_id_paid_creates_entry_with_zero_cash_registers(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('cash_registers'));

        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'paid',
                'payment_method' => 'pix',
                'gross_amount' => 100.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment(['salon_amount' => '60.00']);
    }

    public function test_destroy_paid_entry_succeeds(): void
    {
        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'salon_amount' => 60,
        ]);

        $this->actingAs($this->user)
            ->deleteJson("/api/daily-service-entries/{$entry->id}")
            ->assertNoContent();

        $this->assertSoftDeleted('daily_service_entries', ['id' => $entry->id]);
    }

    public function test_destroy_entry_clears_appointments_daily_service_entry_id(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'paid',
            'salon_amount' => 60,
            'appointment_id' => $appointment->id,
        ]);

        $appointment->update(['daily_service_entry_id' => $entry->id]);
        $this->assertEquals($entry->id, $appointment->fresh()->daily_service_entry_id);

        $this->actingAs($this->user)
            ->deleteJson("/api/daily-service-entries/{$entry->id}")
            ->assertNoContent();

        $this->assertNull($appointment->fresh()->daily_service_entry_id);
    }

    public function test_destroy_pending_entry_does_not_touch_appointment_link(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $entry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'payment_status' => 'pending',
            'salon_amount' => 60,
            'appointment_id' => $appointment->id,
        ]);

        $appointment->update(['daily_service_entry_id' => $entry->id]);

        $this->actingAs($this->user)
            ->deleteJson("/api/daily-service-entries/{$entry->id}")
            ->assertNoContent();

        $this->assertNull($appointment->fresh()->daily_service_entry_id);
    }

    public function test_store_from_appointment_emits_created_from_appointment_log(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
        ]);

        Log::shouldReceive('info')
            ->once()
            ->with('daily_service_entry.created_from_appointment', \Mockery::on(function (array $context) use ($appointment) {
                return is_int($context['entry_id'])
                    && $context['appointment_id'] === $appointment->id
                    && $context['actor_id'] === $this->user->id
                    && $context['organization_id'] === $this->organization->id
                    && $context['original_appointment_price'] === '100.00'
                    && $context['gross_amount'] === '100.00'
                    && $context['payment_status'] === 'pending';
            }));

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'pending',
            ]))
            ->assertCreated();
    }

    public function test_store_without_appointment_id_does_not_emit_created_from_appointment_log(): void
    {
        Log::shouldReceive('info')->never();

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload())
            ->assertCreated();
    }

    public function test_store_from_appointment_paid_emits_created_from_appointment_log(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
        ]);

        Log::shouldReceive('info')
            ->once()
            ->with('daily_service_entry.created_from_appointment', \Mockery::on(function (array $context) use ($appointment) {
                return $context['appointment_id'] === $appointment->id
                    && $context['payment_status'] === 'paid';
            }));

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'paid',
                'payment_method' => 'pix',
            ]))
            ->assertCreated();
    }

    public function test_unique_constraint_on_appointments_daily_service_entry_id_blocks_duplicate_link(): void
    {
        $firstEntry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        $secondEntry = DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
        ]);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'daily_service_entry_id' => $firstEntry->id,
        ]);

        $this->expectException(QueryException::class);

        Appointment::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'daily_service_entry_id' => $firstEntry->id,
        ]);
    }

    public function test_complete_flow_from_completed_appointment_to_paid_entry(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $this->assertNull($appointment->fresh()->daily_service_entry_id);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'paid',
                'payment_method' => 'pix',
                'gross_amount' => 100.00,
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'appointment_id' => $appointment->id,
                'original_appointment_price' => '100.00',
                'gross_amount' => '100.00',
                'professional_amount' => '40.00',
                'salon_amount' => '60.00',
                'payment_status' => 'paid',
            ]);

        $entryId = $response->json('id');

        $this->assertDatabaseHas('daily_service_entries', [
            'id' => $entryId,
            'appointment_id' => $appointment->id,
            'original_appointment_price' => '100.00',
        ]);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'daily_service_entry_id' => $entryId,
        ]);
    }

    public function test_complete_flow_creates_pending_entry_from_appointment(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
        ]);

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
                'payment_status' => 'pending',
            ]));

        $response->assertCreated()
            ->assertJsonFragment([
                'appointment_id' => $appointment->id,
                'original_appointment_price' => '100.00',
                'payment_status' => 'pending',
            ]);

        $this->assertDatabaseHas('daily_service_entries', [
            'appointment_id' => $appointment->id,
            'original_appointment_price' => '100.00',
            'payment_status' => 'pending',
        ]);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'daily_service_entry_id' => $response->json('id'),
        ]);
    }

    public function test_unique_index_on_daily_service_entries_appointment_id_blocks_duplicate(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
            ]))
            ->assertCreated();

        $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrorFor('appointment_id');
    }

    public function test_db_unique_index_on_daily_service_entries_appointment_id_throws_query_exception(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_id' => $appointment->id,
        ]);

        $this->expectException(QueryException::class);

        DailyServiceEntry::factory()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_id' => $appointment->id,
        ]);
    }

    public function test_store_returns_422_when_db_unique_index_fires_after_proactive_check(): void
    {
        $appointment = Appointment::factory()->completed()->create([
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'service_price' => 100,
            'professional_percentage' => 40,
        ]);

        DB::table('daily_service_entries')->insert([
            'organization_id' => $this->organization->id,
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_id' => $appointment->id,
            'service_date' => today(),
            'gross_amount' => 100,
            'professional_percentage' => 40,
            'professional_amount' => 40,
            'salon_amount' => 60,
            'payment_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->partialMock(DailyServiceEntryController::class, function ($mock) {
            $mock->shouldAllowMockingProtectedMethods();
            $mock->shouldReceive('appointmentEntryExists')->andReturn(false);
        });

        $response = $this->actingAs($this->user)
            ->postJson('/api/daily-service-entries', $this->basePayload([
                'appointment_id' => $appointment->id,
            ]));

        $response->assertUnprocessable()
            ->assertJsonValidationErrorFor('appointment_id');
    }
}
