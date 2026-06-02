<?php

namespace Tests;

use App\Models\Organization;
use App\Services\TenantManager;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected ?Organization $organization = null;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        if (Schema::hasTable('organizations')) {
            $this->organization = Organization::factory()->create();
            TenantManager::setCurrentTenant($this->organization);
        }
    }
}
