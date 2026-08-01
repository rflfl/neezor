<?php

namespace Tests\Feature\Api;

use App\Models\BusinessHour;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BusinessHourTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $attendant;

    protected function setUp(): void
    {
        parent::setUp();

        // UserFactory auto-attaches new users to the current tenant with role=admin.
        $this->admin = User::factory()->create();

        $this->attendant = User::factory()->create();
        $this->attendant->organizations()->updateExistingPivot($this->organization->id, ['role' => 'attendant']);
    }

    private function fullWeekPayload(): array
    {
        $days = [];
        foreach (range(0, 6) as $day) {
            $days[] = $day === 0
                ? ['day_of_week' => $day, 'is_closed' => true]
                : ['day_of_week' => $day, 'is_closed' => false, 'opens_at' => '09:00', 'closes_at' => '19:00'];
        }

        return ['days' => $days];
    }

    public function test_get_returns_all_days_closed_when_never_configured()
    {
        $response = $this->actingAs($this->admin)->getJson('/api/organization/business-hours');

        $response->assertOk();
        $data = $response->json();
        $this->assertCount(7, $data);
        foreach ($data as $day) {
            $this->assertTrue($day['is_closed']);
        }
    }

    public function test_admin_can_replace_the_whole_week()
    {
        $response = $this->actingAs($this->admin)
            ->putJson('/api/organization/business-hours', $this->fullWeekPayload());

        $response->assertOk();
        $this->assertDatabaseCount('business_hours', 7);

        $get = $this->actingAs($this->admin)->getJson('/api/organization/business-hours');
        $sunday = collect($get->json())->firstWhere('day_of_week', 0);
        $tuesday = collect($get->json())->firstWhere('day_of_week', 2);

        $this->assertTrue($sunday['is_closed']);
        $this->assertFalse($tuesday['is_closed']);
        $this->assertSame('09:00', $tuesday['opens_at']);
        $this->assertSame('19:00', $tuesday['closes_at']);
    }

    public function test_replacing_the_week_is_atomic_not_additive()
    {
        foreach (range(0, 6) as $day) {
            BusinessHour::factory()->create(['day_of_week' => $day]);
        }

        $this->actingAs($this->admin)
            ->putJson('/api/organization/business-hours', $this->fullWeekPayload())
            ->assertOk();

        $this->assertDatabaseCount('business_hours', 7);
    }

    public function test_rejects_opens_at_after_or_equal_closes_at_on_an_open_day()
    {
        $payload = $this->fullWeekPayload();
        $payload['days'][1]['opens_at'] = '19:00';
        $payload['days'][1]['closes_at'] = '09:00';

        $response = $this->actingAs($this->admin)
            ->putJson('/api/organization/business-hours', $payload);

        $response->assertUnprocessable();
    }

    public function test_attendant_cannot_update_business_hours()
    {
        $response = $this->actingAs($this->attendant)
            ->putJson('/api/organization/business-hours', $this->fullWeekPayload());

        $response->assertForbidden();
    }

    public function test_attendant_can_view_business_hours()
    {
        $response = $this->actingAs($this->attendant)->getJson('/api/organization/business-hours');

        $response->assertOk();
    }
}
