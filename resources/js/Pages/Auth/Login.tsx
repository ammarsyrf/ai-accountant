import { Head, Link } from '@inertiajs/react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';

export interface LoginPageProps {
    canRegister: boolean;
    googleRedirectUri?: string;
}

export default function Login({ canRegister, googleRedirectUri = '' }: LoginPageProps) {
    return (
        <AuthLayout>
            <Head title="Masuk" />

            <header>
                <h1 className="font-headline text-headline-lg tracking-tight">
                    Masuk ke buku besar Anda
                </h1>
                <p className="mt-2 text-body-md ui-muted">
                    Gunakan akun Google untuk masuk dan menghubungkan email transaksi Gmail Anda.
                </p>
            </header>

            <GoogleAuthButton label="Lanjutkan dengan Google" redirectUri={googleRedirectUri} showDivider={false} />

            {canRegister && (
                <p className="st-border mt-6 border-t pt-5 text-center text-body-md ui-muted">
                    Baru pertama kali?{' '}
                    <Link
                        href="/register"
                        className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                    >
                        Daftar dengan Google
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}
