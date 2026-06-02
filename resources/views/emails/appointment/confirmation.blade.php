# Agendamento Confirmado!

Olá, **{{ $appointment->customer->name }}**!

Seu agendamento foi realizado com sucesso.

## Detalhes do Agendamento

| | |
|---|---|
| **Serviço** | {{ $appointment->service->name }} |
| **Profissional** | {{ $appointment->professional->name }} |
| **Data** | {{ \Carbon\Carbon::parse($appointment->appointment_date)->format('d/m/Y') }} |
| **Horário** | {{ substr($appointment->starts_at, 0, 5) }} às {{ substr($appointment->ends_at, 0, 5) }} |
| **Valor** | R$ {{ number_format($appointment->service_price, 2, ',', '.') }} |

@if($appointment->notes)
**Observações:** {{ $appointment->notes }}
@endif

Qualquer dúvida, estamos à disposição!

Atenciosamente,
**{{ config('app.name') }}**