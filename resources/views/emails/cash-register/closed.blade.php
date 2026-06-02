# Caixa Fechado

O caixa foi fechado.

## Resumo do Movimento

| | |
|---|---|
| **Data de Abertura** | {{ \Carbon\Carbon::parse($cashRegister->open_date)->format('d/m/Y') }} |
| **Hora de Abertura** | {{ substr($cashRegister->open_time, 0, 5) }} |
| **Aberto por** | {{ $cashRegister->openedBy?->name ?? 'N/A' }} |
| **Fechado por** | {{ $cashRegister->closedBy?->name ?? 'N/A' }} |

## Valores

| | |
|---|---|
| **Valor Inicial** | R$ {{ number_format($cashRegister->opening_amount, 2, ',', '.') }} |
| **Valor Esperado** | R$ {{ number_format($cashRegister->expected_amount, 2, ',', '.') }} |
| **Valor Contado** | R$ {{ number_format($cashRegister->counted_amount, 2, ',', '.') }} |
| **Diferença** | R$ {{ number_format($cashRegister->difference_amount, 2, ',', '.') }} |

@if($cashRegister->closing_note)
**Observação:** {{ $cashRegister->closing_note }}
@endif

Atenciosamente,
**{{ config('app.name') }}**