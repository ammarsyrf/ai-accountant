import { Link, useForm, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import FloatingAiBuddy from '@/Components/FloatingAiBuddy';
import TransactionIcon from '@/Components/TransactionIcon';
import { useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';

interface AppLayoutProps {
    title?: string;
    darkCanvas?: boolean;
    children: ReactNode;
}

export default function AppLayout({ children, darkCanvas = false }: AppLayoutProps) {
    const { url, props } = usePage<SharedInertiaProps>();
    const user = props.auth?.user;
    const flashStatus = props.flash?.status;
    const quickAccounts = props.quickAddAccounts ?? [];
    const emailHealth = props.emailHealth;
    const logoutForm = useForm({});
    const [toolsOpen, setToolsOpen] = useState(
        ['/accounting', '/wealth', '/planning', '/imports', '/reconciliation', '/documents', '/ai', '/integrations', '/ingestion']
            .some((prefix) => url.startsWith(prefix)),
    );
    const [addModalOpen, setAddModalOpen] = useState(() => url.includes('add=payment'));
    const [showDatePicker, setShowDatePicker] = useState(false);
    const [hideAmounts, toggleHideAmounts] = useHideAmounts();

    const todayIso = new Date().toISOString().slice(0, 10);
    const yesterdayIso = new Date(Date.now() - 86_400_000).toISOString().slice(0, 10);

    const quickForm = useForm({
        transaction_type: 'expense',
        transaction_date: todayIso,
        description: '',
        amount: '',
        notes: '',
        financial_account_id: quickAccounts[0] ? String(quickAccounts[0].id) : '',
        destination_financial_account_id: quickAccounts[1] ? String(quickAccounts[1].id) : '',
        auto_post: true,
    });

    const primaryNav = [
        { href: '/', label: 'Home' },
        { href: '/transactions', label: 'Transactions' },
        { href: '/reports', label: 'Reports' },
        { href: '/assistant', label: 'Assistant' },
        { href: '/settings/profile', label: 'Profile & Security' },
    ];

    const toolNav = [
        { href: '/integrations', label: 'Email connections' },
        { href: '/ingestion', label: 'Ingested email' },
        { href: '/reconciliation', label: 'Review queue' },
        { href: '/imports', label: 'CSV imports' },
        { href: '/planning', label: 'Budgets & goals' },
        { href: '/wealth', label: 'Wealth' },
        { href: '/documents', label: 'Documents' },
        { href: '/ai', label: 'AI engine' },
    ];

    const isActive = (href: string): boolean => {
        if (href === '/') {
            return url === '/' || url === '' || url.startsWith('/?');
        }

        return url.startsWith(href);
    };

    const handleLogout = (e: React.FormEvent) => {
        e.preventDefault();
        logoutForm.post('/logout');
    };

    const submitQuickAdd = (e: React.FormEvent) => {
        e.preventDefault();
        quickForm.post('/transactions', {
            preserveScroll: true,
            onSuccess: () => {
                quickForm.reset('description', 'amount');
                setAddModalOpen(false);
            },
        });
    };

    return (
        <div className="min-h-screen bg-[#090d16] text-white flex flex-col lg:flex-row">
            <aside className="w-full shrink-0 border-b border-blue-950 bg-[#0b1120] px-4 py-4 lg:w-64 lg:border-b-0 lg:border-r lg:px-5 lg:py-6 flex flex-col justify-between">
                <div>
                    <div className="flex items-center justify-between gap-3 px-2">
                        <Link href="/" className="flex items-center gap-2.5">
                            <span className="inline-flex h-8 w-8 items-center justify-center rounded-lg bg-sky-400 text-xs font-bold text-slate-950">
                                AI
                            </span>
                            <div className="min-w-0">
                                <p className="text-sm font-semibold tracking-tight text-white truncate">
                                    {user?.name ?? 'Personal'}
                                </p>
                                <p className="text-[11px] text-sky-300/80 truncate">AI Accountant</p>
                            </div>
                        </Link>
                    </div>

                    <div className="mt-5">
                        <button
                            type="button"
                            onClick={() => setAddModalOpen(true)}
                            className="flex min-h-10 w-full items-center justify-center gap-2 rounded-full bg-sky-400 px-4 text-sm font-semibold text-slate-950 shadow-xs transition hover:bg-sky-300"
                        >
                            <span>+ Add</span>
                        </button>
                    </div>

                    <nav aria-label="Primary" className="mt-4 space-y-1">
                        {primaryNav.map((item) => {
                            const active = isActive(item.href);

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    className={
                                        active
                                            ? 'flex min-h-10 items-center rounded-full bg-blue-900 px-4 text-sm font-semibold text-white border border-sky-400/40'
                                            : 'flex min-h-10 items-center rounded-full px-4 text-sm font-medium text-slate-300 hover:bg-blue-950 hover:text-sky-300'
                                    }
                                >
                                    {item.label}
                                </Link>
                            );
                        })}

                        <div className="pt-2">
                            <button
                                type="button"
                                onClick={() => setToolsOpen((prev) => !prev)}
                                aria-expanded={toolsOpen}
                                className="flex min-h-10 w-full items-center justify-between rounded-full px-4 text-sm font-medium text-slate-300 hover:bg-blue-950 hover:text-sky-300"
                            >
                                <span>Tools</span>
                                <span className="text-xs text-sky-300">{toolsOpen ? '−' : '+'}</span>
                            </button>

                            {toolsOpen && (
                                <div className="mt-1 space-y-1 pl-3">
                                    {toolNav.map((item) => {
                                        const active = isActive(item.href);

                                        return (
                                            <Link
                                                key={item.href}
                                                href={item.href}
                                                aria-current={active ? 'page' : undefined}
                                                className={
                                                    active
                                                        ? 'flex min-h-9 items-center rounded-lg bg-blue-950 px-3 text-xs font-semibold text-sky-300'
                                                        : 'flex min-h-9 items-center rounded-lg px-3 text-xs font-medium text-slate-400 hover:bg-blue-950/70 hover:text-sky-200'
                                                }
                                            >
                                                {item.label}
                                            </Link>
                                        );
                                    })}
                                </div>
                            )}
                        </div>
                    </nav>
                </div>

                <div className="mt-6 border-t border-blue-950 pt-4 space-y-2">
                    <button
                        type="button"
                        onClick={toggleHideAmounts}
                        aria-pressed={hideAmounts}
                        className="flex min-h-9 w-full items-center justify-between rounded-lg border border-blue-950 bg-[#0f172a] px-3 text-xs font-medium text-slate-300 hover:border-sky-400/50 hover:text-white"
                    >
                        <span>Hide amounts</span>
                        <span className={hideAmounts ? 'text-sky-400 font-semibold' : 'text-slate-500'}>
                            {hideAmounts ? 'ON' : 'OFF'}
                        </span>
                    </button>
                    {user && (
                        <p className="px-2 text-xs text-slate-400 truncate" title={user.email}>
                            {user.email}
                        </p>
                    )}
                    <form onSubmit={handleLogout} className="mt-2">
                        <button
                            type="submit"
                            disabled={logoutForm.processing}
                            className="inline-flex min-h-9 w-full items-center justify-center rounded-lg border border-blue-900 bg-blue-950 px-3 text-xs font-medium text-white hover:bg-blue-900 disabled:opacity-60"
                        >
                            {logoutForm.processing ? 'Signing out...' : 'Sign out'}
                        </button>
                    </form>
                </div>
            </aside>

            <div className="flex-1 bg-[#090d16] text-white">
                {flashStatus && (
                    <div
                        role="status"
                        className="mx-auto max-w-5xl px-4 sm:px-8 pt-6"
                    >
                        <div className="rounded-lg border border-sky-400/40 bg-blue-950 px-4 py-3 text-sm font-medium text-sky-200">
                            {flashStatus}
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.needs_reauth > 0 && (
                    <div className="mx-auto max-w-5xl px-4 sm:px-8 pt-6">
                        <div
                            role="alert"
                            className="flex flex-col gap-3 rounded-lg border border-amber-500/50 bg-amber-950/50 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                        >
                            <p className="font-medium text-amber-100">
                                {emailHealth.needs_reauth === 1
                                    ? 'One email connection needs you to sign in again, so new transactions have stopped syncing.'
                                    : `${emailHealth.needs_reauth} email connections need you to sign in again, so new transactions have stopped syncing.`}
                            </p>
                            <Link
                                href="/integrations"
                                className="inline-flex min-h-9 shrink-0 items-center justify-center rounded-full bg-amber-400 px-4 text-xs font-semibold text-amber-950 hover:bg-amber-300"
                            >
                                Reconnect
                            </Link>
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.connected === 0 && (
                    <div className="mx-auto max-w-5xl px-4 sm:px-8 pt-6">
                        <div
                            role="alert"
                            className="flex flex-col gap-3 rounded-lg border border-sky-500/40 bg-blue-950/60 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between"
                        >
                            <p className="font-medium text-sky-100">
                                No email account is connected yet, so transactions cannot be captured automatically.
                            </p>
                            <Link
                                href="/integrations"
                                className="inline-flex min-h-9 shrink-0 items-center justify-center rounded-full bg-sky-400 px-4 text-xs font-semibold text-slate-950 hover:bg-sky-300"
                            >
                                Connect Gmail
                            </Link>
                        </div>
                    </div>
                )}

                <main className={darkCanvas ? 'mx-auto w-full max-w-5xl px-4 sm:px-8 py-8' : 'mx-auto w-full max-w-5xl px-4 sm:px-6 py-8'}>
                    {children}
                </main>
            </div>

            {addModalOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="quick-add-title"
                    onClick={() => setAddModalOpen(false)}
                    className="fixed inset-0 z-50 flex justify-end bg-black/70 backdrop-blur-[1px]"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className="flex h-full w-full max-w-md flex-col border-l border-blue-900 bg-[#090d16] text-white shadow-2xl"
                    >
                        <div className="flex items-center justify-between px-5 pt-5">
                            <h2 id="quick-add-title" className="sr-only">
                                Quick add payment
                            </h2>
                            <div className="grid flex-1 grid-cols-3 rounded-full border border-blue-950 bg-[#0f172a] p-1">
                                {(
                                    [
                                        { value: 'expense', label: 'Payment' },
                                        { value: 'income', label: 'Income' },
                                        { value: 'transfer', label: 'Transfer' },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.value}
                                        type="button"
                                        onClick={() => quickForm.setData('transaction_type', tab.value)}
                                        className={
                                            quickForm.data.transaction_type === tab.value
                                                ? 'rounded-full border border-sky-400/40 bg-[#090d16] py-1.5 text-xs font-semibold text-white'
                                                : 'rounded-full py-1.5 text-xs font-medium text-slate-400 hover:text-white'
                                        }
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                            <button
                                type="button"
                                aria-label="Close"
                                onClick={() => setAddModalOpen(false)}
                                className="ml-3 flex h-8 w-8 items-center justify-center rounded-full text-slate-400 hover:bg-blue-950 hover:text-white"
                            >
                                ×
                            </button>
                        </div>

                        {quickAccounts.length === 0 ? (
                            <div className="m-5 rounded-2xl border border-blue-900 bg-[#0f172a] p-5 text-sm text-slate-300">
                                <p>Create a financial account (bank, cash, or e-wallet) first before recording payments.</p>
                                <Link
                                    href="/transactions"
                                    onClick={() => setAddModalOpen(false)}
                                    className="mt-4 inline-flex min-h-10 items-center rounded-full bg-sky-400 px-4 text-xs font-semibold text-slate-950"
                                >
                                    Go to Transactions
                                </Link>
                            </div>
                        ) : (
                            <form onSubmit={submitQuickAdd} className="flex flex-1 flex-col overflow-y-auto px-5 pb-5 pt-6">
                                <div className="flex items-center justify-center gap-2 py-4">
                                    <span className="rounded-lg border border-blue-900 bg-[#0f172a] px-2.5 py-1 text-xs font-semibold text-sky-300">
                                        Rp
                                    </span>
                                    <input
                                        id="qa-amount"
                                        type="text"
                                        inputMode="decimal"
                                        required
                                        aria-label="Amount (IDR)"
                                        placeholder="0"
                                        value={quickForm.data.amount}
                                        onChange={(e) => quickForm.setData('amount', e.target.value)}
                                        className="w-48 bg-transparent text-center text-4xl font-bold tabular-nums text-white placeholder:text-slate-600 focus:outline-none"
                                    />
                                </div>

                                <div className="mt-2 overflow-hidden rounded-2xl border border-blue-950 bg-[#0f172a]">
                                    <div className="flex items-center gap-3 px-4 py-3.5">
                                        <TransactionIcon
                                            label={quickForm.data.description}
                                            type={quickForm.data.transaction_type}
                                            size="sm"
                                        />
                                        <input
                                            id="qa-desc"
                                            type="text"
                                            required
                                            aria-label="Description or merchant"
                                            placeholder={
                                                quickForm.data.transaction_type === 'income'
                                                    ? 'Where did you receive from?'
                                                    : 'Where did you pay?'
                                            }
                                            value={quickForm.data.description}
                                            onChange={(e) => quickForm.setData('description', e.target.value)}
                                            className="w-full bg-transparent text-sm text-white placeholder:text-slate-400 focus:outline-none"
                                        />
                                    </div>
                                    <div className="flex items-center justify-between border-t border-blue-950 px-4 py-3 text-xs">
                                        <div>
                                            <p className="font-medium text-white">Auto-icon & ledger</p>
                                            <p className="text-[11px] text-slate-400">Matches merchant & transaction type</p>
                                        </div>
                                        <Link
                                            href="/transactions"
                                            onClick={() => setAddModalOpen(false)}
                                            className="font-medium text-sky-400 hover:underline"
                                        >
                                            Full form &gt;
                                        </Link>
                                    </div>
                                </div>

                                <div className="mt-5">
                                    <p className="text-xs font-medium text-slate-400">
                                        {quickForm.data.transaction_type === 'income' ? 'Received in' : 'Paid with'}
                                    </p>
                                    <div className="mt-2 flex gap-2 overflow-x-auto pb-1">
                                        {quickAccounts.map((acc) => {
                                            const active = quickForm.data.financial_account_id === String(acc.id);
                                            return (
                                                <button
                                                    key={acc.id}
                                                    type="button"
                                                    onClick={() => quickForm.setData('financial_account_id', String(acc.id))}
                                                    className={
                                                        active
                                                            ? 'inline-flex shrink-0 items-center gap-2 rounded-full border border-sky-400 bg-sky-400/20 px-3.5 py-2 text-xs font-semibold text-white'
                                                            : 'inline-flex shrink-0 items-center gap-2 rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-2 text-xs font-medium text-slate-300 hover:border-blue-700 hover:text-white'
                                                    }
                                                >
                                                    <span className="h-2 w-2 rounded-full bg-sky-400" />
                                                    {acc.name}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                {quickForm.data.transaction_type === 'transfer' && (
                                    <div className="mt-4">
                                        <p className="text-xs font-medium text-slate-400">To account</p>
                                        <div className="mt-2 flex gap-2 overflow-x-auto pb-1">
                                            {quickAccounts.map((acc) => {
                                                const active = quickForm.data.destination_financial_account_id === String(acc.id);
                                                return (
                                                    <button
                                                        key={acc.id}
                                                        type="button"
                                                        onClick={() => quickForm.setData('destination_financial_account_id', String(acc.id))}
                                                        className={
                                                            active
                                                                ? 'inline-flex shrink-0 items-center gap-2 rounded-full border border-sky-400 bg-sky-400/20 px-3.5 py-2 text-xs font-semibold text-white'
                                                                : 'inline-flex shrink-0 items-center gap-2 rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-2 text-xs font-medium text-slate-300 hover:border-blue-700 hover:text-white'
                                                        }
                                                    >
                                                        <span className="h-2 w-2 rounded-full bg-sky-400" />
                                                        {acc.name}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                <div className="mt-5">
                                    <p className="text-xs font-medium text-slate-400">Date</p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                quickForm.setData('transaction_date', todayIso);
                                                setShowDatePicker(false);
                                            }}
                                            className={
                                                !showDatePicker && quickForm.data.transaction_date === todayIso
                                                    ? 'rounded-full border border-sky-400 bg-sky-400/20 px-3.5 py-1.5 text-xs font-semibold text-white'
                                                    : 'rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-1.5 text-xs font-medium text-slate-300 hover:text-white'
                                            }
                                        >
                                            Today
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                quickForm.setData('transaction_date', yesterdayIso);
                                                setShowDatePicker(false);
                                            }}
                                            className={
                                                !showDatePicker && quickForm.data.transaction_date === yesterdayIso
                                                    ? 'rounded-full border border-sky-400 bg-sky-400/20 px-3.5 py-1.5 text-xs font-semibold text-white'
                                                    : 'rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-1.5 text-xs font-medium text-slate-300 hover:text-white'
                                            }
                                        >
                                            Yesterday
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setShowDatePicker((prev) => !prev)}
                                            className={
                                                showDatePicker || (quickForm.data.transaction_date !== todayIso && quickForm.data.transaction_date !== yesterdayIso)
                                                    ? 'rounded-full border border-sky-400 bg-sky-400/20 px-3.5 py-1.5 text-xs font-semibold text-white'
                                                    : 'rounded-full border border-blue-900 bg-[#0f172a] px-3.5 py-1.5 text-xs font-medium text-slate-300 hover:text-white'
                                            }
                                        >
                                            Pick a date
                                        </button>
                                    </div>
                                    {showDatePicker && (
                                        <input
                                            id="qa-date"
                                            type="date"
                                            required
                                            value={quickForm.data.transaction_date}
                                            onChange={(e) => quickForm.setData('transaction_date', e.target.value)}
                                            className="mt-2 block min-h-10 w-full rounded-xl border border-blue-900 bg-[#0f172a] px-3 text-sm text-white"
                                        />
                                    )}
                                </div>

                                <div className="mt-5 rounded-2xl border border-blue-950 bg-[#0f172a] p-3.5">
                                    <textarea
                                        rows={2}
                                        placeholder="Add a note"
                                        value={quickForm.data.notes}
                                        onChange={(e) => quickForm.setData('notes', e.target.value)}
                                        className="w-full resize-none bg-transparent text-sm text-white placeholder:text-slate-400 focus:outline-none"
                                    />
                                </div>

                                <label className="mt-4 inline-flex items-center gap-2 text-xs text-slate-300">
                                    <input
                                        type="checkbox"
                                        checked={quickForm.data.auto_post}
                                        onChange={(e) => quickForm.setData('auto_post', e.target.checked)}
                                        className="h-4 w-4 rounded border-blue-800 text-sky-400"
                                    />
                                    Post to double-entry ledger immediately
                                </label>

                                <div className="mt-auto pt-6">
                                    <button
                                        type="submit"
                                        disabled={quickForm.processing}
                                        className="inline-flex min-h-12 w-full items-center justify-center rounded-full bg-sky-400 px-4 text-sm font-semibold text-slate-950 hover:bg-sky-300 disabled:opacity-60"
                                    >
                                        {quickForm.processing
                                            ? 'Saving...'
                                            : quickForm.data.transaction_type === 'income'
                                                ? 'Add income'
                                                : quickForm.data.transaction_type === 'transfer'
                                                    ? 'Add transfer'
                                                    : 'Add payment'}
                                    </button>
                                </div>
                            </form>
                        )}
                    </div>
                </div>
            )}

            <FloatingAiBuddy />
        </div>
    );
}
