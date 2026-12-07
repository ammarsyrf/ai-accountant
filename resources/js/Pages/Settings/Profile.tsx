import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { AuditLogItem, AuthUser } from '@/types/identity';

export interface ProfilePageProps {
    user: AuthUser;
    auditLogs: AuditLogItem[];
    timezones: string[];
}

export default function Profile({ user, auditLogs, timezones }: ProfilePageProps) {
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

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Profile and security
            </h1>
            <p className="mt-2 text-sm text-slate-300">
                Update owner identity details, rotate your password, and review immutable security audit entries.
            </p>

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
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
        </AppLayout>
    );
}
