export interface BillingPlan {
  id: number;
  slug: string;
  name: string;
  price_cents: number;
  currency: string;
  description: string | null;
  features: {
    max_customers: number | null;
    max_professionals: number | null;
    max_users: number | null;
    max_services: number | null;
  } | null;
}

export interface BillingSubscription {
  id: number;
  status: 'trialing' | 'active' | 'past_due' | 'canceled' | 'suspended';
  plan: BillingPlan | null;
  trial_ends_at: string | null;
  current_period_start: string;
  current_period_end: string;
  cancel_at_period_end: boolean;
  cancel_scheduled_at: string | null;
  plan_changed_by_user_id: number | null;
  scheduled_plan: BillingPlan | null;
  scheduled_plan_starts_at: string | null;
}

export interface BillingHistoryEntry {
  at: string;
  action: string;
  from: string | null;
  to: string | null;
  by: string;
  source: 'self_service' | 'admin' | 'scheduler' | 'signup' | string;
}

export interface AsaasPaymentMethod {
  provider: 'asaas';
  status: 'active' | 'awaiting_authorization' | 'failed' | 'suspended' | 'none';
  document_masked: string | null;
  next_charge_at: string | null;
  next_charge_cents: number | null;
  show_banner: boolean;
}

export interface ManualPaymentMethod {
  provider: 'manual';
  status: 'manual';
}

export type PaymentMethod = AsaasPaymentMethod | ManualPaymentMethod;

export interface BillingSnapshot {
  subscription: BillingSubscription | null;
  usage: {
    customers: number;
    professionals: number;
    users: number;
    services: number;
  };
  caps: {
    customers: number | null;
    professionals: number | null;
    users: number | null;
    services: number | null;
  };
  can_change: boolean;
  payment_method: PaymentMethod | null;
  history: BillingHistoryEntry[];
  plans: BillingPlan[];
}
