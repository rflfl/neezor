# Link de Impersonação

Olá!

Você solicitou um link de impersonação para acessar como **{{ $targetUser->name }}** ({{ $targetUser->email }}).

## Detalhes

| | |
|---|---|
| **Organização** | {{ $organization->name }} |
| **Motivo** | {{ $reason }} |
| **Expira em** | {{ $expiresAt->format('d/m/Y H:i') }} |

## Link de Acesso

Clique no link abaixo para acessar como {{ $targetUser->name }}:

[{{ $url }}]({{ $url }})

Este link expira em {{ $expiresAt->diffForHumans() }} e só pode ser usado uma vez.

Atenciosamente,
**{{ config('app.name') }}**
