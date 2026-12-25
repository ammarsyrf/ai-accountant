export type IntegrationProvider = 'gmail' | 'outlook' | 'bank' | 'ewallet' | 'marketplace';
export type ConnectionStatus = 'active' | 'reauth_required' | 'disconnected' | 'error';
export type SyncRunStatus = 'queued' | 'running' | 'completed' | 'failed';

export interface ConnectedAccountItem {
    id: number;
    provider: IntegrationProvider;
    display_name: string;
    email_address: string | null;
    provider_account_id: string | null;
    scopes: string[];
    status: ConnectionStatus;
    token_expires_at: string | null;
    last_synced_at: string | null;
}

export interface SyncRunItem {
    id: number;
    connected_account_id: number;
    status: SyncRunStatus;
    items_scanned: number;
    items_processed: number;
    error_code: string | null;
    error_message: string | null;
    correlation_id: string | null;
    started_at: string | null;
    finished_at: string | null;
    created_at: string | null;
}

export interface AccountDiagnostics {
    messages_processed: number;
    messages_queued: number;
    messages_failed: number;
    needs_review: number;
    total_transactions: number;
}
