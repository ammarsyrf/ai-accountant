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
            <Head title="Laporan Keuangan" />

            <h1 className="text-2xl font-semibold tracking-tight">
                Laporan keuangan
            </h1>
            <p className="mt-2 text-sm leading-6 ui-muted">
                Tinjau ringkasan aktivitas transaksi dan laporan akuntansi untuk periode yang dipilih.
            </p>

            <form onSubmit={applyFilter} className="ui-card mt-6 flex flex-wrap items-end gap-4 p-4">
                <div>
                    <label htmlFor="report-from" className="ui-label text-xs">
                        Dari tanggal
                    </label>
                    <input
                        id="report-from"
                        type="date"
                        value={fromDate}
                        onChange={(e) => setFromDate(e.target.value)}
                        className="ui-input mt-1 tabular-nums"
                    />
                </div>
                <div>
                    <label htmlFor="report-to" className="ui-label text-xs">
                        Sampai tanggal (per)
                    </label>
                    <input
                        id="report-to"
                        type="date"
                        value={toDate}
                        onChange={(e) => setToDate(e.target.value)}
                        className="ui-input mt-1 tabular-nums"
                    />
                </div>
                <button type="submit" className="ui-btn-primary">
                    Perbarui periode
                </button>
            </form>

            <section aria-labelledby="activity-heading" className="mt-6 rounded-xl border border-teal-700/40 bg-teal-50/70 p-5 dark:border-teal-400/40 dark:bg-teal-950/40">
                <div className="flex flex-wrap items-start justify-between gap-3">
                    <div>
                        <h2 id="activity-heading" className="text-base font-semibold">
                            Aktivitas transaksi
                        </h2>
                        <p className="mt-1 text-xs leading-5 ui-muted">
                            Pemasukan dan pengeluaran terkonfirmasi/terposting · {transactionSummary.count} transaksi dihitung. Transfer internal tidak masuk laba/rugi.
                        </p>
                    </div>
                    <Link
                        href="/transactions"
                        className="inline-flex min-h-11 items-center text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                    >
                        Lihat transaksi →
                    </Link>
                </div>

                <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {[
                        ['Pemasukan', transactionSummary.income],
                        ['Pengeluaran', transactionSummary.expenses],
                        ['Selisih bersih', transactionSummary.net],
                    ].map(([label, value]) => (
                        <div key={label} className="ui-card px-4 py-3">
                            <p className="text-xs ui-muted">{label}</p>
                            <p className="mt-1 text-lg font-semibold tabular-nums">
                                {currency} {Number(value).toLocaleString('id-ID', { maximumFractionDigits: 2 })}
                            </p>
                        </div>
                    ))}
                </div>

                {transactionSummary.unposted_count > 0 && (
                    <p className="mt-4 text-xs leading-5 text-teal-950 dark:text-teal-100">
                        {transactionSummary.unposted_count} transaksi terkonfirmasi belum diposting ke jurnal buku besar. Laporan akuntansi di bawah hanya menghitung jurnal yang sudah diposting.
                    </p>
                )}
            </section>

            <h2 className="mt-8 text-base font-semibold">
                Laporan akuntansi <span className="text-xs font-normal ui-muted">· khusus jurnal posted</span>
            </h2>

            <section aria-labelledby="kpi-heading" className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <h2 id="kpi-heading" className="sr-only">Ringkasan keuangan</h2>
                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">Laba Bersih</p>
                    <p className="mt-1 text-lg font-semibold tabular-nums">
                        {currency} {report.income_statement.net_income}
                    </p>
                </div>
                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">Total Aset (Buku Besar)</p>
                    <p className="mt-1 text-lg font-semibold tabular-nums">
                        {currency} {report.balance_sheet.total_assets}
                    </p>
                </div>
                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">Kas Akhir</p>
                    <p className="mt-1 text-lg font-semibold tabular-nums">
                        {currency} {report.cash_flow.closing_cash}
                    </p>
                </div>
                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">Total Kekayaan Bersih</p>
                    <p className="mt-1 text-lg font-semibold tabular-nums">
                        {report.net_worth.currency_code} {report.net_worth.net_worth}
                    </p>
                </div>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="is-heading" className="ui-card p-6">
                    <h2 id="is-heading" className="text-base font-semibold">
                        Laporan Laba Rugi ({report.income_statement.from_date} s/d {report.income_statement.to_date})
                    </h2>
                    <div className="mt-4 space-y-2 text-sm">
                        <div className="flex justify-between">
                            <span className="ui-muted">Total Pendapatan</span>
                            <span className="font-semibold tabular-nums">{currency} {report.income_statement.total_income}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="ui-muted">Total Beban</span>
                            <span className="font-semibold tabular-nums">{currency} {report.income_statement.total_expenses}</span>
                        </div>
                        <div className="flex justify-between border-t border-stone-200 pt-2 font-semibold dark:border-zinc-800">
                            <span>Laba Bersih</span>
                            <span className="tabular-nums">{currency} {report.income_statement.net_income}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="bs-heading" className="ui-card p-6">
                    <div className="flex items-center justify-between gap-2">
                        <h2 id="bs-heading" className="text-base font-semibold">
                            Neraca (per {report.balance_sheet.as_of_date})
                        </h2>
                        <span className="rounded-md border border-teal-700/40 bg-teal-50 px-2 py-0.5 text-xs font-semibold text-teal-900 dark:border-teal-400/40 dark:bg-teal-950/70 dark:text-teal-200">
                            {report.balance_sheet.is_balanced ? 'Seimbang' : 'Tidak seimbang'}
                        </span>
                    </div>
                    <div className="mt-4 space-y-2 text-sm">
                        <div className="flex justify-between">
                            <span className="ui-muted">Aset</span>
                            <span className="font-semibold tabular-nums">{currency} {report.balance_sheet.total_assets}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="ui-muted">Liabilitas</span>
                            <span className="font-semibold tabular-nums">{currency} {report.balance_sheet.total_liabilities}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="ui-muted">Ekuitas (termasuk Laba Ditahan)</span>
                            <span className="font-semibold tabular-nums">{currency} {report.balance_sheet.total_equity}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="cf-heading" className="ui-card p-6">
                    <h2 id="cf-heading" className="text-base font-semibold">
                        Arus Kas
                    </h2>
                    <div className="mt-4 space-y-2 text-sm">
                        <div className="flex justify-between">
                            <span className="ui-muted">Kas Awal</span>
                            <span className="tabular-nums">{currency} {report.cash_flow.opening_cash}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="ui-muted">Arus Masuk</span>
                            <span className="tabular-nums">{currency} {report.cash_flow.inflows}</span>
                        </div>
                        <div className="flex justify-between">
                            <span className="ui-muted">Arus Keluar</span>
                            <span className="tabular-nums">{currency} {report.cash_flow.outflows}</span>
                        </div>
                        <div className="flex justify-between border-t border-stone-200 pt-2 font-semibold dark:border-zinc-800">
                            <span>Kas Akhir</span>
                            <span className="tabular-nums">{currency} {report.cash_flow.closing_cash}</span>
                        </div>
                    </div>
                </section>

                <section aria-labelledby="exp-heading" className="ui-card p-6">
                    <h2 id="exp-heading" className="text-base font-semibold">
                        Pengeluaran per kategori ({currency} {expenses.total_expenses})
                    </h2>
                    {expenses.categories.length === 0 ? (
                        <p className="mt-4 text-sm ui-muted">Belum ada pengeluaran terkonfirmasi atau terposting pada periode ini.</p>
                    ) : (
                        <ul className="mt-4 space-y-2 text-sm">
                            {expenses.categories.map((cat) => (
                                <li key={cat.category_name} className="flex justify-between">
                                    <span>{cat.category_name} ({cat.count})</span>
                                    <span className="font-semibold tabular-nums">{currency} {cat.total}</span>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
