import { Head, Link, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { useHideAmounts } from '@/lib/privacy';
import { useTheme } from '@/lib/theme';
import type { AuditLogItem, AuthUser } from '@/types/identity';

export interface ProfilePageProps {
    user: AuthUser;
    auditLogs: AuditLogItem[];
    timezones: string[];
    emailAccounts: Array<{ provider: string; email: string | null; status: string; last_synced_at: string | null }>;
}

export default function Profile({ user, auditLogs, timezones, emailAccounts = [] }: ProfilePageProps) {
    const [hideAmounts, toggleHideAmounts] = useHideAmounts();
    const [theme, toggleTheme] = useTheme();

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

    const activeLocale = user.locale ?? 'id';

    return (
        <AppLayout title={t('settings.title', activeLocale)} subtitle={t('settings.subtitle', activeLocale)}>
            <Head title={t('settings.profile_head', activeLocale)} />

            <header className="ui-card p-6 sm:p-7">
                <p className="st-text-primary text-xs font-semibold uppercase tracking-wider">
                    {t('settings.your_account', activeLocale)}
                </p>
                <h1 className="mt-2 text-2xl font-semibold tracking-tight">
                    {t('settings.profile_head', activeLocale)} — {user.name}
                </h1>
                <p className="mt-1 break-all text-sm ui-muted">{user.email}</p>
            </header>

            <section aria-labelledby="email-heading" className="mt-6">
                <div className="flex items-center justify-between gap-2">
                    <h2 id="email-heading" className="text-sm font-semibold">
                        {t('settings.connected_emails', activeLocale)}
                    </h2>
                    <Link
                        href="/integrations"
                        className="st-text-primary inline-flex min-h-10 items-center text-xs font-semibold hover:underline"
                    >
                        {t('settings.manage_connections', activeLocale)}
                    </Link>
                </div>
                <div className="ui-card overflow-hidden">
                    {emailAccounts.length === 0 ? (
                        <p className="px-5 py-4 text-sm ui-muted">{t('settings.no_connected_emails', activeLocale)}</p>
                    ) : (
                        emailAccounts.map((account, index) => (
                            <Link
                                key={`${account.provider}-${account.email}-${index}`}
                                href="/integrations"
                                className="flex min-h-16 items-center justify-between gap-3 border-b border-stone-200 px-5 py-3 last:border-0 hover:bg-stone-50 dark:border-zinc-800 dark:hover:bg-zinc-800/60"
                            >
                                <div className="min-w-0">
                                    <span className="block truncate text-sm font-medium">{account.email ?? account.provider}</span>
                                    <span className="block text-xs ui-muted">
                                        {account.provider === 'gmail' ? 'Gmail' : account.provider} ·{' '}
                                        {account.status === 'active'
                                            ? 'Terhubung'
                                            : account.status === 'reauth_required'
                                                ? 'Perlu masuk ulang'
                                                : account.status}
                                    </span>
                                </div>
                                <span className="ui-muted" aria-hidden="true">›</span>
                            </Link>
                        ))
                    )}
                    <Link
                        href="/integrations"
                        className="flex min-h-12 items-center gap-2 border-t border-stone-200 px-5 text-sm font-semibold text-teal-800 hover:bg-stone-50 dark:border-zinc-800 dark:text-teal-300 dark:hover:bg-zinc-800/60"
                    >
                        + Hubungkan akun email lain
                    </Link>
                </div>
            </section>

            <section aria-labelledby="preferences-heading" className="mt-6">
                <h2 id="preferences-heading" className="text-sm font-semibold mb-2">
                    Preferensi
                </h2>
                <div className="ui-card overflow-hidden divide-y divide-stone-200 dark:divide-zinc-800">
                    <Link
                        href="/transactions"
                        className="flex min-h-12 items-center justify-between px-5 text-sm hover:bg-stone-50 dark:hover:bg-zinc-800/60"
                    >
                        <span>Rekening keuangan</span>
                        <span className="ui-muted" aria-hidden="true">›</span>
                    </Link>

                    <button
                        type="button"
                        onClick={toggleTheme}
                        role="switch"
                        aria-checked={theme === 'dark'}
                        className="flex min-h-12 w-full items-center justify-between px-5 text-left text-sm hover:bg-stone-50 dark:hover:bg-zinc-800/60"
                    >
                        <span>
                            Mode Gelap <span className="ml-2 text-xs ui-muted">Tersimpan di browser ini</span>
                        </span>
                        <span
                            aria-hidden="true"
                            className={`relative h-6 w-11 shrink-0 rounded-full transition ${theme === 'dark' ? 'bg-teal-400' : 'bg-stone-300'}`}
                        >
                            <span
                                className={`absolute top-1 h-4 w-4 rounded-full bg-white transition ${theme === 'dark' ? 'left-6 bg-teal-950' : 'left-1'}`}
                            />
                        </span>
                    </button>

                    <button
                        type="button"
                        onClick={toggleHideAmounts}
                        role="switch"
                        aria-checked={hideAmounts}
                        className="flex min-h-12 w-full items-center justify-between px-5 text-left text-sm hover:bg-stone-50 dark:hover:bg-zinc-800/60"
                    >
                        <span>
                            Sembunyikan nominal <span className="ml-2 text-xs ui-muted">Tersimpan di browser ini</span>
                        </span>
                        <span
                            aria-hidden="true"
                            className={`relative h-6 w-11 shrink-0 rounded-full transition ${hideAmounts ? 'bg-teal-800 dark:bg-teal-400' : 'bg-stone-300 dark:bg-zinc-700'}`}
                        >
                            <span
                                className={`absolute top-1 h-4 w-4 rounded-full bg-white transition ${hideAmounts ? 'left-6' : 'left-1'}`}
                            />
                        </span>
                    </button>
                </div>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="profile-heading" className="ui-card p-4 sm:p-6">
                    <h2 id="profile-heading" className="text-base font-semibold">
                        Profil pemilik
                    </h2>

                    <form onSubmit={handleProfileSubmit} className="mt-5 space-y-4" noValidate>
                        <div>
                            <label htmlFor="profile-name" className="ui-label">
                                Nama lengkap
                            </label>
                            <input
                                id="profile-name"
                                name="name"
                                type="text"
                                required
                                value={profileForm.data.name}
                                onChange={(e) => profileForm.setData('name', e.target.value)}
                                aria-invalid={Boolean(profileForm.errors.name)}
                                className="ui-input mt-1.5"
                            />
                            {profileForm.errors.name && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                                    {profileForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="profile-email" className="ui-label">
                                Alamat email
                            </label>
                            <input
                                id="profile-email"
                                name="email"
                                type="email"
                                required
                                value={profileForm.data.email}
                                onChange={(e) => profileForm.setData('email', e.target.value)}
                                aria-invalid={Boolean(profileForm.errors.email)}
                                className="ui-input mt-1.5"
                            />
                            {profileForm.errors.email && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                                    {profileForm.errors.email}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="profile-timezone" className="ui-label">
                                Zona waktu tampilan
                            </label>
                            <select
                                id="profile-timezone"
                                name="timezone"
                                value={profileForm.data.timezone}
                                onChange={(e) => profileForm.setData('timezone', e.target.value)}
                                className="ui-select mt-1.5"
                            >
                                {timezones.map((tz) => (
                                    <option key={tz} value={tz}>
                                        {tz}
                                    </option>
                                ))}
                            </select>
                            {profileForm.errors.timezone && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                                    {profileForm.errors.timezone}
                                </p>
                            )}
                        </div>

                        <button type="submit" disabled={profileForm.processing} className="ui-btn-primary">
                            {profileForm.processing ? 'Menyimpan...' : 'Simpan profil'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="password-heading" className="ui-card p-4 sm:p-6">
                    <h2 id="password-heading" className="text-base font-semibold">
                        Ubah kata sandi
                    </h2>

                    <form onSubmit={handlePasswordSubmit} className="mt-5 space-y-4" noValidate>
                        <div>
                            <label htmlFor="current-password" className="ui-label">
                                Kata sandi saat ini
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
                                className="ui-input mt-1.5"
                            />
                            {passwordForm.errors.current_password && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                                    {passwordForm.errors.current_password}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="new-password" className="ui-label">
                                Kata sandi baru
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
                                className="ui-input mt-1.5"
                            />
                            {passwordForm.errors.password && (
                                <p role="alert" className="mt-1.5 text-sm font-medium text-red-800 dark:text-red-300">
                                    {passwordForm.errors.password}
                                </p>
                            )}
                        </div>

                        <div>
                            <label htmlFor="confirm-password" className="ui-label">
                                Konfirmasi kata sandi baru
                            </label>
                            <input
                                id="confirm-password"
                                name="password_confirmation"
                                type="password"
                                autoComplete="new-password"
                                required
                                value={passwordForm.data.password_confirmation}
                                onChange={(e) => passwordForm.setData('password_confirmation', e.target.value)}
                                className="ui-input mt-1.5"
                            />
                        </div>

                        <button type="submit" disabled={passwordForm.processing} className="ui-btn-primary">
                            {passwordForm.processing ? 'Memperbarui...' : 'Perbarui kata sandi'}
                        </button>
                    </form>
                </section>
            </div>

            <section aria-labelledby="security-log-heading" className="mt-6 ui-card overflow-hidden">
                <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                    <h2 id="security-log-heading" className="text-sm font-semibold">
                        Riwayat audit keamanan (15 catatan terbaru)
                    </h2>
                </div>

                {auditLogs.length === 0 ? (
                    <div className="px-5 py-6 text-sm ui-muted">
                        Belum ada catatan audit. Simpan perubahan profil atau masuk ulang untuk memverifikasi pencatatan audit.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Aksi</th>
                                    <th scope="col" className="px-5 py-3">Alamat IP</th>
                                    <th scope="col" className="px-5 py-3">Correlation ID</th>
                                    <th scope="col" className="px-5 py-3">Waktu (UTC)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {auditLogs.map((log) => (
                                    <tr key={log.id}>
                                        <td className="px-5 py-3 font-medium">{log.action}</td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">{log.ip_address ?? 'n/a'}</td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">{log.correlation_id ?? 'n/a'}</td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">{log.created_at ?? 'n/a'}</td>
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
