<?php

namespace App\Domain\Activation;

use App\Domain\Organizations\OrganizationWriteGuard;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\OrganizationActivation;

final class EnsureOrganizationActivationAction
{
    /** Creates the salon's milestone row when missing. A milestone that was already reached is never changed. */
    public function execute(Organization $organization): OrganizationActivation
    {
        return app(OrganizationWriteGuard::class)->runForOrganization($organization, function (): OrganizationActivation {
            $activation = OrganizationActivation::lockForUpdate()->first();
            if ($activation !== null && $activation->first_completion_state !== OrganizationActivation::NOT_REACHED) {
                return $activation;
            }
            // Appointments have no reliable completion time, so past completions keep an unknown date.
            $state = Appointment::withTrashed()->where('status', 'completed')->exists()
                ? OrganizationActivation::PREEXISTING_UNKNOWN
                : OrganizationActivation::NOT_REACHED;
            if ($activation === null) {
                return OrganizationActivation::create(['first_completion_state' => $state]);
            }
            $activation->update(['first_completion_state' => $state]);

            return $activation;
        });
    }
}
