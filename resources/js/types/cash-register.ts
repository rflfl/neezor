export interface CashRegister {
  id: number;
  organization_id: number;
  opening_amount: number;
  expected_amount: number;
  counted_amount: number | null;
  difference_amount: number | null;
  status: string;
  open_date: string;
  open_time: string;
  close_date: string | null;
  close_time: string | null;
  closing_note: string | null;
  opened_by: number | { id: number; name: string };
  closed_by: number | null;
  created_at: string;
  updated_at: string;
}

export type CashRegisterState =
  | { state: 'open'; register: CashRegister }
  | { state: 'stale'; register: CashRegister }
  | { state: 'closed' };
