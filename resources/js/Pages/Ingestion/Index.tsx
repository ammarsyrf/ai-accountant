import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type { IngestionEventItem, SourceMessageItem } from '@/types/ingestion';
import type { ConnectedAccountItem } from '@/types/integrations';

export interface IngestionPageProps {
    accounts: ConnectedAccountItem[];
    messages: SourceMessageItem[];
    events: IngestionEventItem[];
}

export default function Index({ accounts, messages, events }: IngestionPageProps) {
    const [selectedAccountId, setSelectedAccountId] = useState<string>('all');
    const [searchTerm, setSearchTerm] = useState<string>('');

    const filteredMessages = useMemo(() => {
        return messages.filter((msg) => {
            if (selectedAccountId !== 'all' && String(msg.connected_account_id) !== selectedAccountId) {
                return false;
            }
            if (searchTerm.trim() !== '') {
                const needle = searchTerm.trim().toLowerCase();
                const haystack = `${msg.sender ?? ''} ${msg.subject ?? ''} ${msg.snippet ?? ''}`.toLowerCase();
                return haystack.includes(needle);
            }
            return true;
        });
    }, [messages, selectedAccountId, searchTerm]);

    return (
        <AppLayout>
            <Head title="Email Ingestion" />

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                        Email ingestion metadata
                    </h1>
                    <p className="mt-1 text-sm leading-6 text-stone-700">
                        Filtered financial email metadata and idempotent ingestion events synced from connected Gmail and Outlook accounts.
                    </p>
                </div>

                <Link
                    href="/integrations"
                    className="inline-flex min-h-11 items-center justify-center rounded-md border border-stone-300 bg-white px-4 py-2 text-sm font-medium text-stone-900 hover:bg-stone-100"
                >
                    Manage integrations
                </Link>
            </div>

            <section aria-labelledby="filter-heading" className="mt-8 rounded-lg border border-stone-300 bg-white p-4">
                <h2 id="filter-heading" className="sr-only">Filter ingested messages</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label htmlFor="account-filter" className="block text-xs font-medium text-stone-700">
                            Connected account
                        </label>
                        <select
                            id="account-filter"
                            value={selectedAccountId}
                            onChange={(e) => setSelectedAccountId(e.target.value)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        >
                            <option value="all">All connected accounts</option>
                            {accounts.map((acc) => (
                                <option key={acc.id} value={String(acc.id)}>
                                    {acc.display_name} ({acc.email_address ?? acc.provider})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="message-search" className="block text-xs font-medium text-stone-700">
                            Search sender or subject
                        </label>
                        <input
                            id="message-search"
                            type="search"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Invoice, BCA, GoPay..."
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        />
                    </div>
                </div>
            </section>

            <section aria-labelledby="messages-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <div className="flex items-center justify-between gap-4">
                    <h2 id="messages-heading" className="text-base font-semibold text-stone-900">
                        Source messages ({filteredMessages.length})
                    </h2>
                </div>

                {filteredMessages.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">
                        No relevant financial email metadata ingested yet. Run a sync from Integrations to fetch messages.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {filteredMessages.map((message) => (
                            <li key={message.id} className="py-4">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold text-stone-900 break-words">
                                            {message.subject ?? '(No subject)'}
                                        </p>
                                        <p className="mt-0.5 text-xs text-stone-700">
                                            From: {message.sender ?? 'Unknown'}
                                            {message.account_email ? ` | Account: ${message.account_email}` : ''}
                                        </p>
                                        {message.snippet && (
                                            <p className="mt-1 text-xs text-stone-600 line-clamp-2">
                                                {message.snippet}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2 text-xs">
                                        {message.has_attachments && (
                                            <span className="rounded bg-stone-100 px-2 py-1 font-medium text-stone-800">
                                                {message.attachment_count} attachment{message.attachment_count === 1 ? '' : 's'}
                                            </span>
                                        )}
                                        <span className="rounded bg-emerald-50 px-2 py-1 font-medium text-emerald-900">
                                            {message.processing_status}
                                        </span>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="events-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="events-heading" className="text-base font-semibold text-stone-900">
                    Recent ingestion events ({events.length})
                </h2>

                {events.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">No ingestion events recorded yet.</p>
                ) : (
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-xs text-stone-700">
                            <thead className="border-b border-stone-200 text-stone-900">
                                <tr>
                                    <th className="py-2 pr-4 font-medium">Event</th>
                                    <th className="py-2 pr-4 font-medium">Message ID</th>
                                    <th className="py-2 pr-4 font-medium">Status</th>
                                    <th className="py-2 font-medium">Idempotency Key</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200">
                                {events.map((event) => (
                                    <tr key={event.id}>
                                        <td className="py-2 pr-4 font-medium text-stone-900">{event.event_type}</td>
                                        <td className="py-2 pr-4">#{event.source_message_id}</td>
                                        <td className="py-2 pr-4">{event.status}</td>
                                        <td className="py-2 font-mono text-[11px] text-stone-600">
                                            {event.idempotency_key.slice(0, 16)}...
                                        </td>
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
