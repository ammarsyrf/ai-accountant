import { Head, Link, usePage } from '@inertiajs/react';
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
import { useEffect, useRef, useState } from 'react';
import { Doughnut, Line } from 'react-chartjs-2';
import TransactionIcon from '@/Components/TransactionIcon';
import AppLayout from '@/Layouts/AppLayout';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { AuditLogItem, SharedInertiaProps } from '@/types/identity';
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
    const { props } = usePage<SharedInertiaProps>();
    const welcomeDialog = useRef<HTMLDialogElement>(null);
    const welcomeKey = `email-welcome-v1-${props.auth.user?.id}`;

    useEffect(() => {
        if (!props.auth.user) return;
        try {
            if (localStorage.getItem(welcomeKey)) return;
        } catch {
            // Still show the introduction when browser storage is unavailable.
        }
        welcomeDialog.current?.showModal();
    }, [welcomeKey, props.auth.user]);

    const closeWelcome = () => {
        try { localStorage.setItem(welcomeKey, 'seen'); } catch { /* Storage is optional. */ }
        welcomeDialog.current?.close();
    };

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

            <dialog ref={welcomeDialog} onCancel={closeWelcome} aria-labelledby="welcome-title" aria-describedby="welcome-description" className="m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto rounded-3xl border border-slate-700/80 bg-[#0b1426] p-0 text-white shadow-[0_24px_90px_rgba(0,0,0,0.55)] backdrop:bg-slate-950/75 backdrop:backdrop-blur-sm">
                <div className="relative overflow-hidden px-6 pb-6 pt-7 sm:px-9 sm:pb-8 sm:pt-9">
                    <div aria-hidden="true" className="pointer-events-none absolute -right-20 -top-32 h-64 w-64 rounded-full bg-sky-500/10 blur-3xl" />
                    <button type="button" onClick={closeWelcome} aria-label="Close welcome" className="absolute right-5 top-5 flex h-9 w-9 items-center justify-center rounded-full text-slate-400 transition hover:bg-white/10 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400">
                        <span aria-hidden="true" className="text-2xl leading-none">×</span>
                    </button>
                    <div className="relative flex h-12 w-12 items-center justify-center rounded-2xl border border-sky-400/25 bg-sky-400/10 text-sky-300">
                        <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" className="h-6 w-6"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m4 7 8 6 8-6"/></svg>
                    </div>
                    <p className="relative mt-5 text-[11px] font-bold uppercase tracking-[0.18em] text-sky-400">Welcome to AI Accountant</p>
                    <h2 id="welcome-title" className="relative mt-2 max-w-sm text-2xl font-semibold leading-tight tracking-tight sm:text-3xl">Your transactions, all in one place.</h2>
                    <p id="welcome-description" className="relative mt-3 max-w-md text-sm leading-6 text-slate-400">Bring your financial emails together and turn them into transactions you can review.</p>

                    <div className="relative mt-6 space-y-4 border-t border-slate-700/60 pt-5">
                        <div className="flex gap-4"><span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sky-400/10 text-xs font-semibold text-sky-300">01</span><div><h3 className="text-sm font-semibold text-slate-100">You stay in control</h3><p className="mt-1 text-sm leading-5 text-slate-400">Google asks for read-only Gmail access. Manage or disconnect it anytime in Email connections.</p></div></div>
                        <div className="flex gap-4"><span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sky-400/10 text-xs font-semibold text-sky-300">02</span><div><h3 className="text-sm font-semibold text-slate-100">We look for financial emails</h3><p className="mt-1 text-sm leading-5 text-slate-400">Only registered financial senders are searched, starting with the last 30 days.</p></div></div>
                        <div className="flex gap-4"><span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-sky-400/10 text-xs font-semibold text-sky-300">03</span><div><h3 className="text-sm font-semibold text-slate-100">Review what we find</h3><p className="mt-1 text-sm leading-5 text-slate-400">Matching messages are processed for transactions. Check your sync status if nothing appears yet.</p></div></div>
                    </div>
                    <div className="relative mt-6 flex items-start gap-3 rounded-xl border border-slate-700/70 bg-slate-800/50 px-4 py-3">
                        <span aria-hidden="true" className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${props.emailHealth?.connected && !props.emailHealth?.needs_reauth ? 'bg-emerald-400' : 'bg-amber-400'}`} />
                        <p className="text-xs leading-5 text-slate-300">{props.emailHealth?.needs_reauth ? 'An email connection needs you to sign in again. Check Email connections.' : props.emailHealth?.connected ? 'Email connection found. Check its status or start a sync.' : 'No email connected yet. Connect an account to get started.'}</p>
                    </div>
                    <div className="relative mt-6 flex flex-col gap-2 sm:flex-row">
                        <Link href="/integrations" onClick={closeWelcome} className="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-sky-400 px-5 text-sm font-semibold text-slate-950 transition hover:bg-sky-300 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400">View email connections <span aria-hidden="true">→</span></Link>
                        <button type="button" onClick={closeWelcome} className="min-h-11 rounded-xl px-5 text-sm font-semibold text-slate-300 transition hover:bg-white/5 hover:text-white focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-sky-400">Explore dashboard</button>
                    </div>
                </div>
            </dialog>

            <div className="mx-auto w-full max-w-2xl">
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
                    <div className="mx-auto h-40 w-40 sm:col-span-12">
                        <Doughnut data={doughnutData} options={doughnutOptions} />
                    </div>
                    <div className="space-y-4 sm:col-span-12">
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
                                                {pct}% {cat.category_name === 'Uncategorized' ? 'Not sorted yet' : cat.category_name}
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

            <div className="mt-6 grid grid-cols-1 gap-6">
                <section aria-labelledby="merchants-heading" className="rounded-2xl border border-blue-950 bg-[#0f172a] p-5 sm:p-6">
                    <div className="flex items-center justify-between">
                        <h2 id="merchants-heading" className="text-sm font-semibold text-white">
                            Top shops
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
                                                <span className="text-[11px] text-slate-400">{m.count} {m.count === 1 ? 'transaction' : 'transactions'}</span>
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
                            Recent payments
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
                            <li key={tx.id} className="text-sm"><Link href={`/transactions?transaction=${tx.id}`} className="flex items-center justify-between rounded-lg py-2.5 hover:bg-slate-800/60">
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
                                                {tx.category_name ?? 'Not sorted'} · {tx.account_name ?? tx.transaction_type} · {tx.status}
                                            </p>
                                        </div>
                                    </div>
                                    <span className="font-medium tabular-nums text-sky-300">
                                        {(tx.transaction_type === 'expense' || tx.transaction_type === 'fee') && !hideAmounts ? '−' : ''}{showIdr(tx.amount)}
                                    </span>
                                </Link></li>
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
            </div>
        </AppLayout>
    );
}
