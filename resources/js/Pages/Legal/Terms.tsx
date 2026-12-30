import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

const CONTACT_EMAIL = 'zenerie.off@gmail.com';
const CONTACT_EMAIL_ALT = 'zentokun90@gmail.com';
const LAST_UPDATED = '30 Desember 2026 / December 30, 2026';

const ID_SECTIONS = [
    {
        id: 'tujuan',
        title: '1. Tujuan layanan & ruang lingkup',
        content: (
            <>
                <strong>AI Accountant</strong> (dikembangkan dan dioperasikan oleh <strong>Zenerie</strong> di{' '}
                <code className="rounded bg-[var(--st-surface-mid)] px-1.5 py-0.5 font-mono text-[13px] text-[var(--st-on-surface)]">
                    https://ai-accountant.zenerie.my.id
                </code>
                ) adalah aplikasi pencatatan keuangan pribadi berbasis <em>double-entry</em>. Aplikasi membantu mencatat, mengelompokkan, merekonsiliasi, dan merekap transaksi berdasarkan input manual, impor file mutasi, dan email notifikasi finansial yang Anda hubungkan secara opsional.
            </>
        ),
    },
    {
        id: 'google-oauth',
        title: '2. Integrasi Google OAuth & izin baca-saja',
        content: (
            <>
                Proses masuk dengan Google hanya meminta izin identitas dasar (
                <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">openid</code>,{' '}
                <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">email</code>,{' '}
                <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">profile</code>
                ). Izin Gmail baca-saja (
                <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">gmail.readonly</code>
                ) hanya diminta secara opsional saat Anda memilih menghubungkan akun di halaman <strong>Koneksi Email</strong>. Penggunaan data Google tunduk pada{' '}
                <Link href="/privacy" className="font-medium text-[var(--st-primary)] hover:underline">
                    Kebijakan Privasi
                </Link>{' '}
                dan <strong>Google API Services User Data Policy (Limited Use)</strong>.
            </>
        ),
    },
    {
        id: 'akurasi',
        title: '3. Akurasi catatan & penggunaan AI',
        content:
            'Hasil ekstraksi otomatis dan ringkasan AI dapat memerlukan peninjauan ulang (terutama untuk dokumen kompleks atau mata uang asing). Anda bertanggung jawab memverifikasi angka transaksi, saldo rekening, kategori, dan laporan keuangan sebelum digunakan untuk keputusan finansial, akuntansi resmi, atau pelaporan pajak.',
    },
    {
        id: 'kewajiban',
        title: '4. Penggunaan yang diperbolehkan & keamanan akun',
        content:
            'Anda setuju menggunakan layanan hanya untuk data keuangan yang Anda miliki atau berwenang mengelolanya, tidak menyalahgunakan API atau mencoba mengakses data pengguna lain, serta menjaga keamanan akun Google Anda. Anda dapat memutuskan koneksi email atau mencabut izin Google kapan saja.',
    },
    {
        id: 'ketersediaan',
        title: '5. Ketersediaan layanan & batasan tanggung jawab',
        content:
            'Layanan disediakan gratis sebagaimana adanya (“as is”) tanpa jaminan ketersediaan tanpa gangguan setiap saat. Zenerie berupaya menjaga keamanan dan keandalan server, namun tidak bertanggung jawab atas kerugian finansial tidak langsung yang timbul dari keputusan pengguna berdasarkan estimasi otomatis atau gangguan pihak ketiga (mis. bank, Google API, atau penyedia AI).',
    },
    {
        id: 'perubahan',
        title: '6. Perubahan ketentuan & kontak',
        content: (
            <>
                Ketentuan ini dapat diperbarui mengikuti perkembangan fitur atau persyaratan keamanan. Tanggal pembaruan terbaru selalu ditampilkan di bagian atas halaman ini. Pertanyaan mengenai layanan atau permintaan penghapusan akun dapat dikirim ke{' '}
                <a href={`mailto:${CONTACT_EMAIL}`} className="font-medium text-[var(--st-primary)] hover:underline">
                    {CONTACT_EMAIL}
                </a>{' '}
                atau{' '}
                <a href={`mailto:${CONTACT_EMAIL_ALT}`} className="font-medium text-[var(--st-primary)] hover:underline">
                    {CONTACT_EMAIL_ALT}
                </a>
                .
            </>
        ),
    },
];

const EN_SECTIONS = [
    {
        id: 'en-summary',
        title: 'English Summary (Terms of Service)',
        content: (
            <div className="space-y-3">
                <p>
                    <strong>Service & Operator:</strong> AI Accountant is a personal double-entry ledger app operated by <strong>Zenerie</strong> at{' '}
                    <code className="rounded bg-[var(--st-surface-mid)] px-1.5 py-0.5 font-mono text-[12px]">
                        https://ai-accountant.zenerie.my.id
                    </code>
                    .
                </p>
                <p>
                    <strong>Google OAuth & Incremental Access:</strong> Sign-in with Google requests only basic identity scopes (<code>openid</code>, <code>email</code>, <code>profile</code>). Read-only Gmail access (<code>gmail.readonly</code>) is optional and requested only when you explicitly connect an email account inside <em>Koneksi Email</em>. Data handling is governed by our{' '}
                    <Link href="/privacy" className="font-medium text-[var(--st-primary)] hover:underline">
                        Privacy Policy
                    </Link>{' '}
                    and adheres to the Google API Services User Data Policy (Limited Use).
                </p>
                <p>
                    <strong>Accuracy & Responsibility:</strong> Automated extraction and AI summaries assist your bookkeeping and may require review. You remain responsible for verifying balances, transactions, and reports before making financial or tax decisions.
                </p>
                <p>
                    <strong>Contact & Changes:</strong> The service is provided “as is” with reasonable security safeguards. Terms may be updated with a revised date shown above. Contact{' '}
                    <a href={`mailto:${CONTACT_EMAIL}`} className="font-medium text-[var(--st-primary)] hover:underline">
                        {CONTACT_EMAIL}
                    </a>{' '}
                    or{' '}
                    <a href={`mailto:${CONTACT_EMAIL_ALT}`} className="font-medium text-[var(--st-primary)] hover:underline">
                        {CONTACT_EMAIL_ALT}
                    </a>{' '}
                    for support or account deletion requests.
                </p>
            </div>
        ),
    },
];

export default function Terms() {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const allSections = [...ID_SECTIONS, ...EN_SECTIONS];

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
                        Diperbarui / Updated: {LAST_UPDATED}
                    </span>
                </div>

                <div className="grid grid-cols-1 gap-10 lg:grid-cols-12">
                    <aside aria-label={t('legal.toc', activeLocale)} className="hidden lg:col-span-3 lg:block">
                        <div className="sticky top-24 space-y-2 border-l border-[var(--st-outline-variant)] pl-4">
                            <p className="text-[12px] font-medium text-[var(--st-on-surface-variant)]">{t('legal.toc', activeLocale)}</p>
                            <nav className="flex flex-col gap-1">
                                {allSections.map((section) => (
                                    <a
                                        key={section.id}
                                        href={`#${section.id}`}
                                        className="py-1 text-[13px] text-[var(--st-on-surface-variant)] transition-colors hover:text-[var(--st-on-surface)]"
                                    >
                                        {section.title}
                                    </a>
                                ))}
                            </nav>
                        </div>
                    </aside>

                    <article className="max-w-[740px] space-y-8 lg:col-span-9">
                        <header className="border-b border-[var(--st-outline-variant)] pb-6">
                            <h1 className="font-display text-[30px] font-semibold leading-tight tracking-[-0.02em] text-[var(--st-on-surface)] sm:text-[36px]">
                                {t('legal.terms', activeLocale)} — AI Accountant
                            </h1>
                            <p className="mt-3 text-[16px] leading-7 text-[var(--st-on-surface-variant)]">
                                Ketentuan penggunaan layanan <strong>AI Accountant (Zenerie)</strong> untuk pencatatan keuangan pribadi dan integrasi email baca-saja.
                            </p>
                        </header>

                        <div className="space-y-8">
                            {ID_SECTIONS.map((section) => (
                                <section key={section.id} id={section.id} className="scroll-mt-24 space-y-2">
                                    <h2 className="font-title text-[19px] font-semibold leading-7 text-[var(--st-on-surface)]">
                                        {section.title}
                                    </h2>
                                    <div className="text-[15px] leading-7 text-[var(--st-on-surface-variant)]">
                                        {section.content}
                                    </div>
                                </section>
                            ))}

                            <div className="border-t border-[var(--st-outline-variant)] pt-8">
                                {EN_SECTIONS.map((section) => (
                                    <section key={section.id} id={section.id} className="scroll-mt-24 space-y-3 rounded-[12px] border border-[var(--st-outline-variant)] bg-[var(--st-surface-low)] p-5 sm:p-6">
                                        <h2 className="font-title text-[19px] font-semibold leading-7 text-[var(--st-on-surface)]">
                                            {section.title}
                                        </h2>
                                        <div className="text-[14px] leading-6 text-[var(--st-on-surface-variant)]">
                                            {section.content}
                                        </div>
                                    </section>
                                ))}
                            </div>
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
