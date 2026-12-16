<?php

namespace App\Domain\Imports;

use App\Domain\Organizations\OrganizationWriteGuard;
use InvalidArgumentException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final class ImportAttemptQuota
{
    public function __construct(private OrganizationWriteGuard $guard) {}

    public function admit(int $organizationId, int $userId, string $operation): void
    {
        [$limit, $seconds] = match ($operation) {
            'upload' => [10, 3600],
            'confirm' => [30, 60],
            default => throw new InvalidArgumentException('invalid_import_operation'),
        };

        $this->guard->run($organizationId, function ($organization, $connection) use ($organizationId, $userId, $operation, $limit, $seconds): void {
            $now = now()->getTimestamp();
            $query = $connection->table('import_attempts')
                ->where('organization_id', $organizationId)->where('user_id', $userId)->where('operation', $operation);
            (clone $query)->where('attempted_at', '<=', $now - $seconds)->delete();
            $attempts = (clone $query)->orderBy('attempted_at')->pluck('attempted_at');
            if ($attempts->count() >= $limit) {
                throw new TooManyRequestsHttpException(max(1, (int) $attempts->first() + $seconds - $now), 'import_rate_limit');
            }
            $connection->table('import_attempts')->insert([
                'organization_id' => $organizationId, 'user_id' => $userId,
                'operation' => $operation, 'attempted_at' => $now,
            ]);
        });
    }
}
