import { Head, Link, usePage } from '@inertiajs/react';
import PublicLayout from '@/Layouts/PublicLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

const CONTACT_EMAIL = 'zenerie.off@gmail.com';
const CONTACT_EMAIL_ALT = 'zentokun90@gmail.com';
const LAST_UPDATED = '30 Desember 2026 / December 30, 2026';

const ID_SECTIONS = [
    {
        id: 'data-diakses',
        title: '1. Data Google yang diakses',
        content: (
            <>
                AI Accountant (oleh <strong>Zenerie</strong>,{' '}
                <code className="rounded bg-[var(--st-surface-mid)] px-1.5 py-0.5 font-mono text-[13px] text-[var(--st-on-surface)]">
                    https://ai-accountant.zenerie.my.id
                </code>
                ) mengakses data berikut hanya setelah Anda memberikan persetujuan eksplisit melalui Google OAuth 2.0:
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>
                        <strong>Profil akun Google</strong> (
                        <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">openid</code>,{' '}
                        <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">email</code>,{' '}
                        <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">profile</code>
                        ): nama, alamat email, dan ID akun untuk autentikasi serta kepemilikan ruang kerja pribadi Anda.
                    </li>
                    <li>
                        <strong>Akses Gmail baca-saja</strong> (
                        <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">gmail.readonly</code>
                        ): subjek, pengirim, tanggal terima, dan isi email notifikasi transaksi keuangan (bank, e-wallet, fintech, kartu kredit, broker, marketplace, atau tagihan). Kami{' '}
                        <strong>tidak pernah</strong> mengirim, mengubah, memindahkan, atau menghapus email di kotak masuk Anda.
                    </li>
                </ul>
            </>
        ),
    },
    {
        id: 'penggunaan',
        title: '2. Cara kami menggunakan data',
        content: (
            <>
                Data Google hanya digunakan untuk menyediakan dan meningkatkan fitur pencatatan keuangan pribadi yang terlihat oleh Anda:
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>Mengekstrak, mengkategorikan, dan merekonsiliasi transaksi keuangan pribadi Anda.</li>
                    <li>Mendeteksi potensi duplikat, transfer internal, serta pola tagihan rutin.</li>
                    <li>Menampilkan dashboard arus kas, anggaran, kekayaan bersih, dan pembukuan double-entry milik Anda sendiri.</li>
                </ul>
                <p className="mt-2">
                    Kami <strong>tidak</strong> menggunakan data pengguna Google untuk iklan bertarget, profil pemasaran, penilaian kelayakan kredit (<em>credit-worthiness</em>), tujuan pinjaman, atau dijual ke broker data.
                </p>
            </>
        ),
    },
    {
        id: 'limited-use',
        title: '3. Kepatuhan Limited Use & Larangan Pelatihan AI/ML',
        content: (
            <>
                Penggunaan dan transfer informasi yang diterima AI Accountant dari Google API mematuhi{' '}
                <a
                    href="https://developers.google.com/terms/api-services-user-data-policy"
                    target="_blank"
                    rel="noopener noreferrer"
                    className="font-medium text-[var(--st-primary)] hover:underline"
                >
                    Google API Services User Data Policy
                </a>
                , termasuk persyaratan <strong>Limited Use</strong>. Secara tegas:
                <strong className="mt-2 block text-[var(--st-on-surface)]">
                    AI Accountant tidak menggunakan data dari Google Workspace API (termasuk Gmail) untuk mengembangkan, meningkatkan, atau melatih model kecerdasan buatan (AI) dan/atau machine learning (ML) umum maupun non-personal.
                </strong>
            </>
        ),
    },
    {
        id: 'pembagian',
        title: '4. Pembagian & transfer ke pihak ketiga',
        content: (
            <>
                Kami tidak menjual, menyewakan, atau mentransfer data pengguna Google kepada pihak ketiga untuk tujuan iklan atau komersial di luar layanan aplikasi. Pemrosesan teknis terbatas hanya dilakukan oleh penyedia infrastruktur berikut semata-mata untuk menjalankan fitur inti bagi Anda:
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>
                        <strong>Penyedia ekstraksi AI</strong> (Google Gemini API dan fallback OpenRouter): menerima potongan teks email transaksi yang telah melalui redaksi data sensitif hanya untuk mengubah teks transaksi menjadi data terstruktur milik Anda.
                    </li>
                    <li>
                        <strong>Penyedia hosting & database</strong>: menyimpan catatan keuangan Anda secara terisolasi dan terenkripsi untuk keperluan layanan aplikasi.
                    </li>
                </ul>
            </>
        ),
    },
    {
        id: 'keamanan',
        title: '5. Mekanisme perlindungan data',
        content: (
            <ul className="list-disc space-y-1 pl-5">
                <li>Seluruh lalu lintas antara browser Anda, server AI Accountant, dan Google API dilindungi enkripsi <strong>HTTPS / TLS</strong>.</li>
                <li>Token akses/refresh OAuth dan konten sensitif email disimpan <strong>terenkripsi (at-rest)</strong> di database server.</li>
                <li>Setiap data transaksi diisolasi ketat per akun pemilik (<em>owner-scoped authorization</em>).</li>
                <li>Aplikasi menerapkan redaksi pola sensitif (mis. OTP, token, nomor rekening penuh) sebelum pemrosesan ekstraksi AI.</li>
            </ul>
        ),
    },
    {
        id: 'retensi-penghapusan',
        title: '6. Retensi, penghapusan data, dan pencabutan akses',
        content: (
            <>
                <p>
                    Data akun dan catatan transaksi disimpan selama akun Anda aktif agar riwayat keuangan dan buku besar tetap utuh. Token OAuth segera dihapus ketika Anda memutus koneksi email.
                </p>
                <ul className="mt-2 list-disc space-y-1 pl-5">
                    <li>
                        <strong>Putuskan koneksi Gmail:</strong> buka halaman <strong className="font-semibold text-[var(--st-on-surface)]">Koneksi Email</strong> di dalam aplikasi lalu klik <em>Putuskan</em>.
                    </li>
                    <li>
                        <strong>Cabut izin dari Google:</strong> kunjungi{' '}
                        <a
                            href="https://myaccount.google.com/permissions"
                            target="_blank"
                            rel="noopener noreferrer"
                            className="font-medium text-[var(--st-primary)] hover:underline"
                        >
                            myaccount.google.com/permissions
                        </a>{' '}
                        dan hapus akses AI Accountant.
                    </li>
                    <li>
                        <strong>Penghapusan penuh akun & data:</strong> kirim permintaan dari email akun Google Anda ke{' '}
                        <a href={`mailto:${CONTACT_EMAIL}`} className="font-medium text-[var(--st-primary)] hover:underline">
                            {CONTACT_EMAIL}
                        </a>{' '}
                        (atau{' '}
                        <a href={`mailto:${CONTACT_EMAIL_ALT}`} className="font-medium text-[var(--st-primary)] hover:underline">
                            {CONTACT_EMAIL_ALT}
                        </a>
                        ). Seluruh data akun, riwayat email, dokumen, dan transaksi akan dihapus permanen (<em>cascade delete</em>) maksimal dalam 7 hari kerja.
                    </li>
                </ul>
            </>
        ),
    },
    {
        id: 'perubahan',
        title: '7. Perubahan kebijakan & kontak',
        content: (
            <>
                Jika ada perubahan pada cara kami mengakses, menggunakan, atau menyimpan data pengguna Google, kami akan memperbarui tanggal revisi di halaman ini dan menampilkan pemberitahuan di dalam aplikasi sebelum perubahan material berlaku. Pertanyaan privasi dapat dikirim ke{' '}
                <a href={`mailto:${CONTACT_EMAIL}`} className="font-medium text-[var(--st-primary)] hover:underline">
                    {CONTACT_EMAIL}
                </a>{' '}
                atau{' '}
                <a href={`mailto:${CONTACT_EMAIL_ALT}`} className="font-medium text-[var(--st-primary)] hover:underline">
                    {CONTACT_EMAIL_ALT}
                </a>{' '}
                (Pengembang: <strong>Zenerie / AI Accountant</strong>).
            </>
        ),
    },
];

const EN_SECTIONS = [
    {
        id: 'en-summary',
        title: 'English Summary (Google OAuth Verification)',
        content: (
            <div className="space-y-4">
                <p>
                    <strong>Application & Developer:</strong> AI Accountant, developed and operated by <strong>Zenerie</strong> at{' '}
                    <code className="rounded bg-[var(--st-surface-mid)] px-1.5 py-0.5 font-mono text-[12px]">
                        https://ai-accountant.zenerie.my.id
                    </code>
                    .
                </p>
                <p>
                    <strong>Google User Data Accessed:</strong> Basic Google profile (
                    <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">openid</code>,{' '}
                    <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">email</code>,{' '}
                    <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">profile</code>) for authentication, and read-only Gmail access (
                    <code className="rounded bg-[var(--st-surface-mid)] px-1 py-0.5 font-mono text-[12px]">gmail.readonly</code>) strictly to read financial transaction notifications (sender, subject, timestamp, and message body). We never send, modify, or delete emails.
                </p>
                <p>
                    <strong>How Data Is Used:</strong> Only to provide user-facing personal finance features—extracting transactions, categorizing income/expenses/transfers, detecting duplicates, and maintaining the user’s own double-entry ledger and reports. We do not use Google user data for advertising, data brokering, credit-worthiness, or lending.
                </p>
                <p>
                    <strong>Google API Limited Use & AI/ML Policy:</strong> AI Accountant’s use and transfer to any other app of information received from Google APIs will adhere to the{' '}
                    <a
                        href="https://developers.google.com/terms/api-services-user-data-policy"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-medium text-[var(--st-primary)] hover:underline"
                    >
                        Google API Services User Data Policy
                    </a>
                    , including the Limited Use requirements. <strong>Google Workspace APIs are NOT used to develop, improve, or train generalized or non-personalized AI and/or ML models.</strong>
                </p>
                <p>
                    <strong>Sharing & Disclosure:</strong> We do not sell Google user data or share it with third parties for advertising or unrelated purposes. Redacted financial email text may be processed via AI extraction APIs (Google Gemini API, with OpenRouter as a rate-limit fallback) strictly to structure the requesting user’s transactions.
                </p>
                <p>
                    <strong>Data Protection:</strong> All traffic uses HTTPS/TLS. OAuth tokens and sensitive email payloads are encrypted at rest in the database. Data is strictly isolated per authenticated owner, and sensitive credentials/patterns are redacted prior to AI extraction.
                </p>
                <p>
                    <strong>Retention & Deletion:</strong> Data is retained while the account remains active. Users can disconnect Gmail at any time inside the <em>Koneksi Email</em> page (which immediately deletes stored OAuth tokens), revoke access at{' '}
                    <a
                        href="https://myaccount.google.com/permissions"
                        target="_blank"
                        rel="noopener noreferrer"
                        className="font-medium text-[var(--st-primary)] hover:underline"
                    >
                        myaccount.google.com/permissions
                    </a>
                    , or request complete permanent deletion of their account and all synced data by emailing{' '}
                    <a href={`mailto:${CONTACT_EMAIL}`} className="font-medium text-[var(--st-primary)] hover:underline">
                        {CONTACT_EMAIL}
                    </a>{' '}
                    (or{' '}
                    <a href={`mailto:${CONTACT_EMAIL_ALT}`} className="font-medium text-[var(--st-primary)] hover:underline">
                        {CONTACT_EMAIL_ALT}
                    </a>
                    ) — processed within 7 business days.
                </p>
                <p>
                    <strong>Policy Updates:</strong> Material changes to how we handle Google user data will be reflected on this page with an updated revision date and notified inside the application.
                </p>
            </div>
        ),
    },
];

export default function Privacy() {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const allSections = [...ID_SECTIONS, ...EN_SECTIONS];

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
                                {t('legal.privacy', activeLocale)} — AI Accountant
                            </h1>
                            <p className="mt-3 text-[16px] leading-7 text-[var(--st-on-surface-variant)]">
                                Kebijakan ini menjelaskan bagaimana <strong>AI Accountant (Zenerie)</strong> mengakses, menggunakan, melindungi, menyimpan, dan menghapus data akun Google Anda.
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
