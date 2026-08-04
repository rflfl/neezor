<?php

namespace Tests\Feature\Api;

use App\Models\Organization;
use App\Models\Professional;
use App\Models\ProfessionalTimeBlock;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProfessionalTimeBlockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Professional $professional;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->professional = Professional::factory()->create();
    }

    public function test_any_member_can_create_a_whole_day_block()
    {
        $response = $this->actingAs($this->user)->postJson(
            "/api/professionals/{$this->professional->id}/time-blocks",
            ['date' => '2026-06-09', 'reason' => 'Atestado médico'],
        );

        $response->assertCreated();
        $this->assertDatabaseHas('professional_time_blocks', [
            'professional_id' => $this->professional->id,
            'date' => '2026-06-09 00:00:00',
            'starts_at' => null,
            'ends_at' => null,
            'reason' => 'Atestado médico',
        ]);
    }

    public function test_any_member_can_create_a_partial_block()
    {
        $response = $this->actingAs($this->user)->postJson(
            "/api/professionals/{$this->professional->id}/time-blocks",
            ['date' => '2026-06-09', 'starts_at' => '14:00', 'ends_at' => '16:00'],
        );

        $response->assertCreated();
    }

    public function test_rejects_only_one_of_starts_at_ends_at()
    {
        $response = $this->actingAs($this->user)->postJson(
            "/api/professionals/{$this->professional->id}/time-blocks",
            ['date' => '2026-06-09', 'starts_at' => '14:00'],
        );

        $response->assertUnprocessable();
    }

    public function test_rejects_starts_at_after_or_equal_ends_at()
    {
        $response = $this->actingAs($this->user)->postJson(
            "/api/professionals/{$this->professional->id}/time-blocks",
            ['date' => '2026-06-09', 'starts_at' => '16:00', 'ends_at' => '14:00'],
        );

        $response->assertUnprocessable();
    }

    public function test_lists_blocks_ordered_by_date()
    {
        ProfessionalTimeBlock::factory()->create([
            'professional_id' => $this->professional->id,
            'date' => '2026-06-15',
            'created_by' => $this->user->id,
        ]);
        ProfessionalTimeBlock::factory()->create([
            'professional_id' => $this->professional->id,
            'date' => '2026-06-08',
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)->getJson("/api/professionals/{$this->professional->id}/time-blocks");

        $response->assertOk();
        $dates = collect($response->json())->pluck('date');
        $this->assertSame(['2026-06-08', '2026-06-15'], $dates->map(fn ($d) => substr($d, 0, 10))->all());
    }

    public function test_deletes_a_block()
    {
        $block = ProfessionalTimeBlock::factory()->create([
            'professional_id' => $this->professional->id,
            'created_by' => $this->user->id,
        ]);

        $response = $this->actingAs($this->user)
            ->deleteJson("/api/professionals/{$this->professional->id}/time-blocks/{$block->id}");

        $response->assertNoContent();
        $this->assertSoftDeleted('professional_time_blocks', ['id' => $block->id]);
    }

    public function test_professional_from_another_organization_returns_404()
    {
        $otherOrg = Organization::factory()->create();
        TenantManager::setCurrentTenant($otherOrg);
        $otherProfessional = Professional::factory()->create();
        TenantManager::setCurrentTenant($this->organization);

        $response = $this->actingAs($this->user)->getJson("/api/professionals/{$otherProfessional->id}/time-blocks");

        $response->assertNotFound();
    }

    public function test_requires_authentication()
    {
        $this->postJson("/api/professionals/{$this->professional->id}/time-blocks", ['date' => '2026-06-09'])
            ->assertUnauthorized();
    }
}
