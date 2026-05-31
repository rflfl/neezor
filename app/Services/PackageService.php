<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\ServicePackagePurchase;
use App\Models\ServicePackageTemplate;
use App\Models\ServicePackageUsage;
use Illuminate\Support\Facades\DB;

class PackageService
{
    public static function getActivePurchaseForCustomer(Customer $customer): ?ServicePackagePurchase
    {
        return ServicePackagePurchase::where('customer_id', $customer->id)
            ->where('sessions_remaining', '>', 0)
            ->orderByDesc('sessions_remaining')
            ->first();
    }

    public static function sellPackage(Customer $customer, ServicePackageTemplate $template): ServicePackagePurchase
    {
        return ServicePackagePurchase::create([
            'customer_id' => $customer->id,
            'package_template_id' => $template->id,
            'sessions_total' => $template->sessions_quantity,
            'sessions_remaining' => $template->sessions_quantity,
            'purchase_date' => now()->toDateString(),
        ]);
    }

    public static function useSession(ServicePackagePurchase $purchase, ?int $appointmentId = null, ?int $dailyEntryId = null): ServicePackageUsage
    {
        return DB::transaction(function () use ($purchase, $appointmentId, $dailyEntryId) {
            $purchase = ServicePackagePurchase::lockForUpdate()->find($purchase->id);

            if ($purchase->sessions_remaining <= 0) {
                throw new \RuntimeException('Nenhuma sessão disponível neste pacote.');
            }

            $purchase->decrement('sessions_remaining');

            return ServicePackageUsage::create([
                'package_purchase_id' => $purchase->id,
                'appointment_id' => $appointmentId,
                'daily_entry_id' => $dailyEntryId,
                'used_at' => now(),
                'created_at' => now(),
            ]);
        });
    }
}
