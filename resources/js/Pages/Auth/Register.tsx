import { Head, Link } from '@inertiajs/react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';

export default function Register({ googleRedirectUri = '' }: { googleRedirectUri?: string }) {
    return (
        <AuthLayout eyebrow="Pengaturan Awal">
            <Head title="Buat Akun Pemilik" />

            <header>
                <h1 className="font-headline text-headline-lg tracking-tight">
                    Buat akun pemilik
                </h1>
                <p className="mt-2 text-body-md ui-muted">
                    Daftarkan akun Google Anda sebagai pemilik tunggal agar Gmail transaksi dapat dibaca otomatis.
                </p>
            </header>

            <GoogleAuthButton label="Daftar dengan Google" redirectUri={googleRedirectUri} showDivider={false} />

            <p className="st-border mt-6 border-t pt-5 text-center text-body-md ui-muted">
                Sudah punya akun?{' '}
                <Link
                    href="/login"
                    className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                >
                    Kembali ke halaman masuk
                </Link>
            </p>
        </AuthLayout>
    );
}
