export type AccountType = 'asset' | 'liability' | 'equity' | 'income' | 'expense';
export type NormalBalance = 'debit' | 'credit';
export type PeriodStatus = 'open' | 'closed';
export type JournalStatus = 'draft' | 'posted' | 'reversed';

export interface ChartOfAccountItem {
    id: number;
    parent_id: number | null;
    code: string;
    name: string;
    account_type: AccountType;
    normal_balance: NormalBalance;
    currency_code: string;
    is_system: boolean;
    is_active: boolean;
}

export interface AccountingPeriodItem {
    id: number;
    name: string;
    start_date: string;
    end_date: string;
    status: PeriodStatus;
    closed_at: string | null;
    reopened_at: string | null;
}

export interface JournalLineItem {
    id: number;
    chart_of_account_id: number;
    account_code: string | null;
    account_name: string | null;
    line_number: number;
    debit: string;
    credit: string;
    description: string | null;
}

export interface JournalEntryItem {
    id: number;
    accounting_period_id: number;
    period_name: string | null;
    transaction_id: number | null;
    entry_number: string;
    entry_date: string;
    currency_code: string;
    description: string;
    status: JournalStatus;
    idempotency_key: string;
    reversal_of_id: number | null;
    reversal_reason: string | null;
    total_debit: string;
    total_credit: string;
    posted_at: string | null;
    reversed_at: string | null;
    lines: JournalLineItem[];
}
