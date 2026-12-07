export interface ImportRowDto {
    id: number;
    row_number: number;
    raw_data: Record<string, string>;
    normalized_data: Record<string, string | null> | null;
    validation_errors: string[];
    duplicate_key: string | null;
    status: string;
    transaction_id: number | null;
}

export interface ImportBatchDto {
    id: number;
    source_account_id: number | null;
    filename: string | null;
    checksum: string | null;
    status: string;
    headers: string[];
    mapping: Record<string, string | null>;
    totals: {
        total_rows: number;
        valid_rows: number;
        invalid_rows: number;
        duplicate_rows: number;
        committed_rows: number;
    };
    opening_balance_amount: string | null;
    opening_balance_date: string | null;
    committed_at: string | null;
    created_at: string | null;
    rows?: ImportRowDto[];
}

export interface ImportAccountOption {
    id: number;
    name: string;
    currency_code: string;
    opening_balance: string;
}
