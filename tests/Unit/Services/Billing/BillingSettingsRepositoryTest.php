<?php

namespace Tests\Unit\Services\Billing;

use App\Models\BillingSetting;
use App\Services\Billing\BillingSettingsRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BillingSettingsRepositoryTest extends TestCase
{
    use RefreshDatabase;

    private BillingSettingsRepository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->repo = app(BillingSettingsRepository::class);
        Cache::flush();
    }

    public function test_get_returns_existing_singleton_row(): void
    {
        $first = $this->repo->get();

        $this->assertNotNull($first);
        $this->assertSame(1, $first->id);
    }

    public function test_get_caches_result_for_subsequent_calls(): void
    {
        $this->repo->get();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->repo->get();
        $this->repo->get();

        $this->assertSame(
            0,
            count(DB::getQueryLog()),
            'Subsequent get() calls within the cache TTL must not query the database.',
        );
    }

    public function test_forget_invalidates_the_cache(): void
    {
        $first = $this->repo->get();
        $first->update(['api_key' => 'rotated_key_1']);

        $cached = $this->repo->get();
        $this->assertSame('rotated_key_1', $cached->api_key);

        $cached->update(['api_key' => 'rotated_key_2']);

        $this->repo->forget();
        $after = $this->repo->get();
        $this->assertSame(
            'rotated_key_2',
            $after->api_key,
            'forget() must invalidate the cached BillingSetting instance so the next get() reads the latest row.',
        );
    }

    public function test_get_creates_placeholder_row_when_missing(): void
    {
        DB::table('billing_settings')->where('id', 1)->delete();
        $this->assertSame(0, DB::table('billing_settings')->count());

        $created = $this->repo->get();

        $this->assertNotNull($created);
        $this->assertSame(1, DB::table('billing_settings')->count());
        $this->assertTrue($created->sandbox);
    }

    public function test_get_uses_cache_after_creating_placeholder(): void
    {
        DB::table('billing_settings')->where('id', 1)->delete();

        $first = $this->repo->get();

        DB::enableQueryLog();
        DB::flushQueryLog();
        $second = $this->repo->get();
        DB::disableQueryLog();

        $this->assertSame(
            $first->id,
            $second->id,
            'Second get() call must return the same instance (cache hit).',
        );
        $this->assertSame(
            0,
            count(DB::getQueryLog()),
            'Second get() call must not hit the database after the placeholder was created.',
        );
    }

    public function test_get_concurrent_cache_miss_only_creates_one_row(): void
    {
        DB::table('billing_settings')->where('id', 1)->delete();
        $this->assertSame(0, DB::table('billing_settings')->count());

        $results = [];
        DB::transaction(function () use (&$results) {
            $results[] = $this->repo->get();
        });
        DB::transaction(function () use (&$results) {
            $results[] = $this->repo->get();
        });

        $this->assertCount(2, $results);
        $this->assertSame(
            1,
            DB::table('billing_settings')->count(),
            'Concurrent cache-miss invocations must not produce duplicate billing_settings rows.',
        );
        $this->assertSame(
            $results[0]->id,
            $results[1]->id,
            'Both concurrent get() calls must return the same singleton row.',
        );
    }
}
