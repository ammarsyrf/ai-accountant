import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { SharedInertiaProps } from '@/types/identity';
import type { ConnectedAccountItem, SyncRunItem } from '@/types/integrations';

export interface IntegrationsPageProps {
    integrations: ConnectedAccountItem[];
    recentSyncRuns: SyncRunItem[];
    providersConfigured: {
        gmail: boolean;
        outlook: boolean;
    };
}

export default function Index({
    integrations,
    recentSyncRuns,
    providersConfigured,
}: IntegrationsPageProps) {
    const { props } = usePage<SharedInertiaProps>();
    const errors = (props.errors ?? {}) as Record<string, string | undefined>;

    const triggerSync = (id: number) => {
        router.post(`/integrations/${id}/sync`, {}, { preserveScroll: true });
    };

    const disconnectAccount = (id: number) => {
        router.post(`/integrations/${id}/disconnect`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Integrations" />

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Email and OAuth integrations
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Connect multiple Gmail and Outlook accounts using OAuth 2.0 read-only scopes. Access and refresh tokens are encrypted at rest and never exposed in responses.
            </p>

            {errors.integration && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-950/60 px-4 py-3 text-sm font-medium text-red-200"
                >
                    {errors.integration}
                </div>
            )}

            <section aria-labelledby="connect-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                <h2 id="connect-heading" className="text-base font-semibold text-white">
                    Connect an email provider
                </h2>

                <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="rounded-md border border-blue-950 bg-[#090d16] p-4">
                        <h3 className="text-sm font-semibold text-white">Gmail (Google OAuth 2.0)</h3>
                        <p className="mt-1 text-xs text-slate-400">
                            Scope: gmail.readonly (read-only inbox access).
                        </p>
                        {providersConfigured.gmail ? (
                            <a
                                href="/api/v1/integrations/gmail/connect"
                                className="mt-3 inline-flex min-h-11 items-center rounded-md border border-blue-900 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-900"
                            >
                                Connect Gmail account
                            </a>
                        ) : (
                            <div className="mt-3 space-y-1 text-xs text-slate-300">
                                <p className="font-medium">
                                    Configure GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env to enable Gmail OAuth.
                                </p>
                                <p className="font-mono text-[11px] text-sky-300 break-all">
                                    Redirect URI: http://localhost:8000/api/v1/integrations/oauth/gmail/callback
                                </p>
                            </div>
                        )}
                    </div>

                    <div className="rounded-md border border-blue-950 bg-[#090d16] p-4">
                        <h3 className="text-sm font-semibold text-white">Outlook (Microsoft Graph OAuth 2.0)</h3>
                        <p className="mt-1 text-xs text-slate-400">
                            Scopes: offline_access, User.Read, Mail.Read.
                        </p>
                        {providersConfigured.outlook ? (
                            <a
                                href="/api/v1/integrations/outlook/connect"
                                className="mt-3 inline-flex min-h-11 items-center rounded-md border border-blue-900 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-900"
                            >
                                Connect Outlook account
                            </a>
                        ) : (
                            <p className="mt-3 text-xs font-medium text-slate-300">
                                Configure MICROSOFT_CLIENT_ID and MICROSOFT_CLIENT_SECRET in .env to enable Outlook OAuth.
                            </p>
                        )}
                    </div>
                </div>
            </section>

            <section aria-labelledby="connected-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="border-b border-blue-950 px-5 py-3.5">
                    <h2 id="connected-heading" className="text-base font-semibold text-white">
                        Connected accounts ({integrations.length})
                    </h2>
                </div>

                {integrations.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-slate-400">
                        No email accounts connected yet. Connect a Gmail or Outlook account above when OAuth credentials are configured.
                    </div>
                ) : (
                    <div className="divide-y divide-blue-950">
                        {integrations.map((acc) => (
                            <div key={acc.id} className="p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="text-sm font-semibold text-white">
                                        {acc.display_name} ({acc.provider})
                                    </p>
                                    <p className="text-xs text-slate-400">
                                        {acc.email_address ?? 'No email'} | Status: {acc.status}
                                        {acc.last_synced_at ? ` | Last synced: ${acc.last_synced_at}` : ''}
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    {acc.status === 'active' && (
                                        <button
                                            type="button"
                                            onClick={() => triggerSync(acc.id)}
                                            className="inline-flex min-h-11 items-center rounded-md border border-blue-900 bg-blue-900 px-3.5 text-xs font-semibold text-white hover:bg-blue-900"
                                        >
                                            Queue sync
                                        </button>
                                    )}

                                    {acc.status !== 'disconnected' && (
                                        <button
                                            type="button"
                                            onClick={() => disconnectAccount(acc.id)}
                                            className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3.5 text-xs font-semibold text-white hover:bg-blue-950"
                                        >
                                            Disconnect
                                        </button>
                                    )}
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </section>

            <section aria-labelledby="sync-runs-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="border-b border-blue-950 px-5 py-3.5">
                    <h2 id="sync-runs-heading" className="text-base font-semibold text-white">
                        Recent sync runs
                    </h2>
                </div>

                {recentSyncRuns.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-slate-400">
                        No sync runs queued yet.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-blue-950 bg-[#090d16] text-xs font-semibold text-slate-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Run #</th>
                                    <th scope="col" className="px-5 py-3">Account</th>
                                    <th scope="col" className="px-5 py-3">Status</th>
                                    <th scope="col" className="px-5 py-3">Scanned / Processed</th>
                                    <th scope="col" className="px-5 py-3">Correlation ID</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-blue-950">
                                {recentSyncRuns.map((run) => (
                                    <tr key={run.id}>
                                        <td className="px-5 py-3 font-medium text-white tabular-nums">{run.id}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{run.connected_account_id}</td>
                                        <td className="px-5 py-3 text-white">{run.status}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">
                                            {run.items_scanned} / {run.items_processed}
                                        </td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{run.correlation_id ?? 'n/a'}</td>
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
