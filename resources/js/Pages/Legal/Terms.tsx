import { Head, Link } from '@inertiajs/react';
import AuthLayout from '@/Layouts/AuthLayout';

export default function Terms() {
    return (
        <AuthLayout eyebrow="Ketentuan Layanan">
            <Head title="Ketentuan Layanan" />

            <article className="space-y-4 text-body-md">
                <header>
                    <h1 className="font-headline text-headline-lg tracking-tight">
                        Ketentuan Layanan
                    </h1>
                    <p className="mt-1 text-body-sm ui-muted">Terakhir diperbarui: 25 Desember 2026</p>
                </header>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Tujuan penggunaan</h2>
                    <p className="ui-muted">
                        AI Accountant membantu mencatat, mengelompokkan, dan merekap transaksi keuangan pribadi berdasarkan input manual, mutasi file, dan email notifikasi finansial yang Anda hubungkan.
                    </p>
                </section>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Akurasi catatan</h2>
                    <p className="ui-muted">
                        Hasil ekstraksi otomatis dan bantuan AI dapat memerlukan peninjauan ulang. Anda bertanggung jawab memverifikasi angka transaksi, saldo rekening, dan laporan keuangan sebelum digunakan untuk keputusan finansial atau pelaporan pajak.
                    </p>
                </section>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Ketersediaan &amp; keamanan akun</h2>
                    <p className="ui-muted">
                        Jaga keamanan akun Google Anda karena login aplikasi menggunakan Google OAuth. Layanan disediakan sebagaimana adanya tanpa jaminan ketersediaan tanpa gangguan.
                    </p>
                </section>

                <p className="st-border border-t pt-4">
                    <Link href="/login" className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4">
                        Kembali ke halaman masuk
                    </Link>
                </p>
            </article>
        </AuthLayout>
    );
}
