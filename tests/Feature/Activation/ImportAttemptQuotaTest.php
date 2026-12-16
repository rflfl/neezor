<?php

namespace Tests\Feature\Activation;

use App\Domain\Imports\ImportAttemptQuota;
use App\Models\Organization;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Tests\TestCase;

class ImportAttemptQuotaTest extends TestCase
{
    use RefreshDatabase;

    public static function windows(): array
    {
        return [['upload', 10, 3600], ['confirm', 30, 60]];
    }

    #[DataProvider('windows')]
    public function test_moving_window_and_rejection_do_not_admit_excess(string $operation, int $limit, int $seconds): void
    {
        $this->travelTo(now()->startOfSecond());
        $org = TenantManager::getCurrentTenant()->id;
        $user = User::factory()->create();
        $quota = app(ImportAttemptQuota::class);
        $quota->admit($org, $user->id, $operation);
        $this->travel(1)->seconds();
        for ($i = 1; $i < $limit; $i++) {
            $quota->admit($org, $user->id, $operation);
        }
        try {
            $quota->admit($org, $user->id, $operation);
            $this->fail('excess admitted');
        } catch (TooManyRequestsHttpException $exception) {
            $this->assertSame(429, $exception->getStatusCode());
            $this->assertSame((string) ($seconds - 1), (string) $exception->getHeaders()['Retry-After']);
        }
        $this->assertSame($limit, DB::table('import_attempts')->count());
        $this->travel($seconds - 1)->seconds();
        $quota->admit($org, $user->id, $operation);
        $this->assertSame($limit, DB::table('import_attempts')->count());
        $this->assertSame(now()->timestamp, (int) DB::table('import_attempts')->max('attempted_at'));
    }

    public function test_actor_and_operation_are_independent_and_attempt_survives_failed_work(): void
    {
        $org = TenantManager::getCurrentTenant()->id;
        $first = User::factory()->create();
        $second = User::factory()->create();
        $quota = app(ImportAttemptQuota::class);
        for ($i = 0; $i < 10; $i++) {
            $quota->admit($org, $first->id, 'upload');
        }
        $quota->admit($org, $second->id, 'upload');
        $quota->admit($org, $first->id, 'confirm');
        $other = Organization::factory()->create();
        TenantManager::setCurrentTenant($other);
        $quota->admit($other->id, $first->id, 'upload');
        try {
            DB::transaction(function (): void {
                throw new \RuntimeException('parsing_failed');
            });
        } catch (\RuntimeException $exception) {
            $this->assertSame('parsing_failed', $exception->getMessage());
        }
        $this->assertSame(1, DB::table('import_attempts')->where('organization_id', $other->id)->count());
        $this->assertSame(13, DB::table('import_attempts')->count());
        $this->assertSame(10, DB::table('import_attempts')->where('organization_id', $org)->where('user_id', $first->id)->where('operation', 'upload')->count());
    }
}
