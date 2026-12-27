import { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';
import type { AccountDiagnostics, ConnectedAccountItem, SyncRunItem } from '@/types/integrations';

export interface SenderProviderItem {
    id: number;
    slug: string;
    name: string;
    kind: string;
    from_patterns: string[];
    trust_status: 'discovered' | 'verified' | 'trusted' | 'suspicious' | 'rejected' | string;
    is_active: boolean;
    trust_verified_at: string | null;
    trust_notes: string | null;
}

export interface IntegrationsPageProps {
    integrations: ConnectedAccountItem[];
    recentSyncRuns: SyncRunItem[];
    accountDiagnostics?: Record<number, AccountDiagnostics>;
    providersConfigured: {
        gmail: boolean;
        outlook: boolean;
    };
    canManageProviders?: boolean;
    senderProviders?: SenderProviderItem[];
}

function formatWib(iso: string | null): string {
    if (!iso) return '—';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return `${d.toLocaleString('id-ID', {
        timeZone: 'Asia/Jakarta',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit',
        hour12: false,
    })} WIB`;
}

export default function Index({
    integrations,
    recentSyncRuns,
    accountDiagnostics = {},
    providersConfigured,
    canManageProviders = false,
    senderProviders = [],
}: IntegrationsPageProps) {
    const { props } = usePage<SharedInertiaProps>();
    const activeLocale = props?.auth?.user?.locale ?? 'id';
    const errors = (props.errors ?? {}) as Record<string, string | undefined>;
    const flashStatus = props.flash?.status ?? null;
    const [syncing, setSyncing] = useState<{ id: number; mode: 'sync' | 'full' } | null>(null);
    const [scanDays, setScanDays] = useState<Record<number, number>>({});
    const [dismissedNotice, setDismissedNotice] = useState<string | null>(null);

    const activeNotice = flashStatus && flashStatus !== dismissedNotice ? flashStatus : null;

    const triggerSync = (id: number, fullRescan = false) => {
        setDismissedNotice(null);
        router.post(
            `/integrations/${id}/sync`,
            fullRescan ? { full_rescan: true, lookback_days: scanDays[id] ?? 90 } : {},
            {
                preserveScroll: true,
                onStart: () => setSyncing({ id, mode: fullRescan ? 'full' : 'sync' }),
                onFinish: () => setSyncing(null),
            },
        );
    };

    const disconnectAccount = (id: number) => {
        router.post(`/integrations/${id}/disconnect`, {}, { preserveScroll: true });
    };

    const trustSender = (id: number) => {
        router.post(`/integrations/senders/${id}/trust`, {}, { preserveScroll: true });
    };

    const rejectSender = (id: number) => {
        router.post(`/integrations/senders/${id}/reject`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout title={t('integrations.title', activeLocale)} subtitle={t('integrations.subtitle', activeLocale)}>
            <Head title="Integrasi Email" />

            <h1 className="sr-only">Integrasi email dan OAuth</h1>

            {errors.integration && (
                <div role="alert" className="ui-alert-error mb-4">
                    {errors.integration}
                </div>
            )}

            {activeNotice && (
                <div
                    role="status"
                    className="st-badge-success mb-4 flex items-start justify-between gap-3 rounded-lg px-4 py-3 text-sm font-medium"
                >
                    <span>{activeNotice}</span>
                    <button
                        type="button"
                        onClick={() => setDismissedNotice(activeNotice)}
                        aria-label="Tutup notifikasi"
                        className="shrink-0 text-xs underline opacity-80 hover:opacity-100"
                    >
                        Tutup
                    </button>
                </div>
            )}

            <section aria-labelledby="connect-heading" className="ui-card p-4 sm:p-6">
                <h2 id="connect-heading" className="text-base font-semibold">
                    Hubungkan penyedia email
                </h2>

                <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="ui-card-subtle p-4">
                        <h3 className="text-sm font-semibold">Gmail (Google OAuth 2.0)</h3>
                        <p className="mt-1 text-xs ui-muted">
                            Scope: gmail.readonly (akses kotak masuk baca-saja).
                        </p>
                        {providersConfigured.gmail ? (
                            <a href="/api/v1/integrations/gmail/connect" className="ui-btn-primary mt-3 text-xs">
                                Hubungkan akun Gmail
                            </a>
                        ) : (
                            <div className="mt-3 space-y-1 text-xs ui-muted">
                                <p className="font-medium">
                                    Atur GOOGLE_CLIENT_ID dan GOOGLE_CLIENT_SECRET di file .env untuk mengaktifkan OAuth Gmail.
                                </p>
                                <p className="break-all font-mono text-[11px] text-teal-800 dark:text-teal-300">
                                    Redirect URI: http://localhost:8000/api/v1/integrations/oauth/gmail/callback
                                </p>
                            </div>
                        )}
                    </div>

                    <div className="ui-card-subtle p-4">
                        <h3 className="text-sm font-semibold">Outlook (Microsoft Graph OAuth 2.0)</h3>
                        <p className="mt-1 text-xs ui-muted">
                            Scope: offline_access, User.Read, Mail.Read.
                        </p>
                        {providersConfigured.outlook ? (
                            <a href="/api/v1/integrations/outlook/connect" className="ui-btn-primary mt-3 text-xs">
                                Hubungkan akun Outlook
                            </a>
                        ) : (
                            <p className="mt-3 text-xs font-medium ui-muted">
                                Atur MICROSOFT_CLIENT_ID dan MICROSOFT_CLIENT_SECRET di file .env untuk mengaktifkan OAuth Outlook.
                            </p>
                        )}
                    </div>
                </div>
            </section>

            <section aria-labelledby="connected-heading" className="ui-card mt-6 overflow-hidden">
                <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                    <h2 id="connected-heading" className="text-base font-semibold">
                        Akun terhubung ({integrations.length})
                    </h2>
                </div>

                {integrations.length === 0 ? (
                    <div className="px-5 py-6 text-sm ui-muted">
                        Belum ada akun email terhubung. Hubungkan Gmail atau Outlook di atas setelah kredensial OAuth diatur.
                    </div>
                ) : (
                    <div className="divide-y divide-stone-200 dark:divide-zinc-800">
                        {integrations.map((acc) => {
                            const diag = accountDiagnostics[acc.id];
                            const isSyncingAccount = syncing?.id === acc.id;

                            return (
                                <div key={acc.id} className="flex flex-col gap-3 p-5 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0">
                                        <p className="text-sm font-semibold">
                                            {acc.display_name} ({acc.provider})
                                        </p>
                                        <p className="text-xs ui-muted tabular-nums">
                                            {acc.email_address ?? 'Tanpa email'} · Status: {acc.status}
                                            {acc.last_synced_at ? ` · Terakhir sinkron: ${formatWib(acc.last_synced_at)}` : ''}
                                        </p>
                                        {diag && (
                                            <div className="mt-2 flex flex-wrap gap-2 text-[11px] tabular-nums">
                                                <span className="rounded bg-stone-100 px-2 py-0.5 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300">
                                                    Diproses: {diag.messages_processed}
                                                </span>
                                                <span className="rounded bg-stone-100 px-2 py-0.5 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300">
                                                    Antre: {diag.messages_queued}
                                                </span>
                                                <span
                                                    className={
                                                        diag.messages_failed > 0
                                                            ? 'rounded bg-rose-100 px-2 py-0.5 font-medium text-rose-800 dark:bg-rose-950/60 dark:text-rose-200'
                                                            : 'rounded bg-stone-100 px-2 py-0.5 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300'
                                                    }
                                                >
                                                    Gagal: {diag.messages_failed}
                                                </span>
                                                <span
                                                    className={
                                                        diag.needs_review > 0
                                                            ? 'rounded bg-amber-100 px-2 py-0.5 font-medium text-amber-900 dark:bg-amber-950/60 dark:text-amber-200'
                                                            : 'rounded bg-stone-100 px-2 py-0.5 text-stone-700 dark:bg-zinc-800 dark:text-zinc-300'
                                                    }
                                                >
                                                    Perlu ditinjau: {diag.needs_review}
                                                </span>
                                                <span className="rounded bg-teal-50 px-2 py-0.5 text-teal-900 dark:bg-teal-950/50 dark:text-teal-200">
                                                    Transaksi: {diag.total_transactions}
                                                </span>
                                            </div>
                                        )}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {acc.status === 'active' && (
                                            <>
                                                <button
                                                    type="button"
                                                    disabled={isSyncingAccount}
                                                    onClick={() => triggerSync(acc.id, false)}
                                                    className="ui-btn-primary text-xs disabled:opacity-60"
                                                >
                                                    {isSyncingAccount && syncing.mode === 'sync' ? 'Menyinkronkan...' : 'Sinkronkan'}
                                                </button>
                                                {acc.provider === 'gmail' && <>
                                                <label htmlFor={`scan-days-${acc.id}`} className="text-xs ui-muted">Rentang scan</label>
                                                <select id={`scan-days-${acc.id}`} value={scanDays[acc.id] ?? 90} onChange={(e) => setScanDays((current) => ({ ...current, [acc.id]: Number(e.target.value) }))} disabled={isSyncingAccount} className="ui-input text-xs">
                                                    <option value={90}>90 hari</option>
                                                    <option value={180}>180 hari</option>
                                                    <option value={365}>1 tahun</option>
                                                    <option value={730}>2 tahun</option>
                                                </select>
                                                <button
                                                    type="button"
                                                    disabled={isSyncingAccount}
                                                    onClick={() => triggerSync(acc.id, true)}
                                                    className="ui-btn-secondary text-xs disabled:opacity-60"
                                                >
                                                    {isSyncingAccount && syncing.mode === 'full' ? 'Memindai...' : 'Scan riwayat'}
                                                </button>
                                                </>}
                                            </>
                                        )}

                                        {acc.status !== 'disconnected' && (
                                            <button type="button" onClick={() => disconnectAccount(acc.id)} className="ui-btn-secondary text-xs">
                                                Putuskan
                                            </button>
                                        )}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </section>

            {canManageProviders && (
                <section aria-labelledby="providers-heading" className="ui-card mt-6 overflow-hidden">
                    <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                        <h2 id="providers-heading" className="text-base font-semibold">
                            Persetujuan provider pengirim ({senderProviders.length})
                        </h2>
                        <p className="mt-0.5 text-xs ui-muted">
                            Provider baru (`discovered` / `suspicious`) tidak membuat rekening atau transaksi terhitung sebelum disetujui.
                        </p>
                    </div>
                    {senderProviders.length === 0 ? (
                        <div className="px-5 py-6 text-sm ui-muted">Belum ada provider pengirim terdaftar.</div>
                    ) : (
                        <div className="divide-y divide-stone-200 dark:divide-zinc-800">
                            {senderProviders.map((sp) => (
                                <div key={sp.id} className="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <p className="text-sm font-semibold">{sp.name}</p>
                                            <span className="rounded bg-stone-100 px-2 py-0.5 text-[11px] font-medium uppercase text-stone-700 dark:bg-zinc-800 dark:text-zinc-300">
                                                {sp.trust_status}
                                            </span>
                                            <span className="text-xs ui-muted">{sp.kind}</span>
                                        </div>
                                        <p className="mt-0.5 break-all text-xs ui-muted">
                                            Domain: {sp.from_patterns.join(', ') || '—'}
                                            {sp.trust_verified_at ? ` · Diverifikasi: ${formatWib(sp.trust_verified_at)}` : ''}
                                        </p>
                                        {sp.trust_notes && (
                                            <p className="mt-0.5 text-xs ui-muted">{sp.trust_notes}</p>
                                        )}
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {sp.trust_status !== 'trusted' && sp.trust_status !== 'rejected' && (
                                            <button type="button" onClick={() => trustSender(sp.id)} className="ui-btn-primary text-xs">
                                                Setujui
                                            </button>
                                        )}
                                        {sp.trust_status !== 'rejected' && (
                                            <button type="button" onClick={() => rejectSender(sp.id)} className="ui-btn-secondary text-xs">
                                                Tolak
                                            </button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            )}

            <section aria-labelledby="sync-runs-heading" className="ui-card mt-6 overflow-hidden">
                <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                    <h2 id="sync-runs-heading" className="text-base font-semibold">
                        Riwayat sinkronisasi terbaru
                    </h2>
                </div>

                {recentSyncRuns.length === 0 ? (
                    <div className="px-5 py-6 text-sm ui-muted">
                        Belum ada riwayat sinkronisasi.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Run #</th>
                                    <th scope="col" className="px-5 py-3">Akun</th>
                                    <th scope="col" className="px-5 py-3">Status</th>
                                    <th scope="col" className="px-5 py-3">Dipindai / Diproses</th>
                                    <th scope="col" className="px-5 py-3">Correlation ID</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {recentSyncRuns.map((run) => (
                                    <tr key={run.id}>
                                        <td className="px-5 py-3 font-medium tabular-nums">{run.id}</td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">{run.connected_account_id}</td>
                                        <td className="px-5 py-3">{run.status}</td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">
                                            <div>{run.items_scanned} / {run.items_processed}</div>
                                            {run.error_message && (
                                                <div
                                                    className={
                                                        run.status === 'failed' || run.error_code === 'PROCESSING_FAILED'
                                                            ? 'mt-0.5 text-[11px] font-medium text-rose-700 dark:text-rose-300'
                                                            : 'mt-0.5 text-[11px] ui-muted'
                                                    }
                                                >
                                                    {run.error_message}
                                                </div>
                                            )}
                                        </td>
                                        <td className="px-5 py-3 ui-muted tabular-nums">{run.correlation_id ?? 'n/a'}</td>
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
