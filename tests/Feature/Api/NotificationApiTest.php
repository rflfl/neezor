<?php

namespace Tests\Feature\Api;

use App\Models\Customer;
use App\Models\Professional;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationApiTest extends TestCase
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

    private function createAppointment(): int
    {
        $response = $this->actingAs($this->user)->postJson('/api/appointments', [
            'customer_id' => $this->customer->id,
            'professional_id' => $this->professional->id,
            'service_id' => $this->service->id,
            'appointment_date' => now()->addDay()->toDateString(),
            'starts_at' => '10:00',
            'sessions_count' => 1,
        ]);

        $response->assertCreated();

        return $response->json('id');
    }

    public function test_creating_an_appointment_notifies_org_admins()
    {
        $this->createAppointment();

        $response = $this->actingAs($this->user)->getJson('/api/notifications');

        $response->assertOk();
        $this->assertSame(1, $response->json('unread_count'));
        $this->assertSame('Novo agendamento', $response->json('data.0.data.title'));
    }

    public function test_unread_count_endpoint_reflects_notifications()
    {
        $this->createAppointment();
        $this->createAppointment();

        $response = $this->actingAs($this->user)->getJson('/api/notifications/unread-count');

        $response->assertOk()->assertJson(['unread_count' => 2]);
    }

    public function test_marking_a_notification_as_read_decrements_unread_count()
    {
        $this->createAppointment();

        $notificationId = $this->actingAs($this->user)
            ->getJson('/api/notifications')
            ->json('data.0.id');

        $response = $this->actingAs($this->user)->postJson("/api/notifications/{$notificationId}/read");

        $response->assertOk()->assertJson(['unread_count' => 0]);
    }

    public function test_marking_all_notifications_as_read()
    {
        $this->createAppointment();
        $this->createAppointment();

        $response = $this->actingAs($this->user)->postJson('/api/notifications/read-all');

        $response->assertOk()->assertJson(['unread_count' => 0]);
    }

    public function test_cancelling_an_appointment_notifies_org_admins()
    {
        $appointmentId = $this->createAppointment();

        $this->actingAs($this->user)->putJson("/api/appointments/{$appointmentId}", [
            'status' => 'cancelled',
        ])->assertOk();

        $response = $this->actingAs($this->user)->getJson('/api/notifications');

        $titles = collect($response->json('data'))->pluck('data.title');
        $this->assertTrue($titles->contains('Agendamento cancelado'));
    }
}
