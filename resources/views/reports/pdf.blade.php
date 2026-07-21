<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório Financeiro</title>
    <style>
        @page { margin: 24px 32px; }
        body { font-family: 'Helvetica', sans-serif; font-size: 11px; color: #1f2937; }
        h1 { font-size: 18px; margin: 0 0 4px; }
        .period { color: #6b7280; margin: 0 0 20px; font-size: 12px; }
        .kpis { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        .kpis td { width: 25%; padding: 10px; border: 1px solid #e5e7eb; text-align: left; vertical-align: top; }
        .kpi-label { color: #6b7280; font-size: 10px; display: block; margin-bottom: 4px; }
        .kpi-value { font-size: 15px; font-weight: bold; }
        .profit-positive { color: #059669; }
        .profit-negative { color: #dc2626; }
        h2 { font-size: 13px; margin: 20px 0 8px; border-bottom: 1px solid #e5e7eb; padding-bottom: 4px; }
        table.list { width: 100%; border-collapse: collapse; }
        table.list th { text-align: left; font-size: 10px; color: #6b7280; border-bottom: 1px solid #e5e7eb; padding: 4px 6px; }
        table.list td { padding: 4px 6px; border-bottom: 1px solid #f3f4f6; font-size: 11px; }
        table.list td.num { text-align: right; }
        .empty { color: #9ca3af; font-style: italic; padding: 8px 0; }
        .stats { width: 100%; border-collapse: collapse; margin-top: 12px; }
        .stats td { width: 33.33%; padding: 8px; text-align: center; border: 1px solid #e5e7eb; }
        .stats .stat-value { font-size: 16px; font-weight: bold; display: block; }
        .stats .stat-label { color: #6b7280; font-size: 10px; }
        .footer { margin-top: 24px; color: #9ca3af; font-size: 9px; text-align: center; }
    </style>
</head>
<body>
    @php
        $money = fn ($value) => 'R$ ' . number_format((float) $value, 2, ',', '.');
    @endphp

    <h1>Relatório Financeiro</h1>
    <p class="period">Período: {{ \Carbon\Carbon::parse($period['start_date'])->format('d/m/Y') }} — {{ \Carbon\Carbon::parse($period['end_date'])->format('d/m/Y') }}</p>

    <table class="kpis">
        <tr>
            <td>
                <span class="kpi-label">Faturamento</span>
                <span class="kpi-value">{{ $money($period['revenue']) }}</span>
            </td>
            <td>
                <span class="kpi-label">Comissões</span>
                <span class="kpi-value">{{ $money($period['commission']) }}</span>
            </td>
            <td>
                <span class="kpi-label">Despesas</span>
                <span class="kpi-value">{{ $money($period['expenses']) }}</span>
            </td>
            <td>
                <span class="kpi-label">Lucro</span>
                <span class="kpi-value {{ $period['profit'] >= 0 ? 'profit-positive' : 'profit-negative' }}">{{ $money($period['profit']) }}</span>
            </td>
        </tr>
    </table>

    <h2>Serviços Mais Realizados</h2>
    @if(count($top_services))
        <table class="list">
            <thead>
                <tr>
                    <th>Serviço</th>
                    <th class="num">Qtd</th>
                    <th class="num">Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach($top_services as $service)
                    <tr>
                        <td>{{ \Illuminate\Support\Str::limit($service['name'], 60) }}</td>
                        <td class="num">{{ $service['count'] }}</td>
                        <td class="num">{{ $money($service['total']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">Nenhum dado disponível para o período.</p>
    @endif

    <h2>Comissões por Profissional</h2>
    @if(count($top_professionals))
        <table class="list">
            <thead>
                <tr>
                    <th>Profissional</th>
                    <th class="num">Atendimentos</th>
                    <th class="num">Comissão</th>
                </tr>
            </thead>
            <tbody>
                @foreach($top_professionals as $professional)
                    <tr>
                        <td>{{ \Illuminate\Support\Str::limit($professional['name'], 60) }}</td>
                        <td class="num">{{ $professional['services'] }}</td>
                        <td class="num">{{ $money($professional['commission']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @else
        <p class="empty">Nenhum dado disponível para o período.</p>
    @endif

    <h2>Estatísticas Gerais</h2>
    <table class="stats">
        <tr>
            <td>
                <span class="stat-value">{{ $stats['total_customers'] }}</span>
                <span class="stat-label">Total de Clientes</span>
            </td>
            <td>
                <span class="stat-value">{{ $stats['total_professionals'] }}</span>
                <span class="stat-label">Profissionais Ativos</span>
            </td>
            <td>
                <span class="stat-value">{{ $stats['total_services'] }}</span>
                <span class="stat-label">Serviços Ativos</span>
            </td>
        </tr>
    </table>

    <p class="footer">Gerado por Neezor em {{ now()->format('d/m/Y H:i') }}</p>
</body>
</html>
