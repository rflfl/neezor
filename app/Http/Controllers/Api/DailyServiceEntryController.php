<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\DailyServiceEntry;
use App\Models\Service;
use App\Services\CashRegisterStatus;
use App\Services\PackageService;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

class DailyServiceEntryController extends Controller
{
    public function index(Request $request)
    {
        $query = DailyServiceEntry::with(['customer', 'professional', 'service']);

        if ($request->date) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $request->date)) {
                $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
                return response()->json([
                    'message' => $msg,
                    'errors' => ['date' => [$msg]],
                ], 422);
            }
            [$y, $m, $d] = explode('-', $request->date);
            if (! checkdate((int) $m, (int) $d, (int) $y)) {
                $msg = 'Parâmetro "date" inválido. Use o formato YYYY-MM-DD.';
                return response()->json([
                    'message' => $msg,
                    'errors' => ['date' => [$msg]],
                ], 422);
            }
            $query->where('service_date', Carbon::parse($request->date));
        } elseif ($request->today) {
            $query->where('service_date', Carbon::today());
        }

        if ($request->professional_id) {
            $query->where('professional_id', $request->professional_id);
        }

        if ($request->payment_status) {
            $query->where('payment_status', $request->payment_status);
        }

        return $query->orderBy('created_at', 'desc')->paginate(50);
    }

    public function store(Request $request)
    {
        $this->authorize('create', DailyServiceEntry::class);

        $validated = $request->validate([
            'customer_id' => 'required|exists:customers,id',
            'professional_id' => 'required|exists:professionals,id',
            'service_id' => 'required|exists:services,id',
            'service_date' => 'required|date',
            'gross_amount' => 'required|numeric|min:0',
            'professional_percentage' => 'required|numeric|min:0|max:100',
            'payment_status' => 'sometimes|in:pending,paid',
            'payment_method' => 'sometimes|in:cash,pix,card,mixed',
            'notes' => 'nullable|string',
        ]);

        if ($validated['payment_status'] === 'paid') {
            $status = CashRegisterStatus::current();

            if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
                Log::channel('security')->warning('cash_register.write_blocked', [
                    'endpoint' => 'daily-service-entries.store',
                    'method' => 'POST',
                    'actor_id' => $request->user()->id,
                    'organization_id' => TenantManager::getTenantId(),
                    'cash_register_state' => $status['state'],
                    'cash_register_id' => $status['register']->id ?? null,
                ]);

                return response()->json([
                    'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
                    'errors' => ['cash_register' => ['Não há caixa aberto']],
                    'cash_register_state' => $status,
                ], 422);
            }

            $validated['cash_register_id'] = $status['register']->id;
        }

        $professionalAmount = round($validated['gross_amount'] * $validated['professional_percentage'] / 100, 2);
        $salonAmount = $validated['gross_amount'] - $professionalAmount;

        $entry = DailyServiceEntry::create(array_merge($validated, [
            'professional_amount' => $professionalAmount,
            'salon_amount' => $salonAmount,
        ]));

        if ($entry->payment_status === 'paid' && $entry->cash_register_id) {
            $cashRegister = CashRegister::find($entry->cash_register_id);
            $cashRegister->expected_amount += $salonAmount;
            $cashRegister->save();
        }

        $customer = $entry->customer;
        $purchase = PackageService::getActivePurchaseForCustomer($customer);

        $packageSuggestion = null;
        if ($purchase !== null && $purchase->template !== null) {
            $packageSuggestion = [
                'purchase_id' => $purchase->id,
                'template_name' => $purchase->template->name,
                'sessions_remaining' => $purchase->sessions_remaining,
            ];
        }

        $entry->load(['customer', 'professional', 'service']);
        $entry->package_suggestion = $packageSuggestion;

        return response()->json($entry, 201);
    }

    public function show(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('view', $dailyServiceEntry);
        return $dailyServiceEntry->load(['customer', 'professional', 'service', 'cashRegister']);
    }

    public function update(Request $request, DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('update', $dailyServiceEntry);

        $wasPaid = $dailyServiceEntry->payment_status === 'paid';
        $willBePaid = $request->get('payment_status') === 'paid';

        $validated = $request->validate([
            'service_date' => 'sometimes|date',
            'gross_amount' => 'sometimes|numeric|min:0',
            'professional_percentage' => 'sometimes|numeric|min:0|max:100',
            'payment_status' => 'sometimes|in:pending,paid',
            'payment_method' => 'sometimes|in:cash,pix,card,mixed',
            'notes' => 'nullable|string',
        ]);

        if (isset($validated['gross_amount']) || isset($validated['professional_percentage'])) {
            $grossAmount = $validated['gross_amount'] ?? $dailyServiceEntry->gross_amount;
            $percentage = $validated['professional_percentage'] ?? $dailyServiceEntry->professional_percentage;
            $validated['professional_amount'] = round($grossAmount * $percentage / 100, 2);
            $validated['salon_amount'] = $grossAmount - $validated['professional_amount'];
        }

        if (!$wasPaid && $willBePaid) {
            $status = CashRegisterStatus::current();

            if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
                Log::channel('security')->warning('cash_register.write_blocked', [
                    'endpoint' => 'daily-service-entries.update',
                    'method' => 'PUT',
                    'actor_id' => $request->user()->id,
                    'organization_id' => TenantManager::getTenantId(),
                    'cash_register_state' => $status['state'],
                    'cash_register_id' => $status['register']->id ?? null,
                ]);

                return response()->json([
                    'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
                    'errors' => ['cash_register' => ['Não há caixa aberto']],
                    'cash_register_state' => $status,
                ], 422);
            }

            $validated['cash_register_id'] = $status['register']->id;
        }

        $dailyServiceEntry->update($validated);

        return response()->json($dailyServiceEntry->load(['customer', 'professional', 'service']));
    }

    public function destroy(DailyServiceEntry $dailyServiceEntry)
    {
        $this->authorize('delete', $dailyServiceEntry);

        if ($dailyServiceEntry->cash_register_id && $dailyServiceEntry->payment_status === 'paid') {
            $cashRegister = CashRegister::find($dailyServiceEntry->cash_register_id);
            if ($cashRegister && $cashRegister->status === CashRegister::STATE_OPEN) {
                $cashRegister->expected_amount -= $dailyServiceEntry->salon_amount;
                $cashRegister->save();
            }
        }

        $dailyServiceEntry->delete();

        return response()->json(null, 204);
    }
}
