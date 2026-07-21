<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashTransaction;
use App\Models\Customer;
use App\Models\DailyServiceEntry;
use App\Models\MonthlyExpense;
use App\Models\Professional;
use App\Models\Service;
use App\Services\TenantManager;
use App\Support\DateRange;
use App\Support\PaymentMethod;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        [$startDate, $endDate] = DateRange::parseOrFail($request);

        $summary = $this->buildSummary($startDate, $endDate);

        // Daily metrics
        $today = Carbon::today();
        $dayEntries = DailyServiceEntry::whereDate('service_date', $today)
            ->where('payment_status', 'paid');

        $dayRevenue = $dayEntries->sum('gross_amount');
        $dayCommission = $dayEntries->sum('professional_amount');
        $dayServices = $dayEntries->count();
        $dayCustomers = $dayEntries->distinct('customer_id')->count('customer_id');

        // Cash transactions (income/expense/withdrawal/supply) — informational only, not folded into profit
        $cashTransactionTotals = CashTransaction::whereBetween('created_at', [$startDate, $endDate])
            ->selectRaw('type, SUM(amount) as total')
            ->groupBy('type')
            ->pluck('total', 'type');

        $cashTransactions = [
            'income' => (float) ($cashTransactionTotals['income'] ?? 0),
            'expense' => (float) ($cashTransactionTotals['expense'] ?? 0),
            'withdrawal' => (float) ($cashTransactionTotals['withdrawal'] ?? 0),
            'supply' => (float) ($cashTransactionTotals['supply'] ?? 0),
        ];

        // Payment methods breakdown
        $paymentMethodRows = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->whereNotNull('payment_method')
            ->selectRaw('payment_method, COUNT(*) as count, SUM(gross_amount) as total')
            ->groupBy('payment_method')
            ->get();

        $paymentMethods = $this->buildPaymentMethodBreakdown($paymentMethodRows);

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
            'period' => $summary['period'],
            'cash_transactions' => $cashTransactions,
            'top_services' => $summary['top_services'],
            'top_professionals' => $summary['top_professionals'],
            'chart' => [
                'labels' => $chartLabels,
                'revenue' => $chartRevenue,
                'commission' => $chartCommission,
            ],
            'expenses' => [
                'total' => $summary['period']['expenses'],
                'by_category' => $expensesByCategory,
            ],
            'stats' => $summary['stats'],
            'payment_methods' => $paymentMethods,
        ]);
    }

    public function professionalsPerformance(Request $request): JsonResponse
    {
        [$startDate, $endDate] = DateRange::parseOrFail($request);

        $entriesByProfessional = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->selectRaw('professional_id, SUM(gross_amount) as revenue, SUM(professional_amount) as commission, COUNT(*) as services_count')
            ->groupBy('professional_id')
            ->get()
            ->keyBy('professional_id');

        $servicesByProfessional = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->selectRaw('professional_id, service_id, COUNT(*) as count, SUM(gross_amount) as total')
            ->groupBy('professional_id', 'service_id')
            ->orderByDesc('count')
            ->get()
            ->groupBy('professional_id');

        $serviceNames = Service::pluck('name', 'id');

        $professionalsQuery = Professional::where('active', true);

        $user = $request->user();
        $organizationId = TenantManager::getTenantId();
        if ($organizationId && ! $user->isAdmin($organizationId)) {
            $professionalsQuery->where('user_id', $user->id);
        }

        $performance = $professionalsQuery
            ->get()
            ->map(function (Professional $professional) use ($entriesByProfessional, $servicesByProfessional, $serviceNames) {
                $entry = $entriesByProfessional->get($professional->id);
                $revenue = $entry ? (float) $entry->revenue : 0.0;
                $commission = $entry ? (float) $entry->commission : 0.0;
                $servicesCount = $entry ? (int) $entry->services_count : 0;

                $topServices = ($servicesByProfessional->get($professional->id) ?? collect())
                    ->take(5)
                    ->map(fn ($row) => [
                        'name' => $serviceNames->get($row->service_id) ?? 'Serviço',
                        'count' => (int) $row->count,
                        'total' => (float) $row->total,
                    ])
                    ->values()
                    ->all();

                return [
                    'id' => $professional->id,
                    'name' => $professional->name,
                    'revenue' => $revenue,
                    'commission' => $commission,
                    'services_count' => $servicesCount,
                    'avg_ticket' => $servicesCount > 0 ? round($revenue / $servicesCount, 2) : 0.0,
                    'top_services' => $topServices,
                ];
            })
            ->sortByDesc('revenue')
            ->values();

        return response()->json($performance);
    }

    public function pdf(Request $request)
    {
        [$startDate, $endDate] = DateRange::parseOrFail($request);

        $summary = $this->buildSummary($startDate, $endDate);

        $pdf = Pdf::loadView('reports.pdf', $summary);

        $filename = sprintf(
            'relatorio-%s_%s.pdf',
            $startDate->toDateString(),
            $endDate->toDateString(),
        );

        return $pdf->download($filename);
    }

    /**
     * Aggregates the period/top-services/top-professionals/stats data shared by the
     * JSON report endpoint and the PDF export — single source of truth for the numbers.
     */
    private function buildSummary(Carbon $startDate, Carbon $endDate): array
    {
        $periodEntries = DailyServiceEntry::whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid');

        $periodRevenue = $periodEntries->sum('gross_amount');
        $periodCommission = $periodEntries->sum('professional_amount');
        $periodSalon = $periodEntries->sum('salon_amount');
        $periodServicesCount = $periodEntries->count();
        $avgTicket = $periodServicesCount > 0 ? $periodRevenue / $periodServicesCount : 0;

        $periodExpenses = MonthlyExpense::whereBetween('expense_date', [$startDate, $endDate])
            ->sum('amount');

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

        return [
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
            'top_services' => $topServices,
            'top_professionals' => $topProfessionals,
            'stats' => [
                'total_customers' => Customer::count(),
                'total_professionals' => Professional::where('active', true)->count(),
                'total_services' => Service::where('active', true)->count(),
            ],
        ];
    }

    private function buildPaymentMethodBreakdown($rows): array
    {
        $rowMap = [];
        foreach ($rows as $row) {
            $rowMap[$row->payment_method] = $row;
        }

        $result = [];
        foreach (PaymentMethod::ALL as $method) {
            $label = PaymentMethod::LABELS[$method];
            $count = isset($rowMap[$method]) ? (int) $rowMap[$method]->count : 0;
            $total = isset($rowMap[$method]) ? (float) $rowMap[$method]->total : 0.0;

            $result[] = [
                'method' => $method,
                'label' => $label,
                'count' => $count,
                'total' => $total,
                'percentage' => 0.0,
            ];
        }

        $methodRevenue = array_sum(array_column($result, 'total'));
        foreach ($result as &$item) {
            $item['percentage'] = $methodRevenue > 0
                ? round(($item['total'] / $methodRevenue) * 100, 1)
                : 0.0;
        }
        unset($item);

        usort($result, function (array $a, array $b): int {
            if ($b['total'] !== $a['total']) {
                return $b['total'] <=> $a['total'];
            }

            return $a['method'] <=> $b['method'];
        });

        return $result;
    }
}
