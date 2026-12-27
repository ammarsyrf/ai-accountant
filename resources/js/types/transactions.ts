export type FinancialAccountType = 'cash' | 'bank' | 'ewallet' | 'card' | 'savings' | 'investment';

export type TransactionType =
    | 'income'
    | 'expense'
    | 'transfer'
    | 'refund'
    | 'fee'
    | 'adjustment'
    | 'asset_purchase'
    | 'liability_payment'
    | 'investment';

export type TransactionStatus = 'candidate' | 'confirmed' | 'posted' | 'reversed' | 'excluded';

export interface FinancialAccountItem {
    id: number;
    chart_of_account_id: number;
    name: string;
    institution: string | null;
    account_type: FinancialAccountType;
    account_number_masked: string | null;
    currency_code: string;
    opening_balance: string;
    opening_balance_date: string | null;
    ledger_balance: string;
    is_active: boolean;
}

export interface CategoryItem {
    id: number;
    name: string;
    category_type: 'income' | 'expense';
    chart_of_account_id: number | null;
    is_system: boolean;
    is_active: boolean;
}

export interface TransactionSourceItem {
    id: number;
    source_type: string;
    source_id: number | null;
    source_reference: string | null;
    evidence_type: string;
    linked_at: string | null;
}

export interface TransactionItem {
    id: number;
    financial_account_id: number | null;
    financial_account_name: string | null;
    destination_financial_account_id: number | null;
    destination_financial_account_name: string | null;
    category_id: number | null;
    category_name: string | null;
    merchant_id: number | null;
    merchant_name: string | null;
    transaction_type: TransactionType;
    transaction_date: string;
    description: string;
    amount: string;
    currency_code: string;
    base_currency?: string;
    converted_amount?: string | null;
    fx_rate?: string | null;
    fx_rate_date?: string | null;
    fx_unavailable?: boolean;
    status: TransactionStatus;
    external_reference: string | null;
    notes: string | null;
    line_items?: Array<{ name: string; amount: string; currency: string }>;
    sources: TransactionSourceItem[];
}
