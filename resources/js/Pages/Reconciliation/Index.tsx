import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { ReconciliationMatchItemDto } from '@/types/reconciliation';

export interface ReconciliationPageProps {
    matches: ReconciliationMatchItemDto[];
}

const MATCH_LABELS: Record<string, string> = {
    new_candidate: 'Transaksi baru',
    exact_duplicate: 'Duplikat otomatis',
    fuzzy_similarity: 'Kemungkinan duplikat',
    ambiguous_reference: 'Referensi ambigu',
};

const MATCH_STATUS_LABELS: Record<string, string> = {
    resolved: 'Selesai',
    auto_matched: 'Digabung otomatis',
    approved: 'Disetujui',
    rejected: 'Ditolak',
    needs_review: 'Perlu tinjauan',
};

export default function Index({ matches }: ReconciliationPageProps) {
    const approveMatch = (match: ReconciliationMatchItemDto) => {
        const targetId = match.matched_transaction_id ?? match.candidate_transaction_ids[0];
        if (!targetId) {
            return;
        }
        router.post(`/reconciliation/matches/${match.id}/approve`, { target_transaction_id: targetId }, { preserveScroll: true });
    };

    const createNewFromMatch = (id: number) => {
        router.post(`/reconciliation/matches/${id}/create-new`, {}, { preserveScroll: true });
    };

    const rejectMatch = (id: number) => {
        router.post(`/reconciliation/matches/${id}/reject`, {}, { preserveScroll: true });
    };

    const reviewQueue = matches.filter((m) => m.status === 'needs_review');
    const resolvedMatches = matches.filter((m) => m.status !== 'needs_review');

    return (
        <AppLayout>
            <Head title="Rekonsiliasi & Tinjauan" />

            <h1 className="text-2xl font-semibold tracking-tight">
                Rekonsiliasi dan antrean tinjauan
            </h1>
            <p className="mt-2 text-sm leading-6 ui-muted">
                Bukti duplikat persis dihubungkan otomatis. Kecocokan yang ambigu ditahan di sini agar pembelian berulang yang sah tidak hilang diam-diam.
            </p>

            <section aria-labelledby="review-heading" className="ui-card mt-6 p-6">
                <h2 id="review-heading" className="text-base font-semibold">
                    Antrean butuh tinjauan ({reviewQueue.length})
                </h2>

                {reviewQueue.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Tidak ada kecocokan ambigu yang menunggu tinjauan.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {reviewQueue.map((match) => (
                            <li key={match.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold">
                                            {match.match_type}
                                            {match.extraction_item
                                                ? ` · ${match.extraction_item.currency} ${match.extraction_item.amount ?? '0.00'}`
                                                : ''}
                                            {match.extraction_item?.merchant ? ` · ${match.extraction_item.merchant}` : ''}
                                        </p>
                                        {match.reason && (
                                            <p className="mt-1 text-xs ui-muted">{match.reason}</p>
                                        )}
                                        <p className="mt-1 text-xs ui-muted tabular-nums">
                                            Kandidat transaksi: {match.candidate_transaction_ids.map((id) => `#${id}`).join(', ') || 'Tidak ada'}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <button type="button" onClick={() => approveMatch(match)} className="ui-btn-primary text-xs">
                                            Hubungkan sebagai duplikat
                                        </button>
                                        <button type="button" onClick={() => createNewFromMatch(match.id)} className="ui-btn-secondary text-xs">
                                            Buat transaksi terpisah
                                        </button>
                                        <button type="button" onClick={() => rejectMatch(match.id)} className="ui-btn-danger text-xs">
                                            Tolak
                                        </button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="history-heading" className="ui-card mt-6 p-6">
                <h2 id="history-heading" className="text-base font-semibold">
                    Kecocokan selesai ({resolvedMatches.length})
                </h2>

                {resolvedMatches.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">Belum ada kecocokan yang diselesaikan.</p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {resolvedMatches.map((match) => (
                            <li key={match.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-xs">
                                <div className="min-w-0">
                                    <span className="font-semibold text-stone-900 dark:text-zinc-100">
                                        {MATCH_LABELS[match.match_type] ?? match.match_type}
                                    </span>
                                    {match.matched_transaction_id ? (
                                        <span className="ml-2 ui-muted tabular-nums">Transaksi #{match.matched_transaction_id}</span>
                                    ) : null}
                                    {match.extraction_item?.merchant ? (
                                        <span className="ml-2 ui-muted">· {match.extraction_item.merchant}</span>
                                    ) : null}
                                </div>
                                <span className="rounded-lg border border-stone-200 bg-stone-100 px-2.5 py-1 font-medium text-stone-700 dark:border-white/[0.08] dark:bg-white/[0.05] dark:text-zinc-200">
                                    {MATCH_STATUS_LABELS[match.status] ?? match.status}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
