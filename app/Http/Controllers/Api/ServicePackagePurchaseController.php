<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreServicePackagePurchaseRequest;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Services\CashRegisterStatus;
use App\Services\PackageService;
use Illuminate\Http\Request;

class ServicePackagePurchaseController extends Controller
{
    public function index(Request $request)
    {
        $query = ServicePackagePurchase::with(['customer', 'template'])
            ->when($request->customer_id, fn ($q, $customerId) => $q->where('customer_id', $customerId))
            ->when($request->boolean('active'), fn ($q) => $q->where('sessions_remaining', '>', 0))
            ->orderBy('purchase_date', 'desc');

        return $query->paginate(30);
    }

    public function store(StoreServicePackagePurchaseRequest $request)
    {
        $this->authorize('create', ServicePackagePurchase::class);

        $validated = $request->validated();

        $status = CashRegisterStatus::current();

        if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
            return response()->json([
                'message' => 'Não há caixa aberto. Abra o caixa primeiro.',
                'errors' => ['cash_register' => ['Não há caixa aberto']],
                'cash_register_state' => $status,
            ], 422);
        }

        $cashRegister = $status['register'];

        $customer = Customer::findOrFail($validated['customer_id']);
        $template = ServicePackageTemplate::findOrFail($validated['package_template_id']);

        $purchase = PackageService::sellPackage($customer, $template);

        CashTransaction::create([
            'cash_register_id' => $cashRegister->id,
            'created_by' => $request->user()->id,
            'type' => 'income',
            'payment_method' => $validated['payment_method'],
            'amount' => $template->price,
            'description' => "Venda de pacote: {$template->name}",
        ]);

        $cashRegister->increment('expected_amount', $template->price);

        return response()->json($purchase->load(['customer', 'template']), 201);
    }
}
