<?php

namespace App\Actions\Fortify;

use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Services\Billing\BillingProvider;
use App\Services\LegalService;
use App\Services\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    public function __construct(
        protected LegalService $legalService,
        protected BillingProvider $billing,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'salon_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => $this->passwordRules(),
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
        ], [
            'salon_name.required' => 'O nome do salão é obrigatório.',
        ])->validate();

        return DB::transaction(function () use ($input) {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'] ?? null,
                'document' => $input['document'] ?? null,
                'password' => Hash::make($input['password']),
            ]);

            $organization = Organization::create([
                'name' => $input['salon_name'],
                'slug' => $this->generateUniqueSlug($input['salon_name']),
                'status' => 'active',
            ]);

            $plan = Plan::where('slug', 'basic')->firstOrFail();
            $trialEndsAt = now()->addDays(14);
            $this->billing->startTrial($organization, $plan, $trialEndsAt);

            $user->organizations()->attach($organization, ['role' => 'admin']);
            $user->update(['current_organization_id' => $organization->id]);

            TenantManager::setCurrentTenant($organization);

            ExpenseCategory::seedDefaultsForCurrentTenant();

            try {
                $this->legalService->recordConsent($user, null, request());
            } catch (\Throwable $e) {
                Log::warning('consent_recording_failed_on_registration', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return $user->fresh();
        });
    }

    protected function generateUniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'salao';
        $slug = $base;
        $counter = 1;

        while (Organization::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$counter++;
        }

        return $slug;
    }
}
