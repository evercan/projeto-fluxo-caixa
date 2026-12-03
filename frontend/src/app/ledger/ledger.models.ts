export type EntryType = 'credit' | 'debit';
export interface LedgerEntry {
  id: string;
  type: EntryType;
  amount: string;
  currency: 'BRL';
  business_date: string;
  description: string;
  created_at: string;
}
export interface DailyBalance {
  business_date: string;
  currency: 'BRL';
  credits: string;
  debits: string;
  net_balance: string;
  updated_at: string | null;
  status: 'current' | 'pending';
}
export interface Page<T> { data: T[]; meta: { current_page: number; per_page: number; total: number } }
export interface CreateEntryResult { data: LedgerEntry; consolidation_status: 'pending' }
