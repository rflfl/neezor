# {{ $subject }}

Olá, **{{ $appointment->customer->name }}**!

Seu agendamento foi atualizado.

## Detalhes do Agendamento

| | |
|---|---|
| **Serviço** | {{ $appointment->service->name }} |
| **Profissional** | {{ $appointment->professional->name }} |
| **Data** | {{ \Carbon\Carbon::parse($appointment->appointment_date)->format('d/m/Y') }} |
| **Horário** | {{ substr($appointment->starts_at, 0, 5) }} às {{ substr($appointment->ends_at, 0, 5) }} |

## Status Anterior: **{{ ['scheduled' => 'Agendado', 'confirmed' => 'Confirmado', 'in_progress' => 'Em Andamento', 'completed' => 'Concluído', 'cancelled' => 'Cancelado', 'no_show' => 'Não Compareceu'][$oldStatus] ?? $oldStatus }}**
## Novo Status: **{{ ['scheduled' => 'Agendado', 'confirmed' => 'Confirmado', 'in_progress' => 'Em Andamento', 'completed' => 'Concluído', 'cancelled' => 'Cancelado', 'no_show' => 'Não Compareceu'][$newStatus] ?? $newStatus }}**

@if($newStatus === 'cancelled')
Lamentamos que você não possa comparecer. Se desejar remarcar, é só entrar em contato conosco.
@elseif($newStatus === 'no_show')
Pedimos que, ao remarcar, avise com antecedência para que possamos atender outros clientes.
@elseif($newStatus === 'confirmed')
Seu agendamento está confirmado! Aguardamos você na data e horário marcados.
@endif

Qualquer dúvida, estamos à disposição!

Atenciosamente,
**{{ config('app.name') }}**