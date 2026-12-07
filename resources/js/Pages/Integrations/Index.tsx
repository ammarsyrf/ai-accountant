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

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Email and OAuth integrations
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Connect multiple Gmail and Outlook accounts using OAuth 2.0 read-only scopes. Access and refresh tokens are encrypted at rest and never exposed in responses.
            </p>

            {errors.integration && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-50 px-4 py-3 text-sm font-medium text-red-900"
                >
                    {errors.integration}
                </div>
            )}

            <section aria-labelledby="connect-heading" className="mt-8 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="connect-heading" className="text-base font-semibold text-stone-900">
                    Connect an email provider
                </h2>

                <div className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div className="rounded-md border border-stone-200 bg-stone-50 p-4">
                        <h3 className="text-sm font-semibold text-stone-900">Gmail (Google OAuth 2.0)</h3>
                        <p className="mt-1 text-xs text-stone-600">
                            Scope: gmail.readonly (read-only inbox access).
                        </p>
                        {providersConfigured.gmail ? (
                            <a
                                href="/api/v1/integrations/gmail/connect"
                                className="mt-3 inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-4 text-sm font-semibold text-white hover:bg-teal-900"
                            >
                                Connect Gmail account
                            </a>
                        ) : (
                            <p className="mt-3 text-xs font-medium text-stone-700">
                                Configure GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in .env to enable Gmail OAuth.
                            </p>
                        )}
                    </div>

                    <div className="rounded-md border border-stone-200 bg-stone-50 p-4">
                        <h3 className="text-sm font-semibold text-stone-900">Outlook (Microsoft Graph OAuth 2.0)</h3>
                        <p className="mt-1 text-xs text-stone-600">
                            Scopes: offline_access, User.Read, Mail.Read.
                        </p>
                        {providersConfigured.outlook ? (
                            <a
                                href="/api/v1/integrations/outlook/connect"
                                className="mt-3 inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-4 text-sm font-semibold text-white hover:bg-teal-900"
                            >
                                Connect Outlook account
                            </a>
                        ) : (
                            <p className="mt-3 text-xs font-medium text-stone-700">
                                Configure MICROSOFT_CLIENT_ID and MICROSOFT_CLIENT_SECRET in .env to enable Outlook OAuth.
                            </p>
                        )}
                    </div>
                </div>
            </section>

            <section aria-labelledby="connected-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3.5">
                    <h2 id="connected-heading" className="text-base font-semibold text-stone-900">
                        Connected accounts ({integrations.length})
                    </h2>
                </div>

                {integrations.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-stone-600">
                        No email accounts connected yet. Connect a Gmail or Outlook account above when OAuth credentials are configured.
                    </div>
                ) : (
                    <div className="divide-y divide-stone-200">
                        {integrations.map((acc) => (
                            <div key={acc.id} className="p-5 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                <div>
                                    <p className="text-sm font-semibold text-stone-900">
                                        {acc.display_name} ({acc.provider})
                                    </p>
                                    <p className="text-xs text-stone-600">
                                        {acc.email_address ?? 'No email'} | Status: {acc.status}
                                        {acc.last_synced_at ? ` | Last synced: ${acc.last_synced_at}` : ''}
                                    </p>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    {acc.status === 'active' && (
                                        <button
                                            type="button"
                                            onClick={() => triggerSync(acc.id)}
                                            className="inline-flex min-h-11 items-center rounded-md border border-teal-800 bg-teal-800 px-3.5 text-xs font-semibold text-white hover:bg-teal-900"
                                        >
                                            Queue sync
                                        </button>
                                    )}

                                    {acc.status !== 'disconnected' && (
                                        <button
                                            type="button"
                                            onClick={() => disconnectAccount(acc.id)}
                                            className="inline-flex min-h-11 items-center rounded-md border border-stone-500 bg-white px-3.5 text-xs font-semibold text-stone-900 hover:bg-stone-100"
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

            <section aria-labelledby="sync-runs-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3.5">
                    <h2 id="sync-runs-heading" className="text-base font-semibold text-stone-900">
                        Recent sync runs
                    </h2>
                </div>

                {recentSyncRuns.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-stone-600">
                        No sync runs queued yet.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Run #</th>
                                    <th scope="col" className="px-5 py-3">Account</th>
                                    <th scope="col" className="px-5 py-3">Status</th>
                                    <th scope="col" className="px-5 py-3">Scanned / Processed</th>
                                    <th scope="col" className="px-5 py-3">Correlation ID</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200">
                                {recentSyncRuns.map((run) => (
                                    <tr key={run.id}>
                                        <td className="px-5 py-3 font-medium text-stone-900 tabular-nums">{run.id}</td>
                                        <td className="px-5 py-3 text-stone-700 tabular-nums">{run.connected_account_id}</td>
                                        <td className="px-5 py-3 text-stone-900">{run.status}</td>
                                        <td className="px-5 py-3 text-stone-700 tabular-nums">
                                            {run.items_scanned} / {run.items_processed}
                                        </td>
                                        <td className="px-5 py-3 text-stone-700 tabular-nums">{run.correlation_id ?? 'n/a'}</td>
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
