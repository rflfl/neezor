# Lembrete de Agendamento

Olá, **{{ $appointment->customer->name }}**!

Você tem um agendamento amanhã!

## Detalhes do Agendamento

| | |
|---|---|
| **Serviço** | {{ $appointment->service->name }} |
| **Profissional** | {{ $appointment->professional->name }} |
| **Data** | {{ \Carbon\Carbon::parse($appointment->appointment_date)->format('d/m/Y') }} |
| **Horário** | {{ substr($appointment->starts_at, 0, 5) }} às {{ substr($appointment->ends_at, 0, 5) }} |
| **Valor** | R$ {{ number_format($appointment->service_price, 2, ',', '.') }} |

Caso não possa comparecer, por favor, cancele ou remarque com antecedência.

Estamos ansiosos para atendê-lo(a)!

Atenciosamente,
**{{ config('app.name') }}**