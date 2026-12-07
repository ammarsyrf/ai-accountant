import { Head, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type { DashboardReportDto, ExpenseAnalyticsDto } from '@/types/reports';

export interface ReportsPageProps {
    report: DashboardReportDto;
    expenses: ExpenseAnalyticsDto;
}

export default function Index({ report, expenses }: ReportsPageProps) {
    const [fromDate, setFromDate] = useState(report.period.from_date);
    const [toDate, setToDate] = useState(report.period.to_date);

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/reports', { from_date: fromDate, to_date: toDate }, { preserveState: true });
    };

    const currency = report.income_statement.currency;

    return (
        <AppLayout>
            <Head title="Financial Reports" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Financial reports and dashboard
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Ledger-reconciled Income Statement, Balance Sheet, Cash Flow, and Expense analytics. Historical date filters are reproducible directly from posted journal entries.
            </p>

            <form onSubmit={applyFilter} className="mt-6 flex flex-wrap items-end gap-4 rounded-lg border border-stone-300 bg-white p-4">
                <div>
                    <label htmlFor="report-from" className="block text-xs font-medium text-stone-700">
                        From date
                    </label>
                    <input
                        id="report-from"
                        type="date"
                        value={fromDate}
                        onChange={(e) => setFromDate(e.target.value)}
                        className="mt-1 block min-h-11 rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    />
                </div>
                <div>
                    <label htmlFor="report-to" className="block text-xs font-medium text-stone-700">
                        To date (As of)
                    </label>
                    <input
                        id="report-to"
                        type="date"
                        value={toDate}
                        onChange={(e) => setToDate(e.target.value)}
                        className="mt-1 block min-h-11 rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex min-h-11 items-center rounded-md bg-stone-900 px-4 py-2 text-sm font-medium text-white hover:bg-stone-800"
                >
                    Update period
                </button>
            </form>

            <section aria-labelledby="kpi-heading" className="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-4">
                <h2 id="kpi-heading" className="sr-only">Financial summary</h2>
                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Net Income</p>
                    <p className="mt-1 text-lg font-semibold text-stone-900">
                        {currency} {report.income_statement.net_income}
                    </p>
                </div>
                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Total Assets (Ledger)</p>
                    <p className="mt-1 text-lg font-semibold text-stone-900">
                        {currency} {report.balance_sheet.total_assets}
                    </p>
                </div>
                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Closing Cash</p>
                    <p className="mt-1 text-lg font-semibold text-stone-900">
                        {currency} {report.cash_flow.closing_cash}
                    </p>
                </div>
                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Total Net Worth</p>
                    <p className="mt-1 text-lg font-semibold text-stone-900">
                        {report.net_worth.currency_code} {report.net_worth.net_worth}
                    </p>
                </div>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="is-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <h2 id="is-heading" className="text-base font-semibold text-stone-900">
                        Income Statement ({report.income_statement.from_date} to {report.income_statement.to_date})
                    </h2>
                    <div className="mt-4 space-y-2 text-sm text-stone-800">
                        <div className="flex justify-between">
                            <span>Total Income</span>
                            <span className="font-semibold">{currency} {report.income_statement.total_income}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Total Expenses</span>
                            <span className="font-semibold">{currency} {report.income_statement.total_expenses}</span>
                        </div>
                        <div className="flex justify-between border-t border-stone-200 pt-2 font-semibold text-stone-900">
                            <span>Net Income</span>
                            <span>{currency} {report.income_statement.net_income}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="bs-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <div className="flex items-center justify-between">
                        <h2 id="bs-heading" className="text-base font-semibold text-stone-900">
                            Balance Sheet (as of {report.balance_sheet.as_of_date})
                        </h2>
                        <span className="rounded bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-900">
                            {report.balance_sheet.is_balanced ? 'Balanced' : 'Unbalanced'}
                        </span>
                    </div>
                    <div className="mt-4 space-y-2 text-sm text-stone-800">
                        <div className="flex justify-between">
                            <span>Assets</span>
                            <span className="font-semibold">{currency} {report.balance_sheet.total_assets}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Liabilities</span>
                            <span className="font-semibold">{currency} {report.balance_sheet.total_liabilities}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Equity (incl. Retained Earnings)</span>
                            <span className="font-semibold">{currency} {report.balance_sheet.total_equity}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="cf-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <h2 id="cf-heading" className="text-base font-semibold text-stone-900">
                        Cash Flow
                    </h2>
                    <div className="mt-4 space-y-2 text-sm text-stone-800">
                        <div className="flex justify-between">
                            <span>Opening Cash</span>
                            <span>{currency} {report.cash_flow.opening_cash}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Cash Inflows</span>
                            <span>{currency} {report.cash_flow.inflows}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Cash Outflows</span>
                            <span>{currency} {report.cash_flow.outflows}</span>
                        </div>
                        <div className="flex justify-between border-t border-stone-200 pt-2 font-semibold text-stone-900">
                            <span>Closing Cash</span>
                            <span>{currency} {report.cash_flow.closing_cash}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="exp-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <h2 id="exp-heading" className="text-base font-semibold text-stone-900">
                        Expenses by category ({currency} {expenses.total_expenses})
                    </h2>
                    {expenses.categories.length === 0 ? (
                        <p className="mt-4 text-sm text-stone-600">No posted expenses in this period.</p>
                    ) : (
                        <ul className="mt-4 space-y-2 text-sm text-stone-800">
                            {expenses.categories.map((cat) => (
                                <li key={cat.category_name} className="flex justify-between">
                                    <span>{cat.category_name} ({cat.count})</span>
                                    <span className="font-medium">{currency} {cat.total}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
