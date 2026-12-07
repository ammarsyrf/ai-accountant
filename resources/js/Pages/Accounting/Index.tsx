import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type {
    AccountingPeriodItem,
    AccountType,
    ChartOfAccountItem,
    JournalEntryItem,
} from '@/types/accounting';

export interface AccountingPageProps {
    accounts: ChartOfAccountItem[];
    periods: AccountingPeriodItem[];
    journals: JournalEntryItem[];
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
    accountTypes,
    todayUtc,
}: AccountingPageProps) {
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
        <AppLayout>
            <Head title="Accounting Core" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Accounting core
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Manage your chart of accounts, post balanced double-entry journals, reverse posted entries, and control accounting periods.
            </p>

            {ledgerError && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-50 px-4 py-3 text-sm font-medium text-red-900"
                >
                    {ledgerError}
                </div>
            )}

            <section aria-labelledby="post-journal-heading" className="mt-8 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="post-journal-heading" className="text-base font-semibold text-stone-900">
                    Post manual journal entry
                </h2>
                <p className="mt-1 text-sm text-stone-600">
                    Every posted entry requires at least two lines, equal total debits and credits, and an open accounting period.
                </p>

                <form onSubmit={submitJournal} className="mt-5 space-y-5" noValidate>
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <div>
                            <label htmlFor="entry-date" className="block text-sm font-medium text-stone-900">
                                Entry date (UTC)
                            </label>
                            <input
                                id="entry-date"
                                type="date"
                                required
                                value={journalForm.data.entry_date}
                                onChange={(e) => journalForm.setData('entry_date', e.target.value)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 tabular-nums"
                            />
                            {journalForm.errors.entry_date && (
                                <p role="alert" className="mt-1 text-sm font-medium text-red-800">
                                    {journalForm.errors.entry_date}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="entry-description" className="block text-sm font-medium text-stone-900">
                                Description
                            </label>
                            <input
                                id="entry-description"
                                type="text"
                                required
                                value={journalForm.data.description}
                                onChange={(e) => journalForm.setData('description', e.target.value)}
                                placeholder="Opening cash deposit or monthly fee"
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-500"
                            />
                            {journalForm.errors.description && (
                                <p role="alert" className="mt-1 text-sm font-medium text-red-800">
                                    {journalForm.errors.description}
                                </p>
                            )}
                        </div>
                    </div>

                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span className="text-sm font-medium text-stone-900">Journal lines</span>
                            <button
                                type="button"
                                onClick={addLine}
                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-sm font-medium text-stone-900 hover:bg-stone-100"
                            >
                                Add line
                            </button>
                        </div>

                        {journalForm.data.lines.map((line, index) => (
                            <div
                                key={index}
                                className="grid grid-cols-1 gap-3 rounded-md border border-stone-200 bg-stone-50 p-3 sm:grid-cols-12 sm:items-end"
                            >
                                <div className="sm:col-span-5">
                                    <label
                                        htmlFor={`line-account-${index}`}
                                        className="block text-xs font-medium text-stone-700"
                                    >
                                        Account
                                    </label>
                                    <select
                                        id={`line-account-${index}`}
                                        value={line.chart_of_account_id}
                                        onChange={(e) => updateLine(index, 'chart_of_account_id', e.target.value)}
                                        className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-2.5 text-sm text-stone-900"
                                    >
                                        <option value="">Select account</option>
                                        {activeAccounts.map((acc) => (
                                            <option key={acc.id} value={acc.id}>
                                                {acc.code} - {acc.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="sm:col-span-3">
                                    <label
                                        htmlFor={`line-debit-${index}`}
                                        className="block text-xs font-medium text-stone-700"
                                    >
                                        Debit (IDR)
                                    </label>
                                    <input
                                        id={`line-debit-${index}`}
                                        type="text"
                                        inputMode="decimal"
                                        value={line.debit}
                                        onChange={(e) => updateLine(index, 'debit', e.target.value)}
                                        placeholder="0.00"
                                        className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-2.5 text-sm text-stone-900 tabular-nums"
                                    />
                                </div>

                                <div className="sm:col-span-3">
                                    <label
                                        htmlFor={`line-credit-${index}`}
                                        className="block text-xs font-medium text-stone-700"
                                    >
                                        Credit (IDR)
                                    </label>
                                    <input
                                        id={`line-credit-${index}`}
                                        type="text"
                                        inputMode="decimal"
                                        value={line.credit}
                                        onChange={(e) => updateLine(index, 'credit', e.target.value)}
                                        placeholder="0.00"
                                        className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-2.5 text-sm text-stone-900 tabular-nums"
                                    />
                                </div>

                                <div className="sm:col-span-1 flex justify-end">
                                    <button
                                        type="button"
                                        onClick={() => removeLine(index)}
                                        disabled={journalForm.data.lines.length <= 2}
                                        aria-label={`Remove line ${index + 1}`}
                                        className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-medium text-stone-800 hover:bg-stone-100 disabled:opacity-50"
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>
                        ))}
                    </div>

                    <div className="flex flex-col gap-3 border-t border-stone-200 pt-4 sm:flex-row sm:items-center sm:justify-between">
                        <div className="text-sm text-stone-800 tabular-nums">
                            <span>Debit: {formatCents(totals.debit)}</span>
                            <span className="mx-2 text-stone-400">|</span>
                            <span>Credit: {formatCents(totals.credit)}</span>
                            <span className="mx-2 text-stone-400">|</span>
                            <span className={totals.balanced ? 'font-semibold text-teal-800' : 'font-semibold text-red-800'}>
                                {totals.balanced ? 'Balanced' : 'Unbalanced'}
                            </span>
                        </div>

                        <button
                            type="submit"
                            disabled={journalForm.processing}
                            className="inline-flex min-h-11 items-center justify-center rounded-md border border-teal-800 bg-teal-800 px-5 text-sm font-semibold text-white hover:bg-teal-900 active:bg-teal-950 disabled:opacity-60"
                        >
                            {journalForm.processing ? 'Posting journal...' : 'Post journal'}
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="journals-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3.5">
                    <h2 id="journals-heading" className="text-base font-semibold text-stone-900">
                        Journal entries
                    </h2>
                </div>

                {journals.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-stone-600">
                        No journal entries posted yet. Post a balanced journal above to record your first ledger entry.
                    </div>
                ) : (
                    <div className="divide-y divide-stone-200">
                        {journals.map((journal) => (
                            <div key={journal.id} className="p-5">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <span className="text-sm font-semibold text-stone-900 tabular-nums">
                                            {journal.entry_number}
                                        </span>
                                        <span className="mx-2 text-stone-400">|</span>
                                        <span className="text-sm text-stone-700 tabular-nums">{journal.entry_date}</span>
                                        <span className="mx-2 text-stone-400">|</span>
                                        <span className="text-sm font-medium text-stone-900">{journal.description}</span>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <span className="text-sm font-semibold text-stone-900 tabular-nums">
                                            {journal.currency_code} {journal.total_debit}
                                        </span>
                                        <span className="rounded border border-stone-400 bg-stone-100 px-2 py-0.5 text-xs font-semibold uppercase text-stone-800">
                                            {journal.status}
                                        </span>

                                        {journal.status === 'posted' && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    reversalForm.reset();
                                                    setReversingId(reversingId === journal.id ? null : journal.id);
                                                }}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-semibold text-stone-900 hover:bg-stone-100"
                                            >
                                                Reverse
                                            </button>
                                        )}
                                    </div>
                                </div>

                                <ul className="mt-3 space-y-1 text-xs text-stone-700">
                                    {journal.lines.map((line) => (
                                        <li key={line.id} className="flex flex-wrap justify-between gap-2">
                                            <span>
                                                {line.account_code} {line.account_name}
                                            </span>
                                            <span className="tabular-nums">
                                                Dr {line.debit} / Cr {line.credit}
                                            </span>
                                        </li>
                                    ))}
                                </ul>

                                {reversingId === journal.id && (
                                    <form
                                        onSubmit={(e) => submitReversal(e, journal.id)}
                                        className="mt-4 flex flex-col gap-3 rounded-md border border-stone-300 bg-stone-50 p-4 sm:flex-row sm:items-end"
                                    >
                                        <div className="flex-1">
                                            <label
                                                htmlFor={`reversal-reason-${journal.id}`}
                                                className="block text-xs font-medium text-stone-900"
                                            >
                                                Reversal reason
                                            </label>
                                            <input
                                                id={`reversal-reason-${journal.id}`}
                                                type="text"
                                                required
                                                value={reversalForm.data.reason}
                                                onChange={(e) => reversalForm.setData('reason', e.target.value)}
                                                placeholder="Wrong account or duplicate entry"
                                                className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                            />
                                            {reversalForm.errors.reason && (
                                                <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                                    {reversalForm.errors.reason}
                                                </p>
                                            )}
                                        </div>

                                        <div className="flex gap-2">
                                            <button
                                                type="submit"
                                                disabled={reversalForm.processing}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-900 bg-stone-900 px-4 text-xs font-semibold text-white hover:bg-stone-800"
                                            >
                                                {reversalForm.processing ? 'Reversing...' : 'Confirm reversal'}
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setReversingId(null)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-medium text-stone-800 hover:bg-stone-100"
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    </form>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </section>

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
                <section aria-labelledby="periods-heading" className="rounded-lg border border-stone-300 bg-white p-5 lg:col-span-1">
                    <h2 id="periods-heading" className="text-base font-semibold text-stone-900">
                        Accounting periods
                    </h2>

                    {periods.length === 0 ? (
                        <p className="mt-3 text-sm text-stone-600">
                            No accounting periods created yet. Posting a journal opens its calendar month automatically.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200">
                            {periods.map((period) => (
                                <li key={period.id} className="py-3 first:pt-0 last:pb-0">
                                    <div className="flex items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-stone-900 tabular-nums">
                                                {period.name}
                                            </p>
                                            <p className="text-xs text-stone-600 tabular-nums">
                                                {period.start_date} to {period.end_date}
                                            </p>
                                        </div>

                                        {period.status === 'open' ? (
                                            <button
                                                type="button"
                                                onClick={() => closePeriod(period.id)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-semibold text-stone-900 hover:bg-stone-100"
                                            >
                                                Close period
                                            </button>
                                        ) : (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    reopenForm.reset();
                                                    setReopeningPeriodId(reopeningPeriodId === period.id ? null : period.id);
                                                }}
                                                className="inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-3 text-xs font-semibold text-white hover:bg-teal-900"
                                            >
                                                Reopen period
                                            </button>
                                        )}
                                    </div>

                                    {reopeningPeriodId === period.id && (
                                        <form onSubmit={(e) => submitReopen(e, period.id)} className="mt-3 space-y-2">
                                            <label
                                                htmlFor={`reopen-reason-${period.id}`}
                                                className="block text-xs font-medium text-stone-900"
                                            >
                                                Reopen reason
                                            </label>
                                            <input
                                                id={`reopen-reason-${period.id}`}
                                                type="text"
                                                required
                                                value={reopenForm.data.reason}
                                                onChange={(e) => reopenForm.setData('reason', e.target.value)}
                                                placeholder="Adjustment entry required"
                                                className="block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                            />
                                            <button
                                                type="submit"
                                                disabled={reopenForm.processing}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-900 bg-stone-900 px-3 text-xs font-semibold text-white"
                                            >
                                                Confirm reopen
                                            </button>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="coa-heading" className="rounded-lg border border-stone-300 bg-white p-5 lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="coa-heading" className="text-base font-semibold text-stone-900">
                            Chart of accounts ({filteredAccounts.length})
                        </h2>

                        <div>
                            <label htmlFor="coa-filter" className="sr-only">
                                Filter by account type
                            </label>
                            <select
                                id="coa-filter"
                                value={typeFilter}
                                onChange={(e) => setTypeFilter(e.target.value as 'all' | AccountType)}
                                className="min-h-11 rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                            >
                                <option value="all">All types</option>
                                {accountTypes.map((t) => (
                                    <option key={t} value={t}>
                                        {t}
                                    </option>
                                ))}
                            </select>
                        </div>
                    </div>

                    <form onSubmit={submitAccount} className="mt-4 grid grid-cols-1 gap-3 border-b border-stone-200 pb-4 sm:grid-cols-4 sm:items-end">
                        <div>
                            <label htmlFor="coa-code" className="block text-xs font-medium text-stone-900">
                                Code
                            </label>
                            <input
                                id="coa-code"
                                type="text"
                                required
                                value={accountForm.data.code}
                                onChange={(e) => accountForm.setData('code', e.target.value)}
                                placeholder="5600"
                                className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 tabular-nums"
                            />
                            {accountForm.errors.code && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                    {accountForm.errors.code}
                                </p>
                            )}
                        </div>

                        <div className="sm:col-span-2">
                            <label htmlFor="coa-name" className="block text-xs font-medium text-stone-900">
                                Account name
                            </label>
                            <input
                                id="coa-name"
                                type="text"
                                required
                                value={accountForm.data.name}
                                onChange={(e) => accountForm.setData('name', e.target.value)}
                                placeholder="Health & Medical"
                                className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                            />
                            {accountForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                    {accountForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="coa-type" className="block text-xs font-medium text-stone-900">
                                Type
                            </label>
                            <div className="mt-1 flex gap-2">
                                <select
                                    id="coa-type"
                                    value={accountForm.data.account_type}
                                    onChange={(e) => accountForm.setData('account_type', e.target.value as AccountType)}
                                    className="block min-h-11 w-full rounded-md border border-stone-500 bg-white px-2.5 text-sm text-stone-900"
                                >
                                    {accountTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                                <button
                                    type="submit"
                                    disabled={accountForm.processing}
                                    className="inline-flex min-h-11 shrink-0 items-center rounded-md border border-teal-800 bg-teal-800 px-3 text-sm font-semibold text-white hover:bg-teal-900"
                                >
                                    Add
                                </button>
                            </div>
                        </div>
                    </form>

                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700">
                                <tr>
                                    <th scope="col" className="px-3 py-2.5">Code</th>
                                    <th scope="col" className="px-3 py-2.5">Name</th>
                                    <th scope="col" className="px-3 py-2.5">Type</th>
                                    <th scope="col" className="px-3 py-2.5">Normal balance</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200">
                                {filteredAccounts.map((acc) => (
                                    <tr key={acc.id}>
                                        <td className="px-3 py-2.5 font-medium text-stone-900 tabular-nums">{acc.code}</td>
                                        <td className="px-3 py-2.5 text-stone-900">{acc.name}</td>
                                        <td className="px-3 py-2.5 text-stone-700">{acc.account_type}</td>
                                        <td className="px-3 py-2.5 text-stone-700">{acc.normal_balance}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </AppLayout>
    );
}
