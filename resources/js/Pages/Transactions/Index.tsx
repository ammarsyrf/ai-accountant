import { Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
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

    return (
        <AppLayout>
            <Head title="Transactions" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Financial accounts and transactions
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Manage cash, bank, and e-wallet accounts, record normalized transactions with source evidence, and post them to the double-entry ledger.
            </p>

            {ledgerError && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-50 px-4 py-3 text-sm font-medium text-red-900"
                >
                    {ledgerError}
                </div>
            )}

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-3">
                <section aria-labelledby="accounts-heading" className="rounded-lg border border-stone-300 bg-white p-5 lg:col-span-1">
                    <h2 id="accounts-heading" className="text-base font-semibold text-stone-900">
                        Financial accounts ({financialAccounts.length})
                    </h2>

                    {financialAccounts.length === 0 ? (
                        <p className="mt-3 text-sm text-stone-600">
                            No financial accounts yet. Add a cash, bank, or e-wallet account below first.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200">
                            {financialAccounts.map((acc) => (
                                <li key={acc.id} className="py-3 first:pt-0 last:pb-0">
                                    <div className="flex items-baseline justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-stone-900">{acc.name}</p>
                                            <p className="text-xs text-stone-600">
                                                {acc.account_type}
                                                {acc.institution ? ` | ${acc.institution}` : ''}
                                                {acc.account_number_masked ? ` | ${acc.account_number_masked}` : ''}
                                            </p>
                                        </div>
                                        <span className="text-sm font-semibold text-stone-900 tabular-nums">
                                            {acc.currency_code} {acc.ledger_balance}
                                        </span>
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitAccount} className="mt-5 space-y-3 border-t border-stone-200 pt-4" noValidate>
                        <h3 className="text-sm font-semibold text-stone-900">Add financial account</h3>

                        <div>
                            <label htmlFor="fa-name" className="block text-xs font-medium text-stone-900">
                                Account name
                            </label>
                            <input
                                id="fa-name"
                                type="text"
                                required
                                value={accountForm.data.name}
                                onChange={(e) => accountForm.setData('name', e.target.value)}
                                placeholder="Main Bank Checking"
                                className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                            />
                            {accountForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                    {accountForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-2 gap-3">
                            <div>
                                <label htmlFor="fa-type" className="block text-xs font-medium text-stone-900">
                                    Type
                                </label>
                                <select
                                    id="fa-type"
                                    value={accountForm.data.account_type}
                                    onChange={(e) => accountForm.setData('account_type', e.target.value as FinancialAccountType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-2.5 text-sm text-stone-900"
                                >
                                    {accountTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label htmlFor="fa-opening" className="block text-xs font-medium text-stone-900">
                                    Opening balance
                                </label>
                                <input
                                    id="fa-opening"
                                    type="text"
                                    inputMode="decimal"
                                    value={accountForm.data.opening_balance}
                                    onChange={(e) => accountForm.setData('opening_balance', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 tabular-nums"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={accountForm.processing}
                            className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-stone-800 bg-stone-900 px-4 text-sm font-semibold text-white hover:bg-stone-800 disabled:opacity-60"
                        >
                            {accountForm.processing ? 'Adding account...' : 'Add account'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="record-txn-heading" className="rounded-lg border border-stone-300 bg-white p-6 lg:col-span-2">
                    <h2 id="record-txn-heading" className="text-base font-semibold text-stone-900">
                        Record manual transaction
                    </h2>

                    <form onSubmit={submitTransaction} className="mt-4 space-y-4" noValidate>
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                            <div>
                                <label htmlFor="txn-type" className="block text-sm font-medium text-stone-900">
                                    Type
                                </label>
                                <select
                                    id="txn-type"
                                    value={txnForm.data.transaction_type}
                                    onChange={(e) => txnForm.setData('transaction_type', e.target.value as TransactionType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                >
                                    {transactionTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div>
                                <label htmlFor="txn-date" className="block text-sm font-medium text-stone-900">
                                    Date (UTC)
                                </label>
                                <input
                                    id="txn-date"
                                    type="date"
                                    required
                                    value={txnForm.data.transaction_date}
                                    onChange={(e) => txnForm.setData('transaction_date', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 tabular-nums"
                                />
                            </div>

                            <div>
                                <label htmlFor="txn-amount" className="block text-sm font-medium text-stone-900">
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
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 tabular-nums"
                                />
                                {txnForm.errors.amount && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                        {txnForm.errors.amount}
                                    </p>
                                )}
                            </div>
                        </div>

                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div>
                                <label htmlFor="txn-account" className="block text-sm font-medium text-stone-900">
                                    {isTransfer ? 'Source account' : 'Financial account'}
                                </label>
                                <select
                                    id="txn-account"
                                    required
                                    value={txnForm.data.financial_account_id}
                                    onChange={(e) => txnForm.setData('financial_account_id', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                >
                                    <option value="">Select account</option>
                                    {financialAccounts.map((acc) => (
                                        <option key={acc.id} value={acc.id}>
                                            {acc.name} ({acc.account_type})
                                        </option>
                                    ))}
                                </select>
                                {txnForm.errors.financial_account_id && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                        {txnForm.errors.financial_account_id}
                                    </p>
                                )}
                            </div>

                            {isTransfer ? (
                                <div>
                                    <label htmlFor="txn-dest-account" className="block text-sm font-medium text-stone-900">
                                        Destination account
                                    </label>
                                    <select
                                        id="txn-dest-account"
                                        required
                                        value={txnForm.data.destination_financial_account_id}
                                        onChange={(e) => txnForm.setData('destination_financial_account_id', e.target.value)}
                                        className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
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
                                    <label htmlFor="txn-category" className="block text-sm font-medium text-stone-900">
                                        Category
                                    </label>
                                    <select
                                        id="txn-category"
                                        value={txnForm.data.category_id}
                                        onChange={(e) => txnForm.setData('category_id', e.target.value)}
                                        className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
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
                                <label htmlFor="txn-desc" className="block text-sm font-medium text-stone-900">
                                    Description
                                </label>
                                <input
                                    id="txn-desc"
                                    type="text"
                                    required
                                    value={txnForm.data.description}
                                    onChange={(e) => txnForm.setData('description', e.target.value)}
                                    placeholder="Groceries or monthly transfer"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                />
                                {txnForm.errors.description && (
                                    <p role="alert" className="mt-1 text-xs font-medium text-red-800">
                                        {txnForm.errors.description}
                                    </p>
                                )}
                            </div>

                            <div>
                                <label htmlFor="txn-merchant" className="block text-sm font-medium text-stone-900">
                                    Merchant (optional)
                                </label>
                                <input
                                    id="txn-merchant"
                                    type="text"
                                    value={txnForm.data.merchant_name}
                                    onChange={(e) => txnForm.setData('merchant_name', e.target.value)}
                                    placeholder="Merchant name"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                />
                            </div>
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
                            <label className="inline-flex min-h-11 items-center gap-2 text-sm text-stone-800">
                                <input
                                    type="checkbox"
                                    checked={txnForm.data.auto_post}
                                    onChange={(e) => txnForm.setData('auto_post', e.target.checked)}
                                    className="h-4 w-4 rounded border-stone-500 text-teal-800"
                                />
                                Post to ledger immediately
                            </label>

                            <button
                                type="submit"
                                disabled={txnForm.processing || financialAccounts.length === 0}
                                className="inline-flex min-h-11 items-center justify-center rounded-md border border-teal-800 bg-teal-800 px-5 text-sm font-semibold text-white hover:bg-teal-900 disabled:opacity-60"
                            >
                                {txnForm.processing ? 'Saving...' : 'Save transaction'}
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <section aria-labelledby="txn-list-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3.5">
                    <h2 id="txn-list-heading" className="text-base font-semibold text-stone-900">
                        Recent transactions
                    </h2>
                </div>

                {transactions.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-stone-600">
                        No transactions recorded yet. Add a financial account and save your first transaction above.
                    </div>
                ) : (
                    <div className="divide-y divide-stone-200">
                        {transactions.map((txn) => (
                            <div key={txn.id} className="p-5">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
                                    <div>
                                        <span className="text-sm font-semibold text-stone-900">{txn.description}</span>
                                        <p className="text-xs text-stone-600">
                                            {txn.transaction_date} | {txn.transaction_type}
                                            {txn.financial_account_name ? ` | ${txn.financial_account_name}` : ''}
                                            {txn.destination_financial_account_name ? ` -> ${txn.destination_financial_account_name}` : ''}
                                            {txn.category_name ? ` | ${txn.category_name}` : ''}
                                            {txn.sources.length > 0 ? ` | Source: ${txn.sources[0].source_type}` : ''}
                                        </p>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-3">
                                        <span className="text-sm font-semibold text-stone-900 tabular-nums">
                                            {txn.currency_code} {txn.amount}
                                        </span>
                                        <span className="rounded border border-stone-400 bg-stone-100 px-2 py-0.5 text-xs font-semibold uppercase text-stone-800">
                                            {txn.status}
                                        </span>

                                        {(txn.status === 'confirmed' || txn.status === 'candidate') && (
                                            <button
                                                type="button"
                                                onClick={() => postTransaction(txn.id)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-3 text-xs font-semibold text-white hover:bg-teal-900"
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
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-semibold text-stone-900 hover:bg-stone-100"
                                            >
                                                Reverse
                                            </button>
                                        )}
                                    </div>
                                </div>

                                {reversingId === txn.id && (
                                    <form
                                        onSubmit={(e) => submitReversal(e, txn.id)}
                                        className="mt-4 flex flex-col gap-3 rounded-md border border-stone-300 bg-stone-50 p-4 sm:flex-row sm:items-end"
                                    >
                                        <div className="flex-1">
                                            <label htmlFor={`txn-rev-${txn.id}`} className="block text-xs font-medium text-stone-900">
                                                Reversal reason
                                            </label>
                                            <input
                                                id={`txn-rev-${txn.id}`}
                                                type="text"
                                                required
                                                value={reversalForm.data.reason}
                                                onChange={(e) => reversalForm.setData('reason', e.target.value)}
                                                placeholder="Entered wrong amount or account"
                                                className="mt-1 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                                            />
                                        </div>
                                        <div className="flex gap-2">
                                            <button
                                                type="submit"
                                                disabled={reversalForm.processing}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-900 bg-stone-900 px-4 text-xs font-semibold text-white"
                                            >
                                                Confirm reversal
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => setReversingId(null)}
                                                className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3 text-xs font-medium text-stone-800"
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
