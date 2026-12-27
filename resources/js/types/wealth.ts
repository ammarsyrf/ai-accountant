export type AssetType = 'property' | 'vehicle' | 'electronics' | 'investment' | 'receivable' | 'other';
export type ValuationMethod = 'market' | 'appraisal' | 'manual' | 'cost';
export type LiabilityType = 'loan' | 'mortgage' | 'credit_card' | 'payable' | 'other';
export type LiabilityStatus = 'active' | 'paid_off' | 'closed';

export interface NetWorthSummary {
    as_of_date: string;
    currency_code: string;
    liquid_accounts: string;
    tracked_assets: string;
    total_assets: string;
    total_liabilities: string;
    net_worth: string;
    is_complete?: boolean;
    missing_count?: number;
    unconverted_by_currency?: Record<string, string>;
}

export interface AssetValuationItem {
    id: number;
    valuation_date: string;
    value: string;
    currency_code: string;
    valuation_method: ValuationMethod;
    source: string | null;
    notes: string | null;
}

export interface AssetItem {
    id: number;
    chart_of_account_id: number;
    name: string;
    asset_type: AssetType;
    acquisition_date: string;
    acquisition_cost: string;
    current_value: string;
    currency_code: string;
    description: string | null;
    is_active: boolean;
    valuations: AssetValuationItem[];
}

export interface LiabilitySnapshotItem {
    id: number;
    snapshot_date: string;
    outstanding_amount: string;
    currency_code: string;
    source: string | null;
    notes: string | null;
}

export interface LiabilityItem {
    id: number;
    chart_of_account_id: number;
    name: string;
    liability_type: LiabilityType;
    original_amount: string;
    outstanding_amount: string;
    currency_code: string;
    start_date: string;
    due_date: string | null;
    status: LiabilityStatus;
    description: string | null;
    snapshots: LiabilitySnapshotItem[];
}
