import { Head, Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type { DashboardReportDto, ExpenseAnalyticsDto } from '@/types/reports';

export interface ReportsPageProps {
    report: DashboardReportDto;
    expenses: ExpenseAnalyticsDto;
    transactionSummary: {
        base_currency?: string;
        income: string;
        expenses: string;
        net: string;
        count: number;
        unposted_count: number;
        is_complete?: boolean;
        missing_count?: number;
        unconverted_by_currency?: Record<string, string>;
    };
}

export default function Index({ report, expenses, transactionSummary }: ReportsPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const [hideAmounts] = useHideAmounts();
    const [fromDate, setFromDate] = useState(report.period.from_date);
    const [toDate, setToDate] = useState(report.period.to_date);
    const [activeTab, setActiveTab] = useState<'all' | 'pnl' | 'balance-sheet' | 'cashflow'>('all');

    const applyFilter = (e: React.FormEvent) => {
        e.preventDefault();
        router.get('/reports', { from_date: fromDate, to_date: toDate }, { preserveState: true });
    };

    const currency = report.income_statement.currency;
    const txNetNum = Number(transactionSummary.net);

    return (
        <AppLayout title={t('reports.title', activeLocale)} subtitle={t('reports.subtitle', activeLocale)}>
            <Head title={t('reports.title', activeLocale)} />

            <h1 className="sr-only">Laporan keuangan</h1>

            <div className="flex flex-col gap-6">
                {/* Report Integrity Notice (Stitch 09._laporan_keuangan parity) */}
                <div
                    className="flex flex-wrap items-center justify-between gap-3 rounded-lg px-4 py-3 text-body-sm"
                    style={{ backgroundColor: 'var(--st-secondary-container)', color: 'var(--st-on-surface)' }}
                >
                    <div className="flex items-center gap-3">
                        <span className="material-symbols-outlined shrink-0 text-[20px] st-text-primary" aria-hidden="true">fact_check</span>
                        <p>
                            Ringkasan aktivitas menghitung seluruh transaksi terkonfirmasi/terposting. Laporan akuntansi di bawah hanya menghitung jurnal berstatus posted.
                        </p>
                    </div>
                    <span className={`${report.balance_sheet.is_balanced ? 'st-badge-success' : 'st-badge-error'} inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-label-sm font-label shrink-0`}>
                        <span
                            className="h-1.5 w-1.5 rounded-full"
                            style={{ backgroundColor: report.balance_sheet.is_balanced ? 'var(--st-success)' : 'var(--st-error)' }}
                            aria-hidden="true"
                        />
                        {report.balance_sheet.is_balanced ? t('reports.balanced', activeLocale) : t('reports.unbalanced', activeLocale)}
                    </span>
                </div>

                {transactionSummary.is_complete === false && (
                    <div
                        className="flex flex-wrap items-center gap-2 rounded-lg border px-4 py-2.5 text-body-sm"
                        style={{ borderColor: 'var(--st-warning)', color: 'var(--st-warning)' }}
                        role="status"
                    >
                        <span className="material-symbols-outlined shrink-0 text-[18px]" aria-hidden="true">warning</span>
                        <span>
                            {t('fx.partial_warning', activeLocale)}{' '}
                            {Object.entries(transactionSummary.unconverted_by_currency ?? {})
                                .map(([cur, amt]) => `${cur} ${hideAmounts ? '••••' : amt}`)
                                .join(', ')}
                        </span>
                    </div>
                )}

                {/* Period Filter Toolbar */}
                <form onSubmit={applyFilter} className="ui-card flex flex-wrap items-end justify-between gap-4 p-4">
                    <div className="flex flex-wrap items-end gap-3">
                        <div>
                            <label htmlFor="report-from" className="ui-label text-label-md">{t('reports.from_date', activeLocale)}</label>
                            <input
                                id="report-from"
                                type="date"
                                value={fromDate}
                                onChange={(e) => setFromDate(e.target.value)}
                                className="ui-input mt-1 min-h-9 tabular-nums"
                            />
                        </div>
                        <div>
                            <label htmlFor="report-to" className="ui-label text-label-md">{t('reports.to_date', activeLocale)}</label>
                            <input
                                id="report-to"
                                type="date"
                                value={toDate}
                                onChange={(e) => setToDate(e.target.value)}
                                className="ui-input mt-1 min-h-9 tabular-nums"
                            />
                        </div>
                        <button type="submit" className="ui-btn-primary min-h-9 text-label-md">
                            {t('reports.update_period', activeLocale)}
                        </button>
                    </div>

                    <Link href="/transactions" className="st-text-primary inline-flex min-h-9 items-center text-label-md font-label hover:underline">
                        {t('reports.view_transactions', activeLocale)}
                    </Link>
                </form>

                {/* Top 3 Transaction Activity Summary Cards (Stitch 09 parity) */}
                <section aria-labelledby="activity-heading" className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <h2 id="activity-heading" className="text-title-lg font-title">{t('reports.activity_title', activeLocale)}</h2>
                        <span className="text-body-sm ui-muted">
                            {transactionSummary.count} • {t('reports.transfers_excluded', activeLocale)}
                        </span>
                    </div>

                    <div className="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <article className="ui-card flex flex-col justify-between gap-2 p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-label-md font-label ui-muted">{t('reports.total_income', activeLocale)}</span>
                                <span className="material-symbols-outlined text-[20px] st-text-success" aria-hidden="true">arrow_downward</span>
                            </div>
                            <p className="font-headline text-headline-lg st-text-success tabular-nums">
                                {maskAmount(`${currency} ${Number(transactionSummary.income).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                            </p>
                            <span className="text-body-sm ui-muted">{report.period.from_date} s/d {report.period.to_date}</span>
                        </article>

                        <article className="ui-card flex flex-col justify-between gap-2 p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-label-md font-label ui-muted">{t('reports.total_expenses', activeLocale)}</span>
                                <span className="material-symbols-outlined text-[20px] st-text-error" aria-hidden="true">arrow_upward</span>
                            </div>
                            <p className="font-headline text-headline-lg st-text-error tabular-nums">
                                {maskAmount(`${currency} ${Number(transactionSummary.expenses).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                            </p>
                            <span className="text-body-sm ui-muted">{expenses.categories.length} kategori terpakai</span>
                        </article>

                        <article className="ui-card flex flex-col justify-between gap-2 p-5">
                            <div className="flex items-center justify-between gap-2">
                                <span className="text-label-md font-label ui-muted">Selisih Bersih</span>
                                <span className={`${txNetNum >= 0 ? 'st-badge-success' : 'st-badge-error'} rounded-full px-2.5 py-0.5 text-label-sm font-label`}>
                                    {txNetNum >= 0 ? 'Surplus' : 'Defisit'}
                                </span>
                            </div>
                            <p className={`font-headline text-headline-lg tabular-nums ${txNetNum >= 0 ? 'st-text-primary' : 'st-text-error'}`}>
                                {maskAmount(`${currency} ${Number(transactionSummary.net).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                            </p>
                            <span className="text-body-sm ui-muted">
                                {transactionSummary.unposted_count > 0
                                    ? `${transactionSummary.unposted_count} belum diposting ke jurnal`
                                    : 'Semua transaksi tersinkron'}
                            </span>
                        </article>
                    </div>
                </section>

                {/* Accounting Statements Container (Stitch 09 Tabbed Viewer) */}
                <section aria-labelledby="kpi-heading" className="ui-card overflow-hidden">
                    <h2 id="kpi-heading" className="sr-only">Ringkasan keuangan</h2>

                    <div className="st-border flex flex-wrap items-center justify-between gap-2 border-b px-3 py-2.5 sm:gap-3 sm:px-4 sm:py-3">
                        <div className="ui-card-subtle flex w-full flex-nowrap items-center gap-1 overflow-x-auto p-1 sm:inline-flex sm:w-auto sm:flex-wrap" role="tablist" aria-label="Jenis Laporan">
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'all'}
                                onClick={() => setActiveTab('all')}
                                className={`rounded-sm px-3 py-1.5 text-label-md font-label transition-colors ${activeTab === 'all' ? 'st-nav-active' : 'st-nav-idle'}`}
                            >
                                Semua
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'pnl'}
                                onClick={() => setActiveTab('pnl')}
                                className={`rounded-sm px-3 py-1.5 text-label-md font-label transition-colors ${activeTab === 'pnl' ? 'st-nav-active' : 'st-nav-idle'}`}
                            >
                                Laba Rugi (P&amp;L)
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'balance-sheet'}
                                onClick={() => setActiveTab('balance-sheet')}
                                className={`rounded-sm px-3 py-1.5 text-label-md font-label transition-colors ${activeTab === 'balance-sheet' ? 'st-nav-active' : 'st-nav-idle'}`}
                            >
                                Neraca (Balance Sheet)
                            </button>
                            <button
                                type="button"
                                role="tab"
                                aria-selected={activeTab === 'cashflow'}
                                onClick={() => setActiveTab('cashflow')}
                                className={`rounded-sm px-3 py-1.5 text-label-md font-label transition-colors ${activeTab === 'cashflow' ? 'st-nav-active' : 'st-nav-idle'}`}
                            >
                                Arus Kas (Cashflow)
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center gap-4 text-label-sm ui-muted">
                            <span>Laba Bersih: <strong className="font-mono text-mono-sm tabular-nums">{maskAmount(`${currency} ${report.income_statement.net_income}`, hideAmounts)}</strong></span>
                            <span>Kekayaan Bersih: <strong className="font-mono text-mono-sm tabular-nums">{maskAmount(`${report.net_worth.currency_code} ${report.net_worth.net_worth}`, hideAmounts)}</strong></span>
                        </div>
                    </div>

                    <div className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                        {/* Laba Rugi */}
                        {(activeTab === 'all' || activeTab === 'pnl') && (
                            <section aria-labelledby="is-heading" className="overflow-x-auto">
                                <div className="flex items-center justify-between px-5 py-3" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                    <h3 id="is-heading" className="text-label-md font-label st-text-primary">
                                        Laporan Laba Rugi ({report.income_statement.from_date} s/d {report.income_statement.to_date})
                                    </h3>
                                </div>
                                <table className="w-full border-collapse text-left">
                                    <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Total Pendapatan</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-success tabular-nums">{maskAmount(`${currency} ${report.income_statement.total_income}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Total Beban</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-error tabular-nums">{maskAmount(`${currency} ${report.income_statement.total_expenses}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border font-semibold" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                            <td className="px-5 py-3 text-title-md font-title">Laba Bersih</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-primary tabular-nums">{maskAmount(`${currency} ${report.income_statement.net_income}`, hideAmounts)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </section>
                        )}

                        {/* Neraca */}
                        {(activeTab === 'all' || activeTab === 'balance-sheet') && (
                            <section aria-labelledby="bs-heading" className="overflow-x-auto">
                                <div className="flex items-center justify-between px-5 py-3" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                    <h3 id="bs-heading" className="text-label-md font-label st-text-primary">
                                        Neraca (per {report.balance_sheet.as_of_date})
                                    </h3>
                                    <span className="text-label-sm ui-muted">Total Aset = Liabilitas + Ekuitas</span>
                                </div>
                                <table className="w-full border-collapse text-left">
                                    <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Aset</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md tabular-nums">{maskAmount(`${currency} ${report.balance_sheet.total_assets}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Liabilitas</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-error tabular-nums">{maskAmount(`${currency} ${report.balance_sheet.total_liabilities}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border font-semibold" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                            <td className="px-5 py-3 text-title-md font-title">Ekuitas (termasuk Laba Ditahan)</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-primary tabular-nums">{maskAmount(`${currency} ${report.balance_sheet.total_equity}`, hideAmounts)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </section>
                        )}

                        {/* Arus Kas */}
                        {(activeTab === 'all' || activeTab === 'cashflow') && (
                            <section aria-labelledby="cf-heading" className="overflow-x-auto">
                                <div className="flex items-center justify-between px-5 py-3" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                    <h3 id="cf-heading" className="text-label-md font-label st-text-primary">Arus Kas</h3>
                                </div>
                                <table className="w-full border-collapse text-left">
                                    <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Kas Awal</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md tabular-nums">{maskAmount(`${currency} ${report.cash_flow.opening_cash}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Arus Masuk</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-success tabular-nums">{maskAmount(`${currency} ${report.cash_flow.inflows}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border hover:bg-[var(--st-surface-low)]">
                                            <td className="px-5 py-3 text-body-md">Arus Keluar</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-error tabular-nums">{maskAmount(`${currency} ${report.cash_flow.outflows}`, hideAmounts)}</td>
                                        </tr>
                                        <tr className="st-border font-semibold" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                            <td className="px-5 py-3 text-title-md font-title">Kas Akhir</td>
                                            <td className="px-5 py-3 text-right font-mono text-mono-md st-text-primary tabular-nums">{maskAmount(`${currency} ${report.cash_flow.closing_cash}`, hideAmounts)}</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </section>
                        )}
                    </div>
                </section>

                {/* Expense Breakdown Table */}
                <section aria-labelledby="exp-heading" className="ui-card overflow-hidden">
                    <div className="st-border flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                        <h2 id="exp-heading" className="text-title-lg font-title">
                            Pengeluaran per kategori ({maskAmount(`${currency} ${Number(expenses.total_expenses).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)})
                        </h2>
                    </div>
                    {expenses.categories.length === 0 ? (
                        <p className="p-5 text-body-md ui-muted">Belum ada pengeluaran terkonfirmasi atau terposting pada periode ini.</p>
                    ) : (
                        <table className="w-full border-collapse text-left">
                            <thead className="st-border border-b" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                <tr>
                                    <th scope="col" className="px-5 py-3 text-label-md font-label ui-muted">Kategori</th>
                                    <th scope="col" className="px-5 py-3 text-right text-label-md font-label ui-muted">Nominal</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                {expenses.categories.map((cat) => (
                                    <tr key={cat.category_name} className="st-border hover:bg-[var(--st-surface-low)]">
                                        <td className="px-5 py-3 text-body-md">{cat.category_name} ({cat.count})</td>
                                        <td className="px-5 py-3 text-right font-mono text-mono-md tabular-nums">
                                            {maskAmount(`${currency} ${Number(cat.total).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
