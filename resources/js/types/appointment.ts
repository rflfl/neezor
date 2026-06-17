export type AppointmentStatus =
  | 'scheduled'
  | 'confirmed'
  | 'in_progress'
  | 'completed'
  | 'cancelled'
  | 'no_show';

export interface AppointmentDailyServiceEntry {
  id: number;
  gross_amount: number | string;
  payment_method?: string | null;
}

export interface Appointment {
  id: number;
  customer_id: number;
  professional_id: number;
  service_id: number;
  appointment_date: string;
  starts_at: string;
  ends_at?: string | null;
  status: AppointmentStatus;
  service_price: number | string;
  professional_percentage?: number | string;
  customer?: { id: number; name: string };
  service?: { id: number; name: string };
  professional?: { id: number; name: string };
  dailyServiceEntry?: AppointmentDailyServiceEntry | null;
  package_purchase_id?: number | null;
  session_number?: number | null;
  sessions_total?: number | null;
  has_conflict?: boolean;
}

export interface PackageSuggestion {
  purchase_id: number;
  template_name: string;
  sessions_remaining: number;
}

export interface SeriesConflict {
  session_index: number;
  appointment_id?: number;
  has_conflict: boolean;
  reason?: string | null;
}

export interface SaveResponse {
  id?: number;
  customer_id?: number;
  data?: Appointment[];
  conflicts?: SeriesConflict[];
  package_suggestion?: PackageSuggestion | null;
}
