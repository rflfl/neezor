<?php

use App\Domain\Activation\EnsureOrganizationActivationAction;
use App\Models\Organization;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /** One short transaction per salon, so a large base is never locked as a whole. */
    public $withinTransaction = false;

    /** Safe to repeat. Deleted salons are classified on demand if they are restored. */
    public function up(): void
    {
        Organization::query()->select('id')->chunkById(200, function ($organizations): void {
            foreach ($organizations as $organization) {
                app(EnsureOrganizationActivationAction::class)->execute($organization);
            }
        });
    }

    public function down(): void
    {
        // The table is dropped by the previous migration.
    }
};
