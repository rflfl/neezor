<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\Billing\BillingProviderResolver;
use Illuminate\Console\Command;

class InvalidateProviderCacheCommand extends Command
{
    protected $signature = 'billing:invalidate-provider-cache {--organization= : Organization ID to invalidate; omit to invalidate all known organizations}';

    protected $description = 'Invalidate the cached BillingProvider resolution for one or all organizations.';

    public function handle(): int
    {
        $organizationId = $this->option('organization');

        if ($organizationId !== null && $organizationId !== '') {
            $organization = Organization::find($organizationId);

            if (! $organization) {
                $this->error("Organization [{$organizationId}] not found.");

                return self::FAILURE;
            }

            BillingProviderResolver::forget($organization);

            $this->info("BillingProvider cache invalidated for organization [{$organization->id}].");

            return self::SUCCESS;
        }

        $count = 0;

        Organization::query()
            ->select(['id'])
            ->orderBy('id')
            ->chunkById(200, function ($organizations) use (&$count) {
                foreach ($organizations as $organization) {
                    BillingProviderResolver::forget($organization);
                    $count++;
                }
            });

        $this->info("BillingProvider cache invalidated for {$count} organizations.");

        return self::SUCCESS;
    }
}
