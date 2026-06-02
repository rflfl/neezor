# Caixa Aberto

O caixa foi aberto!

## Detalhes

| | |
|---|---|
| **Data** | {{ \Carbon\Carbon::parse($cashRegister->open_date)->format('d/m/Y') }} |
| **Hora de Abertura** | {{ substr($cashRegister->open_time, 0, 5) }} |
| **Valor Inicial** | R$ {{ number_format($cashRegister->opening_amount, 2, ',', '.') }} |
| **Aberto por** | {{ $cashRegister->openedBy?->name ?? 'N/A' }} |

Este e-mail é apenas uma notificação informativa.

Atenciosamente,
**{{ config('app.name') }}**