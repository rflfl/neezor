const LABELS: Record<string, string> = {
  'subscription.started': 'Início da assinatura',
  'subscription.trial_started': 'Início do trial',
  'subscription.trial_expired': 'Trial expirado',
  'subscription.plan_changed_by_tenant': 'Plano alterado pelo tenant',
  'subscription.plan_changed_by_admin': 'Plano alterado pelo administrador',
  'subscription.cancellation_scheduled': 'Cancelamento agendado',
  'subscription.cancellation_reversed': 'Cancelamento revertido',
  'subscription.cancellation_finalized': 'Cancelamento concluído',
  'subscription.pix_authorization_requested': 'Autorização Pix Automático solicitada',
  'subscription.pix_authorization_active': 'Autorização Pix Automático ativa',
  'subscription.pix_authorization_revoked': 'Autorização Pix Automático revogada',
  'subscription.payment_succeeded': 'Pagamento confirmado',
  'subscription.payment_failed': 'Pagamento falhou',
  'subscription.payment_recovered': 'Pagamento recuperado',
  'subscription.suspended_for_nonpayment': 'Suspenso por falta de pagamento',
  'subscription.asaas_state_drift': 'Divergência com Asaas detectada',
  'subscription.charge_refunded': 'Reembolso processado',
  'subscription.charge_chargeback': 'Chargeback recebido',
  'subscription.suspended_by_asaas': 'Suspenso pelo Asaas',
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
