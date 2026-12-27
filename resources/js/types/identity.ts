export interface AuthUser {
    id: number;
    name: string;
    email: string;
    timezone: string;
    locale: string;
    last_login_at: string | null;
    created_at: string | null;
}

export interface AuditLogItem {
    id: number;
    action: string;
    auditable_type: string | null;
    auditable_id: number | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    correlation_id: string | null;
    created_at: string | null;
}

export interface QuickAddAccountOption {
    id: number;
    name: string;
    account_type: string;
}

export interface EmailHealth {
    connected: number;
    needs_reauth: number;
    never_synced: number;
    failed_syncs: number;
    last_synced_at: string | null;
}

export interface SharedInertiaProps {
    auth: {
        user: AuthUser | null;
    };
    flash: {
        status: string | null;
    };
    quickAddAccounts?: QuickAddAccountOption[];
    emailHealth?: EmailHealth;
    pendingReviewCount?: number;
    googleAuthAvailable?: boolean;
    googleRedirectUri?: string;
    [key: string]: unknown;
}
