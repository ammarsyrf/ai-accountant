import { Head, Link } from '@inertiajs/react';
import BrandLogo from '@/Components/BrandLogo';
import { useTheme } from '@/lib/theme';

interface PreviewRow {
    id: string;
    bank: string;
    merchant: string;
    category: string;
    amount: string;
    kind: 'expense' | 'income' | 'transfer';
}

const PREVIEW_ROWS: PreviewRow[] = [
    {
        id: 'tx-1',
        bank: 'BCA',
        merchant: 'Alfamart QRIS',
        category: 'Belanja harian',
        amount: '-Rp 54.000',
        kind: 'expense',
    },
    {
        id: 'tx-2',
        bank: 'Bank Jago',
        merchant: 'Top Up GoPay',
        category: 'Transfer internal',
        amount: 'Rp 150.000',
        kind: 'transfer',
    },
    {
        id: 'tx-3',
        bank: 'BCA',
        merchant: 'DomaiNesia',
        category: 'Langganan & cloud',
        amount: '-Rp 74.397',
        kind: 'expense',
    },
    {
        id: 'tx-4',
        bank: 'OCBC',
        merchant: 'Gaji bulanan',
        category: 'Pemasukan',
        amount: '+Rp 6.640.000',
        kind: 'income',
    },
];

const MONTHS = ['Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// Normalized SVG coordinates for the 6-month preview trend (viewBox 0 0 420 112)
const EXPENSE_LINE = 'M 12 72 C 52 68, 72 52, 92 56 C 132 64, 152 44, 172 48 C 212 56, 232 62, 252 54 C 292 40, 312 34, 332 38 C 368 45, 390 42, 408 40';
const EXPENSE_AREA = `${EXPENSE_LINE} L 408 98 L 12 98 Z`;
const INCOME_LINE = 'M 12 46 C 52 46, 72 42, 92 42 C 132 42, 152 48, 172 44 C 212 36, 232 40, 252 38 C 292 34, 312 44, 332 40 C 368 34, 390 36, 408 38';

const WORKFLOW_STEPS = [
    {
        step: '01',
        title: 'Hubungkan Gmail baca-saja',
        description:
            'Aplikasi hanya meminta izin gmail.readonly untuk pengirim bank dan e-wallet terdaftar. Email tidak pernah dikirim, diubah, atau dihapus.',
    },
    {
        step: '02',
        title: 'Pilahkan otomatis dan tahan duplikat',
        description:
            'Pemasukan, pengeluaran, dan transfer antar poket sendiri dipisahkan. Transaksi yang mirip masuk antrean tinjauan sebelum dihitung.',
    },
    {
        step: '03',
        title: 'Pantau ringkasan dan buku besar',
        description:
            'Pengeluaran bulanan, tren arus kas, anggaran per kategori, dan pembukuan double-entry tersaji rapi dalam format IDR presisi desimal.',
    },
];

function GoogleMark() {
    return (
        <svg viewBox="0 0 24 24" className="h-[18px] w-[18px] shrink-0" aria-hidden="true">
            <path
                fill="currentColor"
                d="M21.35 11.1H12v2.98h5.36c-.23 1.24-.94 2.29-1.99 2.99v2.48h3.22c1.88-1.73 2.97-4.29 2.97-7.33 0-.38-.07-.75-.21-1.12Z"
                opacity="0.9"
            />
            <path
                fill="currentColor"
                d="M12 21c2.7 0 4.96-.89 6.62-2.42l-3.22-2.48c-.9.6-2.05.96-3.4.96-2.61 0-4.82-1.76-5.61-4.13H3.06v2.56A9.99 9.99 0 0 0 12 21Z"
                opacity="0.72"
            />
            <path
                fill="currentColor"
                d="M6.39 12.93A5.98 5.98 0 0 1 6.08 11c0-.67.12-1.32.31-1.93V6.51H3.06A9.99 9.99 0 0 0 2 11c0 1.61.39 3.14 1.06 4.49l3.33-2.56Z"
                opacity="0.56"
            />
            <path
                fill="currentColor"
                d="M12 4.94c1.47 0 2.79.5 3.83 1.5l2.87-2.87C16.95 1.93 14.69 1 12 1A9.99 9.99 0 0 0 3.06 6.51l3.33 2.56c.79-2.37 3-4.13 5.61-4.13Z"
                opacity="0.82"
            />
        </svg>
    );
}

function ProductPreview() {
    return (
        <div
            aria-label="Pratinjau contoh ringkasan aplikasi AI Accountant"
            className="overflow-hidden rounded-[16px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] shadow-[0_18px_48px_-24px_rgba(0,52,65,0.22)] dark:shadow-none"
        >
            {/* Quiet app window header */}
            <div className="flex flex-wrap items-center justify-between gap-2 border-b border-[var(--st-outline-variant)] bg-[var(--st-surface-low)] px-4 py-3">
                <div className="flex items-center gap-2">
                    <span className="h-2.5 w-2.5 rounded-full bg-[var(--st-outline-variant)]" aria-hidden="true" />
                    <span className="h-2.5 w-2.5 rounded-full bg-[var(--st-outline-variant)]" aria-hidden="true" />
                    <span className="h-2.5 w-2.5 rounded-full bg-[var(--st-outline-variant)]" aria-hidden="true" />
                    <span className="ml-2 font-sans text-[12px] font-medium text-[var(--st-on-surface)]">
                        Ringkasan Keuangan
                    </span>
                </div>
                <span className="font-mono text-[11px] font-medium text-[var(--st-on-surface-variant)] tabular-nums">
                    Desember 2026 · Pratinjau contoh
                </span>
            </div>

            <div className="space-y-4 p-4 sm:p-6">
                {/* Hero metric strip */}
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-12">
                    <div className="rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-low)] p-4 sm:col-span-7">
                        <p className="text-[12px] font-medium text-[var(--st-on-surface-variant)]">
                            Pengeluaran bulan ini
                        </p>
                        <p className="mt-1 font-mono text-[26px] font-semibold leading-8 tracking-tight text-[var(--st-on-surface)] tabular-nums sm:text-[28px]">
                            Rp 6.682.400
                        </p>
                        <p className="mt-2 text-[12px] text-[var(--st-on-surface-variant)]">
                            <span className="font-mono font-medium st-text-success tabular-nums">-Rp 412.000</span>{' '}
                            dibanding November
                        </p>
                    </div>

                    <div className="flex flex-col justify-between gap-3 rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] p-4 sm:col-span-5">
                        <div>
                            <p className="text-[12px] text-[var(--st-on-surface-variant)]">Pemasukan</p>
                            <p className="mt-0.5 font-mono text-[16px] font-medium text-[var(--st-on-surface)] tabular-nums">
                                Rp 6.640.000
                            </p>
                        </div>
                        <div className="border-t border-[var(--st-outline-variant)] pt-3">
                            <p className="text-[12px] text-[var(--st-on-surface-variant)]">Arus kas bersih</p>
                            <p className="mt-0.5 font-mono text-[16px] font-medium st-text-error tabular-nums">
                                -Rp 42.400
                            </p>
                        </div>
                    </div>
                </div>

                {/* Single leading chart */}
                <div className="rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] p-4">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <p className="text-[13px] font-medium text-[var(--st-on-surface)]">
                            Tren arus kas 6 bulan
                        </p>
                        <div className="flex items-center gap-4 text-[11px] text-[var(--st-on-surface-variant)]">
                            <span className="inline-flex items-center gap-1.5">
                                <span className="h-2 w-2 rounded-full bg-[#0F748A] dark:bg-[#67D0E8]" aria-hidden="true" />
                                Pengeluaran
                            </span>
                            <span className="inline-flex items-center gap-1.5">
                                <span className="h-0.5 w-3 border-t border-dashed border-[var(--st-outline)]" aria-hidden="true" />
                                Pemasukan
                            </span>
                        </div>
                    </div>

                    <div className="mt-3">
                        <svg
                            viewBox="0 0 420 112"
                            className="h-[112px] w-full overflow-visible"
                            role="img"
                            aria-label="Grafik tren pengeluaran dan pemasukan enam bulan terakhir"
                        >
                            <defs>
                                <linearGradient id="landingExpenseFill" x1="0" y1="0" x2="0" y2="1">
                                    <stop offset="0%" stopColor="#0F748A" stopOpacity="0.16" />
                                    <stop offset="100%" stopColor="#0F748A" stopOpacity="0" />
                                </linearGradient>
                            </defs>

                            {[24, 52, 80, 98].map((y) => (
                                <line
                                    key={y}
                                    x1="12"
                                    y1={y}
                                    x2="408"
                                    y2={y}
                                    stroke="var(--st-outline-variant)"
                                    strokeWidth="1"
                                    strokeOpacity="0.45"
                                />
                            ))}

                            <path d={EXPENSE_AREA} fill="url(#landingExpenseFill)" />
                            <path
                                d={INCOME_LINE}
                                fill="none"
                                stroke="var(--st-outline)"
                                strokeWidth="1.5"
                                strokeDasharray="4 4"
                            />
                            <path
                                d={EXPENSE_LINE}
                                fill="none"
                                stroke="#0F748A"
                                className="dark:stroke-[#67D0E8]"
                                strokeWidth="2"
                                strokeLinecap="round"
                            />
                            <circle
                                cx="408"
                                cy="40"
                                r="3.5"
                                fill="#0F748A"
                                className="dark:fill-[#67D0E8]"
                            />
                        </svg>
                        <div className="mt-1 flex justify-between px-1 font-mono text-[11px] text-[var(--st-on-surface-variant)] tabular-nums">
                            {MONTHS.map((month) => (
                                <span key={month}>{month}</span>
                            ))}
                        </div>
                    </div>
                </div>

                {/* Recent transactions */}
                <div className="rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)]">
                    <div className="flex items-center justify-between border-b border-[var(--st-outline-variant)] px-4 py-2.5">
                        <p className="text-[13px] font-medium text-[var(--st-on-surface)]">
                            Transaksi terbaru dari Gmail
                        </p>
                        <span className="font-mono text-[11px] text-[var(--st-on-surface-variant)] tabular-nums">
                            4 baris
                        </span>
                    </div>
                    <ul className="divide-y divide-[var(--st-outline-variant)]">
                        {PREVIEW_ROWS.map((row) => (
                            <li
                                key={row.id}
                                className="flex items-center justify-between gap-3 px-4 py-2.5 text-[13px]"
                            >
                                <div className="flex min-w-0 items-center gap-3">
                                    <span
                                        className={`h-2 w-2 shrink-0 rounded-full ${
                                            row.kind === 'income'
                                                ? 'bg-[var(--st-success)]'
                                                : row.kind === 'transfer'
                                                  ? 'bg-[var(--st-outline)]'
                                                  : 'bg-[#0F748A] dark:bg-[#67D0E8]'
                                        }`}
                                        aria-hidden="true"
                                    />
                                    <div className="min-w-0">
                                        <p className="truncate font-medium text-[var(--st-on-surface)]">
                                            {row.merchant}
                                        </p>
                                        <p className="truncate text-[11px] text-[var(--st-on-surface-variant)]">
                                            {row.bank} · {row.category}
                                        </p>
                                    </div>
                                </div>
                                <span
                                    className={`shrink-0 font-mono text-[13px] font-medium tabular-nums ${
                                        row.kind === 'income'
                                            ? 'st-text-success'
                                            : row.kind === 'transfer'
                                              ? 'text-[var(--st-on-surface-variant)]'
                                              : 'text-[var(--st-on-surface)]'
                                    }`}
                                >
                                    {row.amount}
                                </span>
                            </li>
                        ))}
                    </ul>
                </div>

                {/* Live sync metadata bar */}
                <div className="flex flex-wrap items-center justify-between gap-2 px-1 text-[12px] text-[var(--st-on-surface-variant)]">
                    <span className="inline-flex items-center gap-2">
                        <span className="h-2 w-2 rounded-full bg-[var(--st-success)]" aria-hidden="true" />
                        Gmail terhubung · baca-saja
                    </span>
                    <span className="font-mono text-[11px] tabular-nums">
                        1 item menunggu tinjauan
                    </span>
                </div>
            </div>
        </div>
    );
}

export default function Landing() {
    const [theme, toggleTheme] = useTheme();

    return (
        <div className="app-canvas flex min-h-screen flex-col">
            <Head title="AI Accountant: Pencatatan Keuangan Pribadi" />

            {/* Quiet top navigation */}
            <header className="st-border border-b">
                <div className="mx-auto flex w-full max-w-[1200px] items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <Link href="/" className="flex items-center gap-3">
                        <BrandLogo size="md" />
                        <div className="min-w-0">
                            <p className="truncate font-display text-[16px] font-semibold leading-tight tracking-tight">
                                AI Accountant
                            </p>
                            <p className="truncate text-[11px] text-[var(--st-on-surface-variant)]">
                                Zenerie · Personal Ledger
                            </p>
                        </div>
                    </Link>

                    <nav aria-label="Navigasi utama" className="hidden items-center gap-6 text-[14px] md:flex">
                        <a
                            href="#cara-kerja"
                            className="text-[var(--st-on-surface-variant)] transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Cara kerja
                        </a>
                        <a
                            href="https://ai-accountant.zenerie.my.id/privacy"
                            className="text-[var(--st-on-surface-variant)] transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Privasi
                        </a>
                        <a
                            href="https://ai-accountant.zenerie.my.id/terms"
                            className="text-[var(--st-on-surface-variant)] transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Ketentuan
                        </a>
                    </nav>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={toggleTheme}
                            aria-pressed={theme === 'dark'}
                            aria-label={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
                            className="inline-flex min-h-10 items-center gap-2 rounded-[8px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] px-3 text-[13px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                {theme === 'dark' ? 'light_mode' : 'dark_mode'}
                            </span>
                            <span className="hidden sm:inline">{theme === 'dark' ? 'Terang' : 'Gelap'}</span>
                        </button>
                        <Link
                            href="/login"
                            className="inline-flex min-h-10 items-center rounded-[8px] px-3 text-[14px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                        >
                            Masuk
                        </Link>
                    </div>
                </div>
            </header>

            <main className="mx-auto w-full max-w-[1200px] flex-1 px-4 sm:px-6">
                {/* Asymmetric split hero with real product preview */}
                <section
                    aria-labelledby="hero-title"
                    className="grid grid-cols-1 items-center gap-12 py-12 lg:grid-cols-12 lg:gap-12 lg:py-20"
                >
                    <div className="lg:col-span-5">
                        <h1
                            id="hero-title"
                            className="font-display text-[32px] font-semibold leading-[1.12] tracking-[-0.02em] text-[var(--st-on-surface)] sm:text-[44px]"
                        >
                            Catatan keuangan pribadi langsung dari email transaksi
                        </h1>
                        <p className="mt-5 max-w-[440px] text-[15px] leading-6 text-[var(--st-on-surface-variant)]">
                            AI Accountant membaca notifikasi bank dan e-wallet terdaftar di Gmail secara baca-saja. Pengeluaran, pemasukan, dan transfer internal dirapikan otomatis dalam ringkasan bulanan IDR.
                        </p>

                        <div className="mt-8 flex flex-wrap items-center gap-3">
                            <a
                                href="/auth/google"
                                className="ui-btn-primary min-h-11 px-5 text-[14px] font-medium"
                            >
                                <GoogleMark />
                                <span>Masuk dengan Google</span>
                            </a>
                            <a
                                href="#cara-kerja"
                                className="inline-flex min-h-11 items-center rounded-[8px] px-4 text-[14px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                            >
                                Lihat cara kerja
                            </a>
                        </div>

                        <p className="mt-4 text-[12px] leading-5 text-[var(--st-on-surface-variant)]">
                            Hanya memakai izin <code className="font-mono text-[12px]">gmail.readonly</code>. Tidak mengirim, mengubah, atau menghapus email Anda.
                        </p>
                    </div>

                    <div className="lg:col-span-7">
                        <ProductPreview />
                    </div>
                </section>

                {/* Open 3-step editorial strip */}
                <section
                    id="cara-kerja"
                    aria-labelledby="workflow-title"
                    className="st-border border-t py-16"
                >
                    <h2
                        id="workflow-title"
                        className="font-display text-[24px] font-semibold leading-8 tracking-[-0.015em] text-[var(--st-on-surface)] sm:text-[28px]"
                    >
                        Cara kerja dari email ke buku kas
                    </h2>

                    <div className="mt-10 grid grid-cols-1 gap-8 md:grid-cols-3">
                        {WORKFLOW_STEPS.map((item) => (
                            <div
                                key={item.step}
                                className="border-t border-[var(--st-outline-variant)] pt-5"
                            >
                                <p className="font-mono text-[12px] font-medium text-[#0F748A] dark:text-[#67D0E8] tabular-nums">
                                    {item.step}
                                </p>
                                <h3 className="mt-3 font-title text-[17px] font-semibold leading-6 text-[var(--st-on-surface)]">
                                    {item.title}
                                </h3>
                                <p className="mt-2 text-[14px] leading-6 text-[var(--st-on-surface-variant)]">
                                    {item.description}
                                </p>
                            </div>
                        ))}
                    </div>
                </section>

                {/* Google user data transparency + explicit policy links */}
                <section
                    aria-labelledby="privacy-note-title"
                    className="st-border mb-16 grid grid-cols-1 gap-8 rounded-[16px] border bg-[var(--st-surface-low)] p-6 sm:p-8 lg:grid-cols-12 lg:items-center"
                >
                    <div className="lg:col-span-7">
                        <h2
                            id="privacy-note-title"
                            className="font-display text-[20px] font-semibold leading-7 text-[var(--st-on-surface)]"
                        >
                            Penggunaan data akun Google
                        </h2>
                        <p className="mt-2 text-[14px] leading-6 text-[var(--st-on-surface-variant)]">
                            Data profil Google dan email transaksi yang diakses hanya digunakan untuk menampilkan catatan keuangan pribadi Anda. Token OAuth dan konten sensitif email disimpan terenkripsi di server. Kami tidak menjual data pengguna atau memakainya untuk iklan. Akses dapat dicabut kapan saja melalui menu Koneksi Email atau pengaturan akun Google Anda.
                        </p>
                    </div>

                    <div className="divide-y divide-[var(--st-outline-variant)] rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] lg:col-span-5">
                        <a
                            href="https://ai-accountant.zenerie.my.id/privacy"
                            className="flex min-h-12 items-center justify-between gap-4 px-4 py-3 text-[14px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                        >
                            <span>Kebijakan Privasi</span>
                            <span className="material-symbols-outlined text-[18px] text-[var(--st-on-surface-variant)]" aria-hidden="true">
                                arrow_forward
                            </span>
                        </a>
                        <a
                            href="https://ai-accountant.zenerie.my.id/terms"
                            className="flex min-h-12 items-center justify-between gap-4 px-4 py-3 text-[14px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                        >
                            <span>Ketentuan Layanan</span>
                            <span className="material-symbols-outlined text-[18px] text-[var(--st-on-surface-variant)]" aria-hidden="true">
                                arrow_forward
                            </span>
                        </a>
                    </div>
                </section>
            </main>

            <footer className="st-border border-t">
                <div className="mx-auto flex w-full max-w-[1200px] flex-wrap items-center justify-between gap-4 px-4 py-6 text-[13px] text-[var(--st-on-surface-variant)] sm:px-6">
                    <p>AI Accountant · Zenerie</p>
                    <nav aria-label="Tautan hukum" className="flex flex-wrap items-center gap-6">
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
                        <Link
                            href="/login"
                            className="inline-flex min-h-10 items-center transition-colors hover:text-[var(--st-on-surface)]"
                        >
                            Masuk
                        </Link>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
