<?php

namespace Tests\Feature;

use App\Events\AppointmentCreated;
use App\Mail\AppointmentConfirmation;
use App\Models\Appointment;
use App\Models\BusinessHour;
use App\Models\Customer;
use App\Models\Organization;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use App\Notifications\AppointmentCreatedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PublicBookingTest extends TestCase
{
    use RefreshDatabase;

    private const TUESDAY_DAY_OF_WEEK = 2;

    /** Always a future Tuesday, so date-in-the-past validation never trips these tests. */
    private string $tuesday;

    private Organization $org;

    private Professional $professional;

    private Service $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tuesday = Carbon::now()->next(Carbon::TUESDAY)->toDateString();

        $this->org = $this->organization;
        $this->org->update(['slug' => 'salao-teste', 'name' => 'Salão Teste']);

        $this->professional = Professional::factory()->create(['active' => true]);
        $this->service = Service::factory()->create(['duration_minutes' => 60, 'active' => true]);

        BusinessHour::factory()->create([
            'day_of_week' => self::TUESDAY_DAY_OF_WEEK,
            'opens_at' => '09:00',
            'closes_at' => '11:00',
        ]);
    }

    // ---- show() ----

    public function test_show_returns_404_for_unknown_slug()
    {
        $this->withoutVite()->get('/agendar/nao-existe')->assertNotFound();
    }

    public function test_show_returns_404_for_suspended_organization()
    {
        $this->org->update(['status' => 'suspended']);

        $this->withoutVite()->get('/agendar/salao-teste')->assertNotFound();
    }

    public function test_show_returns_organization_and_active_services_and_professionals()
    {
        Service::factory()->create(['name' => 'Inativo', 'active' => false]);
        Professional::factory()->create(['name' => 'Inativo', 'active' => false]);

        $response = $this->withoutVite()->get('/agendar/salao-teste');

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->component('PublicBooking/Show', false)
            ->where('organization.name', 'Salão Teste')
            ->has('services', 1)
            ->has('professionals', 1)
        );
    }

    // ---- availability() ----

    public function test_availability_returns_slots_for_professional_and_service_and_date()
    {
        $response = $this->getJson(
            "/api/public/salao-teste/availability?professional_id={$this->professional->id}&service_id={$this->service->id}&date=".$this->tuesday
        );

        $response->assertOk()->assertJson(['slots' => ['09:00', '10:00']]);
    }

    public function test_availability_rejects_date_in_the_past()
    {
        $response = $this->getJson(
            "/api/public/salao-teste/availability?professional_id={$this->professional->id}&service_id={$this->service->id}&date=2020-01-01"
        );

        $response->assertUnprocessable();
    }

    public function test_availability_returns_404_for_unknown_slug()
    {
        $this->getJson(
            "/api/public/nao-existe/availability?professional_id={$this->professional->id}&service_id={$this->service->id}&date=".$this->tuesday
        )->assertNotFound();
    }

    // ---- store() ----

    private function bookingPayload(array $overrides = []): array
    {
        return array_merge([
            'service_id' => $this->service->id,
            'professional_id' => $this->professional->id,
            'date' => $this->tuesday,
            'starts_at' => '09:00',
            'name' => 'Cliente Novo',
            'phone' => '11999998888',
            'email' => 'cliente@example.com',
            'consent' => true,
        ], $overrides);
    }

    public function test_store_creates_appointment_and_new_customer_and_consent()
    {
        $response = $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload());

        $response->assertCreated();

        $this->assertDatabaseHas('appointments', [
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'starts_at' => '09:00',
            'status' => 'scheduled',
        ]);

        $customer = Customer::where('phone', '11999998888')->first();
        $this->assertNotNull($customer);
        $this->assertSame('Cliente Novo', $customer->name);

        $this->assertDatabaseHas('customer_consents', [
            'customer_id' => $customer->id,
        ]);
    }

    public function test_store_reuses_existing_customer_by_phone()
    {
        $existing = Customer::factory()->create(['phone' => '11999998888', 'name' => 'Cliente Existente']);

        $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload())->assertCreated();

        $this->assertSame(1, Customer::where('phone', '11999998888')->count());
        $appointment = Appointment::first();
        $this->assertSame($existing->id, $appointment->customer_id);
    }

    public function test_store_response_never_exposes_customer_pii()
    {
        // Whoever submits a phone number that matches an existing Customer gets it silently
        // reused (product decision) — but the response must not leak that existing customer's
        // real name/e-mail/id back to the requester, who may have submitted a fake name and
        // doesn't necessarily own that phone number.
        Customer::factory()->create([
            'phone' => '11999998888',
            'name' => 'Nome Real Do Cliente',
            'email' => 'real@example.com',
        ]);

        $response = $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload([
            'name' => 'Nome Forjado',
        ]));

        $response->assertCreated();
        $response->assertJsonMissingPath('customer');
        $response->assertJsonMissingPath('customer_id');
        $this->assertStringNotContainsString('Nome Real Do Cliente', $response->getContent());
        $this->assertStringNotContainsString('real@example.com', $response->getContent());
    }

    public function test_store_rejects_without_consent()
    {
        $response = $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload(['consent' => false]));

        $response->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_store_revalidates_availability_and_rejects_race_condition()
    {
        // Simulates another booking (staff or another public visitor) taking the slot between
        // the availability check and this confirmation.
        Appointment::factory()->create([
            'customer_id' => Customer::factory(),
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => $this->tuesday,
            'starts_at' => '09:00',
            'status' => 'scheduled',
        ]);

        $response = $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload());

        $response->assertUnprocessable();
        $this->assertDatabaseCount('appointments', 1); // only the pre-existing one
    }

    public function test_store_returns_404_for_unknown_slug()
    {
        $this->postJson('/api/public/nao-existe/appointments', $this->bookingPayload())->assertNotFound();
    }

    public function test_store_dispatches_appointment_created_event()
    {
        Event::fake([AppointmentCreated::class]);

        $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload())->assertCreated();

        Event::assertDispatched(AppointmentCreated::class);
    }

    public function test_store_queues_confirmation_email_and_admin_notification()
    {
        Mail::fake();
        Notification::fake();

        // UserFactory auto-attaches new users to the current tenant with role=admin.
        $admin = User::factory()->create();

        $this->postJson('/api/public/salao-teste/appointments', $this->bookingPayload())->assertCreated();

        Mail::assertQueued(AppointmentConfirmation::class);
        Notification::assertSentTo($admin, AppointmentCreatedNotification::class);
    }
}
