import { Head, Link, router, usePage } from '@inertiajs/react';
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
import { amountPrefix, amountToneClass, formatCompactIdr, labelAccountType, labelStatus } from '@/lib/format';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import { useTheme } from '@/lib/theme';
import type { AuditLogItem, SharedInertiaProps } from '@/types/identity';
import type { DashboardReportDto, ExpenseAnalyticsDto } from '@/types/reports';
import type { ManualBillDto } from '@/Pages/Planning/Index';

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
    fxSummary?: {
        missing_count: number;
        is_complete: boolean;
        unconverted_by_currency: Record<string, string>;
    };
    onboarding?: {
        account_count: number;
        transaction_count: number;
    };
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
        currency?: string;
        source?: 'estimate' | 'history';
    }>;
    postedTransactionCount?: number;
    unpostedTransactionCount?: number;
    pendingReviewCount?: number;
    manualBills?: ManualBillDto[];
    dueBillReminders?: Array<{
        id: number;
        name: string;
        date: string;
        amount?: string;
        currency?: string;
        status: 'past_estimate' | 'upcoming_estimate';
        origin?: 'pattern_estimate' | 'confirmed_bill';
        cycle_key?: string;
    }>;
    activePeriod?: string;
    periodFromDate?: string;
    periodToDate?: string;
    monthlySummary?: {
        income: string;
        expense: string;
        net: string;
    };
    sixMonthCashflow?: Array<{
        label: string;
        income: string;
        expense: string;
        is_current: boolean;
    }>;
    accountSummaries?: Array<{
        id: number;
        name: string;
        account_type: string;
        account_number_masked: string | null;
        currency_code: string;
        balance: string;
    }>;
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

const LIGHT_DOUGHNUT_COLORS = ['#003441', '#0F4C5C', '#4E6168', '#9A5B00', '#70787C', '#C0C8CB'];
const DARK_DOUGHNUT_COLORS = ['#9ACEE1', '#4E8EA3', '#6E858E', '#F3BC87', '#8A9295', '#40484B'];

export default function Status({
    appName,
    milestone,
    baseCurrency,
    fxSummary,
    onboarding,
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
    unpostedTransactionCount = 0,
    pendingReviewCount = 0,
    manualBills = [],
    dueBillReminders = [],
    activePeriod = 'month',
    periodFromDate,
    periodToDate,
    monthlySummary,
    sixMonthCashflow = [],
    accountSummaries = [],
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
            // Storage is optional.
        }
        welcomeDialog.current?.showModal();
    }, [welcomeKey, props.auth.user]);

    // Lightweight background sync: refresh dashboard data every 60s only while tab is visible.
    useEffect(() => {
        const id = window.setInterval(() => {
            if (document.visibilityState === 'visible') {
                router.reload();
            }
        }, 60_000);

        return () => window.clearInterval(id);
    }, []);

    const closeWelcome = () => {
        try { localStorage.setItem(welcomeKey, 'seen'); } catch { /* Storage is optional. */ }
        welcomeDialog.current?.close();
    };

    const formatRp = (val: string) => {
        const num = Number(val);
        if (Number.isNaN(num)) {
            return `${baseCurrency} ${val}`;
        }
        const prefix = baseCurrency === 'IDR' ? 'Rp ' : `${baseCurrency} `;
        const abs = Math.abs(num);
        return `${num < 0 ? '-' : ''}${prefix}${abs.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
    };

    const showRp = (val: string) => maskAmount(formatRp(val), hideAmounts);
    const visibleMerchants = showAllShops ? topMerchants : topMerchants.slice(0, 5);

    const netWorthValue = dashboard?.net_worth.net_worth ?? '0.00';
    const totalAssets = dashboard?.net_worth.total_assets ?? '0.00';
    const totalLiabilities = dashboard?.net_worth.total_liabilities ?? '0.00';
    const expensesTotal = expenses?.total_expenses ?? '0.00';

    const incomeVal = monthlySummary?.income ?? dashboard?.income_statement.total_income ?? '0.00';
    const expenseVal = monthlySummary?.expense ?? expensesTotal;
    const netVal = monthlySummary?.net ?? (Number(incomeVal) - Number(expenseVal)).toFixed(2);
    const netIsPositive = Number(netVal) >= 0;

    const trendSource = activeMode === 'expenses' ? dailySpending : netWorthHistory;
    const lineLabels = trendSource.length > 0
        ? trendSource.map((p) => ('date' in p ? p.date.slice(5) : p.as_of_date.slice(5)))
        : [new Date().toISOString().slice(5, 10)];
    const lineValues = trendSource.length > 0
        ? trendSource.map((p) => Number('total' in p ? p.total : p.net_worth))
        : [0];

    const lineColor = isDark ? '#9ACEE1' : '#003441';
    const lineFill = isDark ? 'rgba(154, 206, 225, 0.14)' : 'rgba(207, 227, 235, 0.45)';
    const gridColor = isDark ? 'rgba(64, 72, 75, 0.5)' : '#DCE4E7';
    const tickColor = isDark ? '#C0C8CB' : '#40484B';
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
                tension: 0.3,
                fill: true,
                pointRadius: 0,
                pointHoverRadius: 5,
                pointHoverBackgroundColor: lineColor,
                pointHoverBorderColor: isDark ? '#1D2021' : '#FFFFFF',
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
                        maskAmount(formatRp(String(ctx.parsed.y ?? 0)), hideAmounts),
                },
            },
        },
        scales: {
            x: {
                grid: { display: false },
                ticks: { color: tickColor, font: { size: 11, family: 'Source Code Pro, monospace' }, maxTicksLimit: 8 },
            },
            y: {
                grid: { color: gridColor },
                ticks: {
                    color: tickColor,
                    font: { size: 11, family: 'Source Code Pro, monospace' },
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
                    : [isDark ? '#282A2B' : '#E1E2E4'],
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
            tooltip: {
                callbacks: {
                    label: (ctx: { label?: string; parsed: number }) =>
                        `${ctx.label ?? ''}: ${maskAmount(formatRp(String(ctx.parsed ?? 0)), hideAmounts)}`,
                },
            },
        },
    };

    // Scale 6-month grouped bar SVG dynamically to real data
    const barMax = Math.max(
        1,
        ...sixMonthCashflow.flatMap((m) => [Number(m.income), Number(m.expense)]),
    );
    const barChartHeight = 150;
    const barBaseY = 170;
    const barIncomeColor = isDark ? '#9ACEE1' : '#003441';
    const barIncomeCurrent = isDark ? '#87BBCE' : '#0F4C5C';
    const barExpenseColor = isDark ? '#40484B' : '#C0C8CB';

    const subtitleText = periodFromDate && periodToDate
        ? `Periode ${periodFromDate} s.d. ${periodToDate} • Zona waktu ${displayTimezone}`
        : `Zona waktu ${displayTimezone}`;

    const greetingPart = (() => {
        try {
            const hour = Number(
                new Intl.DateTimeFormat('en-US', { hour: 'numeric', hour12: false, timeZone: displayTimezone }).format(new Date()),
            );
            if (hour >= 4 && hour < 11) return 'pagi';
            if (hour >= 11 && hour < 15) return 'siang';
            if (hour >= 15 && hour < 18) return 'sore';
            return 'malam';
        } catch {
            return 'datang';
        }
    })();
    const userFirstName = props.auth.user?.name?.trim().split(/\s+/)[0] || '';
    const greetingText = userFirstName
        ? `Halo, selamat ${greetingPart}, ${userFirstName}`
        : `Halo, selamat ${greetingPart}`;

    return (
        <AppLayout title="Ringkasan Keuangan" subtitle={subtitleText}>
            <Head title="Ringkasan" />

            <dialog
                ref={welcomeDialog}
                onCancel={closeWelcome}
                aria-labelledby="welcome-title"
                aria-describedby="welcome-description"
                className="ui-card m-auto max-h-[calc(100dvh-2rem)] w-[calc(100%-2rem)] max-w-xl overflow-y-auto p-0 shadow-2xl backdrop:bg-black/50"
            >
                <div className="relative px-6 pb-6 pt-7 sm:px-8 sm:pb-8">
                    <button
                        type="button"
                        onClick={closeWelcome}
                        aria-label="Tutup pengantar"
                        className="ui-btn-secondary absolute right-4 top-4 min-h-10 min-w-10 px-2 text-xl leading-none"
                    >
                        ×
                    </button>
                    <p className="st-text-primary text-xs font-semibold uppercase tracking-wider">
                        Selamat datang di AI Accountant
                    </p>
                    <h2 id="welcome-title" className="mt-2 max-w-sm text-2xl font-semibold leading-tight tracking-tight">
                        Seluruh transaksi Anda dalam satu tempat.
                    </h2>
                    <p id="welcome-description" className="mt-2 text-sm leading-6 ui-muted">
                        Mulai dengan mencatat akun dan transaksi, atau hubungkan email untuk membantu menemukan transaksi secara otomatis.
                    </p>
                    <div className="st-border mt-6 space-y-4 border-t pt-5">
                        {[
                            ['01', 'Siapkan akun keuangan', 'Periksa akun dan saldo awal agar ringkasan sesuai kondisi Anda.'],
                            ['02', 'Catat transaksi', 'Masukkan transaksi secara manual atau hubungkan email sebagai pilihan.'],
                            ['03', 'Tinjau hasil impor', 'Periksa data yang membutuhkan konfirmasi sebelum digunakan dalam laporan.'],
                        ].map(([num, heading, body]) => (
                            <div key={num} className="flex gap-3.5">
                                <span aria-hidden="true" className="ui-card-subtle flex h-8 w-8 shrink-0 items-center justify-center font-mono text-xs font-semibold">
                                    {num}
                                </span>
                                <div>
                                    <h3 className="text-sm font-semibold">{heading}</h3>
                                    <p className="mt-0.5 text-sm leading-5 ui-muted">{body}</p>
                                </div>
                            </div>
                        ))}
                    </div>
                    <div className="mt-6 flex flex-col gap-2 sm:flex-row">
                        <Link href="/transactions" onClick={closeWelcome} className="ui-btn-primary">
                            Mulai catat transaksi
                        </Link>
                        <Link href="/integrations" onClick={closeWelcome} className="ui-btn-secondary">Hubungkan email</Link>
                        <button type="button" onClick={closeWelcome} className="ui-btn-secondary">
                            Buka Ringkasan
                        </button>
                    </div>
                </div>
            </dialog>

            <div className="flex flex-col gap-3.5 sm:gap-6">
                {/* Welcome Greeting */}
                <p className="font-headline text-lg font-semibold tracking-tight sm:text-headline-md">
                    {greetingText}
                </p>

                {onboarding && onboarding.transaction_count === 0 && (
                    <section aria-labelledby="onboarding-checklist-heading" className="ui-card p-4 sm:p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 id="onboarding-checklist-heading" className="text-sm font-semibold">
                                Mulai cepat (manual atau email opsional)
                            </h2>
                            <span className="text-xs ui-muted">Saldo awal Rp 0 tetap valid</span>
                        </div>
                        <ol className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <li className="ui-card-subtle flex items-center justify-between gap-2 px-3 py-2 text-xs">
                                <span>{onboarding.account_count > 0 ? '✓' : '1.'} Akun &amp; saldo awal ({onboarding.account_count})</span>
                                <Link href="/transactions#accounts-heading" className="st-text-primary shrink-0 font-medium hover:underline">
                                    Atur
                                </Link>
                            </li>
                            <li className="ui-card-subtle flex items-center justify-between gap-2 px-3 py-2 text-xs">
                                <span>2. Catat / impor transaksi</span>
                                <Link href="/transactions#record-txn-heading" className="st-text-primary shrink-0 font-medium hover:underline">
                                    Catat
                                </Link>
                            </li>
                            <li className="ui-card-subtle flex items-center justify-between gap-2 px-3 py-2 text-xs">
                                <span>3. Koneksi email (opsional)</span>
                                <Link href="/integrations" className="st-text-primary shrink-0 font-medium hover:underline">
                                    Kelola
                                </Link>
                            </li>
                        </ol>
                    </section>
                )}

                {fxSummary && !fxSummary.is_complete && (
                    <div
                        role="status"
                        className="flex flex-wrap items-center gap-2 rounded-lg border px-4 py-2.5 text-xs"
                        style={{ borderColor: 'var(--st-warning)', color: 'var(--st-warning)' }}
                    >
                        <span className="material-symbols-outlined shrink-0 text-[18px]" aria-hidden="true">warning</span>
                        <span>
                            {fxSummary.missing_count} transaksi valas belum memiliki kurs historis sehingga belum masuk total:{' '}
                            {Object.entries(fxSummary.unconverted_by_currency)
                                .map(([cur, amt]) => `${cur} ${hideAmounts ? '••••' : amt}`)
                                .join(', ')}
                            .
                        </span>
                    </div>
                )}

                {manualBills.length > 0 && (
                    <section aria-labelledby="manual-bills-dashboard-heading" className="ui-card p-4 sm:p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2"><h2 id="manual-bills-dashboard-heading" className="text-sm font-semibold">Tagihan dan cicilan manual</h2><Link href="/planning#manual-bills-heading" className="st-text-primary text-xs font-medium">Kelola tagihan</Link></div>
                        <ul className="mt-3 space-y-4">
                            {manualBills.map((bill) => (
                                <li key={bill.id} className="min-w-0">
                                    <div className="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                                        <h3 className="min-w-0 break-words text-sm font-semibold">{bill.name}</h3>
                                        <span className="text-xs ui-muted">{bill.bill_type === 'monthly' ? 'Tagihan bulanan' : bill.bill_type === 'prepaid' ? 'Rencana isi ulang' : 'Cicilan'}{bill.remaining !== null ? ` · Sisa ${bill.remaining} kali` : ''}</span>
                                    </div>
                                    <p className="mt-1 text-xs ui-muted">{maskAmount(`Rp ${Number(bill.next_amount ?? bill.amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)} {bill.next_amount ? 'nominal dicatat' : 'rencana / bulan'}</p>
                                    <ul aria-label={`Jadwal ${bill.name}`} className="mt-3 flex max-w-full snap-x gap-2 overflow-x-auto pb-1">
                                        {bill.cycles.filter((cycle) => cycle.cycle === bill.next_cycle && !cycle.paid).map((cycle) => {
                                            const date = new Date(`${cycle.due_date}T00:00:00Z`);
                                            const month = new Intl.DateTimeFormat('id-ID', { month: 'short', year: 'numeric', timeZone: 'UTC' }).format(date);
                                            const fullDate = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric', timeZone: 'UTC' }).format(date);
                                            return <li key={cycle.cycle} className="ui-card-subtle min-w-36 shrink-0 snap-start px-3 py-2"><time dateTime={cycle.due_date} aria-label={`Jatuh tempo ${fullDate}`} className="block text-xs font-semibold">{month}</time><span className="mt-1 block text-xs ui-muted">Jatuh tempo {fullDate}</span><span className="mt-1 block text-xs ui-muted">Belum dikonfirmasi</span></li>;
                                        })}
                                    </ul>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {dueBillReminders.length > 0 && (
                    <details className="ui-card p-1"><summary className="cursor-pointer p-4 text-sm font-medium">Pola transaksi terdeteksi (perlu diperiksa)</summary>
                    <section aria-labelledby="due-bills-heading" className="ui-card p-4 sm:p-5">
                        <h2 id="due-bills-heading" className="text-sm font-semibold">Perkiraan tagihan yang perlu dicek</h2>
                        <p className="mt-1 text-xs ui-muted">Tanggal berasal dari pola transaksi, bukan bukti tagihan atau status pembayaran. Periksa sebelum bertindak.</p>
                        <ul className="mt-3 space-y-2 text-sm">
                            {dueBillReminders.map((bill) => (
                                <li key={bill.cycle_key ?? `${bill.id}-${bill.date}`} className="flex flex-wrap items-center justify-between gap-2">
                                    <span>
                                        <span className="font-medium">{bill.name}</span>
                                        {' · '}
                                        <span className="text-xs ui-muted">
                                            {bill.origin === 'confirmed_bill' ? 'Tagihan aktif' : 'Perkiraan pola'}
                                        </span>
                                        {' · '}
                                        <span>{bill.status === 'past_estimate' ? 'Perkiraan tanggal terlewat' : 'Perkiraan tanggal'}: {bill.date}</span>
                                        {bill.amount !== undefined && (
                                            <span className="ml-2 font-mono text-xs tabular-nums">
                                                {maskAmount(`${bill.currency ?? baseCurrency} ${Number(bill.amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                                            </span>
                                        )}
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => router.post(`/planning/bills/${bill.id}/dismiss`, { due_date: bill.date }, { preserveScroll: true })}
                                        className="text-xs font-medium st-text-primary hover:underline"
                                    >
                                        Tutup siklus ini
                                    </button>
                                </li>
                            ))}
                        </ul>
                        <Link href="/planning#bills-heading" className="st-text-primary mt-3 inline-block text-xs font-medium hover:underline">Lihat tagihan rutin</Link>
                    </section>
                    </details>
                )}

                {/* Period Switcher */}
                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between sm:gap-3">
                    <div className="flex flex-nowrap gap-1.5 overflow-x-auto pb-1 sm:flex-wrap sm:pb-0" role="group" aria-label="Pilih periode">
                        {PERIOD_OPTIONS.map((p) => (
                            <Link
                                key={p.id}
                                href={`/?period=${p.id}`}
                                className={`inline-flex min-h-11 shrink-0 items-center rounded-lg px-3 text-xs font-medium transition-colors sm:min-h-9 ${activePeriod === p.id ? 'st-nav-active' : 'ui-btn-secondary min-h-11 py-1.5 sm:min-h-9'}`}
                            >
                                {p.label}
                            </Link>
                        ))}
                    </div>
                    <span className="text-xs ui-muted tabular-nums">
                        {postedTransactionCount} transaksi tercatat pada periode ini
                    </span>
                </div>

                {/* Row 1: Monthly Spending hero (5) + Net Worth (4) + Actionable Cards (3) */}
                <section aria-label="Ringkasan Pengeluaran dan Kekayaan" className="grid grid-cols-2 items-stretch gap-3 sm:gap-4 xl:grid-cols-12">
                    <article className="ui-card col-span-2 flex h-full flex-col justify-between gap-3.5 p-4 sm:gap-5 sm:p-6 xl:col-span-5">
                        <header className="flex items-start justify-between gap-3">
                            <div>
                                <h1 className="text-[15px] font-semibold leading-snug" style={{ fontFamily: 'var(--font-body)' }}>
                                    {activePeriod === 'month' ? 'Pengeluaran Bulan Ini' : 'Pengeluaran Periode Ini'}
                                </h1>
                                <p className="text-xs ui-muted">
                                    Transaksi tercatat • {PERIOD_OPTIONS.find((p) => p.id === activePeriod)?.label ?? activePeriod}
                                </p>
                            </div>
                            <span className="st-badge-error inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-[11px] font-medium">
                                {baseCurrency}
                            </span>
                        </header>

                        <div>
                            <p className="text-[28px] font-semibold leading-tight tracking-tight tabular-nums sm:text-[36px]" style={{ fontFamily: 'var(--font-display)' }}>
                                {showRp(expenseVal)}
                            </p>
                            <p className="mt-1 text-xs ui-muted tabular-nums">
                                {postedTransactionCount} transaksi tercatat • {periodFromDate ?? ''} s.d. {periodToDate ?? 'Hari ini'}
                            </p>
                        </div>

                        <div className="st-border grid grid-cols-2 gap-3 border-t pt-3 sm:gap-4 sm:pt-4">
                            <div>
                                <span className="block text-[11px] font-medium ui-muted">Pemasukan</span>
                                <span className="st-text-success font-mono text-[13px] font-medium tabular-nums">
                                    {hideAmounts ? '••••' : `+${formatRp(incomeVal)}`}
                                </span>
                            </div>
                            <div>
                                <span className="block text-[11px] font-medium ui-muted">Arus Kas Bersih</span>
                                <span className={`font-mono text-[13px] font-medium tabular-nums ${netIsPositive ? 'st-text-primary' : 'st-text-error'}`}>
                                    {hideAmounts ? '••••' : `${netIsPositive ? '+' : ''}${formatRp(netVal)}`}
                                </span>
                            </div>
                        </div>
                    </article>

                    <article className="ui-card col-span-1 flex h-full min-w-0 flex-col justify-between gap-3 p-3.5 sm:gap-5 sm:p-6 xl:col-span-4">
                        <header className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="truncate text-[13px] font-semibold leading-snug sm:text-[15px]" style={{ fontFamily: 'var(--font-body)' }}>
                                    Kekayaan Bersih
                                </h2>
                                <p className="hidden text-xs ui-muted sm:block">
                                    Saldo dibukukan dan aset tercatat • {periodToDate ?? 'Hari ini'}
                                </p>
                            </div>
                            <span className="material-symbols-outlined st-text-primary shrink-0 text-[18px] sm:text-[20px]" aria-hidden="true">
                                account_balance_wallet
                            </span>
                        </header>

                        <div className="hidden flex-col gap-3 sm:flex">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-sm ui-muted">Aset Ledger</span>
                                <span className="font-mono text-[13px] font-medium tabular-nums">{showRp(totalAssets)}</span>
                            </div>
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-sm ui-muted">Total Liabilitas</span>
                                <span className="st-text-error font-mono text-[13px] font-medium tabular-nums">{showRp(totalLiabilities)}</span>
                            </div>
                        </div>

                        <div className="sm:st-border flex flex-col gap-0.5 sm:flex-row sm:items-center sm:justify-between sm:border-t sm:pt-4">
                            <span className="text-[11px] font-medium ui-muted sm:text-xs sm:text-[var(--st-on-surface)]">Total Nilai Bersih</span>
                            <span className="st-text-primary truncate text-base font-semibold tabular-nums sm:text-xl" style={{ fontFamily: 'var(--font-display)' }}>
                                {showRp(netWorthValue)}
                            </span>
                        </div>
                        {unpostedTransactionCount > 0 && (
                            <p className="text-xs ui-muted">
                                {unpostedTransactionCount} transaksi tercatat belum dibukukan. Saldo buku besar belum mencakup transaksi tersebut.{' '}
                                <Link href="/transactions" className="st-text-primary underline">Lihat transaksi</Link>
                            </p>
                        )}
                    </article>

                    <article className="ui-card col-span-1 flex h-full min-w-0 flex-col justify-between gap-3 p-3.5 sm:gap-4 sm:p-6 xl:col-span-3">
                        <div className="flex items-start justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-[15px] font-semibold" style={{ fontFamily: 'var(--font-body)' }}>Antrean Review</h2>
                                <p className="text-xs ui-muted tabular-nums">
                                    {pendingReviewCount} kandidat butuh konfirmasi
                                </p>
                            </div>
                            <span className={`${pendingReviewCount > 0 ? 'st-badge-warning' : 'st-badge-success'} inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-medium`}>
                                <span className="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true" />
                                {pendingReviewCount > 0 ? 'Perlu Review' : 'Bersih'}
                            </span>
                        </div>
                        <div className="st-border flex items-center justify-between border-t pt-2.5 text-xs">
                            <span className="ui-muted">Gmail &amp; Dokumen</span>
                            <Link href="/reconciliation" className="st-text-primary inline-flex min-h-11 items-center font-medium hover:underline sm:min-h-0">
                                Tinjau Antrean
                            </Link>
                        </div>
                    </article>
                </section>

                {/* Row 2: 6-Month Cashflow Bar Chart (7) + Account Balances (5) — Stitch exact */}
                <section aria-label="Tren Arus Kas dan Saldo Akun" className="grid grid-cols-1 items-stretch gap-4 xl:grid-cols-12">
                    <article className="ui-card flex h-full flex-col justify-between gap-5 p-6 xl:col-span-7">
                        <header className="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h2 className="text-lg font-semibold" style={{ fontFamily: 'var(--font-body)' }}>
                                    Tren Arus Kas (6 Bulan)
                                </h2>
                                <p className="text-xs ui-muted">Perbandingan pemasukan dan pengeluaran tercatat</p>
                            </div>
                            <div className="flex items-center gap-4 text-xs ui-muted">
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: barIncomeColor }} aria-hidden="true" />
                                    Pemasukan
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <span className="h-2.5 w-2.5 rounded-sm" style={{ backgroundColor: barExpenseColor }} aria-hidden="true" />
                                    Pengeluaran
                                </span>
                            </div>
                        </header>

                        <div className="w-full overflow-x-auto">
                            <svg viewBox="0 0 640 210" className="h-auto w-full min-w-[420px]" role="img" aria-label="Grafik batang arus kas 6 bulan terakhir">
                                {[0, 0.33, 0.66, 1].map((step) => {
                                    const y = barBaseY - step * barChartHeight;
                                    const labelVal = step === 0 ? '0' : formatCompactIdr(barMax * step).replace('Rp', '');
                                    return (
                                        <g key={step}>
                                            <line x1="56" y1={y} x2="624" y2={y} stroke={step === 0 ? tickColor : gridColor} strokeOpacity={step === 0 ? 0.5 : 1} strokeWidth="1" />
                                            <text x="48" y={y + 4} textAnchor="end" fill={tickColor} fontFamily="Source Code Pro, monospace" fontSize="10">
                                                {hideAmounts && step > 0 ? '••' : labelVal}
                                            </text>
                                        </g>
                                    );
                                })}

                                {(sixMonthCashflow.length > 0 ? sixMonthCashflow : [{ label: 'Des', income: '0', expense: '0', is_current: true }]).map((m, i) => {
                                    const slotWidth = (624 - 64) / Math.max(1, sixMonthCashflow.length || 1);
                                    const cx = 64 + slotWidth * i + slotWidth / 2;
                                    const inH = Math.max(2, (Number(m.income) / barMax) * barChartHeight);
                                    const exH = Math.max(2, (Number(m.expense) / barMax) * barChartHeight);
                                    return (
                                        <g key={`${m.label}-${i}`}>
                                            <rect
                                                x={cx - 24}
                                                y={barBaseY - inH}
                                                width="21"
                                                height={inH}
                                                rx="4"
                                                fill={m.is_current ? barIncomeCurrent : barIncomeColor}
                                            >
                                                <title>{`${m.label} Pemasukan: ${showRp(m.income)}`}</title>
                                            </rect>
                                            <rect
                                                x={cx + 3}
                                                y={barBaseY - exH}
                                                width="21"
                                                height={exH}
                                                rx="4"
                                                fill={barExpenseColor}
                                            >
                                                <title>{`${m.label} Pengeluaran: ${showRp(m.expense)}`}</title>
                                            </rect>
                                            <text
                                                x={cx}
                                                y="194"
                                                textAnchor="middle"
                                                fill={tickColor}
                                                fontWeight={m.is_current ? 600 : 400}
                                                fontFamily="Instrument Sans, sans-serif"
                                                fontSize="12"
                                            >
                                                {m.label}{m.is_current ? '*' : ''}
                                            </text>
                                        </g>
                                    );
                                })}
                            </svg>
                        </div>
                    </article>

                    <article className="ui-card flex h-full min-w-0 flex-col justify-between gap-4 p-4 sm:p-6 xl:col-span-5">
                        <header className="flex items-center justify-between gap-2">
                            <div className="min-w-0">
                                <h2 className="text-lg font-semibold" style={{ fontFamily: 'var(--font-body)' }}>
                                    Saldo Akun Keuangan
                                </h2>
                                <p className="text-xs ui-muted">Saldo berdasarkan transaksi tercatat dan dibukukan; hanya akun dengan saldo ditampilkan.</p>
                            </div>
                            <Link href="/transactions" className="st-text-primary inline-flex min-h-11 shrink-0 items-center text-xs font-medium hover:underline sm:min-h-0">
                                Lihat Semua
                            </Link>
                        </header>

                        {accountSummaries.length === 0 ? (
                            <p className="py-6 text-sm ui-muted">
                                Belum ada akun keuangan bersaldo. Catat saldo awal atau transaksi di halaman Transaksi.
                            </p>
                        ) : (
                            <div className="-mx-1 flex snap-x snap-mandatory gap-3 overflow-x-auto px-1 pb-2 sm:mx-0 sm:grid sm:grid-cols-2 sm:overflow-visible sm:px-0 sm:pb-0">
                                {accountSummaries.map((acc) => (
                                    <Link
                                        key={acc.id}
                                        href="/transactions"
                                        className="ui-card-subtle flex min-w-[76%] shrink-0 snap-start flex-col gap-1 p-3.5 transition-colors hover:border-[#003441] sm:min-w-0 sm:shrink sm:p-3 dark:hover:border-[#9ACEE1]"
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="truncate text-sm font-semibold">{acc.name}</span>
                                            <span className="shrink-0 font-mono text-[11px] ui-muted">
                                                {acc.account_number_masked ?? labelAccountType(acc.account_type)}
                                            </span>
                                        </div>
                                        <span className="font-mono text-[13px] font-medium tabular-nums">
                                            {showRp(acc.balance)}
                                        </span>
                                    </Link>
                                ))}
                            </div>
                        )}
                    </article>
                </section>

                {/* Row 3: Daily Trend Line Chart (6) + Expense Composition Doughnut (6) — Stitch exact */}
                <section aria-label="Grafik Garis dan Komposisi Pengeluaran" className="grid grid-cols-1 items-stretch gap-4 lg:grid-cols-12">
                    <article className="ui-card flex h-full flex-col justify-between gap-4 p-6 lg:col-span-6">
                        <header className="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 className="text-lg font-semibold" style={{ fontFamily: 'var(--font-body)' }}>
                                    {activeMode === 'expenses' ? 'Pengeluaran harian' : 'Tren kekayaan bersih'}
                                </h2>
                                <p className="text-xs ui-muted">Pergerakan nominal pada periode terpilih</p>
                            </div>
                            <div className="ui-card-subtle inline-flex p-0.5">
                                <button
                                    type="button"
                                    onClick={() => setActiveMode('expenses')}
                                    className={`min-h-8 rounded-md px-2.5 text-xs font-medium ${activeMode === 'expenses' ? 'st-nav-active' : 'st-nav-idle'}`}
                                >
                                    Pengeluaran
                                </button>
                                <button
                                    type="button"
                                    onClick={() => setActiveMode('net_worth')}
                                    className={`min-h-8 rounded-md px-2.5 text-xs font-medium ${activeMode === 'net_worth' ? 'st-nav-active' : 'st-nav-idle'}`}
                                >
                                    Kekayaan
                                </button>
                            </div>
                        </header>
                        <div className="h-56 w-full">
                            <Line key={`line-${theme}-${activeMode}`} data={lineData} options={lineOptions} />
                        </div>
                    </article>

                    <article className="ui-card flex h-full flex-col justify-between gap-4 p-6 lg:col-span-6">
                        <header className="flex items-center justify-between gap-2">
                            <div>
                                <h2 className="text-lg font-semibold" style={{ fontFamily: 'var(--font-body)' }}>
                                    Pengeluaran per kategori
                                </h2>
                                <p className="text-xs ui-muted">Distribusi periode aktif</p>
                            </div>
                            <span className="font-mono text-[13px] font-medium tabular-nums">
                                {showRp(expensesTotal)}
                            </span>
                        </header>

                        <div className="flex min-w-0 flex-col items-center gap-5 2xl:flex-row">
                            <div className="relative h-40 w-40 shrink-0 sm:h-44 sm:w-44">
                                <Doughnut key={`doughnut-${theme}`} data={doughnutData} options={doughnutOptions} />
                                {hasCategories && (
                                    <div className="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center">
                                        <span className="text-base font-semibold" style={{ fontFamily: 'var(--font-display)' }}>
                                            {categories.length} Kategori
                                        </span>
                                        <span className="text-[11px] ui-muted tabular-nums">
                                            {hideAmounts ? '••••' : formatCompactIdr(Number(expensesTotal))}
                                        </span>
                                    </div>
                                )}
                            </div>

                            <div className="flex w-full min-w-0 flex-1 flex-col gap-2.5">
                                {categories.length === 0 ? (
                                    <p className="text-sm ui-muted">
                                        Belum ada pengeluaran pada periode ini.
                                    </p>
                                ) : (
                                    categories.map((cat, idx) => {
                                        const totalNum = Number(expensesTotal) || 1;
                                        const pct = Math.min(100, Math.round((Number(cat.total) / totalNum) * 100));
                                        return (
                                            <div key={cat.category_name} className="flex min-w-0 items-center justify-between gap-2 text-xs">
                                                <span className="flex min-w-0 items-center gap-2">
                                                    <span
                                                        className="h-2.5 w-2.5 shrink-0 rounded-sm"
                                                        style={{ backgroundColor: doughnutPalette[idx % doughnutPalette.length] }}
                                                        aria-hidden="true"
                                                    />
                                                    <span className="truncate font-medium">
                                                        {cat.category_name === 'Uncategorized' ? 'Belum dikategorikan' : cat.category_name}
                                                    </span>
                                                </span>
                                                <span className="shrink-0 whitespace-nowrap font-mono ui-muted tabular-nums">
                                                    {pct}% • {showRp(cat.total)}
                                                </span>
                                            </div>
                                        );
                                    })
                                )}
                            </div>
                        </div>
                    </article>
                </section>

                {/* Row 4: Recent Transactions Table (Stitch 01._dashboard parity) */}
                <section aria-labelledby="recent-tx-heading" className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 id="recent-tx-heading" className="text-title-lg font-title">
                                Transaksi Terbaru
                            </h2>
                            <p className="text-body-sm ui-muted">Catatan terbaru beserta keterlacakan akun &amp; status</p>
                        </div>
                        <Link href="/transactions" className="st-text-primary text-label-md font-label hover:underline">
                            Lihat Semua Transaksi
                        </Link>
                    </div>

                    {recentTransactions.length === 0 ? (
                        <div className="ui-card p-6 text-body-md ui-muted">Belum ada transaksi tercatat.</div>
                    ) : (
                        <>
                            {/* Mobile compact list: nominal always visible without horizontal scroll */}
                            <ul className="ui-card divide-y md:hidden" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                {recentTransactions.map((tx) => (
                                    <li key={tx.id} className="st-border">
                                        <Link
                                            href={`/transactions?transaction=${tx.id}`}
                                            className="flex min-h-14 items-center justify-between gap-3 px-3.5 py-2.5 active:bg-[var(--st-surface-low)]"
                                        >
                                            <div className="flex min-w-0 items-center gap-2.5">
                                                <TransactionIcon
                                                    label={tx.description}
                                                    category={tx.category_name}
                                                    type={tx.transaction_type}
                                                    size="sm"
                                                />
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-medium">{tx.description}</p>
                                                    <p className="truncate text-[11px] ui-muted tabular-nums">
                                                        {tx.transaction_date ?? '—'} • {tx.account_name ?? (tx.category_name ?? '—')}
                                                    </p>
                                                </div>
                                            </div>
                                            <span className={`shrink-0 whitespace-nowrap font-mono text-xs font-semibold tabular-nums ${amountToneClass(tx.transaction_type)}`}>
                                                {hideAmounts ? '' : amountPrefix(tx.transaction_type)}
                                                {showRp(tx.amount)}
                                            </span>
                                        </Link>
                                    </li>
                                ))}
                            </ul>

                            {/* Tablet/Desktop full table */}
                            <div className="ui-card hidden w-full overflow-x-auto md:block">
                            <table className="w-full border-collapse text-left">
                                <thead className="st-border border-b" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                    <tr>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted whitespace-nowrap">Tanggal</th>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Deskripsi / Merchant</th>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted whitespace-nowrap">Akun Keuangan</th>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted whitespace-nowrap">Kategori</th>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted whitespace-nowrap">Status</th>
                                        <th scope="col" className="px-4 py-3 text-right text-label-md font-label ui-muted whitespace-nowrap">Nominal</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                    {recentTransactions.map((tx) => {
                                        const isSuccess = tx.status === 'posted' || tx.status === 'confirmed';
                                        return (
                                            <tr key={tx.id} className="st-border transition-colors hover:bg-[var(--st-surface-low)]">
                                                <td className="px-4 py-3 text-body-sm ui-muted tabular-nums whitespace-nowrap">
                                                    {tx.transaction_date ?? '—'}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <Link href={`/transactions?transaction=${tx.id}`} className="flex items-center gap-2.5 text-body-md font-medium hover:underline">
                                                        <TransactionIcon
                                                            label={tx.description}
                                                            category={tx.category_name}
                                                            type={tx.transaction_type}
                                                            size="sm"
                                                        />
                                                        <span className="truncate">{tx.description}</span>
                                                    </Link>
                                                </td>
                                                <td className="px-4 py-3 text-body-sm ui-muted whitespace-nowrap">
                                                    {tx.account_name ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 text-body-sm ui-muted whitespace-nowrap">
                                                    {tx.category_name ?? (tx.transaction_type === 'transfer' ? 'Pemindahan dana' : 'Belum dikategorikan')}
                                                </td>
                                                <td className="px-4 py-3 whitespace-nowrap">
                                                    <span className={`${isSuccess ? 'st-badge-success' : 'st-badge-warning'} inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-label-sm font-label`}>
                                                        <span
                                                            className="h-1.5 w-1.5 rounded-full shrink-0"
                                                            style={{ backgroundColor: isSuccess ? 'var(--st-success)' : 'var(--st-warning)' }}
                                                            aria-hidden="true"
                                                        />
                                                        {labelStatus(tx.status)}
                                                    </span>
                                                </td>
                                                <td className={`px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap ${amountToneClass(tx.transaction_type)}`}>
                                                    {hideAmounts ? '' : amountPrefix(tx.transaction_type)}
                                                    {showRp(tx.amount)}
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                        </>
                    )}
                </section>

                {/* Top Merchants (Compact grid) */}
                {topMerchants.length > 0 && (
                    <section aria-labelledby="merchants-heading" className="ui-card p-4 sm:p-6">
                        <div className="flex items-center justify-between gap-2">
                            <h2 id="merchants-heading" className="text-title-md font-title">
                                Merchant teratas
                            </h2>
                            {topMerchants.length > 5 && (
                                <button
                                    type="button"
                                    onClick={() => setShowAllShops((prev) => !prev)}
                                    className="st-text-primary inline-flex min-h-11 items-center text-label-md font-label hover:underline sm:min-h-0"
                                >
                                    {showAllShops ? 'Tampilkan 5' : `Lihat semua (${topMerchants.length})`}
                                </button>
                            )}
                        </div>
                        <ul className="-mx-1 mt-4 flex snap-x snap-mandatory gap-2.5 overflow-x-auto px-1 pb-2 sm:mx-0 sm:grid sm:grid-cols-3 sm:gap-3 sm:overflow-visible sm:px-0 sm:pb-0 lg:grid-cols-5">
                            {visibleMerchants.map((m) => (
                                <li key={m.name} className="ui-card-subtle flex min-w-[56%] shrink-0 snap-start flex-col justify-between gap-2 p-3.5 text-sm sm:min-w-0 sm:shrink">
                                    <div className="flex min-w-0 items-center gap-2.5">
                                        <TransactionIcon label={m.name} size="sm" />
                                        <span className="truncate font-medium">{m.name}</span>
                                    </div>
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-body-sm ui-muted tabular-nums">
                                            {typeof m.count === 'number' ? `${m.count}x` : ''}
                                        </span>
                                        <span className="font-mono text-mono-sm font-medium tabular-nums">{showRp(m.total)}</span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {/* Recurring */}
                {recurringItems.length > 0 && (
                    <details className="ui-card p-1"><summary className="cursor-pointer p-4 text-sm font-medium">Pola transaksi lainnya</summary>
                    <section aria-labelledby="recurring-heading" className="ui-card p-4 sm:p-6">
                        <div className="flex items-center justify-between gap-2">
                            <h2 id="recurring-heading" className="text-base font-semibold" style={{ fontFamily: 'var(--font-body)' }}>
                                Tagihan &amp; pemasukan rutin
                            </h2>
                            <Link href="/planning" className="st-text-primary inline-flex min-h-11 shrink-0 items-center text-xs font-medium hover:underline sm:min-h-0">
                                Anggaran &amp; target
                            </Link>
                        </div>
                        <ul className="-mx-1 mt-4 flex snap-x snap-mandatory gap-2.5 overflow-x-auto px-1 pb-2 sm:mx-0 sm:grid sm:grid-cols-2 sm:gap-3 sm:overflow-visible sm:px-0 sm:pb-0 lg:grid-cols-3">
                            {recurringItems.map((item) => (
                                <li
                                    key={`${item.name}-${item.kind}`}
                                    className="ui-card-subtle flex min-w-[82%] shrink-0 snap-start items-center justify-between gap-3 px-4 py-3 text-sm sm:min-w-0 sm:shrink"
                                >
                                    <div className="flex min-w-0 items-center gap-3">
                                        <TransactionIcon label={item.name} type={item.kind === 'salary' ? 'income' : 'expense'} size="md" />
                                        <div className="min-w-0">
                                            <p className="truncate font-medium">{item.name}</p>
                                            <p className="text-xs ui-muted tabular-nums">
                                                {item.source === 'estimate' ? 'Perkiraan tagihan' : 'Pola transaksi'}
                                                {item.source !== 'estimate' ? ` • ${item.count}x` : ''}
                                                {item.last_date ? ` • ${item.source === 'estimate' ? 'Perkiraan tanggal' : 'Terakhir'}: ${item.last_date}` : ''}
                                            </p>
                                        </div>
                                    </div>
                                    <span className="shrink-0 font-mono text-[13px] font-medium tabular-nums">{maskAmount(`${item.currency ?? baseCurrency} ${Number(item.amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                    </details>
                )}

                {/* Collapsible System Info */}
                <details className="ui-card px-5 py-3.5">
                    <summary className="flex min-h-9 items-center justify-between text-xs font-medium ui-muted">
                        <span>Informasi sistem ({appName})</span>
                        <span className="font-mono tabular-nums">{baseCurrency} • {aiEnabled ? 'AI aktif' : 'AI nonaktif'}</span>
                    </summary>
                    <dl className="st-border mt-3 grid grid-cols-2 gap-4 border-t pt-4 text-xs sm:grid-cols-4">
                        <div>
                            <dt className="ui-muted">Tahap aktif</dt>
                            <dd className="mt-0.5 font-medium">{milestone}</dd>
                        </div>
                        <div>
                            <dt className="ui-muted">Mata uang dasar</dt>
                            <dd className="mt-0.5 font-medium">{baseCurrency}</dd>
                        </div>
                        <div>
                            <dt className="ui-muted">Zona waktu</dt>
                            <dd className="mt-0.5 font-mono font-medium tabular-nums">{storageTimezone} / {displayTimezone}</dd>
                        </div>
                        <div>
                            <dt className="ui-muted">Queue / AI</dt>
                            <dd className="mt-0.5 font-medium">{queueDriver} / {aiEnabled ? 'Aktif' : 'Nonaktif'}</dd>
                        </div>
                        <div className="col-span-2 sm:col-span-4">
                            <dt className="ui-muted">Catatan audit keamanan terbaru</dt>
                            <dd className="mt-0.5 font-medium">
                                {recentAuditLogs.length === 0
                                    ? 'Belum ada catatan audit.'
                                    : `${recentAuditLogs.length} catatan terbaru (${recentAuditLogs[0]?.action})`}
                            </dd>
                        </div>
                    </dl>
                </details>
            </div>
        </AppLayout>
    );
}
