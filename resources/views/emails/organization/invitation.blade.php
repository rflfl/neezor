# Convite para {{ $organization->name }}

Olá!

**{{ $invitedBy->name }}** convidou você para fazer parte da equipe de **{{ $organization->name }}**
no {{ config('app.name') }}, como **{{ $role === 'admin' ? 'administrador' : 'atendente' }}**.

## Aceitar Convite

Clique no link abaixo para aceitar:

[{{ $url }}]({{ $url }})

Este link expira em {{ $expiresAt->diffForHumans() }}.

Se você não esperava este convite, pode ignorar este e-mail com segurança.

Atenciosamente,
**{{ config('app.name') }}**
