import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

const SECTIONS = [
    {
        id: 'data-diakses',
        title: 'Data yang diakses',
        content: (
            <>
                Kami membaca nama, alamat email profil Google, dan email notifikasi transaksi dari pengirim bank atau e-wallet terdaftar menggunakan izin baca-saja (
                <code className="rounded bg-[var(--st-surface-mid)] px-1.5 py-0.5 font-mono text-[13px] text-[var(--st-on-surface)]">
                    gmail.readonly
                </code>
                ). Kami tidak mengirim, menghapus, atau mengubah isi kotak masuk Anda.
            </>
        ),
    },
    {
        id: 'penyimpanan',
        title: 'Penyimpanan dan penggunaan data',
        content:
            'Token OAuth dan konten sensitif email disimpan terenkripsi di database aplikasi. Data hanya dipakai untuk mengekstrak, mengkategorikan, dan menampilkan ringkasan transaksi keuangan milik Anda sendiri. Kami tidak menjual atau membagikan data Google kepada pihak ketiga untuk iklan.',
    },
    {
        id: 'keamanan',
        title: 'Keamanan dan retensi',
        content:
            'Akses ke halaman akun dan catatan keuangan dilindungi oleh autentikasi Google OAuth serta sesi terenkripsi. Anda dapat meminta penghapusan data akun dan riwayat sinkronisasi email kapan saja dengan memutus koneksi atau menghubungi pemilik aplikasi.',
    },
    {
        id: 'pencabutan',
        title: 'Pencabutan akses',
        content: (
            <>
                Anda dapat memutuskan koneksi Gmail kapan saja melalui halaman{' '}
                <strong className="font-semibold text-[var(--st-on-surface)]">Koneksi Email</strong> di dalam aplikasi, atau mencabut izin AI Accountant langsung dari pengaturan keamanan akun Google Anda.
            </>
        ),
    },
];

export default function Privacy() {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';

    return (
        <PublicLayout>
            <Head title={`${t('legal.privacy', activeLocale)} | AI Accountant`} />

            <div className="py-10 sm:py-14">
                <div className="mb-8 flex flex-wrap items-center justify-between gap-4">
                    <Link
                        href="/"
                        className="inline-flex min-h-10 items-center gap-2 rounded-[8px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] px-3.5 text-[14px] font-medium text-[var(--st-on-surface)] transition-colors hover:bg-[var(--st-surface-low)]"
                    >
                        <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                            arrow_back
                        </span>
                        <span>{t('legal.back_home', activeLocale)}</span>
                    </Link>

                    <span className="font-mono text-[12px] text-[var(--st-on-surface-variant)] tabular-nums">
                        {t('legal.updated', activeLocale)}
                    </span>
                </div>

                <div className="grid grid-cols-1 gap-10 lg:grid-cols-12">
                    <aside aria-label={t('legal.toc', activeLocale)} className="hidden lg:col-span-3 lg:block">
                        <div className="sticky top-24 space-y-2 border-l border-[var(--st-outline-variant)] pl-4">
                            <p className="text-[12px] font-medium text-[var(--st-on-surface-variant)]">{t('legal.toc', activeLocale)}</p>
                            <nav className="flex flex-col gap-1">
                                {SECTIONS.map((section) => (
                                    <a
                                        key={section.id}
                                        href={`#${section.id}`}
                                        className="py-1.5 text-[14px] text-[var(--st-on-surface-variant)] transition-colors hover:text-[var(--st-on-surface)]"
                                    >
                                        {section.title}
                                    </a>
                                ))}
                            </nav>
                        </div>
                    </aside>

                    <article className="max-w-[720px] space-y-8 lg:col-span-9">
                        <header className="border-b border-[var(--st-outline-variant)] pb-6">
                            <h1 className="font-display text-[30px] font-semibold leading-tight tracking-[-0.02em] text-[var(--st-on-surface)] sm:text-[36px]">
                                {t('legal.privacy', activeLocale)}
                            </h1>
                            <p className="mt-3 text-[16px] leading-7 text-[var(--st-on-surface-variant)]">
                                {t('legal.privacy_intro', activeLocale)}
                            </p>
                        </header>

                        <div className="space-y-8">
                            {SECTIONS.map((section) => (
                                <section key={section.id} id={section.id} className="scroll-mt-24 space-y-2">
                                    <h2 className="font-title text-[19px] font-semibold leading-7 text-[var(--st-on-surface)]">
                                        {section.title}
                                    </h2>
                                    <p className="text-[15px] leading-7 text-[var(--st-on-surface-variant)]">
                                        {section.content}
                                    </p>
                                </section>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center justify-between gap-4 border-t border-[var(--st-outline-variant)] pt-6">
                            <Link
                                href="/terms"
                                className="inline-flex min-h-10 items-center gap-1.5 text-[14px] font-medium text-[var(--st-primary)] hover:underline"
                            >
                                <span>Baca Ketentuan Layanan</span>
                                <span className="material-symbols-outlined text-[18px]" aria-hidden="true">
                                    arrow_forward
                                </span>
                            </Link>

                            <Link
                                href="/login"
                                className="inline-flex min-h-10 items-center rounded-[8px] bg-[var(--st-primary)] px-4 text-[14px] font-medium text-[var(--st-on-primary)] transition-colors hover:bg-[var(--st-primary-container)] hover:text-white"
                            >
                                Masuk dengan Google
                            </Link>
                        </div>
                    </article>
                </div>
            </div>
        </PublicLayout>
    );
}
