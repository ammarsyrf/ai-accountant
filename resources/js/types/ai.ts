export interface ExtractionItemDto {
    id: number;
    transaction_type: string;
    merchant: string | null;
    transaction_date: string | null;
    amount: string | null;
    currency: string;
    description: string | null;
    payment_status: string | null;
    payment_method: string | null;
    reference: string | null;
    tax_amount: string | null;
    fee_amount: string | null;
    suggested_category: string | null;
    confidence: string | null;
}

export interface ExtractionResultDto {
    id: number;
    document_id: number | null;
    source_message_id: number | null;
    provider: string;
    model: string;
    prompt_version: string;
    schema_version: string;
    confidence: string | null;
    validation_status: string;
    validation_errors: string[];
    error_code: string | null;
    error_message: string | null;
    processed_at: string | null;
    items?: ExtractionItemDto[];
}

export interface AiUsageSummary {
    requests: number;
    tokens: number;
    daily_request_limit: number;
    daily_token_limit: number;
}
