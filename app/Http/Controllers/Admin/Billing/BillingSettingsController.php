<?php

namespace App\Http\Controllers\Admin\Billing;

use App\Http\Controllers\Controller;
use App\Models\BillingSetting;
use App\Services\Admin\AuditLogger;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingSettingsRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class BillingSettingsController extends Controller
{
    public function __construct(
        private readonly BillingSettingsRepository $settings,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('access-admin');

        $setting = $this->settings->get();

        $masked = [
            'sandbox' => (bool) $setting->sandbox,
            'has_api_key' => $setting->api_key !== '',
            'has_webhook_access_token' => $setting->webhook_access_token !== '',
            'updated_at' => optional($setting->updated_at)->toIso8601String(),
            'updated_by_user_id' => $setting->updated_by_user_id,
        ];

        return Inertia::render('Admin/Billing/Settings/Index', [
            'settings' => $masked,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        Gate::authorize('access-admin');

        $data = $request->validate([
            'api_key' => ['nullable', 'string', 'max:512'],
            'sandbox' => ['required', 'boolean'],
            'webhook_access_token' => ['nullable', 'string', 'max:255'],
        ]);

        $setting = $this->settings->get();
        $fieldsChanged = [];

        $newApiKey = $data['api_key'] ?? '';
        if ($newApiKey !== '') {
            $fieldsChanged[] = 'api_key';
            $setting->api_key = $newApiKey;
        }

        $newToken = $data['webhook_access_token'] ?? '';
        if ($newToken !== '') {
            $fieldsChanged[] = 'webhook_access_token';
            $setting->webhook_access_token = $newToken;
        }

        if ((bool) $setting->sandbox !== (bool) $data['sandbox']) {
            $fieldsChanged[] = 'sandbox';
        }

        if ($fieldsChanged === []) {
            return back();
        }

        DB::transaction(function () use ($setting, $data, $request) {
            $setting->sandbox = (bool) $data['sandbox'];
            $setting->updated_by_user_id = $request->user()?->id;
            $setting->save();
        });

        $this->settings->forget();

        $this->auditLogger->log(
            actor: $request->user(),
            action: 'billing_settings.updated',
            target: $setting,
            metadata: [
                'fields_changed' => $fieldsChanged,
            ],
        );

        return back();
    }

    public function testConnection(Request $request): JsonResponse
    {
        Gate::authorize('access-admin');

        $setting = $this->settings->get();
        $client = AsaasClient::fromBillingSetting($setting);

        $ok = false;
        $message = 'Conexão falhou';

        try {
            $client->testConnection();
            $ok = true;
            $message = 'Conexão OK';
        } catch (Throwable $e) {
            $message = $e->getMessage();
        }

        $this->auditLogger->log(
            actor: $request->user(),
            action: 'billing_settings.connection_tested',
            target: $setting,
            metadata: [
                'ok' => $ok,
            ],
        );

        return response()->json([
            'ok' => $ok,
            'message' => $message,
        ]);
    }
}
