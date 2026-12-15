import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type { DashboardReportDto, ExpenseAnalyticsDto } from '@/types/reports';

export interface ReportsPageProps {
    report: DashboardReportDto;
    expenses: ExpenseAnalyticsDto;
    transactionSummary: { income: string; expenses: string; net: string; count: number; unposted_count: number };
}

export default function Index({ report, expenses, transactionSummary }: ReportsPageProps) {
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

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Financial reports and dashboard
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Review imported transactions and your posted accounting reports for the selected period.
            </p>

            <form onSubmit={applyFilter} className="mt-6 flex flex-wrap items-end gap-4 rounded-lg border border-blue-900 bg-[#0f172a] p-4">
                <div>
                    <label htmlFor="report-from" className="block text-xs font-medium text-slate-300">
                        From date
                    </label>
                    <input
                        id="report-from"
                        type="date"
                        value={fromDate}
                        onChange={(e) => setFromDate(e.target.value)}
                        className="mt-1 block min-h-11 rounded-md border border-blue-900 bg-[#0f172a] px-3 py-2 text-sm text-white"
                    />
                </div>
                <div>
                    <label htmlFor="report-to" className="block text-xs font-medium text-slate-300">
                        To date (As of)
                    </label>
                    <input
                        id="report-to"
                        type="date"
                        value={toDate}
                        onChange={(e) => setToDate(e.target.value)}
                        className="mt-1 block min-h-11 rounded-md border border-blue-900 bg-[#0f172a] px-3 py-2 text-sm text-white"
                    />
                </div>
                <button
                    type="submit"
                    className="inline-flex min-h-11 items-center rounded-md bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800"
                >
                    Update period
                </button>
            </form>

            <section aria-labelledby="activity-heading" className="mt-6 rounded-xl border border-sky-800 bg-sky-950/30 p-5">
                <div className="flex flex-wrap items-start justify-between gap-3"><div><h2 id="activity-heading" className="text-base font-semibold text-white">Transaction activity</h2><p className="mt-1 text-xs leading-5 text-slate-300">Confirmed and posted income and expenses · {transactionSummary.count} counted transactions in this period. Transfers are not income or expenses.</p></div><Link href="/transactions" className="text-xs font-semibold text-sky-300 hover:underline">View transactions →</Link></div>
                <div className="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">{[['Income', transactionSummary.income], ['Expenses', transactionSummary.expenses], ['Income minus expenses', transactionSummary.net]].map(([label, value]) => <div key={label} className="rounded-lg bg-slate-950/50 px-4 py-3"><p className="text-xs text-slate-400">{label}</p><p className="mt-1 text-lg font-semibold text-white">{currency} {Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 })}</p></div>)}</div>
                {transactionSummary.unposted_count > 0 && <p className="mt-4 text-xs leading-5 text-sky-100">{transactionSummary.unposted_count} confirmed transactions are not yet posted to the ledger. The accounting reports below use posted journal entries only, so their totals can differ.</p>}
            </section>
            <h2 className="mt-8 text-base font-semibold text-white">Accounting reports <span className="text-xs font-normal text-slate-400">· posted journals only</span></h2>
            <section aria-labelledby="kpi-heading" className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-4">
                <h2 id="kpi-heading" className="sr-only">Financial summary</h2>
                <div className="rounded-lg border border-blue-900 bg-[#0f172a] p-4">
                    <p className="text-xs font-medium text-slate-400">Net Income</p>
                    <p className="mt-1 text-lg font-semibold text-white">
                        {currency} {report.income_statement.net_income}
                    </p>
                </div>
                <div className="rounded-lg border border-blue-900 bg-[#0f172a] p-4">
                    <p className="text-xs font-medium text-slate-400">Total Assets (Ledger)</p>
                    <p className="mt-1 text-lg font-semibold text-white">
                        {currency} {report.balance_sheet.total_assets}
                    </p>
                </div>
                <div className="rounded-lg border border-blue-900 bg-[#0f172a] p-4">
                    <p className="text-xs font-medium text-slate-400">Closing Cash</p>
                    <p className="mt-1 text-lg font-semibold text-white">
                        {currency} {report.cash_flow.closing_cash}
                    </p>
                </div>
                <div className="rounded-lg border border-blue-900 bg-[#0f172a] p-4">
                    <p className="text-xs font-medium text-slate-400">Total Net Worth</p>
                    <p className="mt-1 text-lg font-semibold text-white">
                        {report.net_worth.currency_code} {report.net_worth.net_worth}
                    </p>
                </div>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="is-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="is-heading" className="text-base font-semibold text-white">
                        Income Statement ({report.income_statement.from_date} to {report.income_statement.to_date})
                    </h2>
                    <div className="mt-4 space-y-2 text-sm text-slate-100">
                        <div className="flex justify-between">
                            <span>Total Income</span>
                            <span className="font-semibold">{currency} {report.income_statement.total_income}</span>
                        </div>
                        <div className="flex justify-between">
                            <span>Total Expenses</span>
                            <span className="font-semibold">{currency} {report.income_statement.total_expenses}</span>
                        </div>
                        <div className="flex justify-between border-t border-blue-950 pt-2 font-semibold text-white">
                            <span>Net Income</span>
                            <span>{currency} {report.income_statement.net_income}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="bs-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <div className="flex items-center justify-between">
                        <h2 id="bs-heading" className="text-base font-semibold text-white">
                            Balance Sheet (as of {report.balance_sheet.as_of_date})
                        </h2>
                        <span className="rounded bg-sky-100 px-2 py-0.5 text-xs font-medium text-blue-950">
                            {report.balance_sheet.is_balanced ? 'Balanced' : 'Unbalanced'}
                        </span>
                    </div>
                    <div className="mt-4 space-y-2 text-sm text-slate-100">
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

                <section aria-labelledby="cf-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="cf-heading" className="text-base font-semibold text-white">
                        Cash Flow
                    </h2>
                    <div className="mt-4 space-y-2 text-sm text-slate-100">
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
                        <div className="flex justify-between border-t border-blue-950 pt-2 font-semibold text-white">
                            <span>Closing Cash</span>
                            <span>{currency} {report.cash_flow.closing_cash}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="exp-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="exp-heading" className="text-base font-semibold text-white">
                        Expenses by category ({currency} {expenses.total_expenses})
                    </h2>
                    {expenses.categories.length === 0 ? (
                        <p className="mt-4 text-sm text-slate-400">No confirmed or posted expenses in this period.</p>
                    ) : (
                        <ul className="mt-4 space-y-2 text-sm text-slate-100">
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
