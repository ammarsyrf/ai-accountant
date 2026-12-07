import { Link, useForm, usePage } from '@inertiajs/react';
import type { ReactNode } from 'react';
import type { SharedInertiaProps } from '@/types/identity';

interface AppLayoutProps {
    title?: string;
    children: ReactNode;
}

export default function AppLayout({ children }: AppLayoutProps) {
    const { url, props } = usePage<SharedInertiaProps>();
    const user = props.auth?.user;
    const flashStatus = props.flash?.status;
    const logoutForm = useForm({});

    const navItems = [
        { href: '/', label: 'Workspace' },
        { href: '/transactions', label: 'Transactions' },
        { href: '/accounting', label: 'Accounting' },
        { href: '/wealth', label: 'Wealth' },
        { href: '/integrations', label: 'Integrations' },
        { href: '/ingestion', label: 'Ingestion' },
        { href: '/documents', label: 'Documents' },
        { href: '/ai', label: 'AI Engine' },
        { href: '/reconciliation', label: 'Reconciliation' },
        { href: '/imports', label: 'Imports' },
        { href: '/reports', label: 'Reports' },
        { href: '/planning', label: 'Planning' },
        { href: '/assistant', label: 'Assistant' },
        { href: '/settings/profile', label: 'Profile & Security' },
    ];

    const isActive = (href: string): boolean => {
        if (href === '/') {
            return url === '/' || url === '';
        }

        return url.startsWith(href);
    };

    const handleLogout = (e: React.FormEvent) => {
        e.preventDefault();
        logoutForm.post('/logout');
    };

    return (
        <div className="min-h-screen bg-stone-50 text-stone-900 flex flex-col">
            <header className="border-b border-stone-300 bg-white">
                <div className="mx-auto max-w-4xl px-4 sm:px-6 py-3 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex flex-wrap items-center gap-3 sm:gap-6">
                        <Link
                            href="/"
                            className="inline-flex min-h-11 items-center text-base font-semibold tracking-tight text-stone-900"
                        >
                            AI Accountant
                        </Link>

                        <nav aria-label="Primary" className="flex flex-wrap items-center gap-2">
                            {navItems.map((item) => {
                                const active = isActive(item.href);

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        className={
                                            active
                                                ? 'inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-3.5 text-sm font-medium text-white'
                                                : 'inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3.5 text-sm font-medium text-stone-800 hover:bg-stone-100 active:bg-stone-200'
                                        }
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                        </nav>
                    </div>

                    {user && (
                        <div className="flex flex-wrap items-center justify-between gap-3 sm:justify-end">
                            <span className="text-sm text-stone-700 break-all">{user.email}</span>
                            <form onSubmit={handleLogout}>
                                <button
                                    type="submit"
                                    disabled={logoutForm.processing}
                                    className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3.5 text-sm font-medium text-stone-900 hover:bg-stone-100 active:bg-stone-200 disabled:opacity-60"
                                >
                                    {logoutForm.processing ? 'Signing out...' : 'Sign out'}
                                </button>
                            </form>
                        </div>
                    )}
                </div>
            </header>

            <main className="mx-auto w-full max-w-4xl flex-1 px-4 sm:px-6 py-8 sm:py-10">
                {flashStatus && (
                    <div
                        role="status"
                        className="mb-6 rounded-md border border-teal-800 bg-teal-50 px-4 py-3 text-sm font-medium text-teal-950"
                    >
                        {flashStatus}
                    </div>
                )}
                {children}
            </main>

            <footer className="border-t border-stone-300 bg-white">
                <div className="mx-auto max-w-4xl px-4 sm:px-6 py-4 text-xs text-stone-600">
                    AI Accountant V1 (Single-owner personal ledger foundation).
                </div>
            </footer>
        </div>
    );
}
