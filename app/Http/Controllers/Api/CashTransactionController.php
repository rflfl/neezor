<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCashTransactionRequest;
use App\Http\Requests\UpdateCashTransactionRequest;
use App\Models\CashRegister;
use App\Models\CashTransaction;
use App\Services\CashRegisterStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CashTransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = CashTransaction::orderBy('created_at', 'desc');

        if ($request->has('cash_register_id')) {
            $query->where('cash_register_id', $request->cash_register_id);
        }

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        if ($request->has('payment_method')) {
            $query->where('payment_method', $request->payment_method);
        }

        return $query->paginate(30);
    }

    public function store(StoreCashTransactionRequest $request)
    {
        $this->authorize('create', CashTransaction::class);

        $validated = $request->validated();

        $status = CashRegisterStatus::current();

        if ($status['state'] !== CashRegisterStatus::STATE_OPEN) {
            return response()->json([
                'message' => 'Não é possível registrar transações em caixa fechado',
                'errors' => ['cash_register' => ['O caixa está fechado']],
                'cash_register_state' => $status,
            ], 422);
        }

        $cashRegister = $status['register'];
        $this->authorize('update', $cashRegister);

        $validated['cash_register_id'] = $cashRegister->id;

        $transaction = CashTransaction::create([
            ...$validated,
            'created_by' => $request->user()->id,
        ]);

        $this->updateCashRegisterExpectedAmount($cashRegister, $validated['type'], $validated['amount']);

        return response()->json($transaction->load('cashRegister'), 201);
    }

    public function show(CashTransaction $cashTransaction)
    {
        $this->authorize('view', $cashTransaction);

        return $cashTransaction->load(['cashRegister', 'creator']);
    }

    public function update(UpdateCashTransactionRequest $request, CashTransaction $cashTransaction)
    {
        $this->authorize('update', $cashTransaction);

        $cashRegister = $cashTransaction->cashRegister;

        $status = CashRegisterStatus::current();

        if ($status['state'] !== CashRegisterStatus::STATE_OPEN
            || $cashRegister->status === CashRegister::STATE_CLOSED
            || $cashRegister->id !== $status['register']->id) {
            return response()->json([
                'message' => 'Não é possível alterar transações de caixa fechado',
                'errors' => ['cash_register' => ['O caixa está fechado']],
                'cash_register_state' => $status,
            ], 422);
        }

        $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, -$cashTransaction->amount);

        $cashTransaction->update($request->validated());

        $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, $cashTransaction->amount);

        return response()->json($cashTransaction->load('cashRegister'));
    }

    public function destroy(CashTransaction $cashTransaction)
    {
        $this->authorize('delete', $cashTransaction);

        $cashRegister = $cashTransaction->cashRegister;
        $this->authorize('update', $cashRegister);

        $status = CashRegisterStatus::current();

        if ($status['state'] !== CashRegisterStatus::STATE_OPEN
            || $cashRegister->status === CashRegister::STATE_CLOSED
            || $cashRegister->id !== $status['register']->id) {
            return response()->json([
                'message' => 'Não é possível excluir transações de caixa fechado',
                'errors' => ['cash_register' => ['O caixa está fechado']],
                'cash_register_state' => $status,
            ], 422);
        }

        $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, -$cashTransaction->amount);

        $cashTransaction->delete();

        return response()->json(null, 204);
    }

    private function updateCashRegisterExpectedAmount(CashRegister $cashRegister, string $type, float $amount): void
    {
        $multiplier = in_array($type, ['expense', 'withdrawal']) ? -1 : 1;

        DB::table('cash_registers')
            ->where('id', $cashRegister->id)
            ->update([
                'expected_amount' => DB::raw("expected_amount + ($amount * $multiplier)"),
                'updated_at' => now(),
            ]);
    }
}
