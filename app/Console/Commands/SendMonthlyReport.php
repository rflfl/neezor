<?php

namespace App\Console\Commands;

use App\Mail\MonthlyReport;
use App\Models\CashTransaction;
use App\Models\DailyServiceEntry;
use App\Models\MonthlyExpense;
use App\Models\Organization;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendMonthlyReport extends Command
{
    protected $signature = 'app:send-monthly-report {--month=} {--year=}';

    protected $description = 'Send monthly report to all organization admins';

    public function handle(): int
    {
        $previousMonth = now()->subMonth();
        $month = $this->option('month') ?? $previousMonth->month;
        $year = $this->option('year') ?? $previousMonth->year;

        $organizations = Organization::where('status', 'active')->get();

        foreach ($organizations as $organization) {
            $data = $this->buildReportData($organization, (int) $month, (int) $year);

            $monthNames = [
                1 => 'Janeiro', 2 => 'Fevereiro', 3 => 'Março',
                4 => 'Abril', 5 => 'Maio', 6 => 'Junho',
                7 => 'Julho', 8 => 'Agosto', 9 => 'Setembro',
                10 => 'Outubro', 11 => 'Novembro', 12 => 'Dezembro',
            ];
            $monthName = $monthNames[(int) $month] ?? $month;

            $admins = $organization->users()->wherePivot('role', 'admin')->get();

            foreach ($admins as $admin) {
                Mail::to($admin->email)->queue(new MonthlyReport($organization, (int) $year, (int) $month, $data, $monthName));
            }

            $this->info("Relatório de {$organization->name} ({$month}/{$year}) enviado para {$admins->count()} admin(s).");
        }

        return Command::SUCCESS;
    }

    private function buildReportData(Organization $organization, int $month, int $year): array
    {
        $startDate = sprintf('%04d-%02d-01', $year, $month);
        $endDate = date('Y-m-t', strtotime($startDate));

        $faturamento = DailyServiceEntry::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->sum('gross_amount');

        $comissoes = DailyServiceEntry::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->sum('professional_amount');

        $despesas = MonthlyExpense::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereBetween('expense_date', [$startDate, $endDate])
            ->where('status', 'paid')
            ->sum('amount');

        $totalEntries = DailyServiceEntry::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereBetween('service_date', [$startDate, $endDate])
            ->where('payment_status', 'paid')
            ->count();

        $activeCustomers = DailyServiceEntry::withoutGlobalScopes()
            ->where('organization_id', $organization->id)
            ->whereBetween('service_date', [$startDate, $endDate])
            ->distinct('customer_id')
            ->count('customer_id');

        return [
            'faturamento' => $faturamento,
            'comissoes' => $comissoes,
            'despesas' => $despesas,
            'lucro' => $faturamento - $comissoes - $despesas,
            'total_appointments' => $totalEntries,
            'total_service_entries' => $totalEntries,
            'active_customers' => $activeCustomers,
        ];
    }
}