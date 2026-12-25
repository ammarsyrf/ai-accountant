import { Head, Link } from '@inertiajs/react';
import AuthLayout from '@/Layouts/AuthLayout';

export default function Privacy() {
    return (
        <AuthLayout eyebrow="Kebijakan Privasi">
            <Head title="Kebijakan Privasi" />

            <article className="space-y-4 text-body-md">
                <header>
                    <h1 className="font-headline text-headline-lg tracking-tight">
                        Kebijakan Privasi
                    </h1>
                    <p className="mt-1 text-body-sm ui-muted">Terakhir diperbarui: 25 Desember 2026</p>
                </header>

                <p className="ui-muted">
                    AI Accountant adalah aplikasi pencatatan keuangan pribadi yang diakses menggunakan akun Google Anda.
                </p>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Data yang diakses</h2>
                    <p className="ui-muted">
                        Kami membaca nama, alamat email profil Google, dan email notifikasi transaksi dari pengirim bank atau e-wallet terdaftar menggunakan izin baca-saja (<code>gmail.readonly</code>). Kami tidak mengirim, menghapus, atau mengubah isi kotak masuk Anda.
                    </p>
                </section>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Penyimpanan &amp; penggunaan data</h2>
                    <p className="ui-muted">
                        Token OAuth dan konten sensitif email disimpan terenkripsi di database aplikasi. Data hanya dipakai untuk mengekstrak, mengkategorikan, dan menampilkan ringkasan transaksi keuangan milik Anda sendiri. Kami tidak menjual atau membagikan data Google kepada pihak ketiga untuk iklan.
                    </p>
                </section>

                <section className="space-y-1.5">
                    <h2 className="text-title-md font-title">Pencabutan akses</h2>
                    <p className="ui-muted">
                        Anda dapat memutuskan koneksi Gmail kapan saja melalui halaman <strong>Koneksi Email</strong> di dalam aplikasi, atau mencabut izin dari pengaturan akun Google Anda.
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
