import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { AuditLogItem } from '@/types/identity';

export interface FoundationStatusProps {
    appName: string;
    milestone: string;
    baseCurrency: string;
    storageTimezone: string;
    displayTimezone: string;
    queueDriver: string;
    aiEnabled: boolean;
    recentAuditLogs?: AuditLogItem[];
}

export default function Status({
    milestone,
    baseCurrency,
    storageTimezone,
    displayTimezone,
    queueDriver,
    aiEnabled,
    recentAuditLogs = [],
}: FoundationStatusProps) {
    const facts = [
        { label: 'Active milestone', value: milestone },
        { label: 'Base currency', value: baseCurrency },
        { label: 'Storage timezone', value: storageTimezone },
        { label: 'Display timezone', value: displayTimezone },
        { label: 'Queue driver', value: queueDriver },
        { label: 'External AI pipeline', value: aiEnabled ? 'Enabled' : 'Disabled' },
    ];

    return (
        <AppLayout>
            <Head title="Workspace" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Identity and security workspace
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Owner authentication, encrypted sessions, owner-scoped authorization policies, and immutable security audit logging are active. Accounting ledger modules begin in M2 after approval.
            </p>

            <section aria-labelledby="runtime-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3">
                    <h2 id="runtime-heading" className="text-sm font-semibold text-stone-900">
                        Runtime configuration
                    </h2>
                </div>
                <dl className="divide-y divide-stone-200">
                    {facts.map((item) => (
                        <div
                            key={item.label}
                            className="px-5 py-3.5 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between"
                        >
                            <dt className="text-sm text-stone-600">{item.label}</dt>
                            <dd className="text-sm font-medium text-stone-900 tabular-nums">{item.value}</dd>
                        </div>
                    ))}
                </dl>
            </section>

            <section aria-labelledby="audit-heading" className="mt-8 rounded-lg border border-stone-300 bg-white">
                <div className="border-b border-stone-200 px-5 py-3 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="audit-heading" className="text-sm font-semibold text-stone-900">
                        Recent security events
                    </h2>
                    <Link
                        href="/settings/profile"
                        className="inline-flex min-h-11 items-center text-sm font-medium text-teal-800 underline underline-offset-4 hover:text-teal-950"
                    >
                        Manage profile &amp; full log
                    </Link>
                </div>

                {recentAuditLogs.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-stone-600">
                        No audit entries recorded yet. Sign-in, profile edits, and password updates appear here automatically.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Action</th>
                                    <th scope="col" className="px-5 py-3">IP address</th>
                                    <th scope="col" className="px-5 py-3">Recorded (UTC)</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200">
                                {recentAuditLogs.map((log) => (
                                    <tr key={log.id}>
                                        <td className="px-5 py-3 font-medium text-stone-900">{log.action}</td>
                                        <td className="px-5 py-3 text-stone-700 tabular-nums">{log.ip_address ?? 'n/a'}</td>
                                        <td className="px-5 py-3 text-stone-700 tabular-nums">{log.created_at ?? 'n/a'}</td>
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
