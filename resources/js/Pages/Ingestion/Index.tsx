import { Head, Link, usePage } from '@inertiajs/react';
import { useMemo, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';
import type { IngestionEventItem, SourceMessageItem } from '@/types/ingestion';
import type { ConnectedAccountItem } from '@/types/integrations';

export interface IngestionPageProps {
    accounts: ConnectedAccountItem[];
    messages: SourceMessageItem[];
    events: IngestionEventItem[];
}

export default function Index({ accounts, messages, events }: IngestionPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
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
        <AppLayout title={t('ingestion.title', activeLocale)} subtitle={t('ingestion.subtitle', activeLocale)}>
            <Head title={t('ingestion.title', activeLocale)} />

            <div className="flex items-center justify-between gap-3">
                <h1 className="sr-only">{t('ingestion.sr_heading', activeLocale)}</h1>
                <p className="text-xs ui-muted">
                    {t('ingestion.meta_hint', activeLocale)}
                </p>
                <Link href="/integrations" className="ui-btn-secondary shrink-0 text-xs">
                    {t('settings.manage_connections', activeLocale)}
                </Link>
            </div>

            <section aria-labelledby="filter-heading" className="ui-card mt-4 p-4">
                <h2 id="filter-heading" className="sr-only">Filter email masuk</h2>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label htmlFor="account-filter" className="ui-label text-xs">
                            {t('ingestion.account_filter', activeLocale)}
                        </label>
                        <select
                            id="account-filter"
                            value={selectedAccountId}
                            onChange={(e) => setSelectedAccountId(e.target.value)}
                            className="ui-select mt-1"
                        >
                            <option value="all">Semua akun terhubung</option>
                            {accounts.map((acc) => (
                                <option key={acc.id} value={String(acc.id)}>
                                    {acc.display_name} ({acc.email_address ?? acc.provider})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="message-search" className="ui-label text-xs">
                            Cari pengirim atau subjek
                        </label>
                        <input
                            id="message-search"
                            type="search"
                            value={searchTerm}
                            onChange={(e) => setSearchTerm(e.target.value)}
                            placeholder="Invoice, BCA, GoPay..."
                            className="ui-input mt-1"
                        />
                    </div>
                </div>
            </section>

            <section aria-labelledby="messages-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="messages-heading" className="text-base font-semibold">
                    Pesan sumber ({filteredMessages.length})
                </h2>

                {filteredMessages.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Belum ada email finansial yang masuk. Jalankan sinkronisasi dari halaman Koneksi Email.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {filteredMessages.map((message) => (
                            <li key={message.id} className="py-4">
                                <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="break-words text-sm font-semibold">
                                            {message.subject ?? '(Tanpa subjek)'}
                                        </p>
                                        <p className="mt-0.5 text-xs ui-muted">
                                            Dari: {message.sender ?? 'Tidak diketahui'}
                                            {message.account_email ? ` · Akun: ${message.account_email}` : ''}
                                        </p>
                                        {message.snippet && (
                                            <p className="mt-1 line-clamp-2 text-xs ui-muted">
                                                {message.snippet}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2 text-xs">
                                        {message.has_attachments && (
                                            <span className="rounded-md border border-stone-300 bg-stone-100 px-2 py-1 font-medium text-stone-800 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                                {message.attachment_count} lampiran
                                            </span>
                                        )}
                                        <span className="rounded-lg border border-teal-700/30 bg-teal-50 px-2.5 py-1 font-semibold text-teal-900 dark:border-teal-400/25 dark:bg-teal-500/12 dark:text-teal-300">
                                            {({ processed: 'Diproses', queued: 'Antre', failed: 'Gagal' } as Record<string, string>)[message.processing_status] ?? message.processing_status}
                                        </span>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="events-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="events-heading" className="text-base font-semibold">
                    Aktivitas pencatatan terbaru ({events.length})
                </h2>

                {events.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">Belum ada aktivitas pencatatan email.</p>
                ) : (
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-stone-200 text-stone-700 dark:border-zinc-800 dark:text-zinc-300">
                                <tr>
                                    <th className="py-2 pr-4 font-semibold">Event</th>
                                    <th className="py-2 pr-4 font-semibold">Message ID</th>
                                    <th className="py-2 pr-4 font-semibold">Status</th>
                                    <th className="py-2 font-semibold">Idempotency Key</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {events.map((event) => (
                                    <tr key={event.id}>
                                        <td className="py-2.5 pr-4 font-medium">{event.event_type}</td>
                                        <td className="py-2.5 pr-4 ui-muted tabular-nums">#{event.source_message_id}</td>
                                        <td className="py-2.5 pr-4">{event.status}</td>
                                        <td className="py-2.5 font-mono text-[11px] ui-muted">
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
