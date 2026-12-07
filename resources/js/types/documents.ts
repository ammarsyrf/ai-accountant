export interface DocumentItem {
    id: number;
    source_message_id: number | null;
    original_filename: string;
    mime_type: string;
    file_size: number;
    checksum_sha256: string;
    document_type: string;
    status: string;
    extracted_text: string | null;
    extraction_metadata: Record<string, unknown>;
    extraction_error: string | null;
    extracted_at: string | null;
    created_at: string | null;
}
