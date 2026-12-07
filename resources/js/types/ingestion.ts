export interface AttachmentMetadataItem {
    filename: string;
    mime_type: string;
    size: number;
    external_attachment_id: string;
}

export interface SourceMessageItem {
    id: number;
    connected_account_id: number;
    account_email: string | null;
    provider: string | null;
    external_message_id: string;
    thread_id: string | null;
    sender: string | null;
    subject: string | null;
    received_at: string | null;
    snippet: string | null;
    has_attachments: boolean;
    attachment_count: number;
    attachment_metadata: AttachmentMetadataItem[];
    processing_status: string;
}

export interface IngestionEventItem {
    id: number;
    connected_account_id: number;
    source_message_id: number;
    sync_run_id: number | null;
    idempotency_key: string;
    event_type: string;
    status: string;
    metadata: Record<string, unknown>;
    processed_at: string | null;
    created_at: string | null;
}
