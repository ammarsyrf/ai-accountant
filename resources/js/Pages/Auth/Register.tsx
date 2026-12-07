import { Head, Link, useForm } from '@inertiajs/react';

export default function Register() {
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
        <div className="min-h-screen bg-stone-50 text-stone-900 flex flex-col justify-center px-4 py-10">
            <Head title="Initialize Owner Account" />

            <main className="mx-auto w-full max-w-md rounded-lg border border-stone-300 bg-white p-6 sm:p-8">
                <header>
                    <p className="text-sm font-semibold text-teal-800">AI Accountant</p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight text-stone-900">
                        Initialize owner account
                    </h1>
                    <p className="mt-2 text-sm text-stone-600">
                        Creates the single personal owner account for this installation. Registration closes automatically afterward.
                    </p>
                </header>

                <form onSubmit={handleSubmit} className="mt-6 space-y-5" noValidate>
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
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-500"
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
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900 placeholder:text-stone-500"
                        />
                        {form.errors.email && (
                            <p role="alert" className="mt-1.5 text-sm font-medium text-red-800">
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
                            autoComplete="new-password"
                            required
                            value={form.data.password}
                            onChange={(e) => form.setData('password', e.target.value)}
                            aria-invalid={Boolean(form.errors.password)}
                            aria-describedby="password-hint"
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                        />
                        <p id="password-hint" className="mt-1 text-xs text-stone-600">
                            Minimum 8 characters with letters and numbers.
                        </p>
                        {form.errors.password && (
                            <p role="alert" className="mt-1.5 text-sm font-medium text-red-800">
                                {form.errors.password}
                            </p>
                        )}
                    </div>

                    <div>
                        <label htmlFor="password_confirmation" className="block text-sm font-medium text-stone-900">
                            Confirm password
                        </label>
                        <input
                            id="password_confirmation"
                            name="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            required
                            value={form.data.password_confirmation}
                            onChange={(e) => form.setData('password_confirmation', e.target.value)}
                            className="mt-1.5 block min-h-11 w-full rounded-md border border-stone-500 bg-white px-3 text-sm text-stone-900"
                        />
                    </div>

                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-teal-800 bg-teal-800 px-4 text-sm font-semibold text-white hover:bg-teal-900 active:bg-teal-950 disabled:opacity-60"
                    >
                        {form.processing ? 'Creating owner account...' : 'Create owner account'}
                    </button>
                </form>

                <div className="mt-6 border-t border-stone-200 pt-5">
                    <Link
                        href="/login"
                        className="inline-flex min-h-11 items-center text-sm font-medium text-stone-700 underline underline-offset-4 hover:text-stone-950"
                    >
                        Back to sign in
                    </Link>
                </div>
            </main>
        </div>
    );
}
