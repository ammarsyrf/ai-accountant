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
        <AuthLayout eyebrow="First-Time Setup">
            <Head title="Initialize Owner Account" />

            <header>
                <p className="text-xs font-semibold uppercase tracking-wider text-blue-900">
                    Initial Installation
                </p>
                <h1 className="mt-1.5 text-2xl font-semibold tracking-tight text-stone-900">
                    Initialize owner account
                </h1>
                <p className="mt-2 text-sm leading-6 text-stone-600">
                    Creates the single personal owner account for this installation. Registration closes automatically afterward.
                </p>
            </header>

            <form onSubmit={handleSubmit} className="mt-7 space-y-4" noValidate>
                <div>
                    <label htmlFor="name" className="block text-sm font-medium text-stone-900">
                        Full name
                    </label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        autoComplete="name"
                        required
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        placeholder="Your name"
                        aria-invalid={Boolean(form.errors.name)}
                        className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                    />
                    {form.errors.name && (
                        <p role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                            {form.errors.name}
                        </p>
                    )}
                </div>

                <div>
                    <label htmlFor="email" className="block text-sm font-medium text-stone-900">
                        Email address
                    </label>
                    <input
                        id="email"
                        name="email"
                        type="email"
                        autoComplete="email"
                        required
                        value={form.data.email}
                        onChange={(e) => form.setData('email', e.target.value)}
                        placeholder="owner@domain.com"
                        aria-invalid={Boolean(form.errors.email)}
                        className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 placeholder:text-stone-400 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                    />
                    {form.errors.email && (
                        <p role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                            {form.errors.email}
                        </p>
                    )}
                </div>

                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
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
                            autoComplete="new-password"
                            required
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            aria-invalid={Boolean(form.errors.password)}
                            aria-describedby="password-hint"
                            className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                        />
                    </div>

                    <div>
                        <label htmlFor="password_confirmation" className="block text-sm font-medium text-stone-900">
                            Confirm password
                        </label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type={showPassword ? 'text' : 'password'}
                            autoComplete="new-password"
                            required
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                            className="mt-1.5 block min-h-11 w-full rounded-lg border border-stone-300 bg-white px-3.5 text-sm text-stone-900 transition focus:border-sky-500 focus:outline-none focus:ring-2 focus:ring-sky-400/30"
                        />
                    </div>
                </div>

                <p id="password-hint" className="text-xs text-stone-600">
                    Minimum 8 characters with letters and numbers.
                </p>
                {form.errors.password && (
                    <p role="alert" className="text-sm font-medium text-red-800">
                        {form.errors.password}
                    </p>
                )}

                <button
                    type="submit"
                    disabled={form.processing}
                    className="inline-flex min-h-11 w-full items-center justify-center rounded-lg bg-blue-950 px-4 text-sm font-semibold text-white shadow-xs transition hover:bg-blue-900 active:bg-slate-950 disabled:opacity-60"
                >
                    {form.processing ? 'Creating owner account...' : 'Create owner account'}
                </button>
            </form>

            <GoogleAuthButton label="Sign up with Google" redirectUri={googleRedirectUri} />

            <div className="mt-6 border-t border-stone-200 pt-5">
                <Link
                    href="/login"
                    className="inline-flex min-h-10 items-center text-sm font-medium text-stone-700 underline underline-offset-4 hover:text-stone-950"
                >
                    Back to sign in
                </Link>
            </div>
        </AuthLayout>
    );
}
