<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashRegister;
use App\Models\DailyServiceEntry;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Professional;
use App\Models\MonthlyExpense;
use App\Services\TenantManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class ReportsController extends Controller
{
    public function __invoke(Request $request)
    {
        $startDate = $request->input('start_date') 
            ? Carbon::parse($request->input('start_date'))->startOfDay()
            : Carbon::today()->startOfMonth();
        
        $endDate = $request->input('end_date') 
            ? Carbon::parse($request->input('end_date'))->endOfDay()
            : Carbon::today()->endOfMonth();

        // Daily metrics
        $today = Carbon::today();
        $dayEntries = DailyServiceEntry::whereDate('service_date', $today)
            ->where('payment_status', 'paid');

        $dayRevenue = $dayEntries->sum('gross_amount');
        $dayCommission = $dayEntries->sum('professional_amount');
        $dayServices = $dayEntries->count();
        $dayCustomers = $dayEntries->distinct('customer_id')->count('customer_id');

        // Period metrics (not just month)
        $periodEntries = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid');

        $periodRevenue = $periodEntries->sum('gross_amount');
        $periodCommission = $periodEntries->sum('professional_amount');
        $periodSalon = $periodEntries->sum('salon_amount');
        $periodServicesCount = $periodEntries->count();
        $avgTicket = $periodServicesCount > 0 ? $periodRevenue / $periodServicesCount : 0;

        // Expenses for the period
        $periodExpenses = MonthlyExpense::whereBetween('expense_date', [$startDate, $endDate])
            ->sum('amount');

        // Profit calculation
        $periodProfit = $periodRevenue - $periodCommission - $periodExpenses;

        $topServices = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->selectRaw('service_id, COUNT(*) as count, SUM(gross_amount) as total')
            ->groupBy('service_id')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(function ($entry) {
                $service = Service::find($entry->service_id);
                return [
                    'name' => $service ? $service->name : 'Serviço',
                    'count' => $entry->count,
                    'total' => $entry->total,
                ];
            });

        $topProfessionals = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->selectRaw('professional_id, SUM(professional_amount) as commission, COUNT(*) as services')
            ->groupBy('professional_id')
            ->orderByDesc('commission')
            ->limit(5)
            ->get()
            ->map(function ($entry) {
                $professional = Professional::find($entry->professional_id);
                return [
                    'name' => $professional ? $professional->name : 'Profissional',
                    'commission' => $entry->commission,
                    'services' => $entry->services,
                ];
            });

        // Chart data for the last 7 days (or period if shorter)
        $daysCount = min(7, $startDate->diffInDays($endDate) + 1);
        $chartLabels = [];
        $chartRevenue = [];
        $chartCommission = [];

        for ($i = $daysCount - 1; $i >= 0; $i--) {
            $date = $endDate->copy()->subDays($i);
            $entries = DailyServiceEntry::whereDate('service_date', $date)
                ->where('payment_status', 'paid');

            $chartLabels[] = $date->format('d/m');
            $chartRevenue[] = $entries->sum('gross_amount');
            $chartCommission[] = $entries->sum('professional_amount');
        }

        // Expenses breakdown
        $expensesByCategory = DB::table('expense_category_monthly_expense as ecme')
            ->join('expense_categories as ec', 'ec.id', '=', 'ecme.expense_category_id')
            ->join('monthly_expenses as me', 'me.id', '=', 'ecme.monthly_expense_id')
            ->where('me.organization_id', TenantManager::getTenantId())
            ->where('ec.organization_id', TenantManager::getTenantId())
            ->whereNull('me.deleted_at')
            ->whereNull('ec.deleted_at')
            ->whereBetween('me.expense_date', [$startDate, $endDate])
            ->groupBy('ec.id', 'ec.name')
            ->selectRaw('ec.id as id, ec.name as category, SUM(me.amount) as total')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'day' => [
                'revenue' => $dayRevenue,
                'commission' => $dayCommission,
                'services' => $dayServices,
                'customers' => $dayCustomers,
            ],
            'period' => [
                'start_date' => $startDate->toDateString(),
                'end_date' => $endDate->toDateString(),
                'revenue' => $periodRevenue,
                'commission' => $periodCommission,
                'salon' => $periodSalon,
                'services' => $periodServicesCount,
                'avg_ticket' => $avgTicket,
                'expenses' => $periodExpenses,
                'profit' => $periodProfit,
            ],
            'open_cash_register' => CashRegister::where('status', 'open')
                ->latest('opened_at')
                ->first(),
            'top_services' => $topServices,
            'top_professionals' => $topProfessionals,
            'chart' => [
                'labels' => $chartLabels,
                'revenue' => $chartRevenue,
                'commission' => $chartCommission,
            ],
            'expenses' => [
                'total' => $periodExpenses,
                'by_category' => $expensesByCategory,
            ],
            'stats' => [
                'total_customers' => Customer::count(),
                'total_professionals' => Professional::where('active', true)->count(),
                'total_services' => Service::where('active', true)->count(),
            ],
        ]);
    }
}
