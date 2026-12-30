import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

const SECTIONS = [
    {
        id: 'tujuan',
        title: 'Tujuan penggunaan',
        content:
            'AI Accountant membantu mencatat, mengelompokkan, dan merekap transaksi keuangan pribadi berdasarkan input manual, impor mutasi file, dan email notifikasi finansial yang Anda hubungkan.',
    },
    {
        id: 'akurasi',
        title: 'Akurasi catatan',
        content:
            'Hasil ekstraksi otomatis dan bantuan AI dapat memerlukan peninjauan ulang. Anda bertanggung jawab memverifikasi angka transaksi, saldo rekening, dan laporan keuangan sebelum digunakan untuk keputusan finansial atau pelaporan pajak.',
    },
    {
        id: 'keamanan-akun',
        title: 'Keamanan akun dan ketersediaan',
        content:
            'Jaga keamanan akun Google Anda karena proses masuk aplikasi menggunakan Google OAuth. Layanan disediakan sebagaimana adanya tanpa jaminan ketersediaan tanpa gangguan setiap saat.',
    },
    {
        id: 'perubahan',
        title: 'Perubahan ketentuan dan kontak',
        content: (
            <>
                Ketentuan ini dapat diperbarui mengikuti perkembangan fitur atau persyaratan keamanan. Tanggal pembaruan terbaru selalu ditampilkan di bagian atas halaman ini. Pertanyaan mengenai layanan <strong>AI Accountant (Zenerie)</strong> dapat dikirim ke{' '}
                <a href="mailto:ammarfte78@gmail.com" className="font-medium text-[var(--st-primary)] hover:underline">
                    ammarfte78@gmail.com
                </a>
                .
            </>
        ),
    },
];

export default function Terms() {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';

    return (
        <PublicLayout>
            <Head title={`${t('legal.terms', activeLocale)} | AI Accountant`} />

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
                                {t('legal.terms', activeLocale)}
                            </h1>
                            <p className="mt-3 text-[16px] leading-7 text-[var(--st-on-surface-variant)]">
                                {t('legal.terms_intro', activeLocale)}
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
                                href="/privacy"
                                className="inline-flex min-h-10 items-center gap-1.5 text-[14px] font-medium text-[var(--st-primary)] hover:underline"
                            >
                                <span>Baca Kebijakan Privasi</span>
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
