import { Head, Link } from '@inertiajs/react';
import {
    ArcElement,
    CategoryScale,
    Chart as ChartJS,
    Filler,
    Legend,
    LinearScale,
    LineElement,
    PointElement,
    Tooltip,
} from 'chart.js';
import { useState } from 'react';
import { Doughnut, Line } from 'react-chartjs-2';
import TransactionIcon from '@/Components/TransactionIcon';
import AppLayout from '@/Layouts/AppLayout';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { AuditLogItem } from '@/types/identity';
import type { DashboardReportDto, ExpenseAnalyticsDto } from '@/types/reports';

ChartJS.register(
    CategoryScale,
    LinearScale,
    PointElement,
    LineElement,
    ArcElement,
    Filler,
    Tooltip,
    Legend,
);

export interface StatusPageProps {
    appName: string;
    milestone: string;
    baseCurrency: string;
    storageTimezone: string;
    displayTimezone: string;
    queueDriver: string;
    aiEnabled: boolean;
    recentAuditLogs: AuditLogItem[];
    dashboard?: DashboardReportDto;
    expenses?: ExpenseAnalyticsDto;
    netWorthHistory?: Array<{
        as_of_date: string;
        net_worth: string;
    }>;
    dailySpending?: Array<{
        date: string;
        total: string;
    }>;
    recentTransactions?: Array<{
        id: number;
        description: string;
        transaction_type: string;
        transaction_date: string | null;
        amount: string;
        currency_code: string;
        status: string;
        account_name: string | null;
        category_name: string | null;
    }>;
    topMerchants?: Array<{
        name: string;
        count?: number;
        total: string;
    }>;
    recurringItems?: Array<{
        name: string;
        kind: 'bill' | 'salary';
        count: number;
        last_date: string | null;
        amount: string;
    }>;
    postedTransactionCount?: number;
    pendingReviewCount?: number;
    activePeriod?: string;
}

const PERIOD_OPTIONS = [
    { id: '30d', label: '30D' },
    { id: '3m', label: '3M' },
    { id: '6m', label: '6M' },
    { id: 'ytd', label: 'YTD' },
    { id: '1y', label: '1Y' },
    { id: 'all', label: 'ALL' },
];

const DOUGHNUT_COLORS = ['#38bdf8', '#1d4ed8', '#7dd3fc', '#1e3a8a', '#e2e8f0', '#334155'];

export default function Status({
    appName,
    milestone,
    baseCurrency,
    storageTimezone,
    displayTimezone,
    queueDriver,
    aiEnabled,
    recentAuditLogs,
    dashboard,
    expenses,
    netWorthHistory = [],
    dailySpending = [],
    recentTransactions = [],
    topMerchants = [],
    recurringItems = [],
    postedTransactionCount = 0,
    pendingReviewCount = 0,
    activePeriod = '30d',
}: StatusPageProps) {
    const [activeMode, setActiveMode] = useState<'net_worth' | 'expenses'>('expenses');
    const [showAllShops, setShowAllShops] = useState(false);
    const [hideAmounts] = useHideAmounts();

    const showIdr = (val: string) => maskAmount(formatIdr(val), hideAmounts);
    const visibleMerchants = showAllShops ? topMerchants : topMerchants.slice(0, 5);

    const netWorthValue = dashboard?.net_worth.net_worth ?? '0.00';
    const expensesTotal = expenses?.total_expenses ?? '0.00';
    const heroValue = activeMode === 'net_worth' ? netWorthValue : expensesTotal;

    const formatIdr = (val: string) => {
        const num = Number(val);
        if (Number.isNaN(num)) {
            return `${baseCurrency} ${val}`;
        }
        return `${baseCurrency} ${num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
    };

    const trendSource = activeMode === 'expenses' ? dailySpending : netWorthHistory;

    const lineLabels = trendSource.length > 0
        ? trendSource.map((p) => ('date' in p ? p.date : p.as_of_date))
        : [new Date().toISOString().slice(0, 10)];

    const lineValues = trendSource.length > 0
        ? trendSource.map((p) => Number('total' in p ? p.total : p.net_worth))
        : [0];

    const lineData = {
        labels: lineLabels,
        datasets: [
            {
                label: activeMode === 'expenses' ? 'Spending' : 'Net Worth',
                data: lineValues,
                borderColor: '#38bdf8',
                backgroundColor: 'rgba(56, 189, 248, 0.16)',
                borderWidth: 2,
                tension: 0.35,
                fill: true,
                pointRadius: 3,
                pointBackgroundColor: '#7dd3fc',
            },
        ],
    };

    const lineOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: { display: false },
        },
        scales: {
            x: {
                grid: { color: 'rgba(148, 163, 184, 0.12)' },
                ticks: { color: '#94a3b8', font: { size: 11 } },
            },
            y: {
                grid: { color: 'rgba(148, 163, 184, 0.14)' },
                ticks: { color: '#94a3b8', font: { size: 11 } },
            },
        },
    };

    const categories = expenses?.categories ?? [];
    const hasCategories = categories.length > 0;
    const doughnutData = {
        labels: hasCategories ? categories.map((c) => c.category_name) : ['No expenses yet'],
        datasets: [
            {
                data: hasCategories ? categories.map((c) => Number(c.total)) : [1],
                backgroundColor: hasCategories
                    ? categories.map((_, idx) => DOUGHNUT_COLORS[idx % DOUGHNUT_COLORS.length])
                    : ['#1e293b'],
                borderWidth: 0,
            },
        ],
    };

    const doughnutOptions = {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '70%',
        plugins: {
            legend: { display: false },
        },
    };

    return (
        <AppLayout darkCanvas>
            <Head title="Home" />

            <div className="flex flex-col items-center text-center">
                <div className="inline-flex rounded-full border border-blue-900 bg-[#0f172a] p-1">
                    <button
                        type="button"
                        onClick={() => setActiveMode('net_worth')}
                        className={activeMode === 'net_worth'
                            ? 'rounded-full bg-sky-400 px-5 py-1.5 text-xs font-semibold text-slate-950'
                            : 'rounded-full px-5 py-1.5 text-xs font-medium text-slate-300 hover:text-white'}
                    >
                        Net worth
                    </button>
                    <button
                        type="button"
                        onClick={() => setActiveMode('expenses')}
                        className={activeMode === 'expenses'
                            ? 'rounded-full bg-sky-400 px-5 py-1.5 text-xs font-semibold text-slate-950'
                            : 'rounded-full px-5 py-1.5 text-xs font-medium text-slate-300 hover:text-white'}
                    >
                        Expenses
                    </button>
                </div>

                <div className="mt-3 flex flex-wrap justify-center gap-1.5">
                    {PERIOD_OPTIONS.map((p) => (
                        <Link
                            key={p.id}
                            href={`/?period=${p.id}`}
                            className={activePeriod === p.id
                                ? 'rounded-full bg-blue-900 px-3 py-1 text-[11px] font-semibold text-sky-300 border border-sky-400/40'
                                : 'rounded-full px-3 py-1 text-[11px] font-medium text-slate-400 hover:bg-[#0f172a] hover:text-white'}
                        >
                            {p.label}
                        </Link>
                    ))}
                </div>

                <h1 className="mt-6 text-4xl font-semibold tracking-tight text-white tabular-nums sm:text-5xl">
                    {showIdr(heroValue)}
                </h1>
                <div className="mt-3 flex flex-wrap items-center justify-center gap-2">
                    <span className="inline-flex items-center rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-1 text-xs text-sky-200">
                        {postedTransactionCount} transactions recorded
                    </span>
                    <Link
                        href={pendingReviewCount > 0 ? '/reconciliation' : '/transactions'}
                        className="inline-flex items-center rounded-full border border-sky-400/40 bg-blue-950 px-3.5 py-1 text-xs font-medium text-sky-300 hover:bg-blue-900"
                    >
                        {pendingReviewCount} transactions waiting to be reviewed
                    </Link>
                </div>
            </div>

            <section aria-labelledby="trend-heading" className="mt-8 rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                <div className="flex items-center justify-between">
                    <h2 id="trend-heading" className="text-sm font-semibold text-white">
                        {activeMode === 'expenses' ? 'Daily spending' : 'Net worth trend'}
                    </h2>
                    <Link href="/reports" className="text-xs font-medium text-sky-400 hover:underline">
                        Full reports
                    </Link>
                </div>
                <div className="mt-4 h-52 w-full">
                    <Line data={lineData} options={lineOptions} />
                </div>
            </section>

            <section aria-labelledby="categories-heading" className="mt-6 rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                <div className="flex items-center justify-between">
                    <h2 id="categories-heading" className="text-sm font-semibold text-white">
                        Spend by category
                    </h2>
                    <span className="text-xs text-sky-200">
                        {showIdr(expensesTotal)}
                    </span>
                </div>

                <div className="mt-5 grid grid-cols-1 items-center gap-6 sm:grid-cols-12">
                    <div className="mx-auto h-40 w-40 sm:col-span-4">
                        <Doughnut data={doughnutData} options={doughnutOptions} />
                    </div>
                    <div className="space-y-3 sm:col-span-8">
                        {categories.length === 0 ? (
                            <p className="text-sm text-slate-300">
                                No expenses recorded in this period yet. Connect your email so transactions arrive on their own.
                            </p>
                        ) : (
                            categories.map((cat, idx) => {
                                const totalNum = Number(expensesTotal) || 1;
                                const pct = Math.min(100, Math.round((Number(cat.total) / totalNum) * 100));

                                return (
                                    <div key={cat.category_name}>
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="flex items-center gap-2 font-medium text-white">
                                                <TransactionIcon category={cat.category_name} size="sm" />
                                                {cat.category_name}
                                            </span>
                                            <span className="tabular-nums text-sky-200">{showIdr(cat.total)}</span>
                                        </div>
                                        <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-slate-800">
                                            <div
                                                className="h-full rounded-full"
                                                style={{
                                                    width: `${pct}%`,
                                                    backgroundColor: DOUGHNUT_COLORS[idx % DOUGHNUT_COLORS.length],
                                                }}
                                            />
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="merchants-heading" className="rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 id="merchants-heading" className="text-sm font-semibold text-white">
                            Top merchants
                        </h2>
                        {topMerchants.length > 5 && (
                            <button
                                type="button"
                                onClick={() => setShowAllShops((prev) => !prev)}
                                className="text-xs font-medium text-sky-400 hover:underline"
                            >
                                {showAllShops ? 'Show top 5' : `See all (${topMerchants.length})`}
                            </button>
                        )}
                    </div>
                    {topMerchants.length === 0 ? (
                        <p className="mt-4 text-sm text-slate-300">No merchant expenses recorded yet.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-blue-950">
                            {visibleMerchants.map((m) => (
                                <li key={m.name} className="flex items-center justify-between py-2.5 text-sm">
                                    <div className="flex min-w-0 items-center gap-3 pr-3">
                                        <TransactionIcon label={m.name} size="md" />
                                        <div className="min-w-0">
                                            <span className="block truncate text-white">{m.name}</span>
                                            {typeof m.count === 'number' && (
                                                <span className="text-[11px] text-slate-400">{m.count}x transactions</span>
                                            )}
                                        </div>
                                    </div>
                                    <span className="font-medium tabular-nums text-sky-300">{showIdr(m.total)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="recent-tx-heading" className="rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 id="recent-tx-heading" className="text-sm font-semibold text-white">
                            Recent transactions
                        </h2>
                        <Link href="/transactions" className="text-xs font-medium text-sky-400 hover:underline">
                            View all
                        </Link>
                    </div>
                    {recentTransactions.length === 0 ? (
                        <p className="mt-4 text-sm text-slate-300">No transactions recorded yet.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-blue-950">
                            {recentTransactions.map((tx) => (
                                <li key={tx.id} className="flex items-center justify-between py-2.5 text-sm">
                                    <div className="flex min-w-0 items-center gap-3 pr-3">
                                        <TransactionIcon
                                            label={tx.description}
                                            category={tx.category_name}
                                            type={tx.transaction_type}
                                            size="md"
                                        />
                                        <div className="min-w-0">
                                            <p className="truncate font-medium text-white">{tx.description}</p>
                                            <p className="text-xs text-slate-400">
                                                {tx.transaction_date} | {tx.account_name ?? tx.transaction_type}
                                            </p>
                                        </div>
                                    </div>
                                    <span className="font-medium tabular-nums text-sky-300">
                                        {showIdr(tx.amount)}
                                    </span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <section aria-labelledby="recurring-heading" className="mt-6 rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                <div className="flex items-center justify-between">
                    <h2 id="recurring-heading" className="text-sm font-semibold text-white">
                        Bills &amp; salary (recurring)
                    </h2>
                    <Link href="/planning" className="text-xs font-medium text-sky-400 hover:underline">
                        Budgets &amp; goals
                    </Link>
                </div>
                {recurringItems.length === 0 ? (
                    <p className="mt-3 text-sm text-slate-300">
                        No recurring bills or salary patterns detected yet. Repeating posted transactions appear here automatically.
                    </p>
                ) : (
                    <ul className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {recurringItems.map((item) => (
                            <li
                                key={`${item.name}-${item.kind}`}
                                className="flex items-center justify-between rounded-xl border border-blue-950 bg-[#090d16] px-4 py-3 text-sm"
                            >
                                <div className="flex min-w-0 items-center gap-3 pr-3">
                                    <TransactionIcon label={item.name} type={item.kind === 'salary' ? 'income' : 'expense'} size="md" />
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-white">{item.name}</p>
                                        <p className="text-xs text-slate-400">
                                            {item.kind === 'salary' ? 'Recurring income' : 'Recurring bill'} | {item.count}x
                                            {item.last_date ? ` | Last ${item.last_date}` : ''}
                                        </p>
                                    </div>
                                </div>
                                <span className="font-medium tabular-nums text-sky-300">{showIdr(item.amount)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section
                aria-labelledby="runtime-heading"
                className="mt-6 rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6"
            >
                <h2 id="runtime-heading" className="text-sm font-semibold text-white">
                    System status ({appName})
                </h2>

                <dl className="mt-4 grid grid-cols-2 gap-4 text-xs sm:grid-cols-3">
                    <div>
                        <dt className="text-slate-400">Active milestone</dt>
                        <dd className="mt-0.5 font-medium text-white">{milestone}</dd>
                    </div>
                    <div>
                        <dt className="text-slate-400">Base currency</dt>
                        <dd className="mt-0.5 font-medium text-white">{baseCurrency}</dd>
                    </div>
                    <div>
                        <dt className="text-slate-400">Timezones (DB / UI)</dt>
                        <dd className="mt-0.5 font-medium text-white">
                            {storageTimezone} / {displayTimezone}
                        </dd>
                    </div>
                    <div>
                        <dt className="text-slate-400">Queue / AI</dt>
                        <dd className="mt-0.5 font-medium text-white">
                            {queueDriver} / {aiEnabled ? 'Enabled' : 'Disabled'}
                        </dd>
                    </div>
                    <div className="col-span-2">
                        <dt className="text-slate-400">Recent security audit events</dt>
                        <dd className="mt-0.5 font-medium text-white">
                            {recentAuditLogs.length === 0
                                ? 'No audit events recorded yet.'
                                : `${recentAuditLogs.length} recent events logged (${recentAuditLogs[0]?.action})`}
                        </dd>
                    </div>
                </dl>
            </section>
        </AppLayout>
    );
}
