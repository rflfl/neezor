<?php

namespace App\Http\Controllers\Api;

use App\Events\CashRegisterClosed;
use App\Events\CashRegisterOpened;
use App\Http\Controllers\Controller;
use App\Http\Requests\CloseCashRegisterRequest;
use App\Models\CashRegister;
use App\Services\CashRegisterStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class CashRegisterController extends Controller
{
    public function index(Request $request)
    {
        return CashRegister::orderBy('open_date', 'desc')
            ->orderBy('open_time', 'desc')
            ->paginate(30);
    }

    public function store(Request $request)
    {
        $this->authorize('create', CashRegister::class);

        $validated = $request->validate([
            'opening_amount' => 'required|numeric|min:0',
        ]);

        $status = CashRegisterStatus::current();

        if ($status['state'] !== CashRegisterStatus::STATE_CLOSED) {
            $message = $status['state'] === CashRegisterStatus::STATE_STALE
                ? 'Não é possível abrir um novo caixa. Feche o caixa em aberto de '
                    . Carbon::parse($status['register']->open_date)->format('d/m/Y') . ' primeiro.'
                : 'Já existe um caixa aberto';

            return response()->json([
                'message' => $message,
                'errors' => ['opening_amount' => [$message]],
                'cash_register_state' => $status,
            ], 422);
        }

        $cashRegister = CashRegister::create([
            'opened_by' => $request->user()->id,
            'open_date' => Carbon::today(),
            'open_time' => Carbon::now()->format('H:i:s'),
            'opening_amount' => $validated['opening_amount'],
            'status' => CashRegister::STATE_OPEN,
        ]);

        event(new CashRegisterOpened($cashRegister));

        return response()->json($cashRegister, 201);
    }

    public function show(CashRegister $cashRegister)
    {
        $this->authorize('view', $cashRegister);
        return $cashRegister->load(['dailyServiceEntries', 'cashTransactions']);
    }

    public function update(CloseCashRegisterRequest $request, CashRegister $cashRegister)
    {
        $this->authorize('update', $cashRegister);

        if ($request->has('closing_amount')) {
            $validated = $request->validated();

            [$closed, $fresh] = DB::transaction(function () use ($cashRegister, $validated, $request) {
                $fresh = CashRegister::whereKey($cashRegister->id)
                    ->where('status', CashRegister::STATE_OPEN)
                    ->lockForUpdate()
                    ->first();

                if (!$fresh) {
                    return [false, null];
                }

                $difference = $validated['closing_amount'] - $fresh->expected_amount;

                $fresh->update([
                    'counted_amount' => $validated['closing_amount'],
                    'difference_amount' => $difference,
                    'closing_note' => $validated['closing_note'] ?? null,
                    'closed_by' => $request->user()->id,
                    'status' => CashRegister::STATE_CLOSED,
                ]);

                return [true, $fresh];
            });

            if (!$closed) {
                return response()->json([
                    'message' => 'Caixa já está fechado',
                    'errors' => ['cash_register' => ['Caixa já está fechado']],
                    'cash_register_state' => CashRegisterStatus::current(),
                ], 422);
            }

            event(new CashRegisterClosed($fresh));

            $forceClose = $fresh->open_date->lt(CashRegisterStatus::currentBusinessDay());

            Log::channel('security')->info('cash_register.closed', [
                'register_id' => $fresh->id,
                'actor_id' => $request->user()->id,
                'force_close' => $forceClose,
                'counted_amount' => $fresh->counted_amount,
                'expected_amount' => $fresh->expected_amount,
                'difference_amount' => $fresh->difference_amount,
                'closing_note' => $fresh->closing_note,
                'open_date' => $fresh->open_date,
                'organization_id' => $fresh->organization_id,
            ]);

            return response()->json($fresh);
        }

        return response()->json($cashRegister);
    }

    public function destroy(CashRegister $cashRegister)
    {
        $this->authorize('delete', $cashRegister);

        $cashRegister->delete();

        return response()->json(null, 204);
    }

    public function open(Request $request)
    {
        return response()->json(CashRegisterStatus::current());
    }

    public function stale(Request $request)
    {
        $this->authorize('viewStale', CashRegister::class);

        return response()->json(CashRegisterStatus::stale());
    }
}
