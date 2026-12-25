import { Head, Link } from '@inertiajs/react';
import BrandLogo from '@/Components/BrandLogo';
import { useTheme } from '@/lib/theme';

export default function Landing() {
    const [theme, toggleTheme] = useTheme();

    return (
        <div className="app-canvas flex min-h-screen flex-col">
            <Head title="AI Accountant — Pencatatan Keuangan Pribadi" />

            <header className="st-border border-b">
                <div className="mx-auto flex w-full max-w-[1120px] items-center justify-between gap-4 px-4 py-4 sm:px-6">
                    <Link href="/" className="flex items-center gap-3">
                        <BrandLogo size="md" />
                        <div className="min-w-0">
                            <p className="truncate font-display text-[16px] font-semibold leading-tight tracking-tight">
                                AI Accountant
                            </p>
                            <p className="truncate text-label-sm ui-muted">Personal Ledger • IDR</p>
                        </div>
                    </Link>

                    <div className="flex items-center gap-2">
                        <button
                            type="button"
                            onClick={toggleTheme}
                            aria-pressed={theme === 'dark'}
                            aria-label={theme === 'dark' ? 'Ganti ke mode terang' : 'Ganti ke mode gelap'}
                            className="ui-btn-secondary min-h-11 px-3 text-label-md"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                {theme === 'dark' ? 'light_mode' : 'dark_mode'}
                            </span>
                            <span className="hidden sm:inline">{theme === 'dark' ? 'Terang' : 'Gelap'}</span>
                        </button>
                        <Link href="/login" className="ui-btn-primary min-h-11 px-4 text-label-md">
                            Masuk
                        </Link>
                    </div>
                </div>
            </header>

            <main className="mx-auto w-full max-w-[1120px] flex-1 px-4 py-12 sm:px-6 sm:py-20">
                {/* Hero */}
                <section aria-labelledby="hero-title" className="max-w-2xl">
                    <h1
                        id="hero-title"
                        className="font-display text-[32px] font-semibold leading-[1.15] tracking-tight sm:text-[44px]"
                    >
                        Catatan keuangan pribadi langsung dari email transaksi.
                    </h1>
                    <p className="mt-5 text-[16px] leading-7 ui-muted">
                        AI Accountant membaca notifikasi transaksi dari bank dan e-wallet terdaftar di Gmail secara baca-saja, mengelompokkan pengeluaran, pemasukan, dan transfer internal, lalu menampilkannya dalam ringkasan bulanan bermata uang IDR.
                    </p>

                    <div className="mt-8 flex flex-wrap items-center gap-3">
                        <a href="/auth/google" className="ui-btn-primary min-h-11 px-5 text-label-lg">
                            Masuk dengan Google
                        </a>
                        <Link href="/login" className="ui-btn-secondary min-h-11 px-5 text-label-lg">
                            Halaman Masuk
                        </Link>
                    </div>
                </section>

                {/* Capabilities (open editorial columns, no copy-paste boxed cards) */}
                <section
                    aria-label="Fitur utama"
                    className="st-border mt-16 grid grid-cols-1 gap-8 border-t pt-10 md:grid-cols-3"
                >
                    <div>
                        <span className="material-symbols-outlined st-text-primary text-[22px]" aria-hidden="true">
                            mail_lock
                        </span>
                        <h2 className="mt-3 font-title text-title-lg font-semibold">
                            Akses Gmail baca-saja
                        </h2>
                        <p className="mt-2 text-body-md leading-6 ui-muted">
                            Hanya memakai izin <code className="font-mono text-mono-sm">gmail.readonly</code> untuk pengirim finansial terdaftar. Aplikasi tidak mengirim, mengubah, atau menghapus email Anda.
                        </p>
                    </div>

                    <div>
                        <span className="material-symbols-outlined st-text-primary text-[22px]" aria-hidden="true">
                            fact_check
                        </span>
                        <h2 className="mt-3 font-title text-title-lg font-semibold">
                            Deteksi duplikat &amp; tinjauan
                        </h2>
                        <p className="mt-2 text-body-md leading-6 ui-muted">
                            Transaksi yang mirip ditahan di antrean review sebelum dihitung, dan transfer antar poket sendiri dipisahkan agar tidak menggelembungkan pengeluaran.
                        </p>
                    </div>

                    <div>
                        <span className="material-symbols-outlined st-text-primary text-[22px]" aria-hidden="true">
                            account_balance_wallet
                        </span>
                        <h2 className="mt-3 font-title text-title-lg font-semibold">
                            Ringkasan &amp; buku besar
                        </h2>
                        <p className="mt-2 text-body-md leading-6 ui-muted">
                            Pantau pengeluaran bulanan, tren arus kas, anggaran per kategori, serta pembukuan double-entry dengan presisi desimal aman.
                        </p>
                    </div>
                </section>

                {/* Google User Data Transparency */}
                <section aria-labelledby="privacy-note-title" className="ui-card mt-16 p-6 sm:p-8">
                    <h2 id="privacy-note-title" className="font-title text-title-lg font-semibold">
                        Penggunaan data akun Google
                    </h2>
                    <p className="mt-2 max-w-3xl text-body-md leading-6 ui-muted">
                        Data profil Google dan email transaksi yang diakses hanya digunakan untuk menampilkan catatan keuangan pribadi Anda. Token OAuth dan konten sensitif email disimpan terenkripsi di server. Kami tidak menjual data pengguna atau menggunakannya untuk iklan. Akses dapat dicabut kapan saja melalui menu Koneksi Email atau pengaturan akun Google Anda.
                    </p>
                    <div className="mt-5 flex flex-wrap gap-5 text-body-md">
                        <Link
                            href="/privacy"
                            className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                        >
                            Baca Kebijakan Privasi
                        </Link>
                        <Link
                            href="/terms"
                            className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                        >
                            Baca Ketentuan Layanan
                        </Link>
                    </div>
                </section>
            </main>

            <footer className="st-border border-t">
                <div className="mx-auto flex w-full max-w-[1120px] flex-wrap items-center justify-between gap-4 px-4 py-6 text-body-sm ui-muted sm:px-6">
                    <p>AI Accountant • Pencatatan Keuangan Pribadi (IDR)</p>
                    <nav aria-label="Tautan hukum" className="flex flex-wrap items-center gap-5">
                        <a href="https://ai-accountant.zenerie.my.id/privacy" className="inline-flex min-h-10 items-center hover:underline">
                            Kebijakan Privasi
                        </a>
                        <a href="https://ai-accountant.zenerie.my.id/terms" className="inline-flex min-h-10 items-center hover:underline">
                            Ketentuan Layanan
                        </a>
                        <Link href="/login" className="inline-flex min-h-10 items-center hover:underline">
                            Masuk
                        </Link>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
