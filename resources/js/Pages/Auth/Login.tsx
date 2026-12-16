import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';

export interface LoginPageProps {
    canRegister: boolean;
    demoAccounts?: Array<{
        label: string;
        email: string;
        password: string;
    }>;
    googleRedirectUri?: string;
}

export default function Login({ canRegister, demoAccounts = [], googleRedirectUri = '' }: LoginPageProps) {
    const [showPassword, setShowPassword] = useState(false);

    const form = useForm({
        email: '',
        password: '',
        remember: false,
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/login', {
            onFinish: () => form.reset('password'),
        });
    };

    return (
        <AuthLayout>
            <Head title="Masuk" />

            <header>
                <p className="text-xs font-semibold uppercase tracking-wider text-teal-800 dark:text-teal-300">
                    Akses Pemilik
                </p>
                <h1 className="mt-1.5 text-2xl font-semibold tracking-tight text-stone-900 dark:text-zinc-50">
                    Masuk ke buku besar Anda
                </h1>
                <p className="mt-2 text-sm leading-6 ui-muted">
                    Ruang kerja pribadi pemilik tunggal. Sesi dienkripsi di server.
                </p>
            </header>

            <form onSubmit={handleSubmit} className="mt-7 space-y-5" noValidate>
                <div>
                    <label htmlFor="email" className="ui-label">
                        Alamat email
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="username"
                        required
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        placeholder="pemilik@domain.com"
                        aria-invalid={Boolean(form.errors.email)}
                        aria-describedby={form.errors.email ? 'email-error' : undefined}
                        className="ui-input mt-1.5"
                    />
                    {form.errors.email && (
                        <p id="email-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                            {form.errors.email}
                        </p>
                    )}
                </div>

                <div>
                    <div className="flex items-center justify-between">
                        <label htmlFor="password" className="ui-label">
                            Kata sandi
                        </label>
                        <button
                            type="button"
                            onClick={() => setShowPassword((prev) => !prev)}
                            className="inline-flex min-h-11 items-center px-2 text-xs font-semibold text-teal-800 hover:underline dark:text-teal-300"
                        >
                            {showPassword ? 'Sembunyikan' : 'Tampilkan'}
                        </button>
                    </div>
                    <input
                        id="password"
                        name="password"
                        type={showPassword ? 'text' : 'password'}
                        autoComplete="current-password"
                        required
                        value={form.data.password}
                        onChange={(e) => form.setData('password', e.target.value)}
                        placeholder="Masukkan kata sandi"
                        aria-invalid={Boolean(form.errors.password)}
                        aria-describedby={form.errors.password ? 'password-error' : undefined}
                        className="ui-input mt-1"
                    />
                    {form.errors.password && (
                        <p id="password-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                            {form.errors.password}
                        </p>
                    )}
                </div>

                <label className="inline-flex min-h-11 items-center gap-2.5 text-sm text-stone-700 select-none dark:text-zinc-300">
                    <input
                        type="checkbox"
                        name="remember"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                        className="h-4 w-4 rounded border-stone-500 accent-teal-800 dark:accent-teal-400"
                    />
                    Tetap masuk di perangkat ini
                </label>

                <button
                    type="submit"
                    disabled={form.processing}
                    className="ui-btn-primary w-full"
                >
                    {form.processing ? 'Memproses...' : 'Masuk'}
                </button>
            </form>

            <GoogleAuthButton label="Lanjutkan dengan Google" redirectUri={googleRedirectUri} />

            {demoAccounts.length > 0 && (
                <div className="mt-6 rounded-lg border border-teal-700/40 bg-teal-50/70 px-4 py-3.5 dark:border-teal-400/40 dark:bg-teal-950/40">
                    <p className="text-xs font-semibold uppercase tracking-wider text-teal-900 dark:text-teal-200">
                        Akun demo lokal
                    </p>
                    <div className="mt-2.5 grid grid-cols-1 gap-2 sm:grid-cols-3">
                        {demoAccounts.map((acc) => (
                            <button
                                key={acc.email}
                                type="button"
                                disabled={form.processing}
                                onClick={() =>
                                    router.post('/login', {
                                        email: acc.email,
                                        password: acc.password,
                                        remember: true,
                                    })
                                }
                                className="ui-btn-secondary text-xs"
                            >
                                {acc.label}
                            </button>
                        ))}
                    </div>
                </div>
            )}

            {canRegister && (
                <div className="mt-7 ui-card-subtle px-4 py-3.5">
                    <p className="text-sm text-stone-700 dark:text-zinc-300">
                        Belum memiliki akun? Inisialisasi akun pemilik baru atau daftar melalui Google.
                    </p>
                    <Link
                        href="/register"
                        className="mt-1 inline-flex min-h-11 items-center text-sm font-semibold text-teal-800 underline underline-offset-4 hover:text-teal-950 dark:text-teal-300 dark:hover:text-teal-200"
                    >
                        Buat akun pemilik
                    </Link>
                </div>
            )}
        </AuthLayout>
    );
}
