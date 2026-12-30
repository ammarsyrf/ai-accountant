import { Link, router, useForm, usePage } from '@inertiajs/react';
import { GooeyToaster, gooeyToast } from 'goey-toast';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import BrandLogo from '@/Components/BrandLogo';
import FloatingAiBuddy from '@/Components/FloatingAiBuddy';
import TransactionIcon from '@/Components/TransactionIcon';
import { normalizeLocale, t } from '@/lib/i18n';
import { useHideAmounts } from '@/lib/privacy';
import { useTheme } from '@/lib/theme';
import type { SharedInertiaProps } from '@/types/identity';

interface AppLayoutProps {
    title?: string;
    subtitle?: string;
    periodLabel?: string;
    children: ReactNode;
}

const NAV_ITEMS = [
    { href: '/', key: 'nav.dashboard', icon: 'dashboard' },
    { href: '/transactions', key: 'nav.transactions', icon: 'receipt_long' },
    { href: '/accounting', key: 'nav.accounts', icon: 'account_balance_wallet' },
    { href: '/reconciliation', key: 'nav.reconciliation', icon: 'inbox' },
    { href: '/imports', key: 'nav.imports', icon: 'upload_file' },
    { href: '/planning', key: 'nav.planning', icon: 'pie_chart' },
    { href: '/wealth', key: 'nav.wealth', icon: 'monitoring' },
    { href: '/reports', key: 'nav.reports', icon: 'summarize' },
    { href: '/integrations', key: 'nav.integrations', icon: 'sync' },
    { href: '/ingestion', key: 'nav.ingestion', icon: 'mail' },
    { href: '/documents', key: 'nav.documents', icon: 'description' },
    { href: '/ai', key: 'nav.ai', icon: 'auto_awesome' },
    { href: '/assistant', key: 'nav.assistant', icon: 'chat' },
    { href: '/settings/profile', key: 'nav.settings', icon: 'settings' },
];

export default function AppLayout({ title, subtitle, periodLabel, children }: AppLayoutProps) {
    const { url, props } = usePage<SharedInertiaProps>();
    const user = props.auth?.user;
    const activeLocale = normalizeLocale(user?.locale);
    const switchLocale = (nextLocale: 'id' | 'en') => {
        if (nextLocale === activeLocale) return;
        router.post('/settings/locale', { locale: nextLocale }, { preserveScroll: true });
    };
    const flashStatus = props.flash?.status;
    const lastFlashRef = useRef<string | null>(null);

    useEffect(() => {
        if (!flashStatus) {
            lastFlashRef.current = null;
            return;
        }
        if (lastFlashRef.current === flashStatus) return;
        lastFlashRef.current = flashStatus;

        if (flashStatus === 'Rekening berhasil dihapus.' || flashStatus.startsWith('Rekening dinonaktifkan')) {
            return;
        }

        if (/gagal|berakhir|dibatalkan|tidak ditemukan|ditolak|error|failed/i.test(flashStatus)) {
            gooeyToast.error(flashStatus);
        } else {
            gooeyToast.success(flashStatus);
        }
    }, [flashStatus]);
    const quickAccounts = props.quickAddAccounts ?? [];
    const emailHealth = props.emailHealth;
    const pendingReviewCount = props.pendingReviewCount ?? 0;
    const logoutForm = useForm({});
    const [theme, toggleTheme] = useTheme();
    const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
    const [sidebarCollapsed, setSidebarCollapsed] = useState(() => {
        if (typeof window === 'undefined') return false;
        try {
            return localStorage.getItem('ai_accountant_sidebar_collapsed') === '1';
        } catch {
            return false;
        }
    });
    const toggleSidebarCollapse = () => {
        setSidebarCollapsed((prev) => {
            const next = !prev;
            try {
                localStorage.setItem('ai_accountant_sidebar_collapsed', next ? '1' : '0');
            } catch {
                // Storage is optional.
            }
            return next;
        });
    };
    const [addModalOpen, setAddModalOpen] = useState(() => (
        typeof window !== 'undefined' && url.includes('add=payment')
    ));
    const [showDatePicker, setShowDatePicker] = useState(false);
    const [hideAmounts, toggleHideAmounts] = useHideAmounts();
    const [syncing, setSyncing] = useState(false);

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

    const handleSyncNow = () => {
        setSyncing(true);
        router.visit('/integrations', {
            onFinish: () => setSyncing(false),
        });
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

    const currentMonthLabel = periodLabel ?? new Date().toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
    const emailConnected = Boolean(emailHealth && emailHealth.connected > 0 && emailHealth.needs_reauth === 0 && !emailHealth.failed_syncs);

    const renderSidebarContent = (onNavigate?: () => void, collapsed = false) => (
        <div className="flex h-full flex-col justify-between gap-6">
            <div className="flex flex-col gap-5">
                {/* Brand Mark */}
                <Link
                    href="/"
                    onClick={onNavigate}
                    title={collapsed ? 'AI Accountant' : undefined}
                    className={`flex items-center pt-1 ${collapsed ? 'justify-center px-0' : 'gap-3 px-2'}`}
                >
                    <BrandLogo size="md" />
                    {!collapsed && (
                        <div className="min-w-0">
                            <p className="truncate text-[15px] font-semibold leading-tight tracking-tight" style={{ fontFamily: 'var(--font-display)' }}>
                                AI Accountant
                            </p>
                            <p className="truncate text-[11px] font-medium ui-muted">
                                Personal Ledger • IDR
                            </p>
                        </div>
                    )}
                </Link>

                {/* Primary Nav */}
                <nav aria-label="Navigasi utama" className="flex flex-col gap-1">
                    {NAV_ITEMS.map((item) => {
                        const active = isActive(item.href);
                        const showBadge = item.href === '/reconciliation' && pendingReviewCount > 0;
                        return (
                            <Link
                                key={item.href}
                                href={item.href}
                                onClick={onNavigate}
                                title={collapsed ? t(item.key, activeLocale) : undefined}
                                aria-current={active ? 'page' : undefined}
                                className={`group relative flex min-h-10 items-center rounded-xl text-[14px] font-medium transition-all ${
                                    collapsed ? 'justify-center px-0 py-1.5' : 'justify-between gap-2 px-2.5 py-1.5'
                                } ${active ? 'st-nav-active shadow-sm' : 'st-nav-idle'}`}
                            >
                                <span className={`flex min-w-0 items-center ${collapsed ? 'justify-center' : 'gap-2.5'}`}>
                                    <span
                                        aria-hidden="true"
                                        className={`inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg transition-colors ${
                                            active
                                                ? 'bg-white/15 dark:bg-black/15'
                                                : 'bg-black/[0.04] group-hover:bg-black/[0.07] dark:bg-white/[0.05] dark:group-hover:bg-white/[0.1]'
                                        }`}
                                    >
                                        <span
                                            className="material-symbols-outlined text-[18px]"
                                            style={active ? { fontVariationSettings: "'FILL' 1" } : undefined}
                                        >
                                            {item.icon}
                                        </span>
                                    </span>
                                    {!collapsed && <span className="truncate">{t(item.key, activeLocale)}</span>}
                                </span>
                                {showBadge && !collapsed && (
                                    <span className="st-badge-warning inline-flex h-6 min-w-6 items-center justify-center rounded-full px-2 text-label-sm font-label tabular-nums">
                                        {pendingReviewCount}
                                    </span>
                                )}
                                {showBadge && collapsed && (
                                    <span
                                        className="absolute right-2 top-1.5 h-2.5 w-2.5 rounded-full ring-2 ring-[var(--st-surface-low)]"
                                        style={{ backgroundColor: 'var(--st-warning)' }}
                                        aria-label={`${pendingReviewCount} perlu tinjauan`}
                                    />
                                )}
                            </Link>
                        );
                    })}
                </nav>
            </div>

            {/* Footer Status & Controls */}
            <div className={`st-border flex flex-col gap-2.5 border-t pt-4 ${collapsed ? 'items-center px-0' : 'px-2'}`}>
                {!collapsed && (
                    <div className="flex items-center justify-between gap-2 text-[11px] font-medium">
                        <span className="ui-muted">{t('common.language', activeLocale)}</span>
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                onClick={() => switchLocale('id')}
                                className={`rounded px-2 py-0.5 ${activeLocale === 'id' ? 'bg-teal-700 text-white' : 'bg-stone-100 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300'}`}
                            >
                                ID
                            </button>
                            <button
                                type="button"
                                onClick={() => switchLocale('en')}
                                className={`rounded px-2 py-0.5 ${activeLocale === 'en' ? 'bg-teal-700 text-white' : 'bg-stone-100 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300'}`}
                            >
                                EN
                            </button>
                        </div>
                    </div>
                )}
                <div className={`flex items-center ${collapsed ? 'justify-center' : 'justify-between gap-2'}`}>
                    <div className="flex items-center gap-2" title={emailConnected ? 'Email terhubung' : 'Cek koneksi email'}>
                        <span
                            role="status"
                            aria-label={emailConnected ? 'Email terhubung' : 'Sinkronisasi email perlu perhatian'}
                            className="inline-block h-2.5 w-2.5 shrink-0 rounded-full"
                            style={{ backgroundColor: emailConnected ? 'var(--st-success)' : 'var(--st-warning)' }}
                        />
                        {!collapsed && <span className="text-xs font-medium">Email</span>}
                    </div>
                    {!collapsed && (
                        <span className="text-[11px] ui-muted">
                            {emailConnected ? 'Terhubung' : 'Cek koneksi'}
                        </span>
                    )}
                </div>

                {!collapsed && (
                    <>
                        <p className="text-[11px] ui-muted">Basis Akrual • Double-Entry</p>

                        <div className="grid grid-cols-2 gap-1.5 pt-1">
                            <button
                                type="button"
                                onClick={toggleTheme}
                                aria-pressed={theme === 'dark'}
                                className="ui-btn-secondary min-h-9 px-2 py-1.5 text-xs"
                            >
                                {theme === 'dark' ? 'Terang' : 'Gelap'}
                            </button>
                            <button
                                type="button"
                                onClick={toggleHideAmounts}
                                aria-pressed={hideAmounts}
                                className="ui-btn-secondary min-h-9 px-2 py-1.5 text-xs"
                            >
                                {hideAmounts ? 'Tampilkan' : 'Samarkan'}
                            </button>
                        </div>

                        {user && (
                            <p className="truncate text-[11px] ui-muted" title={user.email}>
                                {user.email}
                            </p>
                        )}

                        <a
                            href="https://saweria.co/zenerie"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="flex min-h-9 w-full items-center justify-between gap-2 rounded-lg border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] px-2.5 py-1.5 text-xs font-medium text-[var(--st-on-surface-variant)] transition-colors hover:bg-[var(--st-surface-low)] hover:text-[var(--st-on-surface)]"
                        >
                            <span>Dukung via Saweria</span>
                            <span className="material-symbols-outlined text-[15px]" aria-hidden="true">open_in_new</span>
                        </a>

                        <form onSubmit={handleLogout}>
                            <button
                                type="submit"
                                disabled={logoutForm.processing}
                                className="ui-btn-secondary min-h-9 w-full py-1.5 text-xs"
                            >
                                {logoutForm.processing ? 'Keluar...' : 'Keluar'}
                            </button>
                        </form>
                    </>
                )}

                {collapsed && (
                    <div className="flex flex-col items-center gap-1.5 pt-1">
                        <button
                            type="button"
                            onClick={toggleTheme}
                            aria-pressed={theme === 'dark'}
                            aria-label={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
                            title={theme === 'dark' ? 'Mode Terang' : 'Mode Gelap'}
                            className="ui-btn-secondary h-9 w-9 min-h-9 px-0"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                {theme === 'dark' ? 'light_mode' : 'dark_mode'}
                            </span>
                        </button>
                        <button
                            type="button"
                            onClick={toggleHideAmounts}
                            aria-pressed={hideAmounts}
                            aria-label={hideAmounts ? 'Tampilkan nominal' : 'Samarkan nominal'}
                            title={hideAmounts ? 'Tampilkan nominal' : 'Samarkan nominal'}
                            className="ui-btn-secondary h-9 w-9 min-h-9 px-0"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                {hideAmounts ? 'visibility' : 'visibility_off'}
                            </span>
                        </button>
                        <a
                            href="https://saweria.co/zenerie"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Dukung pengembangan via Saweria"
                            title="Dukung via Saweria"
                            className="ui-btn-secondary h-9 w-9 min-h-9 px-0"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">volunteer_activism</span>
                        </a>
                        <form onSubmit={handleLogout}>
                            <button
                                type="submit"
                                disabled={logoutForm.processing}
                                aria-label="Keluar"
                                title="Keluar"
                                className="ui-btn-secondary h-9 w-9 min-h-9 px-0"
                            >
                                <span className="material-symbols-outlined text-[18px]" aria-hidden="true">logout</span>
                            </button>
                        </form>
                    </div>
                )}
            </div>
        </div>
    );

    return (
        <div className="app-canvas flex min-h-screen flex-col lg:flex-row">
            <GooeyToaster position="top-center" theme={theme} sound={false} showTimestamp={false} preset="subtle" />
            <a
                href="#main-content"
                className="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-[60] focus:rounded-lg focus:px-4 focus:py-2 focus:text-sm focus:font-semibold"
                style={{ backgroundColor: 'var(--st-primary)', color: 'var(--st-on-primary)' }}
            >
                Lewati ke konten utama
            </a>

            {/* Mobile Drawer Backdrop */}
            {mobileMenuOpen && (
                <div
                    id="mobile-nav-drawer"
                    role="dialog"
                    aria-modal="true"
                    aria-label="Menu navigasi"
                    onClick={() => setMobileMenuOpen(false)}
                    className="fixed inset-0 z-50 flex bg-black/40 lg:hidden"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className="st-sidebar h-full w-[248px] max-w-[85vw] overflow-y-auto border-r p-4"
                    >
                        <div className="mb-2 flex justify-end">
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(false)}
                                aria-label="Tutup menu navigasi"
                                className="ui-btn-secondary min-h-9 min-w-9 px-2 text-lg leading-none"
                            >
                                ×
                            </button>
                        </div>
                        {renderSidebarContent(() => setMobileMenuOpen(false))}
                    </div>
                </div>
            )}

            {/* Desktop Collapsible Sidebar */}
            <aside
                className={`st-sidebar hidden shrink-0 border-r transition-[width,padding] duration-200 ease-out lg:sticky lg:top-0 lg:flex lg:h-screen lg:flex-col lg:overflow-y-auto ${
                    sidebarCollapsed ? 'w-[76px] px-2.5 py-4' : 'w-[248px] p-4'
                }`}
            >
                {renderSidebarContent(undefined, sidebarCollapsed)}
            </aside>

            {/* Main Workspace */}
            <div className="flex min-w-0 flex-1 flex-col">
                {/* Sticky Top Header */}
                <header className="st-header sticky top-0 z-20 border-b px-3 py-2.5 sm:px-6 sm:py-4">
                    <div className="mx-auto flex max-w-[1360px] flex-nowrap items-center justify-between gap-2 sm:gap-3">
                        <div className="flex min-w-0 flex-1 items-center gap-2 sm:gap-3">
                            {/* Mobile burger: opens drawer */}
                            <button
                                type="button"
                                onClick={() => setMobileMenuOpen(true)}
                                aria-expanded={mobileMenuOpen}
                                aria-controls="mobile-nav-drawer"
                                aria-label="Buka menu navigasi"
                                className="ui-btn-secondary h-10 w-10 min-h-10 min-w-10 shrink-0 px-0 lg:hidden"
                            >
                                <span className="material-symbols-outlined text-[20px]" aria-hidden="true">menu</span>
                            </button>
                            {/* Desktop burger: minimizes/expands sidebar */}
                            <button
                                type="button"
                                onClick={toggleSidebarCollapse}
                                aria-expanded={!sidebarCollapsed}
                                aria-label={sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                                title={sidebarCollapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                                className="ui-btn-secondary hidden h-10 w-10 min-h-10 min-w-10 shrink-0 px-0 lg:inline-flex"
                            >
                                <span className="material-symbols-outlined text-[20px]" aria-hidden="true">
                                    {sidebarCollapsed ? 'menu' : 'menu_open'}
                                </span>
                            </button>
                            <div className="min-w-0">
                                <p className="truncate text-base font-semibold leading-tight tracking-tight sm:text-xl" style={{ fontFamily: 'var(--font-display)' }}>
                                    {title ?? 'AI Accountant'}
                                </p>
                                {subtitle && (
                                    <p className="hidden truncate text-xs ui-muted sm:block">{subtitle}</p>
                                )}
                            </div>
                        </div>

                        <div className="flex shrink-0 flex-nowrap items-center gap-1.5 sm:gap-2">
                            <div className="ui-card-subtle hidden items-center gap-2 px-3 py-1.5 text-xs font-medium sm:inline-flex">
                                <span className="material-symbols-outlined text-[18px] ui-muted" aria-hidden="true">calendar_today</span>
                                <span className="capitalize">{currentMonthLabel}</span>
                            </div>

                            <button
                                type="button"
                                onClick={handleSyncNow}
                                disabled={syncing}
                                aria-label="Sinkronkan akun email"
                                title="Kelola & sinkronkan email"
                                className="ui-btn-secondary min-h-10 min-w-10 px-2.5"
                            >
                                <span className={`material-symbols-outlined text-[20px] ${syncing ? 'animate-spin' : ''}`} aria-hidden="true">sync</span>
                            </button>

                            <Link href="/imports" className="ui-btn-secondary hidden min-h-10 px-3.5 text-sm sm:inline-flex">
                                Impor Mutasi
                            </Link>

                            <button
                                type="button"
                                onClick={() => setAddModalOpen(true)}
                                className="ui-btn-primary min-h-10 shrink-0 px-3 text-sm sm:px-3.5"
                            >
                                <span className="material-symbols-outlined text-[18px]" aria-hidden="true">add</span>
                                <span className="hidden sm:inline">Catat Transaksi</span>
                            </button>
                        </div>
                    </div>
                </header>

                {flashStatus && (
                    <div role="status" className="sr-only">
                        {flashStatus}
                    </div>
                )}

                {emailHealth && emailHealth.needs_reauth > 0 && (
                    <div className="mx-auto w-full max-w-[1360px] px-4 pt-4 sm:px-6">
                        <div role="alert" className="st-badge-warning flex flex-col gap-3 rounded-lg px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <p className="font-medium">
                                {emailHealth.needs_reauth === 1
                                    ? 'Satu koneksi email perlu masuk ulang agar sinkronisasi tetap berjalan.'
                                    : `${emailHealth.needs_reauth} koneksi email perlu masuk ulang agar sinkronisasi tetap berjalan.`}
                            </p>
                            <Link href="/integrations" className="ui-btn-primary min-h-9 shrink-0 px-3 text-xs">
                                Hubungkan ulang
                            </Link>
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.failed_syncs > 0 && (
                    <div className="mx-auto w-full max-w-[1360px] px-4 pt-4 sm:px-6">
                        <div role="alert" className="st-badge-warning flex flex-col gap-3 rounded-lg px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <p className="font-medium">Sinkronisasi terakhir gagal pada {emailHealth.failed_syncs} koneksi email. Periksa riwayat dan coba sinkronkan kembali.</p>
                            <Link href="/integrations" className="ui-btn-primary min-h-9 shrink-0 px-3 text-xs">Lihat koneksi</Link>
                        </div>
                    </div>
                )}

                {emailHealth && emailHealth.connected === 0 && (
                    <div className="mx-auto w-full max-w-[1360px] px-4 pt-4 sm:px-6">
                        <div role="alert" className="ui-card flex flex-col gap-3 px-4 py-3 text-sm sm:flex-row sm:items-center sm:justify-between">
                            <p className="font-medium">
                                Belum ada akun email terhubung. Hubungkan Gmail atau Outlook agar transaksi masuk otomatis.
                            </p>
                            <Link href="/integrations" className="ui-btn-primary min-h-9 shrink-0 px-3 text-xs">
                                Hubungkan Email
                            </Link>
                        </div>
                    </div>
                )}

                <main id="main-content" className="mx-auto w-full max-w-[1360px] flex-1 px-3 py-3 pb-28 sm:p-6 sm:pb-8">
                    {children}
                </main>
            </div>

            {addModalOpen && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="quick-add-title"
                    onClick={() => setAddModalOpen(false)}
                    className="fixed inset-0 z-50 flex justify-end bg-black/45"
                >
                    <div
                        onClick={(e) => e.stopPropagation()}
                        className="ui-card flex h-full w-full max-w-md flex-col rounded-none border-y-0 border-r-0"
                    >
                        <div className="st-border flex items-center justify-between gap-2 border-b px-5 py-4">
                            <h2 id="quick-add-title" className="text-base font-semibold">
                                Catat Transaksi Cepat
                            </h2>
                            <button
                                type="button"
                                aria-label="Tutup"
                                onClick={() => setAddModalOpen(false)}
                                className="ui-btn-secondary min-h-10 min-w-10 px-2 text-lg leading-none"
                            >
                                ×
                            </button>
                        </div>

                        <div className="px-5 pt-4">
                            <div className="ui-card-subtle grid grid-cols-3 gap-1 p-1">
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
                                                ? 'st-nav-active min-h-10 rounded-md text-xs font-semibold'
                                                : 'st-nav-idle min-h-10 rounded-md text-xs font-medium'
                                        }
                                    >
                                        {tab.label}
                                    </button>
                                ))}
                            </div>
                        </div>

                        {quickAccounts.length === 0 ? (
                            <div className="ui-card-subtle m-5 p-5 text-sm">
                                <p className="ui-muted">
                                    Buat rekening keuangan terlebih dahulu sebelum mencatat transaksi.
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
                                    <span className="ui-card-subtle px-2.5 py-1 text-xs font-semibold">Rp</span>
                                    <input
                                        id="qa-amount"
                                        type="text"
                                        inputMode="decimal"
                                        required
                                        aria-label="Nominal (IDR)"
                                        placeholder="0"
                                        value={quickForm.data.amount}
                                        onChange={(e) => quickForm.setData('amount', e.target.value)}
                                        className="w-52 bg-transparent text-center font-mono text-4xl font-semibold tabular-nums focus:outline-none"
                                    />
                                </div>

                                <div className="ui-card-subtle mt-2 overflow-hidden">
                                    <div className="flex items-center gap-3 px-4 py-2.5">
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
                                            className="min-h-10 w-full bg-transparent text-sm focus:outline-none"
                                        />
                                    </div>
                                    <div className="st-border flex items-center justify-between border-t px-4 py-2 text-xs">
                                        <span className="ui-muted">Perlu kategori lengkap?</span>
                                        <Link
                                            href="/transactions"
                                            onClick={() => setAddModalOpen(false)}
                                            className="st-text-primary inline-flex min-h-9 items-center font-semibold hover:underline"
                                        >
                                            Form lengkap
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
                                                            ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold'
                                                            : 'ui-btn-secondary min-h-10 px-3.5 text-xs'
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
                                                                ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold'
                                                                : 'ui-btn-secondary min-h-10 px-3.5 text-xs'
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
                                            className={!showDatePicker && quickForm.data.transaction_date === todayIso ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold' : 'ui-btn-secondary min-h-10 px-3.5 text-xs'}
                                        >
                                            Hari ini
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => {
                                                quickForm.setData('transaction_date', yesterdayIso);
                                                setShowDatePicker(false);
                                            }}
                                            className={!showDatePicker && quickForm.data.transaction_date === yesterdayIso ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold' : 'ui-btn-secondary min-h-10 px-3.5 text-xs'}
                                        >
                                            Kemarin
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setShowDatePicker((prev) => !prev)}
                                            className={showDatePicker ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold' : 'ui-btn-secondary min-h-10 px-3.5 text-xs'}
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
                                            className="ui-input mt-2 font-mono tabular-nums"
                                        />
                                    )}
                                </div>

                                <div className="mt-5">
                                    <label htmlFor="qa-notes" className="ui-label mb-1.5 text-xs">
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

                                <label className="mt-4 inline-flex min-h-10 items-center gap-2.5 text-xs ui-muted">
                                    <input
                                        type="checkbox"
                                        checked={quickForm.data.auto_post}
                                        onChange={(e) => quickForm.setData('auto_post', e.target.checked)}
                                        className="h-4 w-4 rounded accent-[#003441] dark:accent-[#9ACEE1]"
                                    />
                                    Posting langsung ke jurnal buku besar
                                </label>

                                <div className="mt-auto pt-6">
                                    <button type="submit" disabled={quickForm.processing} className="ui-btn-primary w-full">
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
