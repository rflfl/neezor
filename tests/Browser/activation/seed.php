<?php

use App\Models\Customer;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\TenantManager;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Hash;

require __DIR__.'/../../../vendor/autoload.php';
$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$organization = Organization::factory()->create(['plan' => 'basic']);
TenantManager::setCurrentTenant($organization);
$plan = Plan::factory()->create(['slug' => 'basic', 'name' => 'Basic', 'price_cents' => 5990,
    'features' => ['max_customers' => null, 'max_professionals' => 5, 'max_users' => 3, 'max_services' => 20]]);
Subscription::factory()->create(['organization_id' => $organization->id, 'plan_id' => $plan->id, 'provider' => 'manual']);
foreach (['owner@example.test' => false, 'founder@example.test' => true] as $email => $superAdmin) {
    $user = User::factory()->create(['email' => $email, 'password' => Hash::make('activation-test-password'),
        'is_super_admin' => $superAdmin, 'current_organization_id' => $organization->id]);
    $user->organizations()->syncWithoutDetaching([$organization->id => ['role' => 'admin']]);
}
Customer::factory()->count(3)->create();
