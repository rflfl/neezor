<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\LoyaltyPointTransaction;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class LoyaltyPointService
{
    public function earn(DailyServiceEntry $entry): void
    {
        $organization = TenantManager::getCurrentTenant();

        if (! $organization || ! $organization->loyalty_enabled) {
            return;
        }

        $points = (int) floor((float) $entry->gross_amount * (float) $organization->loyalty_points_per_currency_unit);

        $entry->forceFill(['loyalty_points_earned' => $points])->save();

        if ($points === 0) {
            return;
        }

        LoyaltyPointTransaction::create([
            'customer_id' => $entry->customer_id,
            'daily_service_entry_id' => $entry->id,
            'type' => 'earn',
            'points' => $points,
        ]);
    }

    public function reverseForEntry(DailyServiceEntry $entry): void
    {
        if (! empty($entry->loyalty_points_earned)) {
            LoyaltyPointTransaction::create([
                'customer_id' => $entry->customer_id,
                'daily_service_entry_id' => $entry->id,
                'type' => 'reversal',
                'points' => -$entry->loyalty_points_earned,
            ]);

            $entry->forceFill(['loyalty_points_earned' => null])->save();
        }

        if (! empty($entry->loyalty_points_redeemed)) {
            LoyaltyPointTransaction::create([
                'customer_id' => $entry->customer_id,
                'daily_service_entry_id' => $entry->id,
                'type' => 'refund',
                'points' => $entry->loyalty_points_redeemed,
            ]);

            $entry->forceFill(['loyalty_points_redeemed' => null])->save();
        }
    }

    public function adjustEarnedDelta(DailyServiceEntry $entry): void
    {
        $organization = TenantManager::getCurrentTenant();

        if (! $organization || ! $organization->loyalty_enabled) {
            return;
        }

        $newPoints = (int) floor((float) $entry->gross_amount * (float) $organization->loyalty_points_per_currency_unit);
        $previousPoints = (int) ($entry->loyalty_points_earned ?? 0);
        $delta = $newPoints - $previousPoints;

        $entry->forceFill(['loyalty_points_earned' => $newPoints])->save();

        if ($delta === 0) {
            return;
        }

        LoyaltyPointTransaction::create([
            'customer_id' => $entry->customer_id,
            'daily_service_entry_id' => $entry->id,
            'type' => 'adjustment',
            'points' => $delta,
        ]);
    }

    public function redeem(DailyServiceEntry $entry, int $points): void
    {
        $organization = TenantManager::getCurrentTenant();

        if (! $organization || ! $organization->loyalty_enabled) {
            return;
        }

        if ($points <= 0) {
            return;
        }

        $customer = Customer::findOrFail($entry->customer_id);
        $balance = $this->balanceFor($customer);

        if ($points > $balance) {
            throw ValidationException::withMessages([
                'loyalty_points_redeemed' => ['O cliente não possui pontos suficientes para este resgate.'],
            ]);
        }

        $ratio = (float) $organization->loyalty_points_per_currency_unit;
        $discountAmount = round($points / $ratio, 2);
        $originalAmount = (float) $entry->gross_amount;

        if ($discountAmount > $originalAmount) {
            throw ValidationException::withMessages([
                'loyalty_points_redeemed' => ['O desconto de pontos não pode ser maior que o valor do atendimento.'],
            ]);
        }

        $entry->forceFill([
            'original_amount' => $originalAmount,
            'loyalty_discount_amount' => $discountAmount,
            'loyalty_points_redeemed' => $points,
            'gross_amount' => round($originalAmount - $discountAmount, 2),
        ])->save();

        LoyaltyPointTransaction::create([
            'customer_id' => $entry->customer_id,
            'daily_service_entry_id' => $entry->id,
            'type' => 'redeem',
            'points' => -$points,
        ]);
    }

    public function adjust(Customer $customer, int $points, string $reason, User $actor): void
    {
        if ($points === 0) {
            throw ValidationException::withMessages([
                'points' => ['Informe uma quantidade de pontos diferente de zero.'],
            ]);
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages([
                'reason' => ['O motivo é obrigatório.'],
            ]);
        }

        $balance = $this->balanceFor($customer);

        if ($balance + $points < 0) {
            throw ValidationException::withMessages([
                'points' => ['O ajuste resultaria em saldo negativo de pontos.'],
            ]);
        }

        LoyaltyPointTransaction::create([
            'customer_id' => $customer->id,
            'actor_id' => $actor->id,
            'type' => 'adjustment',
            'points' => $points,
            'reason' => $reason,
        ]);
    }

    public function balanceFor(Customer $customer): int
    {
        return (int) LoyaltyPointTransaction::where('customer_id', $customer->id)->sum('points');
    }
}
