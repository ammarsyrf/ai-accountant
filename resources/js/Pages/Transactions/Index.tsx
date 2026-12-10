import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import TransactionIcon from '@/Components/TransactionIcon';
import AppLayout from '@/Layouts/AppLayout';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type {
    CategoryItem,
    FinancialAccountItem,
    FinancialAccountType,
    TransactionItem,
    TransactionType,
} from '@/types/transactions';

export interface TransactionsPageProps {
    financialAccounts: FinancialAccountItem[];
    categories: CategoryItem[];
    transactions: TransactionItem[];
    accountTypes: FinancialAccountType[];
    transactionTypes: TransactionType[];
    todayUtc: string;
}

export default function Index({
    financialAccounts,
    categories,
    transactions,
    accountTypes,
    transactionTypes,
    todayUtc,
}: TransactionsPageProps) {
    const [reversingId, setReversingId] = useState<number | null>(null);

    const accountForm = useForm({
        name: '',
        account_type: (accountTypes[1] ?? 'bank') as FinancialAccountType,
        institution: '',
        account_number: '',
        opening_balance: '0.00',
        opening_balance_date: todayUtc,
    });

    const txnForm = useForm({
        transaction_type: 'expense' as TransactionType,
        transaction_date: todayUtc,
        description: '',
        amount: '',
        financial_account_id: financialAccounts[0] ? String(financialAccounts[0].id) : '',
        destination_financial_account_id: '',
        category_id: '',
        merchant_name: '',
        auto_post: true,
    });

    const reversalForm = useForm({ reason: '' });

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setReversingId(null);
            }
        };

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const submitAccount = (e: React.FormEvent) => {
        e.preventDefault();
        accountForm.post('/transactions/accounts', {
            preserveScroll: true,
            onSuccess: () => accountForm.reset('name', 'institution', 'account_number', 'opening_balance'),
        });
    };

    const submitTransaction = (e: React.FormEvent) => {
        e.preventDefault();
        txnForm.post('/transactions', {
            preserveScroll: true,
            onSuccess: () => txnForm.reset('description', 'amount', 'merchant_name', 'destination_financial_account_id'),
        });
    };

    const postTransaction = (id: number) => {
        router.post(`/transactions/${id}/post`, {}, { preserveScroll: true });
    };

    const submitReversal = (e: React.FormEvent, id: number) => {
        e.preventDefault();
        reversalForm.post(`/transactions/${id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                reversalForm.reset();
                setReversingId(null);
            },
        });
    };

    const isTransfer = txnForm.data.transaction_type === 'transfer';
    const ledgerError = (txnForm.errors as Record<string, string | undefined>).ledger;

    const [hideAmounts] = useHideAmounts();
    const [searchQuery, setSearchQuery] = useState('');
    const [accountFilter, setAccountFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('');
    const [sortBy, setSortBy] = useState<'newest' | 'highest'>('newest');
    const [onlyWhatCounts, setOnlyWhatCounts] = useState(false);

    const filteredTransactions = transactions
        .filter((txn) => {
            if (onlyWhatCounts && (txn.transaction_type === 'transfer' || txn.status === 'excluded')) {
                return false;
            }
            if (accountFilter && txn.financial_account_name !== accountFilter) {
                return false;
            }
            if (statusFilter && txn.status !== statusFilter) {
                return false;
            }
            if (searchQuery.trim() !== '') {
                const q = searchQuery.toLowerCase();
                const hay = [txn.description, txn.category_name, txn.financial_account_name, txn.transaction_type]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase();
                if (!hay.includes(q)) {
                    return false;
                }
            }
            return true;
        })
        .sort((a, b) => {
            if (sortBy === 'highest') {
                return Number(b.amount) - Number(a.amount);
            }
            return (b.transaction_date ?? '').localeCompare(a.transaction_date ?? '') || b.id - a.id;
        });

    const hasActiveFilter = searchQuery !== '' || accountFilter !== '' || statusFilter !== '' || sortBy !== 'newest' || onlyWhatCounts;

    return (
        <AppLayout>
            <Head title="Transactions" />

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Financial accounts and transactions
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Manage cash, bank, and e-wallet accounts, record normalized transactions with source evidence, and post them to the double-entry ledger.
            </p>

            {ledgerError && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-950/60 px-4 py-3 text-sm font-medium text-red-200"
                >
                    {ledgerError}
                </div>
            )}

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
                <section aria-labelledby="accounts-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-5 lg:col-span-1">
                    <h2 id="accounts-heading" className="text-base font-semibold text-white">
                        Financial accounts ({financialAccounts.length})
                    </h2>

                    {financialAccounts.length === 0 ? (
                        <p className="mt-3 text-sm text-slate-400">
                            No financial accounts yet. Add a cash, bank, or e-wallet account below first.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-blue-950">
                            {financialAccounts.map((acc) => (
                                <li key={acc.id} className="py-3 first:pt-0 last:pb-0">
                                    <div className="flex items-baseline justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-white">{acc.name}</p>
                                            <p className="text-xs text-slate-400">
                                                {acc.account_type}
                                                {acc.institution ? ` | ${acc.institution}` : ''}
                                                {acc.account_number_masked ? ` | ${acc.account_number_masked}` : ''}
                                            </p>
                                        </div>
                                        <span className="text-sm font-semibold text-white tabular-nums">
                                            {acc.currency_code} {acc.ledger_balance}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitAccount} className="mt-5 space-y-3 border-t border-blue-950 pt-4" noValidate>
                        <h3 className="text-sm font-semibold text-white">Add financial account</h3>

                        <div>
                            <label htmlFor="fa-name" className="block text-xs font-medium text-white">
                                Account name
                            </label>
                            <input
                                id="fa-name"
                                type="text"
                                required
                                value={accountForm.data.name}
                                onChange={(e) => accountForm.setData('name', e.target.value)}
                                placeholder="Main Bank Checking"
                                className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {accountForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                    {accountForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label htmlFor="fa-type" className="block text-xs font-medium text-white">
                                    Type
                                </label>
                                <select
                                    id="fa-type"
                                    value={accountForm.data.account_type}
                                    onChange={(e) => accountForm.setData('account_type', e.target.value as FinancialAccountType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm text-white"
                                >
                                    {accountTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label htmlFor="fa-opening" className="block text-xs font-medium text-white">
                                    Opening balance
                                </label>
                                <input
                                    id="fa-opening"
                                    type="text"
                                    inputMode="decimal"
                                    value={accountForm.data.opening_balance}
                                    onChange={(e) => accountForm.setData('opening_balance', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white tabular-nums"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={accountForm.processing}
                            className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-stone-800 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-800 disabled:opacity-60"
                        >
                            {accountForm.processing ? 'Adding account...' : 'Add account'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="record-txn-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6 lg:col-span-2">
                    <h2 id="record-txn-heading" className="text-base font-semibold text-white">
                        Record manual transaction
                    </h2>

                    <form onSubmit={submitTransaction} className="mt-4 space-y-4" noValidate>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label htmlFor="txn-type" className="block text-sm font-medium text-white">
                                    Type
                                </label>
                                <select
                                    id="txn-type"
                                    value={txnForm.data.transaction_type}
                                    onChange={(e) => txnForm.setData('transaction_type', e.target.value as TransactionType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                >
                                    {transactionTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label htmlFor="txn-date" className="block text-sm font-medium text-white">
                                    Date (UTC)
                                </label>
                                <input
                                    id="txn-date"
                                    type="date"
                                    required
                                    value={txnForm.data.transaction_date}
                                    onChange={(e) => txnForm.setData('transaction_date', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white tabular-nums"
                                />
                            </div>

                            <div>
                                <label htmlFor="txn-amount" className="block text-sm font-medium text-white">
                                    Amount (IDR)
                                </label>
                                <input
                                    id="txn-amount"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={txnForm.data.amount}
                                    onChange={(e) => txnForm.setData('amount', e.target.value)}
                                    placeholder="50000.00"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white tabular-nums"
                                />
                                {txnForm.errors.amount && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                        {txnForm.errors.amount}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="txn-account" className="block text-sm font-medium text-white">
                                    {isTransfer ? 'Source account' : 'Financial account'}
                                </label>
                                <select
                                    id="txn-account"
                                    required
                                    value={txnForm.data.financial_account_id}
                                    onChange={(e) => txnForm.setData('financial_account_id', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                >
                                    <option value="">Select account</option>
                                    {financialAccounts.map((acc) => (
                                        <option key={acc.id} value={acc.id}>
                                            {acc.name} ({acc.account_type})
                                        </option>
                                    ))}
                                </select>
                                {txnForm.errors.financial_account_id && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                        {txnForm.errors.financial_account_id}
                                    </p>
                                )}
                            </div>

                            {isTransfer ? (
                                <div>
                                    <label htmlFor="txn-dest-account" className="block text-sm font-medium text-white">
                                        Destination account
                                    </label>
                                    <select
                                        id="txn-dest-account"
                                        required
                                        value={txnForm.data.destination_financial_account_id}
                                        onChange={(e) => txnForm.setData('destination_financial_account_id', e.target.value)}
                                        className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                    >
                                        <option value="">Select destination account</option>
                                        {financialAccounts.map((acc) => (
                                            <option key={acc.id} value={acc.id}>
                                                {acc.name} ({acc.account_type})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            ) : (
                                <div>
                                    <label htmlFor="txn-category" className="block text-sm font-medium text-white">
                                        Category
                                    </label>
                                    <select
                                        id="txn-category"
                                        value={txnForm.data.category_id}
                                        onChange={(e) => txnForm.setData('category_id', e.target.value)}
                                        className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                    >
                                        <option value="">Default category</option>
                                        {categories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>
                                                {cat.name} ({cat.category_type})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="txn-desc" className="block text-sm font-medium text-white">
                                    Description
                                </label>
                                <input
                                    id="txn-desc"
                                    type="text"
                                    required
                                    value={txnForm.data.description}
                                    onChange={(e) => txnForm.setData('description', e.target.value)}
                                    placeholder="Groceries or monthly transfer"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                />
                                {txnForm.errors.description && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                        {txnForm.errors.description}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="txn-merchant" className="block text-sm font-medium text-white">
                                    Merchant (optional)
                                </label>
                                <input
                                    id="txn-merchant"
                                    type="text"
                                    value={txnForm.data.merchant_name}
                                    onChange={(e) => txnForm.setData('merchant_name', e.target.value)}
                                    placeholder="Merchant name"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
                            <label className="inline-flex min-h-11 items-center gap-2 text-sm text-slate-100">
                                <input
                                    type="checkbox"
                                    checked={txnForm.data.auto_post}
                                    onChange={(e) => txnForm.setData('auto_post', e.target.checked)}
                                    className="h-4 w-4 rounded border-blue-800 text-blue-900"
                                />
                                Post to ledger immediately
                            </label>

                            <button
                                type="submit"
                                disabled={txnForm.processing || financialAccounts.length === 0}
                                className="inline-flex min-h-11 items-center justify-center rounded-md border border-blue-900 bg-blue-900 px-5 text-sm font-semibold text-white hover:bg-blue-900 disabled:opacity-60"
                            >
                                {txnForm.processing ? 'Saving...' : 'Save transaction'}
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <section aria-labelledby="txn-list-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="flex flex-col gap-3 border-b border-blue-950 px-5 py-3.5 sm:flex-row sm:items-center sm:justify-between">
                    <h2 id="txn-list-heading" className="text-base font-semibold text-white">
                        Recent transactions ({filteredTransactions.length})
                    </h2>

                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="search"
                            aria-label="Search transactions"
                            placeholder="Search merchant or category..."
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            className="min-h-9 rounded-md border border-blue-900 bg-[#090d16] px-3 text-xs text-white placeholder:text-slate-500"
                        />
                        <select
                            aria-label="Filter by account"
                            value={accountFilter}
                            onChange={(e) => setAccountFilter(e.target.value)}
                            className="min-h-9 rounded-md border border-blue-900 bg-[#090d16] px-2.5 text-xs text-white"
                        >
                            <option value="">All accounts</option>
                            {financialAccounts.map((acc) => (
                                <option key={acc.id} value={acc.name}>
                                    {acc.name}
                                </option>
                            ))}
                        </select>
                        <select
                            aria-label="Filter by status"
                            value={statusFilter}
                            onChange={(e) => setStatusFilter(e.target.value)}
                            className="min-h-9 rounded-md border border-blue-900 bg-[#090d16] px-2.5 text-xs text-white"
                        >
                            <option value="">All statuses</option>
                            <option value="candidate">candidate</option>
                            <option value="confirmed">confirmed</option>
                            <option value="posted">posted</option>
                            <option value="reversed">reversed</option>
                        </select>
                        <select
                            aria-label="Sort transactions"
                            value={sortBy}
                            onChange={(e) => setSortBy(e.target.value as 'newest' | 'highest')}
                            className="min-h-9 rounded-md border border-blue-900 bg-[#090d16] px-2.5 text-xs text-white"
                        >
                            <option value="newest">Newest</option>
                            <option value="highest">Highest amount</option>
                        </select>
                        <button
                            type="button"
                            onClick={() => setOnlyWhatCounts((prev) => !prev)}
                            className={
                                onlyWhatCounts
                                    ? 'min-h-9 rounded-md border border-sky-400 bg-sky-400/20 px-3 text-xs font-semibold text-white'
                                    : 'min-h-9 rounded-md border border-blue-900 bg-[#090d16] px-3 text-xs font-medium text-slate-300'
                            }
                        >
                            Only what counts
                        </button>
                        {hasActiveFilter && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchQuery('');
                                    setAccountFilter('');
                                    setStatusFilter('');
                                    setSortBy('newest');
                                    setOnlyWhatCounts(false);
                                }}
                                className="min-h-9 rounded-md px-2 text-xs font-medium text-sky-400 hover:underline"
                            >
                                Reset
                            </button>
                        )}
                    </div>
                </div>

                {filteredTransactions.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-slate-400">
                        {transactions.length === 0
                            ? 'No transactions recorded yet. Add a financial account and save your first transaction above.'
                            : 'No transactions match the active search or filter.'}
                    </div>
                ) : (
                    <div className="divide-y divide-blue-950">
                        {filteredTransactions.map((txn) => (
                            <div key={txn.id} className="p-5">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="flex items-start gap-3">
                                        <TransactionIcon
                                            label={txn.description}
                                            category={txn.category_name}
                                            type={txn.transaction_type}
                                            size="md"
                                        />
                                        <div>
                                            <span className="text-sm font-semibold text-white">{txn.description}</span>
                                            <p className="text-xs text-slate-400">
                                                {txn.transaction_date} | {txn.transaction_type}
                                                {txn.financial_account_name ? ` | ${txn.financial_account_name}` : ''}
                                                {txn.destination_financial_account_name ? ` -> ${txn.destination_financial_account_name}` : ''}
                                                {txn.category_name ? ` | ${txn.category_name}` : ''}
                                                {txn.sources.length > 0 ? ` | Source: ${txn.sources[0].source_type}` : ''}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <span className="text-sm font-semibold text-white tabular-nums">
                                            {maskAmount(`${txn.currency_code} ${txn.amount}`, hideAmounts)}
                                        </span>
                                        <span className="rounded border border-stone-400 bg-blue-950 px-2 py-0.5 text-xs font-semibold uppercase text-slate-100">
                                            {txn.status}
                                        </span>

                                        {(txn.status === 'confirmed' || txn.status === 'candidate') && (
                                            <button
                                                type="button"
                                                onClick={() => postTransaction(txn.id)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-blue-900 bg-blue-900 px-3 text-xs font-semibold text-white hover:bg-blue-900"
                                            >
                                                Post to ledger
                                            </button>
                                        )}

                                        {txn.status === 'posted' && (
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    reversalForm.reset();
                                                    setReversingId(reversingId === txn.id ? null : txn.id);
                                                }}
                                                className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-semibold text-white hover:bg-blue-950"
                                            >
                                                Reverse
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {reversingId === txn.id && (
                                    <form
                                        onSubmit={(e) => submitReversal(e, txn.id)}
                                        className="mt-4 flex flex-col gap-3 rounded-md border border-blue-900 bg-[#090d16] p-4 sm:flex-row sm:items-end"
                                    >
                                        <div className="flex-1">
                                            <label htmlFor={`txn-rev-${txn.id}`} className="block text-xs font-medium text-white">
                                                Reversal reason
                                            </label>
                                            <input
                                                id={`txn-rev-${txn.id}`}
                                                type="text"
                                                required
                                                value={reversalForm.data.reason}
                                                onChange={(e) => reversalForm.setData('reason', e.target.value)}
                                                placeholder="Entered wrong amount or account"
                                                className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                                            />
                                        </div>
                                        <div className="flex gap-2">
                                            <button
                                                type="submit"
                                                disabled={reversalForm.processing}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-900 bg-blue-900 px-4 text-xs font-semibold text-white"
                                            >
                                                Confirm reversal
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setReversingId(null)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-medium text-slate-100"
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
        </AppLayout>
    );
}
