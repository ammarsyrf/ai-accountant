import type { ReactNode } from 'react';
import { Link } from '@inertiajs/react';
import BrandLogo from '@/Components/BrandLogo';
import { useTheme } from '@/lib/theme';

interface AuthLayoutProps {
    children: ReactNode;
    eyebrow?: string;
}

export default function AuthLayout({ children, eyebrow = 'Personal Ledger · IDR' }: AuthLayoutProps) {
    const [theme, toggleTheme] = useTheme();

    return (
        <div className="app-canvas flex min-h-screen flex-col">
            <header className="mx-auto flex w-full max-w-[1040px] items-center justify-between gap-4 px-4 py-5 sm:px-6">
                <Link
                    href="/"
                    className="flex min-w-0 items-center gap-3 rounded-[8px] pr-2 transition-opacity hover:opacity-85"
                >
                    <BrandLogo size="md" />
                    <div className="min-w-0">
                        <p className="truncate font-display text-[15px] font-semibold leading-tight tracking-tight text-[var(--st-on-surface)]">
                            AI Accountant
                        </p>
                        <p className="truncate text-label-sm ui-muted">{eyebrow}</p>
                    </div>
                </Link>

                <div className="flex items-center gap-2">
                    <Link
                        href="/"
                        className="inline-flex min-h-10 items-center gap-1.5 rounded-[8px] px-3 text-[13px] font-medium text-[var(--st-on-surface-variant)] transition-colors hover:bg-[var(--st-surface-low)] hover:text-[var(--st-on-surface)]"
                    >
                        <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                            arrow_back
                        </span>
                        <span className="hidden sm:inline">Beranda</span>
                    </Link>

                    <button
                        type="button"
                        onClick={toggleTheme}
                        aria-pressed={theme === 'dark'}
                        aria-label={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
                        className="ui-btn-secondary min-h-10 px-3 text-label-md"
                    >
                        <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                            {theme === 'dark' ? 'light_mode' : 'dark_mode'}
                        </span>
                        <span className="hidden sm:inline">{theme === 'dark' ? 'Terang' : 'Gelap'}</span>
                    </button>
                </div>
            </header>

            <main className="flex flex-1 flex-col items-center justify-center px-4 pb-8 pt-4 sm:px-6">
                <div className="ui-card w-full max-w-[440px] rounded-xl p-6 sm:p-8">
                    {children}
                </div>
            </main>

            <footer className="mx-auto flex w-full max-w-[1040px] flex-wrap items-center justify-center gap-5 px-4 pb-6 text-body-sm ui-muted">
                <Link href="/" className="inline-flex min-h-10 items-center hover:underline">
                    Beranda
                </Link>
                <Link href="/privacy" className="inline-flex min-h-10 items-center hover:underline">
                    Kebijakan Privasi
                </Link>
                <Link href="/terms" className="inline-flex min-h-10 items-center hover:underline">
                    Ketentuan Layanan
                </Link>
            </footer>
        </div>
    );
}
