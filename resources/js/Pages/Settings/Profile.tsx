import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { useHideAmounts } from '@/lib/privacy';
import type { AuditLogItem, AuthUser } from '@/types/identity';

export interface ProfilePageProps {
    user: AuthUser;
    auditLogs: AuditLogItem[];
    timezones: string[];
    emailAccounts: Array<{ provider: string; email: string | null; status: string; last_synced_at: string | null }>;
}

export default function Profile({ user, auditLogs, timezones, emailAccounts = [] }: ProfilePageProps) {
    const [hideAmounts, toggleHideAmounts] = useHideAmounts();
    const profileForm = useForm({
        name: user.name,
        email: user.email,
        timezone: user.timezone,
    });

    const passwordForm = useForm({
        current_password: '',
        password: '',
        password_confirmation: '',
    });

    const handleProfileSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        profileForm.patch('/settings/profile', { preserveScroll: true });
    };

    const handlePasswordSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        passwordForm.put('/settings/password', {
            preserveScroll: true,
            onSuccess: () => passwordForm.reset(),
            onError: () => passwordForm.reset('current_password', 'password', 'password_confirmation'),
        });
    };

    return (
        <AppLayout>
            <Head title="Profile & Security" />

            <div className="mx-auto w-full max-w-2xl">
            <header className="overflow-hidden rounded-2xl border border-sky-900/70 bg-gradient-to-br from-sky-950 to-[#102039] p-6 sm:p-8">
                <p className="text-xs font-semibold uppercase tracking-widest text-sky-300">Your account</p>
                <h1 className="mt-3 text-2xl font-semibold tracking-tight text-white">Hi, {user.name}</h1>
                <p className="mt-1 break-all text-sm text-slate-300">{user.email}</p>
            </header>

            <section aria-labelledby="email-heading" className="mt-7">
                <div className="flex items-center justify-between"><h2 id="email-heading" className="text-sm font-semibold text-white">Connected email</h2><Link href="/integrations" className="text-xs font-medium text-sky-400 hover:underline">Manage connections</Link></div>
                <div className="mt-3 overflow-hidden rounded-xl border border-blue-950 bg-[#0f172a]">
                    {emailAccounts.length === 0 ? <p className="px-4 py-4 text-sm text-slate-400">No email connected yet.</p> : emailAccounts.map((account, index) => <Link key={`${account.provider}-${account.email}-${index}`} href="/integrations" className="flex min-h-16 items-center justify-between gap-3 border-b border-blue-950 px-4 py-3 last:border-0 hover:bg-slate-800/50"><span className="flex min-w-0 items-center gap-3"><span aria-hidden="true" className="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-sky-400/10 text-sky-300">✉</span><span className="min-w-0"><span className="block truncate text-sm font-medium text-white">{account.email ?? account.provider}</span><span className="block text-xs text-slate-400">{account.provider === 'gmail' ? 'Gmail' : account.provider} · {account.status === 'active' ? 'Connected' : account.status === 'reauth_required' ? 'Sign in again' : account.status}</span></span></span><span className="text-slate-400" aria-hidden="true">›</span></Link>)}
                    <Link href="/integrations" className="flex min-h-12 items-center gap-3 border-t border-blue-950 px-4 text-sm font-medium text-sky-300 hover:bg-slate-800/50"><span aria-hidden="true" className="text-xl">+</span> Connect another email</Link>
                </div>
                <p className="mt-2 text-xs leading-5 text-slate-400">Email connections use read-only access. Manage or disconnect them at any time.</p>
            </section>

            <section aria-labelledby="preferences-heading" className="mt-7">
                <h2 id="preferences-heading" className="text-sm font-semibold text-white">Preferences</h2>
                <div className="mt-3 overflow-hidden rounded-xl border border-blue-950 bg-[#0f172a]">
                    <Link href="/transactions" className="flex min-h-12 items-center justify-between border-b border-blue-950 px-4 text-sm text-slate-200 hover:bg-slate-800/50"><span>Financial accounts</span><span aria-hidden="true" className="text-slate-400">›</span></Link>
                    <button type="button" onClick={toggleHideAmounts} role="switch" aria-checked={hideAmounts} className="flex min-h-12 w-full items-center justify-between px-4 text-left text-sm text-slate-200 hover:bg-slate-800/50"><span>Hide amounts <span className="ml-2 text-xs text-slate-400">On this browser</span></span><span aria-hidden="true" className={`relative h-6 w-11 rounded-full transition ${hideAmounts ? 'bg-sky-400' : 'bg-slate-600'}`}><span className={`absolute top-1 h-4 w-4 rounded-full bg-white transition ${hideAmounts ? 'left-6' : 'left-1'}`} /></span></button>
                </div>
            </section>

            <div className="mt-8 grid grid-cols-1 gap-6">
                <section aria-labelledby="profile-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="profile-heading" className="text-base font-semibold text-white">
                        Owner profile
                    </h2>

                    <form onSubmit={handleProfileSubmit} className="mt-5 space-y-4" noValidate>
                        <div>
                            <label htmlFor="profile-name" className="block text-sm font-medium text-white">
                                Full name
                            </label>
                            <input
                                id="profile-name"
                                name="name"
                                type="text"
                                required
                                value={profileForm.data.name}
                                onChange={(e) => profileForm.setData('name', e.target.value)}
                                aria-invalid={Boolean(profileForm.errors.name)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {profileForm.errors.name && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-300">
                                    {profileForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="profile-email" className="block text-sm font-medium text-white">
                                Email address
                            </label>
                            <input
                                id="profile-email"
                                name="email"
                                type="email"
                                required
                                value={profileForm.data.email}
                                onChange={(e) => profileForm.setData('email', e.target.value)}
                                aria-invalid={Boolean(profileForm.errors.email)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {profileForm.errors.email && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-300">
                                    {profileForm.errors.email}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="profile-timezone" className="block text-sm font-medium text-white">
                                Display timezone
                            </label>
                            <select
                                id="profile-timezone"
                                name="timezone"
                                value={profileForm.data.timezone}
                                onChange={(e) => profileForm.setData('timezone', e.target.value)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            >
                                {timezones.map((tz) => (
                                    <option key={tz} value={tz}>
                                        {tz}
                                    </option>
                                ))}
                            </select>
                            {profileForm.errors.timezone && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-300">
                                    {profileForm.errors.timezone}
                                </p>
                            )}
                        </div>

                        <button
                            type="submit"
                            disabled={profileForm.processing}
                            className="inline-flex min-h-11 items-center justify-center rounded-md border border-blue-900 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-900 active:bg-blue-950 disabled:opacity-60"
                        >
                            {profileForm.processing ? 'Saving profile...' : 'Save profile'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="password-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="password-heading" className="text-base font-semibold text-white">
                        Update password
                    </h2>

                    <form onSubmit={handlePasswordSubmit} className="mt-5 space-y-4" noValidate>
                        <div>
                            <label htmlFor="current-password" className="block text-sm font-medium text-white">
                                Current password
                            </label>
                            <input
                                id="current-password"
                                name="current_password"
                                type="password"
                                autoComplete="current-password"
                                required
                                value={passwordForm.data.current_password}
                                onChange={(e) => passwordForm.setData('current_password', e.target.value)}
                                aria-invalid={Boolean(passwordForm.errors.current_password)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {passwordForm.errors.current_password && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-300">
                                    {passwordForm.errors.current_password}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="new-password" className="block text-sm font-medium text-white">
                                New password
                            </label>
                            <input
                                id="new-password"
                                name="password"
                                type="password"
                                autoComplete="new-password"
                                required
                                value={passwordForm.data.password}
                                onChange={(e) => passwordForm.setData('password', e.target.value)}
                                aria-invalid={Boolean(passwordForm.errors.password)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {passwordForm.errors.password && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-300">
                                    {passwordForm.errors.password}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="confirm-password" className="block text-sm font-medium text-white">
                                Confirm new password
                            </label>
                            <input
                                id="confirm-password"
                                name="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                required
                                value={passwordForm.data.password_confirmation}
                                onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                className="mt-1.5 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                        </div>

                        <button
                            type="submit"
                            disabled={passwordForm.processing}
                            className="inline-flex min-h-11 items-center justify-center rounded-md border border-stone-800 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-800 active:bg-stone-950 disabled:opacity-60"
                        >
                            {passwordForm.processing ? 'Updating password...' : 'Update password'}
                        </button>
                    </form>
                </section>
            </div>

            <section aria-labelledby="security-log-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="border-b border-blue-950 px-5 py-3.5">
                    <h2 id="security-log-heading" className="text-sm font-semibold text-white">
                        Security audit log (latest 15 events)
                    </h2>
                </div>

                {auditLogs.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-slate-400">
                        No audit entries recorded yet. Save your profile or sign in again to verify audit logging.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-blue-950 bg-[#090d16] text-xs font-semibold text-slate-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Action</th>
                                    <th scope="col" className="px-5 py-3">IP address</th>
                                    <th scope="col" className="px-5 py-3">Correlation ID</th>
                                    <th scope="col" className="px-5 py-3">Timestamp (UTC)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-blue-950">
                                {auditLogs.map((log) => (
                                    <tr key={log.id}>
                                        <td className="px-5 py-3 font-medium text-white">{log.action}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{log.ip_address ?? 'n/a'}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{log.correlation_id ?? 'n/a'}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{log.created_at ?? 'n/a'}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
            </div>
        </AppLayout>
    );
}
