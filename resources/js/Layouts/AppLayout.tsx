import { Link, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState, type ReactNode } from 'react';
import FloatingAiBuddy from '@/Components/FloatingAiBuddy';
import TransactionIcon from '@/Components/TransactionIcon';
import { useHideAmounts } from '@/lib/privacy';
import { useTheme } from '@/lib/theme';
import type { SharedInertiaProps } from '@/types/identity';

interface AppLayoutProps {
    title?: string;
    darkCanvas?: boolean;
    children: ReactNode;
}

export default function AppLayout({ children }: AppLayoutProps) {
    const { url, props } = usePage<SharedInertiaProps>();
    const user = props.auth?.user;
    const flashStatus = props.flash?.status;
    const quickAccounts = props.quickAddAccounts ?? [];
    const emailHealth = props.emailHealth;
    const logoutForm = useForm({});
    const [theme, toggleTheme] = useTheme();
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [toolsOpen, setToolsOpen] = useState(
        ['/accounting', '/wealth', '/planning', '/imports', '/reconciliation', '/documents', '/ai', '/integrations', '/ingestion']
            .some((prefix) => url.startsWith(prefix)),
    );
    const [addModalOpen, setAddModalOpen] = useState(() => (
        typeof window !== 'undefined' && url.includes('add=payment')
    ));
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

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setMobileMenuOpen(false);
                setAddModalOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const primaryNav = [
        { href: '/', label: 'Ringkasan', icon: 'M3 10.5 10 4l7 6.5M5 9v7a1 1 0 0 0 1 1h3v-4h2v4h3a1 1 0 0 0 1-1V9' },
        { href: '/transactions', label: 'Transaksi', icon: 'M4 6h12M4 10h12M4 14h8' },
        { href: '/reports', label: 'Laporan', icon: 'M4 16V9m4 7V5m4 11v-4m4 4V7' },
        { href: '/assistant', label: 'Asisten AI', icon: 'M4 6a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2H9l-3 3v-3H6a2 2 0 0 1-2-2V6Z' },
    ];

    const ledgerAndAutomationNav = [
        { href: '/accounting', label: 'Buku Besar & COA' },
        { href: '/reconciliation', label: 'Antrean Tinjauan' },
        { href: '/imports', label: 'Impor Mutasi CSV' },
        { href: '/integrations', label: 'Koneksi Email' },
        { href: '/ingestion', label: 'Kotak Masuk Email' },
        { href: '/documents', label: 'Dokumen' },
        { href: '/ai', label: 'Ekstraksi AI' },
    ];

    const wealthNav = [
        { href: '/planning', label: 'Anggaran & Target', icon: 'M10 3a7 7 0 1 0 7 7M10 6v4l2.5 2.5M14 3h3v3' },
        { href: '/wealth', label: 'Kekayaan Bersih', icon: 'M3 14l4-4 3 3 6-7m0 0h-4m4 0v4' },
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

    const navLinkClass = (active: boolean) =>
        active
            ? 'flex min-h-11 items-center gap-3 rounded-xl bg-teal-50 px-3.5 text-sm font-semibold text-teal-900 border border-teal-200/80 shadow-xs dark:bg-teal-500/12 dark:text-teal-300 dark:border-teal-400/25'
            : 'flex min-h-11 items-center gap-3 rounded-xl px-3.5 text-sm font-medium text-stone-600 transition hover:bg-stone-100 hover:text-stone-950 dark:text-zinc-400 dark:hover:bg-white/[0.05] dark:hover:text-zinc-100';

    const renderNavContent = (onNavigate?: () => void) => (
        <div className="flex h-full flex-col justify-between">
            <div>
                <div className="px-1">
                    <Link href="/" onClick={onNavigate} className="flex min-h-11 items-center gap-2.5">
                        <span className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-teal-800 text-xs font-bold text-white dark:bg-teal-400 dark:text-teal-950">
                            AI
                        </span>
                        <div className="min-w-0">
                            <p className="truncate text-sm font-semibold tracking-tight text-stone-900 dark:text-zinc-50">
                                {user?.name ?? 'Pemilik'}
                            </p>
                            <p className="truncate text-xs ui-muted">AI Accountant</p>
                        </div>
                    </Link>
                </div>

                <div className="mt-4">
                    <button
                        type="button"
                        onClick={() => {
                            onNavigate?.();
                            setAddModalOpen(true);
                        }}
                        className="ui-btn-primary w-full"
                    >
                        + Catat Transaksi
                    </button>
                </div>

                <nav aria-label="Navigasi utama" className="mt-4 space-y-1">
                    {primaryNav.map((item) => {
                        const active = isActive(item.href);
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                onClick={onNavigate}
                                aria-current={active ? 'page' : undefined}
                                className={navLinkClass(active)}
                            >
                                <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round" className="h-4 w-4 shrink-0 opacity-85" aria-hidden="true">
                                    <path d={item.icon} />
                                </svg>
                                {item.label}
                            </Link>
                        );
                    })}

                    <div className="pt-3">
                        <p className="px-3.5 pb-1 text-[11px] font-semibold uppercase tracking-wider text-stone-500 dark:text-zinc-400">
                            Kekayaan
                        </p>
                        {wealthNav.map((item) => {
                            const active = isActive(item.href);
                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    onClick={onNavigate}
                                    aria-current={active ? 'page' : undefined}
                                    className={navLinkClass(active)}
                                >
                                    <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth={1.6} strokeLinecap="round" strokeLinejoin="round" className="h-4 w-4 shrink-0 opacity-85" aria-hidden="true">
                                        <path d={item.icon} />
                                    </svg>
                                    {item.label}
                                </Link>
                            );
                        })}
                    </div>

                    <div className="pt-2">
                        <button
                            type="button"
                            onClick={() => setToolsOpen((prev) => !prev)}
                            aria-expanded={toolsOpen}
                            className="flex min-h-11 w-full items-center justify-between rounded-lg px-3.5 text-sm font-medium text-stone-700 hover:bg-stone-100 hover:text-stone-950 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                        >
                            <span>Pembukuan &amp; Otomasi</span>
                            <span className="text-sm font-semibold text-stone-500 dark:text-zinc-400" aria-hidden="true">
                                {toolsOpen ? '−' : '+'}
                            </span>
                        </button>

                        {toolsOpen && (
                            <div className="mt-1 space-y-1 border-l border-stone-200 pl-2.5 ml-3 dark:border-zinc-800">
                                {ledgerAndAutomationNav.map((item) => {
                                    const active = isActive(item.href);
                                    return (
                                        <Link
                                            key={item.href}
                                            href={item.href}
                                            onClick={onNavigate}
                                            aria-current={active ? 'page' : undefined}
                                            className={
                                                active
                                                    ? 'flex min-h-11 items-center rounded-lg bg-teal-50 px-3 text-xs font-semibold text-teal-900 dark:bg-teal-950/70 dark:text-teal-300'
                                                    : 'flex min-h-11 items-center rounded-lg px-3 text-xs font-medium text-stone-600 hover:bg-stone-100 hover:text-stone-950 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50'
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

            <div className="mt-6 space-y-2 border-t border-stone-200 pt-4 dark:border-zinc-800">
                <Link
                    href="/settings/profile"
                    onClick={onNavigate}
                    aria-current={isActive('/settings/profile') ? 'page' : undefined}
                    className={navLinkClass(isActive('/settings/profile'))}
                >
                    Profil &amp; Keamanan
                </Link>

                <button
                    type="button"
                    onClick={toggleTheme}
                    aria-pressed={theme === 'dark'}
                    className="flex min-h-11 w-full items-center justify-between rounded-lg border border-stone-300 bg-stone-50 px-3 text-xs font-medium text-stone-800 hover:bg-stone-100 dark:border-zinc-600 dark:bg-zinc-950 dark:text-zinc-200 dark:hover:bg-zinc-800"
                >
                    <span>Tampilan</span>
                    <span className="font-semibold text-teal-800 dark:text-teal-300">
                        {theme === 'dark' ? 'Mode Gelap' : 'Mode Terang'}
                    </span>
                </button>

                <button
                    type="button"
                    onClick={toggleHideAmounts}
                    aria-pressed={hideAmounts}
                    className="flex min-h-11 w-full items-center justify-between rounded-lg border border-stone-300 bg-stone-50 px-3 text-xs font-medium text-stone-800 hover:bg-stone-100 dark:border-zinc-600 dark:bg-zinc-950 dark:text-zinc-200 dark:hover:bg-zinc-800"
                >
                    <span>Sembunyikan nominal</span>
                    <span className={hideAmounts ? 'font-semibold text-teal-800 dark:text-teal-300' : 'text-stone-500 dark:text-zinc-400'}>
                        {hideAmounts ? 'AKTIF' : 'NONAKTIF'}
                    </span>
                </button>

                {user && (
                    <p className="truncate px-1 text-xs ui-muted" title={user.email}>
                        {user.email}
                    </p>
                )}

                <form onSubmit={handleLogout} className="pt-1">
                    <button
                        type="submit"
                        disabled={logoutForm.processing}
                        className="ui-btn-secondary w-full text-xs"
                    >
                        {logoutForm.processing ? 'Keluar...' : 'Keluar'}
                    </button>
                </form>
            </div>
        </div>
    );

    return (
        <div className="app-canvas min-h-screen text-stone-900 dark:text-zinc-50 flex flex-col lg:flex-row">
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:bg-teal-800 focus:px-4 focus:py-2 focus:text-sm focus:font-semibold focus:text-white"
            >
                Lewati ke konten utama
            </a>

            {/* Mobile Header */}
            <header className="sticky top-0 z-30 flex items-center justify-between gap-2 border-b border-stone-200 bg-white px-4 py-2.5 dark:border-zinc-800 dark:bg-zinc-900 lg:hidden">
                <Link href="/" className="flex min-h-11 items-center gap-2">
                    <span className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-teal-800 text-xs font-bold text-white dark:bg-teal-400 dark:text-teal-950">
                        AI
                    </span>
                    <span className="text-sm font-semibold tracking-tight text-stone-900 dark:text-zinc-50">
                        AI Accountant
                    </span>
                </Link>

                <div className="flex items-center gap-2">
                    <button
                        type="button"
                        onClick={() => setAddModalOpen(true)}
                        className="ui-btn-primary px-3 text-xs"
                    >
                        + Catat
                    </button>
                    <button
                        type="button"
                        onClick={toggleTheme}
                        aria-label={theme === 'dark' ? 'Beralih ke Mode Terang' : 'Beralih ke Mode Gelap'}
                        className="ui-btn-secondary min-w-11 px-2.5 text-xs"
                    >
                        {theme === 'dark' ? 'Terang' : 'Gelap'}
                    </button>
                    <button
                        type="button"
                        onClick={() => setMobileMenuOpen((prev) => !prev)}
                        aria-expanded={mobileMenuOpen}
                        aria-controls="mobile-nav-drawer"
                        aria-label="Buka menu navigasi"
                        className="ui-btn-secondary px-3 text-xs"
                    >
                        Menu
                    </button>
                </div>
            </header>

            {/* Mobile Drawer */}
            {mobileMenuOpen && (
                <div
                    id="mobile-nav-drawer"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menu navigasi"
                    onClick={() => setMobileMenuOpen(false)}
                    className="fixed inset-0 z-50 flex bg-stone-950/60 lg:hidden"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className="h-full w-72 max-w-[85vw] overflow-y-auto border-r border-stone-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900"
                    >
                        <div className="mb-3 flex justify-end">
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(false)}
                                aria-label="Tutup menu navigasi"
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-xl text-stone-600 hover:bg-stone-100 dark:text-zinc-300 dark:hover:bg-zinc-800"
                            >
                                ×
                            </button>
                        </div>
                        {renderNavContent(() => setMobileMenuOpen(false))}
                    </div>
                </div>
            )}

            {/* Desktop Sidebar */}
            <aside className="hidden w-64 shrink-0 border-r border-stone-200/90 bg-white px-4 py-6 dark:border-white/[0.07] dark:bg-[#0f141c] lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col lg:overflow-y-auto">
                {renderNavContent()}
            </aside>

            <div className="flex-1 min-w-0">
                {flashStatus && (
                    <div role="status" className="mx-auto max-w-7xl px-4 sm:px-8 pt-5">
                        <div className="rounded-xl border border-teal-700/40 bg-teal-50 px-4 py-3 text-sm font-medium text-teal-950 dark:border-teal-400/30 dark:bg-teal-500/10 dark:text-teal-100">
                            {flashStatus}
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.needs_reauth > 0 && (
                    <div className="mx-auto max-w-7xl px-4 sm:px-8 pt-5">
                        <div
                            role="alert"
                            className="flex flex-col gap-3 rounded-lg border border-amber-700/60 bg-amber-50 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between dark:border-amber-400/60 dark:bg-amber-950/50"
                        >
                            <p className="font-medium text-amber-950 dark:text-amber-100">
                                {emailHealth.needs_reauth === 1
                                    ? 'Satu koneksi email perlu masuk ulang agar sinkronisasi transaksi tetap berjalan.'
                                    : `${emailHealth.needs_reauth} koneksi email perlu masuk ulang agar sinkronisasi transaksi tetap berjalan.`}
                            </p>
                            <Link
                                href="/integrations"
                                className="inline-flex min-h-11 shrink-0 items-center justify-center rounded-lg bg-amber-700 px-4 text-xs font-semibold text-white hover:bg-amber-800 dark:bg-amber-400 dark:text-amber-950 dark:hover:bg-amber-300"
                            >
                                Hubungkan ulang
                            </Link>
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.connected === 0 && (
                    <div className="mx-auto max-w-7xl px-4 sm:px-8 pt-5">
                        <div
                            role="alert"
                            className="flex flex-col gap-3 rounded-lg border border-stone-300 bg-white px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between dark:border-zinc-700 dark:bg-zinc-900"
                        >
                            <p className="font-medium text-stone-800 dark:text-zinc-200">
                                Belum ada akun email terhubung. Hubungkan Gmail atau Outlook agar transaksi masuk otomatis.
                            </p>
                            <Link
                                href="/integrations"
                                className="ui-btn-primary shrink-0 px-4 text-xs"
                            >
                                Hubungkan Email
                            </Link>
                        </div>
                    </div>
                )}

                <main id="main-content" className="mx-auto w-full max-w-7xl px-4 sm:px-8 py-6 sm:py-8 pb-28">
                    {children}
                </main>
            </div>

            {addModalOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="quick-add-title"
                    onClick={() => setAddModalOpen(false)}
                    className="fixed inset-0 z-50 flex justify-end bg-stone-950/60"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className="flex h-full w-full max-w-md flex-col border-l border-stone-200 bg-white text-stone-900 shadow-2xl dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-50"
                    >
                        <div className="flex items-center justify-between gap-2 border-b border-stone-200 px-5 py-4 dark:border-zinc-800">
                            <h2 id="quick-add-title" className="text-base font-semibold">
                                Catat Transaksi Cepat
                            </h2>
                            <button
                                type="button"
                                aria-label="Tutup"
                                onClick={() => setAddModalOpen(false)}
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-xl text-stone-600 hover:bg-stone-100 hover:text-stone-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                            >
                                ×
                            </button>
                        </div>

                        <div className="px-5 pt-4">
                            <div className="grid grid-cols-3 gap-1 rounded-lg border border-stone-200 bg-stone-100 p-1 dark:border-zinc-800 dark:bg-zinc-950">
                                {(
                                    [
                                        { value: 'expense', label: 'Pengeluaran' },
                                        { value: 'income', label: 'Pemasukan' },
                                        { value: 'transfer', label: 'Transfer' },
                                    ] as const
                                ).map((tab) => (
                                    <button
                                        key={tab.value}
                                        type="button"
                                        onClick={() => quickForm.setData('transaction_type', tab.value)}
                                        className={
                                            quickForm.data.transaction_type === tab.value
                                                ? 'min-h-11 rounded-md bg-white text-xs font-semibold text-stone-900 shadow-xs dark:bg-zinc-800 dark:text-zinc-50'
                                                : 'min-h-11 rounded-md text-xs font-medium text-stone-600 hover:text-stone-900 dark:text-zinc-400 dark:hover:text-zinc-50'
                                        }
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {quickAccounts.length === 0 ? (
                            <div className="m-5 ui-card-subtle p-5 text-sm">
                                <p className="ui-muted">
                                    Buat rekening keuangan (bank, tunai, atau e-wallet) terlebih dahulu sebelum mencatat transaksi.
                                </p>
                                <Link
                                    href="/transactions"
                                    onClick={() => setAddModalOpen(false)}
                                    className="ui-btn-primary mt-4 text-xs"
                                >
                                    Buka Halaman Transaksi
                                </Link>
                            </div>
                        ) : (
                            <form onSubmit={submitQuickAdd} className="flex flex-1 flex-col overflow-y-auto px-5 pb-5 pt-5">
                                <div className="flex items-center justify-center gap-2 py-3">
                                    <span className="rounded-md border border-stone-300 bg-stone-100 px-2.5 py-1 text-xs font-semibold text-stone-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                        Rp
                                    </span>
                                    <input
                                        id="qa-amount"
                                        type="text"
                                        inputMode="decimal"
                                        required
                                        aria-label="Nominal (IDR)"
                                        placeholder="0"
                                        value={quickForm.data.amount}
                                        onChange={(e) => quickForm.setData('amount', e.target.value)}
                                        className="w-52 bg-transparent text-center text-4xl font-bold tabular-nums text-stone-900 placeholder:text-stone-400 focus:outline-none dark:text-zinc-50 dark:placeholder:text-zinc-600"
                                    />
                                </div>

                                <div className="mt-2 overflow-hidden rounded-xl border border-stone-200 bg-stone-50 dark:border-zinc-800 dark:bg-zinc-950">
                                    <div className="flex items-center gap-3 px-4 py-3">
                                        <TransactionIcon
                                            label={quickForm.data.description}
                                            type={quickForm.data.transaction_type}
                                            size="sm"
                                        />
                                        <input
                                            id="qa-desc"
                                            type="text"
                                            required
                                            aria-label="Deskripsi atau merchant"
                                            placeholder={
                                                quickForm.data.transaction_type === 'income'
                                                    ? 'Diterima dari mana?'
                                                    : 'Dibayar untuk apa / merchant?'
                                            }
                                            value={quickForm.data.description}
                                            onChange={(e) => quickForm.setData('description', e.target.value)}
                                            className="min-h-11 w-full bg-transparent text-sm text-stone-900 placeholder:text-stone-500 focus:outline-none dark:text-zinc-50 dark:placeholder:text-zinc-400"
                                        />
                                    </div>
                                    <div className="flex items-center justify-between border-t border-stone-200 px-4 py-2.5 text-xs dark:border-zinc-800">
                                        <span className="ui-muted">Perlu kategori atau detail lengkap?</span>
                                        <Link
                                            href="/transactions"
                                            onClick={() => setAddModalOpen(false)}
                                            className="inline-flex min-h-11 items-center font-semibold text-teal-800 hover:underline dark:text-teal-300"
                                        >
                                            Form lengkap →
                                        </Link>
                                    </div>
                                </div>

                                <div className="mt-5">
                                    <p className="text-xs font-medium ui-muted">
                                        {quickForm.data.transaction_type === 'income' ? 'Masuk ke rekening' : 'Dibayar dari'}
                                    </p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        {quickAccounts.map((acc) => {
                                            const active = quickForm.data.financial_account_id === String(acc.id);
                                            return (
                                                <button
                                                    key={acc.id}
                                                    type="button"
                                                    onClick={() => quickForm.setData('financial_account_id', String(acc.id))}
                                                    className={
                                                        active
                                                            ? 'min-h-11 rounded-lg border border-teal-800 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 dark:border-teal-400 dark:bg-teal-950/70 dark:text-teal-200'
                                                            : 'min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 text-xs font-medium text-stone-700 hover:bg-stone-100 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800'
                                                    }
                                                >
                                                    {acc.name}
                                                </button>
                                            );
                                        })}
                                    </div>
                                </div>

                                {quickForm.data.transaction_type === 'transfer' && (
                                    <div className="mt-4">
                                        <p className="text-xs font-medium ui-muted">Ke rekening tujuan</p>
                                        <div className="mt-2 flex flex-wrap gap-2">
                                            {quickAccounts.map((acc) => {
                                                const active = quickForm.data.destination_financial_account_id === String(acc.id);
                                                return (
                                                    <button
                                                        key={acc.id}
                                                        type="button"
                                                        onClick={() => quickForm.setData('destination_financial_account_id', String(acc.id))}
                                                        className={
                                                            active
                                                                ? 'min-h-11 rounded-lg border border-teal-800 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 dark:border-teal-400 dark:bg-teal-950/70 dark:text-teal-200'
                                                                : 'min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 text-xs font-medium text-stone-700 hover:bg-stone-100 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800'
                                                        }
                                                    >
                                                        {acc.name}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                )}

                                <div className="mt-5">
                                    <p className="text-xs font-medium ui-muted">Tanggal</p>
                                    <div className="mt-2 flex flex-wrap gap-2">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                quickForm.setData('transaction_date', todayIso);
                                                setShowDatePicker(false);
                                            }}
                                            className={
                                                !showDatePicker && quickForm.data.transaction_date === todayIso
                                                    ? 'min-h-11 rounded-lg border border-teal-800 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 dark:border-teal-400 dark:bg-teal-950/70 dark:text-teal-200'
                                                    : 'min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 text-xs font-medium text-stone-700 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300'
                                            }
                                        >
                                            Hari ini
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                quickForm.setData('transaction_date', yesterdayIso);
                                                setShowDatePicker(false);
                                            }}
                                            className={
                                                !showDatePicker && quickForm.data.transaction_date === yesterdayIso
                                                    ? 'min-h-11 rounded-lg border border-teal-800 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 dark:border-teal-400 dark:bg-teal-950/70 dark:text-teal-200'
                                                    : 'min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 text-xs font-medium text-stone-700 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300'
                                            }
                                        >
                                            Kemarin
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setShowDatePicker((prev) => !prev)}
                                            className={
                                                showDatePicker || (quickForm.data.transaction_date !== todayIso && quickForm.data.transaction_date !== yesterdayIso)
                                                    ? 'min-h-11 rounded-lg border border-teal-800 bg-teal-50 px-3.5 text-xs font-semibold text-teal-900 dark:border-teal-400 dark:bg-teal-950/70 dark:text-teal-200'
                                                    : 'min-h-11 rounded-lg border border-stone-300 bg-white px-3.5 text-xs font-medium text-stone-700 dark:border-zinc-600 dark:bg-zinc-900 dark:text-zinc-300'
                                            }
                                        >
                                            Pilih tanggal
                                        </button>
                                    </div>
                                    {showDatePicker && (
                                        <input
                                            id="qa-date"
                                            type="date"
                                            required
                                            value={quickForm.data.transaction_date}
                                            onChange={(e) => quickForm.setData('transaction_date', e.target.value)}
                                            className="ui-input mt-2 tabular-nums"
                                        />
                                    )}
                                </div>

                                <div className="mt-5">
                                    <label htmlFor="qa-notes" className="ui-label text-xs mb-1.5">
                                        Catatan (opsional)
                                    </label>
                                    <textarea
                                        id="qa-notes"
                                        rows={2}
                                        placeholder="Tambahkan catatan transaksi"
                                        value={quickForm.data.notes}
                                        onChange={(e) => quickForm.setData('notes', e.target.value)}
                                        className="ui-input resize-none"
                                    />
                                </div>

                                <label className="mt-4 inline-flex min-h-11 items-center gap-2.5 text-xs text-stone-700 dark:text-zinc-300">
                                    <input
                                        type="checkbox"
                                        checked={quickForm.data.auto_post}
                                        onChange={(e) => quickForm.setData('auto_post', e.target.checked)}
                                        className="h-4 w-4 rounded border-stone-500 accent-teal-800 dark:accent-teal-400"
                                    />
                                    Posting langsung ke jurnal buku besar
                                </label>

                                <div className="mt-auto pt-6">
                                    <button
                                        type="submit"
                                        disabled={quickForm.processing}
                                        className="ui-btn-primary w-full"
                                    >
                                        {quickForm.processing
                                            ? 'Menyimpan...'
                                            : quickForm.data.transaction_type === 'income'
                                                ? 'Simpan Pemasukan'
                                                : quickForm.data.transaction_type === 'transfer'
                                                    ? 'Simpan Transfer'
                                                    : 'Simpan Pengeluaran'}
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
