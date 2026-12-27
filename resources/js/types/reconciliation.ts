export interface ReconciliationTransactionSummaryDto {
    id: number;
    transaction_type: string;
    transaction_date: string | null;
    amount: string | null;
    currency_code: string;
    description: string | null;
    status: string;
    external_reference: string | null;
    notes?: string | null;
    financial_account_id?: number | null;
    category_id?: number | null;
    merchant_name: string | null;
    account_name: string | null;
    category_name: string | null;
}

export interface ReconciliationOptionAccount {
    id: number;
    name: string;
    account_type: string;
}

export interface ReconciliationOptionCategory {
    id: number;
    name: string;
    category_type: string;
}

export interface ReconciliationMatchItemDto {
    id: number;
    extraction_item_id: number | null;
    source_transaction_id: number | null;
    matched_transaction_id: number | null;
    match_type: string;
    status: string;
    confidence: string | null;
    reason: string | null;
    candidate_transaction_ids: number[];
    resolved_at: string | null;
    extraction_item: {
        id: number;
        transaction_type: string;
        merchant: string | null;
        description?: string | null;
        transaction_date: string | null;
        amount: string | null;
        currency: string;
        payment_method?: string | null;
        payment_status?: string | null;
        suggested_category?: string | null;
        reference: string | null;
        line_items?: Array<{ name: string; amount: string; currency: string }>;
        source_subject?: string | null;
        source_sender?: string | null;
        source_snippet?: string | null;
        source_received_at?: string | null;
        document_name?: string | null;
    } | null;
    matched_transaction?: ReconciliationTransactionSummaryDto | null;
    source_transaction?: ReconciliationTransactionSummaryDto | null;
}
