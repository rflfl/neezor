<?php

namespace Tests\Feature\Activation;

use App\Domain\Activation\EnsureOrganizationActivationAction;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationActivation;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OrganizationActivationBackfillTest extends TestCase
{
    use RefreshDatabase;

    public static function legacyAppointments(): array
    {
        return [
            'completed' => [['completed'], false, 'preexisting_unknown'],
            'completed and deleted' => [['completed'], true, 'preexisting_unknown'],
            'completed among others' => [['cancelled', 'completed', 'scheduled'], false, 'preexisting_unknown'],
            'never completed' => [['scheduled', 'confirmed', 'in_progress', 'cancelled', 'no_show'], false, 'not_reached'],
            'no appointments' => [[], false, 'not_reached'],
        ];
    }

    #[DataProvider('legacyAppointments')]
    public function test_legacy_history_is_classified_without_inventing_a_date(array $statuses, bool $deleted, string $state): void
    {
        foreach ($statuses as $status) {
            $appointment = Appointment::factory()->create(['status' => $status]);
            if ($deleted) {
                $appointment->delete();
            }
        }

        $this->backfill();

        $this->assertMilestone($this->organization, $state);
    }

    public function test_each_salon_is_classified_by_its_own_history_and_context_is_restored(): void
    {
        Appointment::factory()->create(['status' => 'completed']);
        $other = Organization::factory()->create(['status' => 'suspended']);

        $this->backfill();

        $this->assertMilestone($this->organization, 'preexisting_unknown');
        $this->assertMilestone($other, 'not_reached');
        $this->assertSame($this->organization->id, TenantManager::getTenantId());

        TenantManager::clearCurrentTenant();
        $this->backfill();
        $this->assertNull(TenantManager::getCurrentTenant());
        $this->assertSame(2, DB::table('organization_activation')->count());
    }

    public function test_repeating_never_overwrites_a_recorded_milestone(): void
    {
        $appointment = Appointment::factory()->create(['status' => 'completed']);
        OrganizationActivation::create(['first_completion_state' => 'recorded', 'first_completed_at' => '2026-12-10 14:30:00', 'first_appointment_id' => $appointment->id, 'public_link_accessed_at' => '2026-12-09 10:00:00', 'public_link_accessed_by' => User::factory()->create()->id]);
        $before = (array) DB::table('organization_activation')->sole();

        $this->backfill();
        $this->backfill();

        $this->assertSame($before, (array) DB::table('organization_activation')->sole());
    }

    public function test_repeating_recognizes_a_completion_that_missed_the_milestone(): void
    {
        $this->backfill();
        OrganizationActivation::sole()->update(['public_link_accessed_at' => '2026-12-09 10:00:00']);
        Appointment::factory()->create(['status' => 'completed']);

        $this->backfill();

        $this->assertMilestone($this->organization, 'preexisting_unknown');
        $this->assertSame('2026-12-09 10:00:00', OrganizationActivation::sole()->public_link_accessed_at->toDateTimeString());
    }

    public function test_salon_created_or_restored_later_is_classified_on_demand(): void
    {
        Appointment::factory()->create(['status' => 'completed']);
        $this->organization->delete();
        $this->backfill();
        $this->assertSame(0, DB::table('organization_activation')->count());
        $this->organization->restore();

        $restored = app(EnsureOrganizationActivationAction::class)->execute($this->organization);
        $new = app(EnsureOrganizationActivationAction::class)->execute(Organization::factory()->create());

        $this->assertSame(['preexisting_unknown', 'not_reached'], [$restored->first_completion_state, $new->first_completion_state]);
    }

    public function test_removing_the_appointment_or_the_user_keeps_the_milestone(): void
    {
        $appointment = Appointment::factory()->create(['status' => 'completed']);
        $user = User::factory()->create();
        OrganizationActivation::create(['first_completion_state' => 'recorded', 'first_completed_at' => '2026-12-10 14:30:00', 'first_appointment_id' => $appointment->id, 'public_link_accessed_at' => '2026-12-09 10:00:00', 'public_link_accessed_by' => $user->id]);

        DB::table('appointments')->where('id', $appointment->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();

        $row = OrganizationActivation::sole();
        $this->assertSame(['recorded', '2026-12-10 14:30:00', null], [$row->first_completion_state, $row->first_completed_at->toDateTimeString(), $row->first_appointment_id]);
        $this->assertSame(['2026-12-09 10:00:00', null], [$row->public_link_accessed_at->toDateTimeString(), $row->public_link_accessed_by]);
    }

    public function test_a_salon_has_a_single_milestone_row(): void
    {
        $this->backfill();
        $this->expectException(UniqueConstraintViolationException::class);
        OrganizationActivation::create(['first_completion_state' => 'not_reached']);
    }

    private function backfill(): void
    {
        (require database_path('migrations/2026_12_18_000002_backfill_organization_activation.php'))->up();
    }

    private function assertMilestone(Organization $organization, string $state): void
    {
        $row = DB::table('organization_activation')->where('organization_id', $organization->id)->sole();
        $this->assertSame([$state, null, null], [$row->first_completion_state, $row->first_completed_at, $row->first_appointment_id]);
    }
}
