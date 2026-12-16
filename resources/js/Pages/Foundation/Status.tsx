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
import { amountPrefix, amountToneClass, formatCompactIdr, labelStatus, labelType } from '@/lib/format';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import { useTheme } from '@/lib/theme';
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
    { id: 'month', label: 'Bulan ini' },
    { id: '30d', label: '30H' },
    { id: '3m', label: '3B' },
    { id: '6m', label: '6B' },
    { id: 'ytd', label: 'YTD' },
    { id: '1y', label: '1T' },
    { id: 'all', label: 'Semua' },
];

const LIGHT_DOUGHNUT_COLORS = ['#0d9488', '#3b82f6', '#d97706', '#6366f1', '#10b981', '#64748b', '#ec4899'];
const DARK_DOUGHNUT_COLORS = ['#14b8a6', '#60a5fa', '#f59e0b', '#818cf8', '#34d399', '#94a3b8', '#f472b6'];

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
    activePeriod = 'month',
}: StatusPageProps) {
    const [activeMode, setActiveMode] = useState<'net_worth' | 'expenses'>('expenses');
    const [showAllShops, setShowAllShops] = useState(false);
    const [hideAmounts] = useHideAmounts();
    const [theme] = useTheme();
    const isDark = theme === 'dark';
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

    const formatIdr = (val: string) => {
        const num = Number(val);
        if (Number.isNaN(num)) {
            return `${baseCurrency} ${val}`;
        }
        return `${baseCurrency} ${num.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 })}`;
    };

    const showIdr = (val: string) => maskAmount(formatIdr(val), hideAmounts);
    const visibleMerchants = showAllShops ? topMerchants : topMerchants.slice(0, 5);

    const netWorthValue = dashboard?.net_worth.net_worth ?? '0.00';
    const expensesTotal = expenses?.total_expenses ?? '0.00';
    const heroValue = activeMode === 'net_worth' ? netWorthValue : expensesTotal;

    const trendSource = activeMode === 'expenses' ? dailySpending : netWorthHistory;
    const lineLabels = trendSource.length > 0
        ? trendSource.map((p) => ('date' in p ? p.date : p.as_of_date))
        : [new Date().toISOString().slice(0, 10)];
    const lineValues = trendSource.length > 0
        ? trendSource.map((p) => Number('total' in p ? p.total : p.net_worth))
        : [0];

    const lineColor = isDark ? '#14b8a6' : '#0f766e';
    const lineFill = isDark ? 'rgba(20, 184, 166, 0.16)' : 'rgba(13, 148, 136, 0.10)';
    const gridColor = isDark ? 'rgba(148, 163, 184, 0.10)' : 'rgba(87, 83, 78, 0.10)';
    const tickColor = isDark ? '#94a3b8' : '#78716c';
    const doughnutPalette = isDark ? DARK_DOUGHNUT_COLORS : LIGHT_DOUGHNUT_COLORS;

    const lineData = {
        labels: lineLabels,
        datasets: [
            {
                label: activeMode === 'expenses' ? 'Pengeluaran' : 'Kekayaan Bersih',
                data: lineValues,
                borderColor: lineColor,
                backgroundColor: lineFill,
                borderWidth: 2.25,
                tension: 0.35,
                fill: true,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHoverBackgroundColor: lineColor,
                pointHoverBorderColor: isDark ? '#131922' : '#ffffff',
                pointHoverBorderWidth: 2,
            },
        ],
    };

    const lineOptions = {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index' as const, intersect: false },
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx: { parsed: { y: number | null } }) =>
                        maskAmount(`${baseCurrency} ${Number(ctx.parsed.y ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 0 })}`, hideAmounts),
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: tickColor, font: { size: 11 }, maxTicksLimit: 8 },
            },
            y: {
                grid: { color: gridColor },
                ticks: {
                    color: tickColor,
                    font: { size: 11 },
                    callback: (value: string | number) => (hideAmounts ? '•••' : formatCompactIdr(Number(value))),
                },
            },
        },
    };

    const categories = expenses?.categories ?? [];
    const hasCategories = categories.length > 0;
    const doughnutData = {
        labels: hasCategories ? categories.map((c) => c.category_name) : ['Belum ada pengeluaran'],
        datasets: [
            {
                data: hasCategories ? categories.map((c) => Number(c.total)) : [1],
                backgroundColor: hasCategories
                    ? categories.map((_, idx) => doughnutPalette[idx % doughnutPalette.length])
                    : [isDark ? '#27272a' : '#e7e5e4'],
                borderWidth: 0,
            },
        ],
    };

    const doughnutOptions = {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '72%',
        plugins: {
            legend: { display: false },
            tooltip: {
                callbacks: {
                    label: (ctx: { label?: string; parsed: number }) =>
                        `${ctx.label ?? ''}: ${maskAmount(`${baseCurrency} ${Number(ctx.parsed ?? 0).toLocaleString('id-ID', { maximumFractionDigits: 0 })}`, hideAmounts)}`,
                },
            },
        },
    };

    return (
        <AppLayout>
            <Head title="Ringkasan" />

            <dialog
                ref={welcomeDialog}
                onCancel={closeWelcome}
                aria-labelledby="welcome-title"
                aria-describedby="welcome-description"
                className="ui-card m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto p-0 shadow-2xl backdrop:bg-stone-950/60"
            >
                <div className="relative px-6 pb-6 pt-7 sm:px-8 sm:pb-8">
                    <button
                        type="button"
                        onClick={closeWelcome}
                        aria-label="Tutup pengantar"
                        className="absolute right-4 top-4 inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-2xl text-stone-600 hover:bg-stone-100 hover:text-stone-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                    >
                        ×
                    </button>
                    <p className="text-xs font-semibold uppercase tracking-wider text-teal-800 dark:text-teal-300">
                        Selamat datang di AI Accountant
                    </p>
                    <h2 id="welcome-title" className="mt-2 max-w-sm text-2xl font-semibold leading-tight tracking-tight">
                        Seluruh transaksi Anda dalam satu tempat.
                    </h2>
                    <p id="welcome-description" className="mt-2 text-sm leading-6 ui-muted">
                        Hubungkan email finansial untuk menangkap transaksi secara otomatis, lalu tinjau hasilnya sebelum masuk ke laporan.
                    </p>

                    <div className="mt-6 space-y-4 border-t border-stone-200 pt-5 dark:border-zinc-800">
                        <div className="flex gap-3.5">
                            <span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-semibold text-teal-900 dark:bg-teal-950 dark:text-teal-300">01</span>
                            <div>
                                <h3 className="text-sm font-semibold">Kendali penuh di tangan Anda</h3>
                                <p className="mt-0.5 text-sm leading-5 ui-muted">Akses email bersifat baca-saja dan dapat diputus kapan saja melalui halaman Koneksi Email.</p>
                            </div>
                        </div>
                        <div className="flex gap-3.5">
                            <span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-semibold text-teal-900 dark:bg-teal-950 dark:text-teal-300">02</span>
                            <div>
                                <h3 className="text-sm font-semibold">Hanya pengirim finansial terdaftar</h3>
                                <p className="mt-0.5 text-sm leading-5 ui-muted">Pencarian dibatasi pada pengirim bank dan e-wallet resmi, dimulai dari 30 hari terakhir.</p>
                            </div>
                        </div>
                        <div className="flex gap-3.5">
                            <span aria-hidden="true" className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-50 text-xs font-semibold text-teal-900 dark:bg-teal-950 dark:text-teal-300">03</span>
                            <div>
                                <h3 className="text-sm font-semibold">Tinjau sebelum dibukukan</h3>
                                <p className="mt-0.5 text-sm leading-5 ui-muted">Data yang ambigu selalu masuk ke Antrean Tinjauan agar tidak mencemari buku besar.</p>
                            </div>
                        </div>
                    </div>

                    <div className="mt-6 flex items-start gap-3 ui-card-subtle px-4 py-3">
                        <span
                            aria-hidden="true"
                            className={`mt-1.5 h-2 w-2 shrink-0 rounded-full ${props.emailHealth?.connected && !props.emailHealth?.needs_reauth ? 'bg-emerald-600 dark:bg-emerald-400' : 'bg-amber-600 dark:bg-amber-400'}`}
                        />
                        <p className="text-xs leading-5 ui-muted">
                            {props.emailHealth?.needs_reauth
                                ? 'Ada koneksi email yang perlu masuk ulang. Periksa halaman Koneksi Email.'
                                : props.emailHealth?.connected
                                    ? 'Koneksi email terdeteksi. Periksa status atau jalankan sinkronisasi.'
                                    : 'Belum ada akun email terhubung. Hubungkan akun untuk mulai otomatis.'}
                        </p>
                    </div>

                    <div className="mt-6 flex flex-col gap-2 sm:flex-row">
                        <Link href="/integrations" onClick={closeWelcome} className="ui-btn-primary">
                            Lihat Koneksi Email →
                        </Link>
                        <button type="button" onClick={closeWelcome} className="ui-btn-secondary">
                            Buka Ringkasan
                        </button>
                    </div>
                </div>
            </dialog>

            {/* Hero Summary Header */}
            <header className="relative overflow-hidden ui-card p-6 sm:p-8">
                <div
                    aria-hidden="true"
                    className="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-teal-500/12 blur-3xl dark:bg-teal-400/10"
                />
                <div className="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                    <div>
                        <div className="inline-flex rounded-xl border border-stone-200/80 bg-stone-100/90 p-1 dark:border-white/[0.08] dark:bg-[#0e131b]">
                            <button
                                type="button"
                                onClick={() => setActiveMode('expenses')}
                                className={
                                    activeMode === 'expenses'
                                        ? 'min-h-10 rounded-lg bg-white px-4 text-xs font-semibold text-stone-900 shadow-xs dark:bg-[#1e2734] dark:text-zinc-50'
                                        : 'min-h-10 rounded-lg px-4 text-xs font-medium text-stone-600 hover:text-stone-900 dark:text-zinc-400 dark:hover:text-zinc-100'
                                }
                            >
                                Pengeluaran
                            </button>
                            <button
                                type="button"
                                onClick={() => setActiveMode('net_worth')}
                                className={
                                    activeMode === 'net_worth'
                                        ? 'min-h-10 rounded-lg bg-white px-4 text-xs font-semibold text-stone-900 shadow-xs dark:bg-[#1e2734] dark:text-zinc-50'
                                        : 'min-h-10 rounded-lg px-4 text-xs font-medium text-stone-600 hover:text-stone-900 dark:text-zinc-400 dark:hover:text-zinc-100'
                                }
                            >
                                Kekayaan Bersih
                            </button>
                        </div>

                        <p className="mt-6 text-xs font-medium uppercase tracking-wider ui-muted">
                            {activeMode === 'expenses' ? 'Total pengeluaran periode ini' : 'Estimasi kekayaan bersih'}
                        </p>
                        <h1 className="mt-1.5 text-4xl font-bold tracking-tight tabular-nums sm:text-5xl">
                            {showIdr(heroValue)}
                        </h1>
                        <div className="mt-4 flex flex-wrap items-center gap-2.5">
                            <span className="inline-flex items-center rounded-lg border border-stone-200/80 bg-stone-100/80 px-3 py-1.5 text-xs font-medium tabular-nums text-stone-700 dark:border-white/[0.08] dark:bg-white/[0.04] dark:text-zinc-200">
                                {postedTransactionCount} transaksi tercatat
                            </span>
                            <Link
                                href={pendingReviewCount > 0 ? '/reconciliation' : '/transactions'}
                                className="inline-flex min-h-10 items-center rounded-lg border border-teal-700/30 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 transition hover:bg-teal-100 dark:border-teal-400/30 dark:bg-teal-500/12 dark:text-teal-300 dark:hover:bg-teal-500/20"
                            >
                                {pendingReviewCount > 0 ? `${pendingReviewCount} menunggu tinjauan` : 'Semua rapi'}
                            </Link>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-1 rounded-xl border border-stone-200/80 bg-stone-100/80 p-1 dark:border-white/[0.08] dark:bg-[#0e131b]" role="group" aria-label="Pilih periode">
                        {PERIOD_OPTIONS.map((p) => (
                            <Link
                                key={p.id}
                                href={`/?period=${p.id}`}
                                className={
                                    activePeriod === p.id
                                        ? 'inline-flex min-h-10 items-center rounded-lg bg-teal-700 px-3.5 text-xs font-semibold text-white shadow-xs dark:bg-teal-500 dark:text-white'
                                        : 'inline-flex min-h-10 items-center rounded-lg px-3.5 text-xs font-medium text-stone-600 hover:bg-white/70 hover:text-stone-900 dark:text-zinc-400 dark:hover:bg-white/[0.06] dark:hover:text-zinc-100'
                                }
                            >
                                {p.label}
                            </Link>
                        ))}
                    </div>
                </div>
            </header>

            {/* Charts Row */}
            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-12">
                <section aria-labelledby="trend-heading" className="ui-card p-5 sm:p-6 lg:col-span-7">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="trend-heading" className="text-sm font-semibold">
                            {activeMode === 'expenses' ? 'Pengeluaran harian' : 'Tren kekayaan bersih'}
                        </h2>
                        <Link
                            href="/reports"
                            className="inline-flex min-h-11 items-center text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                        >
                            Laporan lengkap
                        </Link>
                    </div>
                    <div className="mt-4 h-64 w-full">
                        <Line data={lineData} options={lineOptions} />
                    </div>
                </section>

                <section aria-labelledby="categories-heading" className="ui-card p-5 sm:p-6 lg:col-span-5">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="categories-heading" className="text-sm font-semibold">
                            Pengeluaran per kategori
                        </h2>
                        <span className="text-xs font-medium tabular-nums ui-muted">
                            {showIdr(expensesTotal)}
                        </span>
                    </div>

                    <div className="mt-4 flex flex-col items-center gap-5">
                        <div className="relative h-44 w-44">
                            <Doughnut data={doughnutData} options={doughnutOptions} />
                            {hasCategories && (
                                <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                    <span className="text-[11px] ui-muted">Total</span>
                                    <span className="mt-0.5 text-sm font-bold tabular-nums">
                                        {hideAmounts ? '••••' : formatCompactIdr(Number(expensesTotal))}
                                    </span>
                                </div>
                            )}
                        </div>
                        <div className="w-full space-y-3">
                            {categories.length === 0 ? (
                                <p className="text-center text-sm ui-muted">
                                    Belum ada pengeluaran pada periode ini. Hubungkan email agar transaksi masuk otomatis.
                                </p>
                            ) : (
                                categories.map((cat, idx) => {
                                    const totalNum = Number(expensesTotal) || 1;
                                    const pct = Math.min(100, Math.round((Number(cat.total) / totalNum) * 100));

                                    return (
                                        <div key={cat.category_name}>
                                            <div className="flex items-center justify-between gap-2 text-xs">
                                                <span className="flex min-w-0 items-center gap-2 font-medium">
                                                    <TransactionIcon category={cat.category_name} size="sm" />
                                                    <span className="truncate">
                                                        {pct}% {cat.category_name === 'Uncategorized' ? 'Belum dikategorikan' : cat.category_name}
                                                    </span>
                                                </span>
                                                <span className="shrink-0 tabular-nums ui-muted">{showIdr(cat.total)}</span>
                                            </div>
                                            <div className="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-stone-200 dark:bg-zinc-800">
                                                <div
                                                    className="h-full rounded-full"
                                                    style={{
                                                        width: `${pct}%`,
                                                        backgroundColor: doughnutPalette[idx % doughnutPalette.length],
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
            </div>

            {/* Activity Row */}
            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="merchants-heading" className="ui-card p-5 sm:p-6">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="merchants-heading" className="text-sm font-semibold">
                            Merchant teratas
                        </h2>
                        {topMerchants.length > 5 && (
                            <button
                                type="button"
                                onClick={() => setShowAllShops((prev) => !prev)}
                                className="inline-flex min-h-11 items-center text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                            >
                                {showAllShops ? 'Tampilkan 5' : `Lihat semua (${topMerchants.length})`}
                            </button>
                        )}
                    </div>
                    {topMerchants.length === 0 ? (
                        <p className="mt-4 text-sm ui-muted">Belum ada pengeluaran merchant tercatat.</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-stone-200 dark:divide-zinc-800">
                            {visibleMerchants.map((m) => (
                                <li key={m.name} className="flex items-center justify-between gap-3 py-3 text-sm">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <TransactionIcon label={m.name} size="md" />
                                        <div className="min-w-0">
                                            <span className="block truncate font-medium">{m.name}</span>
                                            {typeof m.count === 'number' && (
                                                <span className="text-xs ui-muted tabular-nums">{m.count} transaksi</span>
                                            )}
                                        </div>
                                    </div>
                                    <span className="shrink-0 font-semibold tabular-nums">{showIdr(m.total)}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="recent-tx-heading" className="ui-card p-5 sm:p-6">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="recent-tx-heading" className="text-sm font-semibold">
                            Transaksi terbaru
                        </h2>
                        <Link
                            href="/transactions"
                            className="inline-flex min-h-11 items-center text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                        >
                            Lihat semua
                        </Link>
                    </div>
                    {recentTransactions.length === 0 ? (
                        <p className="mt-4 text-sm ui-muted">Belum ada transaksi tercatat.</p>
                    ) : (
                        <ul className="mt-3 divide-y divide-stone-200 dark:divide-zinc-800">
                            {recentTransactions.map((tx) => (
                                <li key={tx.id} className="text-sm">
                                    <Link
                                        href={`/transactions?transaction=${tx.id}`}
                                        className="flex min-h-14 items-center justify-between gap-3 rounded-lg px-1 py-2.5 hover:bg-stone-100 dark:hover:bg-zinc-800/70"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            <TransactionIcon
                                                label={tx.description}
                                                category={tx.category_name}
                                                type={tx.transaction_type}
                                                size="md"
                                            />
                                            <div className="min-w-0">
                                                <p className="truncate font-medium">{tx.description}</p>
                                                <p className="truncate text-xs ui-muted">
                                                    {tx.category_name ?? (tx.transaction_type === 'transfer' ? 'Pemindahan dana' : 'Belum dikategorikan')} · {tx.account_name ?? labelType(tx.transaction_type)} · {labelStatus(tx.status)}
                                                </p>
                                            </div>
                                        </div>
                                        <span className={`shrink-0 font-semibold tabular-nums ${amountToneClass(tx.transaction_type)}`}>
                                            {hideAmounts ? '' : amountPrefix(tx.transaction_type)}
                                            {showIdr(tx.amount)}
                                        </span>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            {/* Recurring */}
            <section aria-labelledby="recurring-heading" className="mt-6 ui-card p-5 sm:p-6">
                <div className="flex items-center justify-between gap-2">
                    <h2 id="recurring-heading" className="text-sm font-semibold">
                        Tagihan &amp; pemasukan rutin
                    </h2>
                    <Link
                        href="/planning"
                        className="inline-flex min-h-11 items-center text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                    >
                        Anggaran &amp; target
                    </Link>
                </div>
                {recurringItems.length === 0 ? (
                    <p className="mt-3 text-sm ui-muted">
                        Belum ada pola tagihan atau gaji rutin terdeteksi. Transaksi berulang yang sudah tercatat akan muncul di sini otomatis.
                    </p>
                ) : (
                    <ul className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                        {recurringItems.map((item) => (
                            <li
                                key={`${item.name}-${item.kind}`}
                                className="ui-card-subtle flex items-center justify-between gap-3 px-4 py-3 text-sm"
                            >
                                <div className="flex min-w-0 items-center gap-3">
                                    <TransactionIcon label={item.name} type={item.kind === 'salary' ? 'income' : 'expense'} size="md" />
                                    <div className="min-w-0">
                                        <p className="truncate font-medium">{item.name}</p>
                                        <p className="text-xs ui-muted tabular-nums">
                                            {item.kind === 'salary' ? 'Pemasukan rutin' : 'Tagihan rutin'} · {item.count}x
                                            {item.last_date ? ` · Terakhir ${item.last_date}` : ''}
                                        </p>
                                    </div>
                                </div>
                                <span className="shrink-0 font-semibold tabular-nums">{showIdr(item.amount)}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            {/* System Status */}
            <details className="mt-6 ui-card px-5 py-4 sm:px-6">
                <summary className="flex min-h-11 items-center justify-between text-xs font-semibold ui-muted">
                    <span>Informasi sistem ({appName})</span>
                    <span className="tabular-nums">{baseCurrency} · {aiEnabled ? 'AI aktif' : 'AI nonaktif'}</span>
                </summary>

                <dl className="mt-3 grid grid-cols-2 gap-4 border-t border-stone-200 pt-4 text-xs dark:border-zinc-800 sm:grid-cols-3">
                    <div>
                        <dt className="ui-muted">Tahap aktif</dt>
                        <dd className="mt-0.5 font-semibold">{milestone}</dd>
                    </div>
                    <div>
                        <dt className="ui-muted">Mata uang dasar</dt>
                        <dd className="mt-0.5 font-semibold">{baseCurrency}</dd>
                    </div>
                    <div>
                        <dt className="ui-muted">Zona waktu (DB / UI)</dt>
                        <dd className="mt-0.5 font-semibold tabular-nums">
                            {storageTimezone} / {displayTimezone}
                        </dd>
                    </div>
                    <div>
                        <dt className="ui-muted">Queue / AI</dt>
                        <dd className="mt-0.5 font-semibold">
                            {queueDriver} / {aiEnabled ? 'Aktif' : 'Nonaktif'}
                        </dd>
                    </div>
                    <div className="col-span-2">
                        <dt className="ui-muted">Catatan audit keamanan terbaru</dt>
                        <dd className="mt-0.5 font-semibold">
                            {recentAuditLogs.length === 0
                                ? 'Belum ada catatan audit.'
                                : `${recentAuditLogs.length} catatan terbaru (${recentAuditLogs[0]?.action})`}
                        </dd>
                    </div>
                </dl>
            </details>
        </AppLayout>
    );
}
