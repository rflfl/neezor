# Relatório Mensal

Olá! Este é o relatório mensal de **{{ $organization->name }}**.

## Período: {{ $monthName }}/{{ $year }}

## Resumo Financeiro

| | |
|---|---|
| **Faturamento** | R$ {{ number_format($data['faturamento'], 2, ',', '.') }} |
| **Comissões** | R$ {{ number_format($data['comissoes'], 2, ',', '.') }} |
| **Despesas** | R$ {{ number_format($data['despesas'], 2, ',', '.') }} |
| **Lucro** | R$ {{ number_format($data['lucro'], 2, ',', '.') }} |

## Volume de Serviços

| | |
|---|---|
| **Agendamentos Realizados** | {{ $data['total_appointments'] }} |
| **Serviços realizados (caixa)** | {{ $data['total_service_entries'] }} |
| **Clientes Ativos** | {{ $data['active_customers'] }} |

Este relatório foi gerado automaticamente pelo **{{ config('app.name') }}**.

Atenciosamente,
**{{ config('app.name') }}**