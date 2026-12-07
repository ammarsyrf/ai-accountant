import { Head, Link, useForm } from '@inertiajs/react';

export interface LoginPageProps {
    canRegister: boolean;
}

export default function Login({ canRegister }: LoginPageProps) {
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
        <div className="min-h-screen bg-stone-50 text-stone-900 flex flex-col justify-center px-4 py-10">
            <Head title="Sign in" />

            <main className="mx-auto w-full max-w-md rounded-lg border border-stone-300 bg-white p-6 sm:p-8">
                <header>
                    <p className="text-sm font-semibold text-teal-800">AI Accountant</p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight text-stone-900">
                        Sign in to your ledger
                    </h1>
                    <p className="mt-2 text-sm text-stone-600">
                        Personal single-owner workspace. Sessions are encrypted on the server.
                    </p>
                </header>

                <form onSubmit={handleSubmit} className="mt-6 space-y-5" noValidate>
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
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-500"
                        />
                        {form.errors.email && (
                            <p id="email-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                                {form.errors.email}
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="password" className="block text-sm font-medium text-stone-900">
                            Password
                        </label>
                        <input
                            id="password"
                            name="password"
                            type="password"
                            autoComplete="current-password"
                            required
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            aria-invalid={Boolean(form.errors.password)}
                            aria-describedby={form.errors.password ? 'password-error' : undefined}
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                        />
                        {form.errors.password && (
                            <p id="password-error" role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                                {form.errors.password}
                            </p>
                        )}
                    </div>

                    <label className="inline-flex min-h-11 items-center gap-2.5 text-sm text-stone-800">
                        <input
                            type="checkbox"
                            name="remember"
                            checked={form.data.remember}
                            onChange={(e) => form.setData('remember', e.target.checked)}
                            className="h-4 w-4 rounded border-stone-500 text-teal-800"
                        />
                        Keep me signed in on this device
                    </label>

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-teal-800 bg-teal-800 px-4 text-sm font-semibold text-white hover:bg-teal-900 active:bg-teal-950 disabled:opacity-60"
                    >
                        {form.processing ? 'Signing in...' : 'Sign in'}
                    </button>
                </form>

                {canRegister && (
                    <div className="mt-6 border-t border-stone-200 pt-5">
                        <p className="text-sm text-stone-700">No owner account exists in this local database yet.</p>
                        <Link
                            href="/register"
                            className="mt-2 inline-flex min-h-11 items-center text-sm font-semibold text-teal-800 underline underline-offset-4 hover:text-teal-950"
                        >
                            Initialize owner account
                        </Link>
                    </div>
                )}
            </main>
        </div>
    );
}
