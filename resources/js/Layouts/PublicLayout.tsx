import { useState, type ReactNode } from 'react';
import { Link, usePage } from '@inertiajs/react';
import BrandLogo from '@/Components/BrandLogo';
import { useTheme } from '@/lib/theme';

interface PublicLayoutProps {
    children: ReactNode;
}

const NAV_ITEMS = [
    { href: '/', label: 'Beranda' },
    { href: '/#cara-kerja', label: 'Cara kerja' },
    { href: '/privacy', label: 'Privasi' },
    { href: '/terms', label: 'Ketentuan' },
];

export default function PublicLayout({ children }: PublicLayoutProps) {
    const [theme, toggleTheme] = useTheme();
    const [menuOpen, setMenuOpen] = useState(false);
    const { url } = usePage();
    const path = url.split('?')[0].split('#')[0];

    const isActive = (href: string) => {
        if (href === '/') return path === '/';
        if (href.startsWith('/#')) return false;
        return path === href;
    };

    const handleSmoothNav = (event: React.MouseEvent<Element>, href: string, closeMenu = false) => {
        if (closeMenu) setMenuOpen(false);
        const behavior: ScrollBehavior = window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth';

        if (href === '/' && path === '/') {
            event.preventDefault();
            window.scrollTo({ top: 0, behavior });
            if (window.location.hash) {
                window.history.replaceState(null, '', '/');
            }
            return;
        }

        if (href.startsWith('/#') && path === '/') {
            const target = document.getElementById(href.slice(2));
            if (target) {
                event.preventDefault();
                target.scrollIntoView({ behavior, block: 'start' });
                window.history.replaceState(null, '', href);
            }
        }
    };

    return (
        <div className="app-canvas flex min-h-screen flex-col">
            <header className="sticky top-0 z-30 border-b border-[var(--st-outline-variant)] bg-[var(--st-bg)]/95 backdrop-blur-sm">
                <div className="mx-auto flex h-16 w-full max-w-[1200px] items-center justify-between gap-4 px-4 sm:px-6">
                    <Link
                        href="/"
                        className="flex min-w-0 items-center gap-3 rounded-[8px] pr-2 transition-opacity hover:opacity-85"
                    >
                        <BrandLogo size="md" />
                        <div className="min-w-0">
                            <p className="truncate font-display text-[16px] font-semibold leading-tight tracking-tight text-[var(--st-on-surface)]">
                                AI Accountant
                            </p>
                            <p className="truncate text-[11px] text-[var(--st-on-surface-variant)]">
                                Zenerie · Personal Ledger
                            </p>
                        </div>
                    </Link>

                    <nav aria-label="Navigasi utama" className="hidden items-center gap-1 md:flex">
                        {NAV_ITEMS.map((item) => {
                            const active = isActive(item.href);
                            const className = `inline-flex min-h-10 items-center rounded-[8px] px-3 text-[14px] font-medium transition-colors ${
                                active
                                    ? 'bg-[var(--st-surface-mid)] text-[var(--st-on-surface)]'
                                    : 'text-[var(--st-on-surface-variant)] hover:bg-[var(--st-surface-low)] hover:text-[var(--st-on-surface)]'
                            }`;

                            if (item.href.startsWith('/#')) {
                                return (
                                    <a
                                        key={item.href}
                                        href={item.href}
                                        onClick={(e) => handleSmoothNav(e, item.href)}
                                        className={className}
                                    >
                                        {item.label}
                                    </a>
                                );
                            }

                            return (
                                <Link
                                    key={item.href}
                                    href={item.href}
                                    aria-current={active ? 'page' : undefined}
                                    onClick={(e) => handleSmoothNav(e, item.href)}
                                    className={className}
                                >
                                    {item.label}
                                </Link>
                            );
                        })}
                    </nav>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={toggleTheme}
                            aria-pressed={theme === 'dark'}
                            aria-label={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
                            className="inline-flex min-h-10 min-w-10 items-center justify-center gap-2 rounded-[8px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] px-3 text-[13px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                {theme === 'dark' ? 'light_mode' : 'dark_mode'}
                            </span>
                            <span className="hidden sm:inline">{theme === 'dark' ? 'Terang' : 'Gelap'}</span>
                        </button>

                        <Link
                            href="/login"
                            className="hidden min-h-10 items-center rounded-[8px] bg-[var(--st-primary)] px-4 text-[14px] font-medium text-[var(--st-on-primary)] transition-colors hover:bg-[var(--st-primary-container)] hover:text-white sm:inline-flex"
                        >
                            Masuk
                        </Link>

                        <button
                            type="button"
                            onClick={() => setMenuOpen((open) => !open)}
                            aria-expanded={menuOpen}
                            aria-label={menuOpen ? 'Tutup menu navigasi' : 'Buka menu navigasi'}
                            className="inline-flex min-h-10 min-w-10 items-center justify-center rounded-[8px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)] md:hidden"
                        >
                            <span className="material-symbols-outlined text-[20px]" aria-hidden="true">
                                {menuOpen ? 'close' : 'menu'}
                            </span>
                        </button>
                    </div>
                </div>

                {menuOpen && (
                    <nav
                        aria-label="Navigasi mobile"
                        className="border-t border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] px-4 py-3 md:hidden"
                    >
                        <div className="flex flex-col gap-1">
                            {NAV_ITEMS.map((item) => {
                                const active = isActive(item.href);
                                const className = `flex min-h-11 items-center rounded-[8px] px-3 text-[15px] font-medium transition-colors ${
                                    active
                                        ? 'bg-[var(--st-surface-mid)] text-[var(--st-on-surface)]'
                                        : 'text-[var(--st-on-surface-variant)] hover:bg-[var(--st-surface-low)] hover:text-[var(--st-on-surface)]'
                                }`;

                                if (item.href.startsWith('/#')) {
                                    return (
                                        <a
                                            key={item.href}
                                            href={item.href}
                                            onClick={(e) => handleSmoothNav(e, item.href, true)}
                                            className={className}
                                        >
                                            {item.label}
                                        </a>
                                    );
                                }

                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        onClick={(e) => handleSmoothNav(e, item.href, true)}
                                        className={className}
                                    >
                                        {item.label}
                                    </Link>
                                );
                            })}
                            <Link
                                href="/login"
                                onClick={() => setMenuOpen(false)}
                                className="mt-2 flex min-h-11 items-center justify-center rounded-[8px] bg-[var(--st-primary)] px-4 text-[15px] font-medium text-[var(--st-on-primary)] transition-colors hover:bg-[var(--st-primary-container)] hover:text-white sm:hidden"
                            >
                                Masuk
                            </Link>
                        </div>
                    </nav>
                )}
            </header>

            <main className="mx-auto w-full max-w-[1200px] flex-1 px-4 sm:px-6">{children}</main>

            <footer className="border-t border-[var(--st-outline-variant)]">
                <div className="mx-auto flex w-full max-w-[1200px] flex-wrap items-center justify-between gap-4 px-4 py-6 text-[13px] text-[var(--st-on-surface-variant)] sm:px-6">
                    <Link href="/" className="inline-flex items-center gap-2 font-medium text-[var(--st-on-surface)] hover:opacity-80">
                        <BrandLogo size="sm" />
                        <span>AI Accountant · Zenerie</span>
                    </Link>
                    <nav aria-label="Tautan hukum" className="flex flex-wrap items-center gap-5">
                        <Link href="/" className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]">
                            Beranda
                        </Link>
                        <a
                            href="https://ai-accountant.zenerie.my.id/privacy"
                            className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Kebijakan Privasi
                        </a>
                        <a
                            href="https://ai-accountant.zenerie.my.id/terms"
                            className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Ketentuan Layanan
                        </a>
                        <a
                            href="https://saweria.co/zenerie"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Dukung
                        </a>
                        <Link href="/login" className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]">
                            Masuk
                        </Link>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
