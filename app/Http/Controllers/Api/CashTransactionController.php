<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCashTransactionRequest;
use App\Http\Requests\UpdateCashTransactionRequest;
use App\Models\CashRegister;
use App\Models\CashTransaction;
use Illuminate\Http\Request;

class CashTransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = CashTransaction::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'desc');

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
        $validated = $request->validated();
        $cashRegister = CashRegister::findOrFail($validated['cash_register_id']);

        $this->authorize('update', $cashRegister);

        if ($cashRegister->status === 'closed') {
            return response()->json([
                'message' => 'Não é possível registrar transações em caixa fechado',
                'errors' => ['cash_register_id' => ['O caixa está fechado']]
            ], 422);
        }

        $transaction = CashTransaction::create([
            ...$validated,
            'user_id' => $request->user()->id,
            'created_by' => $request->user()->id,
        ]);

        // Atualiza o expected_amount do caixa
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

        if ($cashRegister->status === 'closed') {
            return response()->json([
                'message' => 'Não é possível alterar transações de caixa fechado',
                'errors' => ['cash_register_id' => ['O caixa está fechado']]
            ], 422);
        }

        // Reverte o valor antigo
        $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, -$cashTransaction->amount);

        $cashTransaction->update($request->validated());

        // Aplica o novo valor
        $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, $cashTransaction->amount);

        return response()->json($cashTransaction->load('cashRegister'));
    }

    public function destroy(CashTransaction $cashTransaction)
    {
        $this->authorize('delete', $cashTransaction);

        $cashRegister = $cashTransaction->cashRegister;

        // Reverte o valor antes de excluir
        if ($cashRegister->status === 'open') {
            $this->updateCashRegisterExpectedAmount($cashRegister, $cashTransaction->type, -$cashTransaction->amount);
        }

        $cashTransaction->delete();

        return response()->json(null, 204);
    }

    private function updateCashRegisterExpectedAmount(CashRegister $cashRegister, string $type, float $amount): void
    {
        $multiplier = in_array($type, ['expense', 'withdrawal']) ? -1 : 1;
        $cashRegister->expected_amount = $cashRegister->expected_amount + ($amount * $multiplier);
        $cashRegister->save();
    }
}
