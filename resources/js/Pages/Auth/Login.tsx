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
            <Head title="Sign in" />

            <header>
                <p className="text-xs font-semibold uppercase tracking-wider text-blue-900">
                    Owner Access
                </p>
                <h1 className="mt-1.5 text-2xl font-semibold tracking-tight text-stone-900">
                    Sign in to your ledger
                </h1>
                <p className="mt-2 text-sm leading-6 text-stone-600">
                    Personal single-owner workspace. Sessions are encrypted on the server.
                </p>
            </header>

            <form onSubmit={handleSubmit} className="mt-7 space-y-5" noValidate>
                <div>
                    <label htmlFor="email" className="block text-sm font-medium text-stone-900">
                        Email address
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="username"
                        required
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        placeholder="owner@domain.com"
                        aria-invalid={Boolean(form.errors.email)}
                        aria-describedby={form.errors.email ? 'email-error' : undefined}
                        className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                    />
                    {form.errors.email && (
                        <p id="email-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                            {form.errors.email}
                        </p>
                    )}
                </div>

                <div>
                    <div className="flex items-center justify-between">
                        <label htmlFor="password" className="block text-sm font-medium text-stone-900">
                            Password
                        </label>
                        <button
                            type="button"
                            onClick={() => setShowPassword((prev) => !prev)}
                            className="text-xs font-medium text-blue-900 hover:text-blue-950"
                        >
                            {showPassword ? 'Hide' : 'Show'}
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
                        placeholder="Enter your password"
                        aria-invalid={Boolean(form.errors.password)}
                        aria-describedby={form.errors.password ? 'password-error' : undefined}
                        className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                    />
                    {form.errors.password && (
                        <p id="password-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                            {form.errors.password}
                        </p>
                    )}
                </div>

                <label className="inline-flex min-h-11 items-center gap-2.5 text-sm text-stone-700 select-none cursor-pointer">
                    <input
                        type="checkbox"
                        name="remember"
                        checked={form.data.remember}
                        onChange={(e) => form.setData('remember', e.target.checked)}
                        className="h-4 w-4 rounded border-stone-400 text-blue-900 focus:ring-blue-900/30"
                    />
                    Keep me signed in on this device
                </label>

                <button
                    type="submit"
                    disabled={form.processing}
                    className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-blue-950 px-4 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-900 active:bg-slate-950 disabled:opacity-60"
                >
                    {form.processing ? 'Signing in...' : 'Sign in'}
                </button>
            </form>

            <GoogleAuthButton label="Continue with Google" redirectUri={googleRedirectUri} />

            {demoAccounts.length > 0 && (
                <div className="mt-6 rounded-lg border border-blue-200 bg-blue-50/70 px-4 py-3.5">
                    <p className="text-xs font-semibold uppercase tracking-wider text-blue-900">
                        Quick demo account (local)
                    </p>
                    <div className="mt-2.5 grid grid-cols-3 gap-2">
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
                                className="inline-flex min-h-9 items-center justify-center rounded-lg border border-blue-900 bg-white px-2.5 text-xs font-semibold text-blue-950 shadow-xs transition hover:bg-blue-950 hover:text-white disabled:opacity-60"
                            >
                                {acc.label}
                            </button>
                        ))}
                    </div>
                </div>
            )}

            {canRegister && (
                <div className="mt-7 rounded-lg border border-stone-200 bg-stone-50 px-4 py-3.5">
                    <p className="text-sm text-stone-700">
                        Don&apos;t have an account yet? Create a new account or sign up with Google.
                    </p>
                    <Link
                        href="/register"
                        className="mt-1.5 inline-flex min-h-10 items-center text-sm font-semibold text-blue-900 underline underline-offset-4 hover:text-blue-950"
                    >
                        Initialize owner account
                    </Link>
                </div>
            )}
        </AuthLayout>
    );
}
