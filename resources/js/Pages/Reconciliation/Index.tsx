import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { ReconciliationMatchItemDto } from '@/types/reconciliation';

export interface ReconciliationPageProps {
    matches: ReconciliationMatchItemDto[];
}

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
            <Head title="Reconciliation" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Deduplication and reconciliation
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Exact evidence duplicates attach to existing transactions automatically. Ambiguous or fuzzy matches are held here for review so legitimate recurring purchases are never suppressed silently.
            </p>

            <section aria-labelledby="review-heading" className="mt-8 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="review-heading" className="text-base font-semibold text-stone-900">
                    Exception queue needing review ({reviewQueue.length})
                </h2>

                {reviewQueue.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">
                        No ambiguous matches waiting for review.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {reviewQueue.map((match) => (
                            <li key={match.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold text-stone-900">
                                            {match.match_type}
                                            {match.extraction_item
                                                ? ` | ${match.extraction_item.currency} ${match.extraction_item.amount ?? '0.00'}`
                                                : ''}
                                            {match.extraction_item?.merchant ? ` | ${match.extraction_item.merchant}` : ''}
                                        </p>
                                        {match.reason && (
                                            <p className="mt-1 text-xs text-stone-700">{match.reason}</p>
                                        )}
                                        <p className="mt-1 text-xs text-stone-600">
                                            Candidate transactions: {match.candidate_transaction_ids.map((id) => `#${id}`).join(', ') || 'None'}
                                        </p>
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => approveMatch(match)}
                                            className="inline-flex min-h-10 items-center rounded bg-stone-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-stone-800"
                                        >
                                            Link as duplicate
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => createNewFromMatch(match.id)}
                                            className="inline-flex min-h-10 items-center rounded border border-stone-300 bg-white px-3 py-1.5 text-xs font-medium text-stone-900 hover:bg-stone-100"
                                        >
                                            Create separate
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => rejectMatch(match.id)}
                                            className="inline-flex min-h-10 items-center rounded border border-red-300 bg-white px-3 py-1.5 text-xs font-medium text-red-800 hover:bg-red-50"
                                        >
                                            Reject
                                        </button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="history-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="history-heading" className="text-base font-semibold text-stone-900">
                    Resolved matches ({resolvedMatches.length})
                </h2>

                {resolvedMatches.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">No resolved matches yet.</p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {resolvedMatches.map((match) => (
                            <li key={match.id} className="flex flex-wrap items-center justify-between gap-2 py-3 text-xs">
                                <div>
                                    <span className="font-semibold text-stone-900">{match.match_type}</span>
                                    {match.matched_transaction_id ? ` -> Transaction #${match.matched_transaction_id}` : ''}
                                    {match.reason ? ` (${match.reason})` : ''}
                                </div>
                                <span className="rounded bg-stone-100 px-2 py-1 font-medium text-stone-900">
                                    {match.status}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
