import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';

export default function Register({ googleRedirectUri = '' }: { googleRedirectUri?: string }) {
    const [showPassword, setShowPassword] = useState(false);

    const form = useForm({
        name: '',
        email: '',
        password: '',
        password_confirmation: '',
    });

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post('/register', {
            onFinish: () => form.reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout eyebrow="Pengaturan Awal">
            <Head title="Buat Akun Pemilik" />

            <header>
                <p className="text-xs font-semibold uppercase tracking-wider text-teal-800 dark:text-teal-300">
                    Instalasi Awal
                </p>
                <h1 className="mt-1.5 text-2xl font-semibold tracking-tight text-stone-900 dark:text-zinc-50">
                    Buat akun pemilik
                </h1>
                <p className="mt-2 text-sm leading-6 ui-muted">
                    Membuat satu akun pemilik untuk instalasi ini. Pendaftaran ditutup otomatis setelah selesai.
                </p>
            </header>

            <form onSubmit={handleSubmit} className="mt-7 space-y-4" noValidate>
                <div>
                    <label htmlFor="name" className="ui-label">
                        Nama lengkap
                    </label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        autoComplete="name"
                        required
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="Nama Anda"
                        aria-invalid={Boolean(form.errors.name)}
                        className="ui-input mt-1.5"
                    />
                    {form.errors.name && (
                        <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                            {form.errors.name}
                        </p>
                    )}
                </div>

                <div>
                    <label htmlFor="email" className="ui-label">
                        Alamat email
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        placeholder="pemilik@domain.com"
                        aria-invalid={Boolean(form.errors.email)}
                        className="ui-input mt-1.5"
                    />
                    {form.errors.email && (
                        <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                            {form.errors.email}
                        </p>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                            autoComplete="new-password"
                            required
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            aria-invalid={Boolean(form.errors.password)}
                            aria-describedby="password-hint"
                            className="ui-input mt-1"
                        />
                    </div>

                    <div className="flex flex-col justify-end">
                        <label htmlFor="password_confirmation" className="ui-label mb-1 min-h-11 flex items-center">
                            Konfirmasi kata sandi
                        </label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type={showPassword ? 'text' : 'password'}
                            autoComplete="new-password"
                            required
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                            className="ui-input"
                        />
                    </div>
                </div>

                <p id="password-hint" className="text-xs ui-muted">
                    Minimal 8 karakter dengan kombinasi huruf dan angka.
                </p>
                {form.errors.password && (
                    <p role="alert" className="text-sm font-medium text-red-800 dark:text-red-300">
                        {form.errors.password}
                    </p>
                )}

                <button
                    type="submit"
                    disabled={form.processing}
                    className="ui-btn-primary w-full"
                >
                    {form.processing ? 'Membuat akun...' : 'Buat akun pemilik'}
                </button>
            </form>

            <GoogleAuthButton label="Daftar dengan Google" redirectUri={googleRedirectUri} />

            <div className="mt-6 border-t border-stone-200 pt-4 dark:border-zinc-800">
                <Link
                    href="/login"
                    className="inline-flex min-h-11 items-center text-sm font-medium text-stone-700 underline underline-offset-4 hover:text-stone-950 dark:text-zinc-300 dark:hover:text-zinc-50"
                >
                    Kembali ke halaman masuk
                </Link>
            </div>
        </AuthLayout>
    );
}
