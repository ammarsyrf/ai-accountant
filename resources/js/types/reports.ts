export interface AccountReportLine {
    code: string;
    name: string;
    amount: string;
}

export interface IncomeStatementDto {
    from_date: string;
    to_date: string;
    currency: string;
    income_accounts: AccountReportLine[];
    expense_accounts: AccountReportLine[];
    total_income: string;
    total_expenses: string;
    net_income: string;
}

export interface BalanceSheetDto {
    as_of_date: string;
    currency: string;
    assets: AccountReportLine[];
    liabilities: AccountReportLine[];
    equity: AccountReportLine[];
    retained_earnings: string;
    total_assets: string;
    total_liabilities: string;
    total_equity: string;
    is_balanced: boolean;
}

export interface CashFlowDto {
    from_date: string;
    to_date: string;
    currency: string;
    opening_cash: string;
    inflows: string;
    outflows: string;
    net_cash_flow: string;
    closing_cash: string;
}

export interface DashboardReportDto {
    period: { from_date: string; to_date: string };
    income_statement: IncomeStatementDto;
    balance_sheet: BalanceSheetDto;
    cash_flow: CashFlowDto;
    net_worth: {
        currency_code: string;
        total_assets: string;
        total_liabilities: string;
        net_worth: string;
    };
}

export interface ExpenseAnalyticsDto {
    from_date: string;
    to_date: string;
    currency: string;
    total_expenses: string;
    categories: Array<{
        category_name: string;
        total: string;
        count: number;
    }>;
}
