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
        transaction_date: string | null;
        amount: string | null;
        currency: string;
        reference: string | null;
    } | null;
}
