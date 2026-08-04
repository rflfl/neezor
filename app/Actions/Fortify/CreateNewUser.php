<?php

namespace App\Actions\Fortify;

use App\Models\ExpenseCategory;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Multitenancy\OrganizationSlugService;
use App\Services\Billing\BillingProvider;
use App\Services\LegalService;
use App\Services\RecaptchaVerifier;
use App\Services\TenantManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;
use Laravel\Jetstream\Jetstream;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * Anti-bot floor: real users take at least this long to fill the form
     * (name, salon, email, password, confirmation). Headless-browser bots
     * that fill and submit instantly land under this and get rejected.
     */
    private const MIN_SUBMIT_MS = 1000;

    public function __construct(
        protected LegalService $legalService,
        protected BillingProvider $billing,
        protected OrganizationSlugService $slugService,
        protected RecaptchaVerifier $recaptcha,
    ) {}

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'salon_name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'document' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => $this->passwordRules(),
            'terms' => Jetstream::hasTermsAndPrivacyPolicyFeature() ? ['accepted', 'required'] : '',
            // Honeypot: hidden field real users never see or fill; bots that
            // blindly populate every input in the form trip this.
            'website' => ['prohibited'],
            'form_rendered_at' => ['nullable', 'integer'],
            'recaptcha_token' => ['nullable', 'string'],
        ], [
            'salon_name.required' => 'O nome do salão é obrigatório.',
        ]);

        $validator->after(function ($validator) use ($input) {
            if ($this->submittedTooFast($input)) {
                $validator->errors()->add('email', 'Não foi possível completar o registro. Tente novamente.');

                return;
            }

            $recaptchaOk = $this->recaptcha->verify(
                $input['recaptcha_token'] ?? null,
                'register',
                request()->ip(),
            );

            if (! $recaptchaOk) {
                $validator->errors()->add('email', 'Não foi possível completar o registro. Tente novamente.');
            }
        });

        $validator->validate();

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
                'slug' => $this->slugService->generateUnique($input['salon_name']),
                'status' => 'active',
            ]);

            $plan = Plan::where('slug', 'basic')->firstOrFail();
            $trialEndsAt = now()->addDays($plan->trial_days);
            $this->billing->startTrial($organization, $plan, $trialEndsAt, $user);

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

    /**
     * @param  array<string, mixed>  $input
     */
    private function submittedTooFast(array $input): bool
    {
        $renderedAt = $input['form_rendered_at'] ?? null;

        if (! is_numeric($renderedAt)) {
            return true;
        }

        $elapsedMs = (int) round(microtime(true) * 1000) - (int) $renderedAt;

        return $elapsedMs < self::MIN_SUBMIT_MS;
    }
}
