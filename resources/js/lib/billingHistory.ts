const LABELS: Record<string, string> = {
  'subscription.started': 'Início da assinatura',
  'subscription.trial_started': 'Início do trial',
  'subscription.trial_expired': 'Trial expirado',
  'subscription.plan_changed_by_tenant': 'Plano alterado pelo tenant',
  'subscription.plan_changed_by_admin': 'Plano alterado pelo administrador',
  'subscription.cancellation_scheduled': 'Cancelamento agendado',
  'subscription.cancellation_reversed': 'Cancelamento revertido',
  'subscription.cancellation_finalized': 'Cancelamento concluído',
};

export function subscriptionActionLabel(action: string): string {
  if (!action) return 'Evento';
  return LABELS[action] ?? action.replace(/^subscription\./, '').replace(/_/g, ' ');
}

export function subscriptionActionShort(action: string): string {
  switch (action) {
    case 'subscription.started':
    case 'subscription.trial_started':
      return 'Início';
    case 'subscription.trial_expired':
      return 'Trial expirado';
    case 'subscription.plan_changed_by_tenant':
    case 'subscription.plan_changed_by_admin':
      return 'Mudança de plano';
    case 'subscription.cancellation_scheduled':
      return 'Agendado';
    case 'subscription.cancellation_reversed':
      return 'Revertido';
    case 'subscription.cancellation_finalized':
      return 'Concluído';
    default:
      return subscriptionActionLabel(action);
  }
}
