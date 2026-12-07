import { Link, useForm, usePage } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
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
    const logoutForm = useForm({});
    const [toolsOpen, setToolsOpen] = useState(
        ['/accounting', '/wealth', '/planning', '/imports', '/reconciliation', '/documents', '/ai', '/integrations', '/ingestion']
            .some((prefix) => url.startsWith(prefix)),
    );
    const [addModalOpen, setAddModalOpen] = useState(() => url.includes('add=payment'));

    const quickForm = useForm({
        transaction_type: 'expense',
        transaction_date: new Date().toISOString().slice(0, 10),
        description: '',
        amount: '',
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
        { href: '/accounting', label: 'Accounting' },
        { href: '/wealth', label: 'Wealth' },
        { href: '/planning', label: 'Planning' },
        { href: '/imports', label: 'Imports' },
        { href: '/reconciliation', label: 'Reconciliation' },
        { href: '/documents', label: 'Documents' },
        { href: '/ai', label: 'AI Engine' },
        { href: '/integrations', label: 'Integrations' },
        { href: '/ingestion', label: 'Ingestion' },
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

                <div className="mt-6 border-t border-blue-950 pt-4">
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

                <main className={darkCanvas ? 'mx-auto w-full max-w-5xl px-4 sm:px-8 py-8' : 'mx-auto w-full max-w-5xl px-4 sm:px-6 py-8'}>
                    {children}
                </main>
            </div>

            {addModalOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="quick-add-title"
                    className="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
                >
                    <div className="w-full max-w-md rounded-2xl border border-blue-900 bg-[#0f172a] p-6 text-white shadow-xl">
                        <div className="flex items-center justify-between">
                            <h2 id="quick-add-title" className="text-lg font-semibold text-white">
                                Quick add payment
                            </h2>
                            <button
                                type="button"
                                onClick={() => setAddModalOpen(false)}
                                className="rounded-lg px-2.5 py-1 text-xs font-medium text-slate-300 hover:bg-blue-950 hover:text-white"
                            >
                                Close
                            </button>
                        </div>

                        {quickAccounts.length === 0 ? (
                            <div className="mt-4 rounded-lg border border-blue-900 bg-[#090d16] p-4 text-sm text-slate-300">
                                <p>Create a financial account (bank, cash, or e-wallet) first before recording payments.</p>
                                <Link
                                    href="/transactions"
                                    onClick={() => setAddModalOpen(false)}
                                    className="mt-3 inline-flex min-h-9 items-center rounded-lg bg-sky-400 px-3.5 text-xs font-semibold text-slate-950"
                                >
                                    Go to Transactions
                                </Link>
                            </div>
                        ) : (
                            <form onSubmit={submitQuickAdd} className="mt-4 space-y-4">
                                <div className="grid grid-cols-3 gap-2">
                                    {(['expense', 'income', 'transfer'] as const).map((t) => (
                                        <button
                                            key={t}
                                            type="button"
                                            onClick={() => quickForm.setData('transaction_type', t)}
                                            className={quickForm.data.transaction_type === t
                                                ? 'min-h-9 rounded-lg bg-sky-400 text-xs font-semibold capitalize text-slate-950'
                                                : 'min-h-9 rounded-lg border border-blue-900 bg-[#090d16] text-xs font-medium capitalize text-slate-300'}
                                        >
                                            {t}
                                        </button>
                                    ))}
                                </div>

                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label htmlFor="qa-amount" className="block text-xs font-medium text-slate-300">
                                            Amount (IDR)
                                        </label>
                                        <input
                                            id="qa-amount"
                                            type="text"
                                            required
                                            placeholder="150000"
                                            value={quickForm.data.amount}
                                            onChange={(e) => quickForm.setData('amount', e.target.value)}
                                            className="mt-1 block min-h-10 w-full rounded-lg border border-blue-900 bg-[#090d16] px-3 text-sm text-white placeholder:text-slate-500"
                                        />
                                    </div>
                                    <div>
                                        <label htmlFor="qa-date" className="block text-xs font-medium text-slate-300">
                                            Date
                                        </label>
                                        <input
                                            id="qa-date"
                                            type="date"
                                            required
                                            value={quickForm.data.transaction_date}
                                            onChange={(e) => quickForm.setData('transaction_date', e.target.value)}
                                            className="mt-1 block min-h-10 w-full rounded-lg border border-blue-900 bg-[#090d16] px-3 text-sm text-white"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <label htmlFor="qa-desc" className="block text-xs font-medium text-slate-300">
                                        Description / Merchant
                                    </label>
                                    <input
                                        id="qa-desc"
                                        type="text"
                                        required
                                        placeholder="Coffee, Grab, Hosting..."
                                        value={quickForm.data.description}
                                        onChange={(e) => quickForm.setData('description', e.target.value)}
                                        className="mt-1 block min-h-10 w-full rounded-lg border border-blue-900 bg-[#090d16] px-3 text-sm text-white placeholder:text-slate-500"
                                    />
                                </div>

                                <div>
                                    <label htmlFor="qa-account" className="block text-xs font-medium text-slate-300">
                                        Account
                                    </label>
                                    <select
                                        id="qa-account"
                                        value={quickForm.data.financial_account_id}
                                        onChange={(e) => quickForm.setData('financial_account_id', e.target.value)}
                                        className="mt-1 block min-h-10 w-full rounded-lg border border-blue-900 bg-[#090d16] px-3 text-sm text-white"
                                    >
                                        {quickAccounts.map((acc) => (
                                            <option key={acc.id} value={String(acc.id)}>
                                                {acc.name} ({acc.account_type})
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                {quickForm.data.transaction_type === 'transfer' && (
                                    <div>
                                        <label htmlFor="qa-dest-account" className="block text-xs font-medium text-slate-300">
                                            Destination account
                                        </label>
                                        <select
                                            id="qa-dest-account"
                                            value={quickForm.data.destination_financial_account_id}
                                            onChange={(e) => quickForm.setData('destination_financial_account_id', e.target.value)}
                                            className="mt-1 block min-h-10 w-full rounded-lg border border-blue-900 bg-[#090d16] px-3 text-sm text-white"
                                        >
                                            {quickAccounts.map((acc) => (
                                                <option key={acc.id} value={String(acc.id)}>
                                                    {acc.name} ({acc.account_type})
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                <label className="inline-flex items-center gap-2 text-xs text-slate-300">
                                    <input
                                        type="checkbox"
                                        checked={quickForm.data.auto_post}
                                        onChange={(e) => quickForm.setData('auto_post', e.target.checked)}
                                        className="h-4 w-4 rounded border-blue-800 text-sky-400"
                                    />
                                    Post to double-entry ledger immediately
                                </label>

                                <button
                                    type="submit"
                                    disabled={quickForm.processing}
                                    className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-sky-400 px-4 text-sm font-semibold text-slate-950 hover:bg-sky-300 disabled:opacity-60"
                                >
                                    {quickForm.processing ? 'Saving...' : 'Save payment'}
                                </button>
                            </form>
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
