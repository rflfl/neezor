<?php

namespace Tests\Integration\Activation;

use App\Models\Appointment;
use App\Models\OrganizationActivation;
use Illuminate\Support\Facades\DB;

class OrganizationActivationConcurrencyIntegrationTest extends CatalogRaceTestCase
{
    public function test_backfill_waits_for_a_milestone_being_recorded_and_keeps_it(): void
    {
        DB::table('organization_activation')->delete();
        $appointment = Appointment::factory()->create(['status' => 'completed']);

        $this->race(['record' => $this->record($appointment)], ['backfill' => $this->backfill()]);

        $this->assertRecorded($appointment);
    }

    public function test_milestone_recorded_after_a_running_backfill_survives_a_repetition(): void
    {
        DB::table('organization_activation')->delete();
        $appointment = Appointment::factory()->create(['status' => 'scheduled']);

        $this->race(['backfill' => $this->backfill()], ['record' => $this->record($appointment)]);
        $this->assertRecorded($appointment);

        $this->race([], ['again' => $this->backfill()]);
        $this->assertRecorded($appointment);
    }

    public function test_two_backfills_create_a_single_row(): void
    {
        DB::table('organization_activation')->delete();

        $this->race(['first' => $this->backfill()], ['second' => $this->backfill()]);

        $this->assertSame('not_reached', OrganizationActivation::sole()->first_completion_state);
    }

    private function backfill(): array
    {
        return ['type' => 'activation_backfill', 'actor' => $this->actor->id];
    }

    private function record(Appointment $appointment): array
    {
        return ['type' => 'activation_record', 'actor' => $this->actor->id, 'appointment' => $appointment->id];
    }

    private function assertRecorded(Appointment $appointment): void
    {
        $row = OrganizationActivation::sole();
        $this->assertSame(['recorded', '2026-12-10 14:30:00', $appointment->id], [$row->first_completion_state, $row->first_completed_at->toDateTimeString(), $row->first_appointment_id]);
    }
}
