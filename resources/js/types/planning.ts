export interface BudgetItemDto {
    id: number;
    category_id: number | null;
    category_name: string | null;
    name: string;
    period_type: string;
    start_date: string;
    end_date: string;
    amount_limit: string;
    spent_amount: string;
    remaining_amount: string;
    utilization_percent: string;
    alert_threshold_percent: number;
    is_over_budget: boolean;
    is_near_limit: boolean;
    currency_code: string;
    is_active: boolean;
}

export interface FinancialGoalItemDto {
    id: number;
    linked_financial_account_id: number | null;
    name: string;
    target_amount: string;
    current_amount: string;
    remaining_amount: string;
    progress_percent: string;
    currency_code: string;
    target_date: string | null;
    status: string;
    notes: string | null;
}
