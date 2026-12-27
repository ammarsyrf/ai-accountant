import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type {
    AccountingPeriodItem,
    AccountType,
    ChartOfAccountItem,
    JournalEntryItem,
} from '@/types/accounting';

export interface FxRateItemDto {
    id: number;
    base_currency: string;
    quote_currency: string;
    rate: string;
    rate_date: string;
    source: string;
}

export interface AccountingPageProps {
    accounts: ChartOfAccountItem[];
    periods: AccountingPeriodItem[];
    journals: JournalEntryItem[];
    fxRates?: FxRateItemDto[];
    accountTypes: AccountType[];
    todayUtc: string;
}

interface DraftLine {
    chart_of_account_id: string;
    debit: string;
    credit: string;
    description: string;
}

function parseToCents(raw: string): bigint {
    const cleaned = raw.trim();
    if (!/^\d+(\.\d{1,2})?$/.test(cleaned)) {
        return 0n;
    }

    const [whole, frac = ''] = cleaned.split('.');
    const paddedFrac = frac.padEnd(2, '0');

    return BigInt(whole) * 100n + BigInt(paddedFrac);
}

function formatCents(cents: bigint): string {
    const whole = cents / 100n;
    const frac = (cents % 100n).toString().padStart(2, '0');
    const grouped = whole.toString().replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    return `Rp ${grouped},${frac}`;
}

export default function Index({
    accounts,
    periods,
    journals,
    fxRates = [],
    accountTypes,
    todayUtc,
}: AccountingPageProps) {
    const pageProps = usePage<SharedInertiaProps>().props as unknown as {
        auth?: { user?: { locale?: string } };
        baseCurrency?: string;
        supportedCurrencies?: string[];
    };
    const activeLocale = pageProps.auth?.user?.locale ?? 'id';
    const [hideAmounts] = useHideAmounts();
    const baseCurrency = pageProps.baseCurrency ?? 'IDR';
    const supportedCurrencies = pageProps.supportedCurrencies ?? ['IDR', 'USD', 'SGD', 'EUR'];
    const activeAccounts = useMemo(
        () => accounts.filter((account) => account.is_active),
        [accounts],
    );

    const [typeFilter, setTypeFilter] = useState<'all' | AccountType>('all');
    const [reversingId, setReversingId] = useState<number | null>(null);
    const [reopeningPeriodId, setReopeningPeriodId] = useState<number | null>(null);

    const accountForm = useForm({
        code: '',
        name: '',
        account_type: (accountTypes[0] ?? 'expense') as AccountType,
        parent_id: '',
    });

    const journalForm = useForm<{
        entry_date: string;
        description: string;
        idempotency_key: string;
        lines: DraftLine[];
    }>({
        entry_date: todayUtc,
        description: '',
        idempotency_key: '',
        lines: [
            { chart_of_account_id: '', debit: '', credit: '0.00', description: '' },
            { chart_of_account_id: '', debit: '0.00', credit: '', description: '' },
        ],
    });

    const reversalForm = useForm({ reason: '' });
    const reopenForm = useForm({ reason: '' });

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setReversingId(null);
                setReopeningPeriodId(null);
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const filteredAccounts = useMemo(() => {
        if (typeFilter === 'all') {
            return accounts;
        }
        return accounts.filter((account) => account.account_type === typeFilter);
    }, [accounts, typeFilter]);

    const totals = useMemo(() => {
        let debit = 0n;
        let credit = 0n;
        for (const line of journalForm.data.lines) {
            debit += parseToCents(line.debit);
            credit += parseToCents(line.credit);
        }
        return {
            debit,
            credit,
            balanced: debit > 0n && debit === credit,
        };
    }, [journalForm.data.lines]);

    const updateLine = (index: number, field: keyof DraftLine, value: string) => {
        const nextLines = journalForm.data.lines.map((line, idx) =>
            idx === index ? { ...line, [field]: value } : line,
        );
        journalForm.setData('lines', nextLines);
    };

    const addLine = () => {
        journalForm.setData('lines', [
            ...journalForm.data.lines,
            { chart_of_account_id: '', debit: '0.00', credit: '0.00', description: '' },
        ]);
    };

    const removeLine = (index: number) => {
        if (journalForm.data.lines.length <= 2) {
            return;
        }
        journalForm.setData(
            'lines',
            journalForm.data.lines.filter((_, idx) => idx !== index),
        );
    };

    const submitAccount = (e: React.FormEvent) => {
        e.preventDefault();
        accountForm.post('/accounting/accounts', {
            preserveScroll: true,
            onSuccess: () => accountForm.reset('code', 'name', 'parent_id'),
        });
    };

    const submitJournal = (e: React.FormEvent) => {
        e.preventDefault();
        journalForm.post('/accounting/journals', {
            preserveScroll: true,
            onSuccess: () => {
                journalForm.reset('description', 'idempotency_key');
                journalForm.setData('lines', [
                    { chart_of_account_id: '', debit: '', credit: '0.00', description: '' },
                    { chart_of_account_id: '', debit: '0.00', credit: '', description: '' },
                ]);
            },
        });
    };

    const submitReversal = (e: React.FormEvent, journalId: number) => {
        e.preventDefault();
        reversalForm.post(`/accounting/journals/${journalId}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                reversalForm.reset();
                setReversingId(null);
            },
        });
    };

    const closePeriod = (periodId: number) => {
        router.post(`/accounting/periods/${periodId}/close`, {}, { preserveScroll: true });
    };

    const submitReopen = (e: React.FormEvent, periodId: number) => {
        e.preventDefault();
        reopenForm.post(`/accounting/periods/${periodId}/reopen`, {
            preserveScroll: true,
            onSuccess: () => {
                reopenForm.reset();
                setReopeningPeriodId(null);
            },
        });
    };

    const ledgerError = (journalForm.errors as Record<string, string | undefined>).ledger;

    return (
        <AppLayout title="Akun & COA" subtitle="Kelola bagan akun, jurnal double-entry, dan periode akuntansi">
            <Head title="Buku Besar & COA" />

            <h1 className="sr-only">Inti akuntansi dan buku besar</h1>

            {ledgerError && (
                <div role="alert" className="ui-alert-error mt-6">
                    {ledgerError}
                </div>
            )}

            <section aria-labelledby="post-journal-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="post-journal-heading" className="text-base font-semibold">
                    Posting jurnal manual
                </h2>
                <p className="mt-1 text-sm ui-muted">
                    Setiap jurnal yang diposting wajib memiliki minimal dua baris, total debit sama dengan kredit, dan berada pada periode terbuka.
                </p>

                <form onSubmit={submitJournal} className="mt-5 space-y-5" noValidate>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="entry-date" className="ui-label">
                                Tanggal jurnal (UTC)
                            </label>
                            <input
                                id="entry-date"
                                type="date"
                                required
                                value={journalForm.data.entry_date}
                                onChange={(e) => journalForm.setData('entry_date', e.target.value)}
                                className="ui-input mt-1.5 tabular-nums"
                            />
                            {journalForm.errors.entry_date && (
                                <p role="alert" className="mt-1 text-sm font-medium text-red-800 dark:text-red-300">
                                    {journalForm.errors.entry_date}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="entry-description" className="ui-label">
                                Deskripsi
                            </label>
                            <input
                                id="entry-description"
                                type="text"
                                required
                                value={journalForm.data.description}
                                onChange={(e) => journalForm.setData('description', e.target.value)}
                                placeholder="Setoran saldo awal atau biaya bulanan"
                                className="ui-input mt-1.5"
                            />
                            {journalForm.errors.description && (
                                <p role="alert" className="mt-1 text-sm font-medium text-red-800 dark:text-red-300">
                                    {journalForm.errors.description}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="text-sm font-medium">Baris jurnal</span>
                            <button type="button" onClick={addLine} className="ui-btn-secondary text-xs">
                                + Tambah baris
                            </button>
                        </div>

                        {journalForm.data.lines.map((line, index) => (
                            <div
                                key={index}
                                className="ui-card-subtle grid grid-cols-1 gap-3 p-3.5 sm:grid-cols-12 sm:items-end"
                            >
                                <div className="sm:col-span-5">
                                    <label htmlFor={`line-account-${index}`} className="ui-label text-xs">
                                        Akun
                                    </label>
                                    <select
                                        id={`line-account-${index}`}
                                        value={line.chart_of_account_id}
                                        onChange={(e) => updateLine(index, 'chart_of_account_id', e.target.value)}
                                        className="ui-select mt-1"
                                    >
                                        <option value="">Pilih akun</option>
                                        {activeAccounts.map((acc) => (
                                            <option key={acc.id} value={acc.id}>
                                                {acc.code} - {acc.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="sm:col-span-3">
                                    <label htmlFor={`line-debit-${index}`} className="ui-label text-xs">
                                        Debit (IDR)
                                    </label>
                                    <input
                                        id={`line-debit-${index}`}
                                        type="text"
                                        inputMode="decimal"
                                        value={line.debit}
                                        onChange={(e) => updateLine(index, 'debit', e.target.value)}
                                        placeholder="0.00"
                                        className="ui-input mt-1 tabular-nums"
                                    />
                                </div>

                                <div className="sm:col-span-3">
                                    <label htmlFor={`line-credit-${index}`} className="ui-label text-xs">
                                        Kredit (IDR)
                                    </label>
                                    <input
                                        id={`line-credit-${index}`}
                                        type="text"
                                        inputMode="decimal"
                                        value={line.credit}
                                        onChange={(e) => updateLine(index, 'credit', e.target.value)}
                                        placeholder="0.00"
                                        className="ui-input mt-1 tabular-nums"
                                    />
                                </div>

                                <div className="flex justify-end sm:col-span-1">
                                    <button
                                        type="button"
                                        onClick={() => removeLine(index)}
                                        disabled={journalForm.data.lines.length <= 2}
                                        aria-label={`Hapus baris ${index + 1}`}
                                        className="ui-btn-secondary px-2.5 text-xs"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-col gap-3 border-t border-stone-200 pt-4 dark:border-zinc-800 sm:flex-row sm:items-center sm:justify-between">
                        <div className="text-sm tabular-nums">
                            <span>Debit: {maskAmount(formatCents(totals.debit), hideAmounts)}</span>
                            <span className="mx-2 ui-muted">|</span>
                            <span>Kredit: {maskAmount(formatCents(totals.credit), hideAmounts)}</span>
                            <span className="mx-2 ui-muted">|</span>
                            <span className={totals.balanced ? 'font-semibold text-teal-800 dark:text-teal-300' : 'font-semibold text-red-800 dark:text-red-300'}>
                                {totals.balanced ? 'Seimbang' : 'Belum seimbang'}
                            </span>
                        </div>

                        <button type="submit" disabled={journalForm.processing} className="ui-btn-primary">
                            {journalForm.processing ? 'Memposting...' : 'Posting jurnal'}
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="journals-heading" className="ui-card mt-6 overflow-hidden">
                <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                    <h2 id="journals-heading" className="text-base font-semibold">
                        Daftar jurnal
                    </h2>
                </div>

                {journals.length === 0 ? (
                    <div className="px-5 py-6 text-sm ui-muted">
                        Belum ada jurnal yang diposting. Posting jurnal seimbang di atas untuk mencatat entri pertama Anda.
                    </div>
                ) : (
                    <div className="divide-y divide-stone-200 dark:divide-zinc-800">
                        {journals.map((journal) => (
                            <div key={journal.id} className="p-5">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <span className="text-sm font-semibold tabular-nums">{journal.entry_number}</span>
                                        <span className="mx-2 ui-muted">|</span>
                                        <span className="text-sm ui-muted tabular-nums">{journal.entry_date}</span>
                                        <span className="mx-2 ui-muted">|</span>
                                        <span className="text-sm font-medium">{journal.description}</span>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <span className="text-sm font-semibold tabular-nums">
                                            {maskAmount(`${journal.currency_code} ${journal.total_debit}`, hideAmounts)}
                                        </span>
                                        <span className="rounded-md border border-stone-300 bg-stone-100 px-2 py-0.5 text-xs font-semibold uppercase text-stone-800 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                            {journal.status}
                                        </span>

                                        {journal.status === 'posted' && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    reversalForm.reset();
                                                    setReversingId(reversingId === journal.id ? null : journal.id);
                                                }}
                                                className="ui-btn-secondary text-xs"
                                            >
                                                Balikkan
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <ul className="mt-3 space-y-1 text-xs ui-muted">
                                    {journal.lines.map((line) => (
                                        <li key={line.id} className="flex flex-wrap justify-between gap-2">
                                            <span>{line.account_code} {line.account_name}</span>
                                            <span className="tabular-nums">{maskAmount(`Dr ${line.debit} / Cr ${line.credit}`, hideAmounts)}</span>
                                        </li>
                                    ))}
                                </ul>

                                {reversingId === journal.id && (
                                    <form
                                        onSubmit={(e) => submitReversal(e, journal.id)}
                                        className="ui-card-subtle mt-4 flex flex-col gap-3 p-4 sm:flex-row sm:items-end"
                                    >
                                        <div className="flex-1">
                                            <label htmlFor={`reversal-reason-${journal.id}`} className="ui-label text-xs">
                                                Alasan pembalikan (reversal)
                                            </label>
                                            <input
                                                id={`reversal-reason-${journal.id}`}
                                                type="text"
                                                required
                                                value={reversalForm.data.reason}
                                                onChange={(e) => reversalForm.setData('reason', e.target.value)}
                                                placeholder="Salah akun atau entri ganda"
                                                className="ui-input mt-1"
                                            />
                                            {reversalForm.errors.reason && (
                                                <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                                    {reversalForm.errors.reason}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex gap-2">
                                            <button type="submit" disabled={reversalForm.processing} className="ui-btn-danger text-xs">
                                                {reversalForm.processing ? 'Memproses...' : 'Konfirmasi reversal'}
                                            </button>
                                            <button type="button" onClick={() => setReversingId(null)} className="ui-btn-secondary text-xs">
                                                Batal
                                            </button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </section>

            <div className="mt-6 grid grid-cols-1 items-start gap-6 lg:grid-cols-3">
                <section aria-labelledby="periods-heading" className="ui-card p-5 lg:col-span-1">
                    <h2 id="periods-heading" className="text-base font-semibold">
                        Periode akuntansi
                    </h2>

                    {periods.length === 0 ? (
                        <p className="mt-3 text-sm ui-muted">
                            Belum ada periode akuntansi. Memposting jurnal akan membuka bulan kalendernya secara otomatis.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                            {periods.map((period) => (
                                <li key={period.id} className="py-3 first:pt-0 last:pb-0">
                                    <div className="flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold tabular-nums">{period.name}</p>
                                            <p className="text-xs ui-muted tabular-nums">
                                                {period.start_date} s/d {period.end_date}
                                            </p>
                                        </div>

                                        {period.status === 'open' ? (
                                            <button type="button" onClick={() => closePeriod(period.id)} className="ui-btn-secondary text-xs">
                                                Tutup periode
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    reopenForm.reset();
                                                    setReopeningPeriodId(reopeningPeriodId === period.id ? null : period.id);
                                                }}
                                                className="ui-btn-primary text-xs"
                                            >
                                                Buka kembali
                                            </button>
                                        )}
                                    </div>

                                    {reopeningPeriodId === period.id && (
                                        <form onSubmit={(e) => submitReopen(e, period.id)} className="mt-3 space-y-2">
                                            <label htmlFor={`reopen-reason-${period.id}`} className="ui-label text-xs">
                                                Alasan membuka kembali periode
                                            </label>
                                            <input
                                                id={`reopen-reason-${period.id}`}
                                                type="text"
                                                required
                                                value={reopenForm.data.reason}
                                                onChange={(e) => reopenForm.setData('reason', e.target.value)}
                                                placeholder="Perlu jurnal penyesuaian"
                                                className="ui-input"
                                            />
                                            <button type="submit" disabled={reopenForm.processing} className="ui-btn-primary text-xs">
                                                Konfirmasi buka
                                            </button>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="coa-heading" className="ui-card p-5 lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="coa-heading" className="text-base font-semibold">
                            Bagan akun / COA ({filteredAccounts.length})
                        </h2>

                        <div>
                            <label htmlFor="coa-filter" className="sr-only">
                                Filter tipe akun
                            </label>
                            <select
                                id="coa-filter"
                                value={typeFilter}
                                onChange={(e) => setTypeFilter(e.target.value as 'all' | AccountType)}
                                className="ui-select"
                            >
                                <option value="all">Semua tipe</option>
                                {accountTypes.map((t) => (
                                    <option key={t} value={t}>
                                        {t}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <form onSubmit={submitAccount} className="mt-4 grid grid-cols-1 gap-3 border-b border-stone-200 pb-4 dark:border-zinc-800 sm:grid-cols-4 sm:items-end">
                        <div>
                            <label htmlFor="coa-code" className="ui-label text-xs">
                                Kode
                            </label>
                            <input
                                id="coa-code"
                                type="text"
                                required
                                value={accountForm.data.code}
                                onChange={(e) => accountForm.setData('code', e.target.value)}
                                placeholder="5600"
                                className="ui-input mt-1 tabular-nums"
                            />
                            {accountForm.errors.code && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                    {accountForm.errors.code}
                                </p>
                            )}
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="coa-name" className="ui-label text-xs">
                                Nama akun
                            </label>
                            <input
                                id="coa-name"
                                type="text"
                                required
                                value={accountForm.data.name}
                                onChange={(e) => accountForm.setData('name', e.target.value)}
                                placeholder="Kesehatan & Medis"
                                className="ui-input mt-1"
                            />
                            {accountForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                    {accountForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="coa-type" className="ui-label text-xs">
                                Tipe
                            </label>
                            <div className="mt-1 flex gap-2">
                                <select
                                    id="coa-type"
                                    value={accountForm.data.account_type}
                                    onChange={(e) => accountForm.setData('account_type', e.target.value as AccountType)}
                                    className="ui-select"
                                >
                                    {accountTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                                <button type="submit" disabled={accountForm.processing} className="ui-btn-primary shrink-0 px-3 text-xs">
                                    Tambah
                                </button>
                            </div>
                        </div>
                    </form>

                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">Kode</th>
                                    <th scope="col" className="px-3 py-2.5">Nama</th>
                                    <th scope="col" className="px-3 py-2.5">Tipe</th>
                                    <th scope="col" className="px-3 py-2.5">Saldo normal</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {filteredAccounts.map((acc) => (
                                    <tr key={acc.id}>
                                        <td className="px-3 py-2.5 font-medium tabular-nums">{acc.code}</td>
                                        <td className="px-3 py-2.5">{acc.name}</td>
                                        <td className="px-3 py-2.5 ui-muted">{acc.account_type}</td>
                                        <td className="px-3 py-2.5 ui-muted">{acc.normal_balance}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>

                <section aria-labelledby="fx-heading" className="ui-card p-4 sm:p-6">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 id="fx-heading" className="text-base font-semibold">
                                {t('fx.title', activeLocale)}
                            </h2>
                            <p className="mt-0.5 text-xs ui-muted">
                                {t('fx.hint', activeLocale)}
                            </p>
                        </div>
                        <div className="flex items-center gap-2 text-xs">
                            <span className="ui-muted">
                                {t('common.base_currency', activeLocale)}:
                            </span>
                            <select
                                aria-label="Base currency"
                                value={baseCurrency}
                                onChange={(e) => router.post('/settings/currency', { base_currency: e.target.value }, { preserveScroll: true })}
                                className="ui-select h-8 text-xs"
                            >
                                {supportedCurrencies.map((c) => (
                                    <option key={c} value={c}>{c}</option>
                                ))}
                            </select>
                        </div>
                    </div>
                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            const fd = new FormData(e.currentTarget);
                            router.post('/accounting/fx-rates', {
                                base_currency: String(fd.get('base_currency') ?? 'USD'),
                                quote_currency: String(fd.get('quote_currency') ?? 'IDR'),
                                rate: String(fd.get('rate') ?? ''),
                                rate_date: String(fd.get('rate_date') ?? todayUtc),
                                source: 'manual',
                            }, { preserveScroll: true });
                        }}
                        className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-5"
                    >
                        <input name="base_currency" defaultValue="USD" maxLength={3} placeholder="Dari (USD)" className="ui-input uppercase" required />
                        <input name="quote_currency" defaultValue="IDR" maxLength={3} placeholder="Ke (IDR)" className="ui-input uppercase" required />
                        <input name="rate" type="text" inputMode="decimal" placeholder="Kurs (16250.50)" className="ui-input tabular-nums" required />
                        <input name="rate_date" type="date" defaultValue={todayUtc} className="ui-input" required />
                        <button type="submit" className="ui-btn-primary text-xs">Simpan kurs</button>
                    </form>

                    {fxRates.length > 0 && (
                        <div className="mt-4 overflow-x-auto">
                            <table className="w-full text-left text-xs">
                                <thead className="border-b border-stone-200 dark:border-zinc-800">
                                    <tr>
                                        <th className="py-2 pr-3">Pasangan</th>
                                        <th className="py-2 pr-3">Kurs</th>
                                        <th className="py-2 pr-3">Tanggal Efektif</th>
                                        <th className="py-2">Sumber</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                    {fxRates.map((r) => (
                                        <tr key={r.id}>
                                            <td className="py-2 pr-3 font-medium">{r.base_currency}/{r.quote_currency}</td>
                                            <td className="py-2 pr-3 tabular-nums">{r.rate}</td>
                                            <td className="py-2 pr-3 tabular-nums">{r.rate_date}</td>
                                            <td className="py-2 ui-muted">{r.source}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
