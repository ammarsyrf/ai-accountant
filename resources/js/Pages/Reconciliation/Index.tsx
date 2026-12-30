import { Head, Link, router, usePage } from '@inertiajs/react';
import { gooeyToast } from 'goey-toast';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type {
    ReconciliationMatchItemDto,
    ReconciliationOptionAccount,
    ReconciliationOptionCategory,
    ReconciliationTransactionSummaryDto,
} from '@/types/reconciliation';

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface AnomalyItemDto {
    key: string;
    type: string;
    severity: string;
    message: string;
    transaction_ids: number[];
    amount?: string;
}

export interface TransferCandidateDto {
    outgoing_id: number;
    incoming_id: number;
    amount: string;
    currency: string;
    day_diff: number;
}

export interface ReconciliationPageProps {
    matches: ReconciliationMatchItemDto[];
    accounts?: ReconciliationOptionAccount[];
    categories?: ReconciliationOptionCategory[];
    anomalies?: AnomalyItemDto[];
    transferCandidates?: TransferCandidateDto[];
    pagination?: PaginationMeta;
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

const REASON_TRANSLATIONS: Record<string, string> = {
    'Similar amount, currency, and date window matched; review required before creating or merging.':
        'Nominal, mata uang, dan rentang tanggal mirip; perlu ditinjau sebelum digabung atau dibuat transaksi baru.',
    'Exact reference matched':
        'Nomor referensi cocok persis dengan transaksi yang sudah ada.',
};

function formatCurrency(currency: string, raw: string | null): string {
    const num = Number(raw ?? 0);
    if (Number.isNaN(num)) {
        return `${currency} ${raw ?? '0'}`;
    }
    const prefix = currency === 'IDR' ? 'Rp ' : `${currency} `;
    return `${num < 0 ? '-' : ''}${prefix}${Math.abs(num).toLocaleString('id-ID', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 0,
    })}`;
}

function formatDateId(iso: string | null): string {
    if (!iso) return 'Tanggal belum diketahui';
    const parsed = new Date(`${iso}T00:00:00`);
    if (Number.isNaN(parsed.getTime())) return iso;
    return parsed.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' });
}

function translateReason(reason: string | null): string | null {
    if (!reason) return null;
    return REASON_TRANSLATIONS[reason] ?? reason;
}

export default function Index({
    matches,
    accounts = [],
    categories = [],
    anomalies = [],
    transferCandidates = [],
    pagination,
}: ReconciliationPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const [hideAmounts] = useHideAmounts();
    const [pendingMatchIds, setPendingMatchIds] = useState<number[]>([]);
    const [dismissingAnomalies, setDismissingAnomalies] = useState(false);
    const dismissAnomalies = (keys: string[]) => {
        if (dismissingAnomalies) return;
        setDismissingAnomalies(true);
        const showError = () => { gooeyToast.error('Anomali belum berhasil disingkirkan', { description: 'Coba lagi setelah memeriksa koneksi.' }); };
        router.post('/reconciliation/anomalies/dismiss', { keys }, {
            preserveScroll: true,
            onSuccess: () => { gooeyToast.success('Anomali disingkirkan', { description: 'Riwayat transaksi tetap tersimpan.' }); },
            onError: showError,
            onHttpException: showError,
            onNetworkError: showError,
            onFinish: () => setDismissingAnomalies(false),
        });
    };
    const showCurrency = (currency: string, raw: string | null) => maskAmount(formatCurrency(currency, raw), hideAmounts);
    const [activeTab, setActiveTab] = useState<'all' | 'review' | 'resolved'>('all');
    const [search, setSearch] = useState('');
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [inspectedMatch, setInspectedMatch] = useState<ReconciliationMatchItemDto | null>(null);
    const [editTx, setEditTx] = useState<ReconciliationTransactionSummaryDto | null>(null);
    const [revealEditAmount, setRevealEditAmount] = useState(false);
    const [editForm, setEditForm] = useState({
        transaction_date: '',
        amount: '',
        description: '',
        financial_account_id: '',
        category_id: '',
        external_reference: '',
        notes: '',
    });
    const [savingEdit, setSavingEdit] = useState(false);

    const openInspector = (match: ReconciliationMatchItemDto) => {
        setInspectedMatch(match);
        setRevealEditAmount(false);
        const tx = match.matched_transaction ?? match.source_transaction ?? null;
        setEditTx(tx);
        if (tx) {
            setEditForm({
                transaction_date: tx.transaction_date ?? '',
                amount: tx.amount ?? '',
                description: tx.description ?? '',
                financial_account_id: tx.financial_account_id ? String(tx.financial_account_id) : '',
                category_id: tx.category_id ? String(tx.category_id) : '',
                external_reference: tx.external_reference ?? '',
                notes: tx.notes ?? '',
            });
        }
    };

    const closeInspector = () => {
        setInspectedMatch(null);
        setEditTx(null);
    };

    const submitEditTransaction = (e: React.FormEvent) => {
        e.preventDefault();
        if (!editTx) return;
        setSavingEdit(true);
        router.put(
            `/transactions/${editTx.id}`,
            {
                transaction_date: editForm.transaction_date || undefined,
                amount: editForm.amount || undefined,
                description: editForm.description || null,
                financial_account_id: editForm.financial_account_id ? Number(editForm.financial_account_id) : null,
                category_id: editForm.category_id ? Number(editForm.category_id) : null,
                external_reference: editForm.external_reference || null,
                notes: editForm.notes || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    closeInspector();
                },
                onFinish: () => {
                    setSavingEdit(false);
                },
            },
        );
    };

    const runMatchAction = (id: number, url: string, data: Record<string, number | string | boolean | null>, errorTitle: string) => {
        setPendingMatchIds((prev) => (prev.includes(id) ? prev : [...prev, id]));
        if (selectedId === id) {
            setSelectedId(null);
        }

        const revert = () => {
            setPendingMatchIds((prev) => prev.filter((item) => item !== id));
            gooeyToast.error(errorTitle, { description: 'Coba lagi setelah memeriksa koneksi.' });
        };

        router.post(url, data, {
            preserveScroll: true,
            preserveState: true,
            only: ['matches', 'pendingReviewCount', 'flash'],
            showProgress: false,
            onSuccess: () => {
                setPendingMatchIds((prev) => prev.filter((item) => item !== id));
            },
            onError: revert,
            onHttpException: revert,
            onNetworkError: revert,
        });
    };

    const approveMatch = (match: ReconciliationMatchItemDto) => {
        const targetId = match.matched_transaction_id ?? match.candidate_transaction_ids[0];
        if (!targetId) {
            return;
        }
        runMatchAction(
            match.id,
            `/reconciliation/matches/${match.id}/approve`,
            { target_transaction_id: targetId },
            'Duplikat belum berhasil dihubungkan',
        );
    };

    const createNewFromMatch = (id: number) => {
        runMatchAction(id, `/reconciliation/matches/${id}/create-new`, {}, 'Transaksi terpisah belum berhasil dibuat');
    };

    const rejectMatch = (id: number) => {
        runMatchAction(id, `/reconciliation/matches/${id}/reject`, {}, 'Item belum berhasil ditolak');
    };

    const reviewQueue = matches.filter((m) => m.status === 'needs_review' && !pendingMatchIds.includes(m.id));
    const resolvedMatches = matches.filter((m) => m.status !== 'needs_review');
    const exactCount = resolvedMatches.filter((m) => m.match_type === 'exact_duplicate' || m.status === 'auto_matched').length;
    const rejectedCount = resolvedMatches.filter((m) => m.status === 'rejected').length;

    const query = search.trim().toLowerCase();
    const filteredReview = reviewQueue.filter((m) => {
        if (!query) return true;
        const text = `${m.match_type} ${MATCH_LABELS[m.match_type] ?? ''} ${m.reason ?? ''} ${m.extraction_item?.merchant ?? ''} ${m.matched_transaction_id ?? ''}`.toLowerCase();
        return text.includes(query);
    });
    const filteredResolved = resolvedMatches.filter((m) => {
        if (!query) return true;
        const text = `${MATCH_LABELS[m.match_type] ?? m.match_type} ${m.extraction_item?.merchant ?? ''} ${m.matched_transaction_id ?? ''} ${m.reason ?? ''}`.toLowerCase();
        return text.includes(query);
    });

    const selectedReview = filteredReview.find((m) => m.id === selectedId) ?? filteredReview[0] ?? null;

    const formatConfidence = (raw: string | null) => {
        const num = Number(raw ?? 0);
        if (Number.isNaN(num)) return '—';
        return `${Math.round(num * 100)}%`;
    };

    const getMatchDate = (match: ReconciliationMatchItemDto): string | null =>
        match.extraction_item?.transaction_date
        ?? match.source_transaction?.transaction_date
        ?? match.matched_transaction?.transaction_date
        ?? match.extraction_item?.source_received_at?.slice(0, 10)
        ?? null;

    const getMatchTitle = (match: ReconciliationMatchItemDto): string => {
        if (match.extraction_item?.merchant) {
            return match.extraction_item.merchant;
        }
        if (match.extraction_item?.description) {
            return match.extraction_item.description;
        }
        if (match.source_transaction?.merchant_name) {
            return match.source_transaction.merchant_name;
        }
        if (match.matched_transaction?.merchant_name) {
            return match.matched_transaction.merchant_name;
        }
        if (match.matched_transaction?.description) {
            return match.matched_transaction.description;
        }
        if (match.extraction_item?.source_subject) {
            return match.extraction_item.source_subject;
        }
        return MATCH_LABELS[match.match_type] ?? match.match_type;
    };

    const TYPE_LABELS: Record<string, string> = {
        expense: 'Pengeluaran',
        income: 'Pemasukan',
        transfer: 'Transfer',
        refund: 'Refund',
    };

    return (
        <AppLayout title={t('reconciliation.title', activeLocale)} subtitle={t('reconciliation.subtitle', activeLocale)}>
            <Head title="Rekonsiliasi & Tinjauan" />

            <h1 className="sr-only">Rekonsiliasi dan antrean tinjauan</h1>

            <div className="flex flex-col gap-3.5 sm:gap-6">
                {anomalies.length > 0 && (
                    <section aria-labelledby="anomalies-heading" className="ui-card p-3.5 sm:p-5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <h2 id="anomalies-heading" className="text-title-md font-title">Deteksi anomali ({anomalies.length})</h2>
                            <button type="button" className="ui-btn-secondary min-h-10 text-xs" disabled={dismissingAnomalies} onClick={() => dismissAnomalies(anomalies.map((a) => a.key))}>Hapus semua</button>
                        </div>
                        <p className="mt-1 text-xs ui-muted">Menghapus peringatan tidak menghapus transaksi.</p>
                        <ul className="mt-3 space-y-2 text-body-sm">
                            {anomalies.map((a) => (
                                <li key={a.key} className="ui-card-subtle flex flex-wrap items-center justify-between gap-2 px-3 py-2">
                                    <span>{hideAmounts ? (a.type === 'duplicate_charge' ? 'Kemungkinan transaksi duplikat.' : 'Nominal transaksi tidak biasa.') : a.message}</span>
                                    <div className="flex items-center gap-2"><span className="rounded bg-stone-100 px-2 py-0.5 text-[11px] font-medium uppercase dark:bg-zinc-800">{a.severity} · {a.type}</span><button type="button" className="ui-btn-secondary min-h-10 text-xs" disabled={dismissingAnomalies} onClick={() => dismissAnomalies([a.key])} aria-label={`Hapus peringatan ${a.type} untuk transaksi ${a.transaction_ids.join(', ')}`}>Hapus</button></div>
                                </li>
                            ))}
                        </ul>
                    </section>
                )}

                {transferCandidates.length > 0 && (
                    <section aria-labelledby="transfers-heading" className="ui-card p-5">
                        <h2 id="transfers-heading" className="text-title-md font-title">
                            Kandidat transfer internal ({transferCandidates.length})
                        </h2>
                        <div className="mt-3 space-y-2">
                            {transferCandidates.map((tc) => (
                                <div key={`${tc.outgoing_id}-${tc.incoming_id}`} className="ui-card-subtle flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-body-sm">
                                    <span className="tabular-nums">
                                        Tx #{tc.outgoing_id} → Tx #{tc.incoming_id} · {showCurrency(tc.currency, tc.amount)} ({tc.day_diff} hari)
                                    </span>
                                    <button
                                        type="button"
                                        onClick={() => router.post('/reconciliation/transfers/link', { outgoing_id: tc.outgoing_id, incoming_id: tc.incoming_id }, { preserveScroll: true })}
                                        className="ui-btn-primary text-xs"
                                    >
                                        Tautkan transfer
                                    </button>
                                </div>
                            ))}
                        </div>
                    </section>
                )}

                {/* Summary Cards */}
                <section aria-label="Ringkasan Rekonsiliasi" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Perlu Tinjauan</span>
                        <p className="text-headline-md font-headline tabular-nums" style={{ color: reviewQueue.length > 0 ? 'var(--st-warning)' : undefined }}>
                            {reviewQueue.length} Item
                        </p>
                        <span className="text-body-sm ui-muted">Menunggu konfirmasi pemilik</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Kecocokan Selesai</span>
                        <p className="text-headline-md font-headline tabular-nums">{resolvedMatches.length} Baris</p>
                        <span className="text-body-sm ui-muted">Otomatis &amp; diselesaikan manual</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Duplikat Otomatis</span>
                        <p className="text-headline-md font-headline st-text-primary tabular-nums">{exactCount} Baris</p>
                        <span className="text-body-sm ui-muted">Dihubungkan tanpa input ganda</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Ditolak</span>
                        <p className="text-headline-md font-headline tabular-nums" style={{ color: rejectedCount > 0 ? 'var(--st-error)' : undefined }}>
                            {rejectedCount} Baris
                        </p>
                        <span className="text-body-sm ui-muted">Diabaikan dari pencocokan</span>
                    </article>
                </section>

                {/* Filter Tabs & Search Toolbar */}
                <section aria-label="Filter Antrean Rekonsiliasi" className="ui-card flex flex-wrap items-center justify-between gap-3 p-3">
                    <div className="flex flex-wrap items-center gap-1" role="tablist" aria-label="Status Rekonsiliasi">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'all'}
                            onClick={() => setActiveTab('all')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${activeTab === 'all' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Semua ({matches.length})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'review'}
                            onClick={() => setActiveTab('review')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${activeTab === 'review' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Perlu Tinjauan ({reviewQueue.length})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={activeTab === 'resolved'}
                            onClick={() => setActiveTab('resolved')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${activeTab === 'resolved' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Selesai ({resolvedMatches.length})
                        </button>
                    </div>

                    <div className="relative min-w-[220px] flex-1 sm:max-w-xs">
                        <span className="material-symbols-outlined pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-[18px] ui-muted" aria-hidden="true">
                            search
                        </span>
                        <input
                            id="reconciliation-search"
                            name="reconciliation_search"
                            type="search"
                            value={search}
                            onChange={(e) => setSearch(e.target.value)}
                            placeholder="Cari merchant atau transaksi..."
                            aria-label="Cari kecocokan rekonsiliasi"
                            className="ui-input min-h-9 py-1.5 pl-9 text-body-sm"
                        />
                    </div>
                </section>

                {/* Review Queue Master-Detail Workspace */}
                {(activeTab === 'all' || activeTab === 'review') && (
                    <section aria-labelledby="review-heading" className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-2">
                            <h2 id="review-heading" className="text-title-lg font-title">
                                Antrean butuh tinjauan ({filteredReview.length})
                            </h2>
                        </div>

                        {filteredReview.length === 0 ? (
                            <div className="ui-card flex items-center gap-3 p-5 text-body-md ui-muted">
                                <span className="material-symbols-outlined text-[20px] st-text-success" aria-hidden="true">verified_user</span>
                                <p>Tidak ada kecocokan ambigu yang menunggu tinjauan.</p>
                            </div>
                        ) : (
                            <div className="grid grid-cols-1 items-start gap-4 xl:grid-cols-12">
                                {/* Left Column: Queue List */}
                                <div className="flex flex-col gap-3 xl:col-span-5">
                                    {filteredReview.map((match) => {
                                        const isSelected = selectedReview?.id === match.id;
                                        const primaryRef = match.matched_transaction_id ?? match.candidate_transaction_ids[0];
                                        return (
                                            <article
                                                key={match.id}
                                                role="button"
                                                tabIndex={0}
                                                aria-selected={isSelected}
                                                onClick={() => setSelectedId(match.id)}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter' || e.key === ' ') {
                                                        e.preventDefault();
                                                        setSelectedId(match.id);
                                                    }
                                                }}
                                                className={`ui-card flex flex-col gap-2 p-4 transition-colors ${isSelected ? 'border-2' : 'hover:bg-[var(--st-surface-low)]'}`}
                                                style={isSelected ? { borderColor: 'var(--st-primary)' } : undefined}
                                            >
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0">
                                                        <p className="truncate text-title-md font-title">
                                                            {getMatchTitle(match)}
                                                        </p>
                                                        <p className="mt-0.5 text-body-sm ui-muted tabular-nums">
                                                            {formatDateId(getMatchDate(match))}
                                                            {primaryRef ? ` • Kandidat #${primaryRef}` : ''}
                                                        </p>
                                                        {(match.extraction_item?.source_subject || match.extraction_item?.description) && (
                                                            <p className="mt-0.5 truncate text-body-sm ui-muted">
                                                                {match.extraction_item?.description || match.extraction_item?.source_subject}
                                                            </p>
                                                        )}
                                                    </div>
                                                    <span className="shrink-0 font-mono text-mono-md font-semibold tabular-nums">
                                                        {match.extraction_item
                                                            ? showCurrency(match.extraction_item.currency, match.extraction_item.amount)
                                                            : '—'}
                                                    </span>
                                                </div>

                                                <div className="st-border flex flex-wrap items-center justify-between gap-2 border-t pt-2">
                                                    <span className="st-badge-warning inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-label-sm font-label">
                                                        <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: 'var(--st-warning)' }} aria-hidden="true" />
                                                        Perlu tinjauan
                                                    </span>
                                                    <span className="font-mono text-mono-sm ui-muted tabular-nums">
                                                        Kecocokan {formatConfidence(match.confidence)}
                                                    </span>
                                                </div>
                                            </article>
                                        );
                                    })}
                                </div>

                                {/* Right Column: Sticky Detail Inspection Card */}
                                {selectedReview && (
                                    <article className="ui-card flex flex-col gap-5 p-6 xl:sticky xl:top-24 xl:col-span-7">
                                        <header className="st-border flex flex-wrap items-start justify-between gap-3 border-b pb-4">
                                            <div className="flex flex-col gap-1">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <h3 className="text-headline-md font-headline">
                                                        {getMatchTitle(selectedReview)}
                                                    </h3>
                                                    <span className="st-badge-warning inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-label-sm font-label">
                                                        <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: 'var(--st-warning)' }} aria-hidden="true" />
                                                        Perlu tinjauan
                                                    </span>
                                                </div>
                                                <p className="text-body-sm ui-muted">
                                                    Tipe: <span className="font-medium">{MATCH_LABELS[selectedReview.match_type] ?? selectedReview.match_type}</span> • Kandidat transaksi:{' '}
                                                    <span className="font-mono tabular-nums">
                                                        {selectedReview.candidate_transaction_ids.map((id) => `#${id}`).join(', ') || 'Tidak ada'}
                                                    </span>
                                                </p>
                                            </div>
                                            {selectedReview.extraction_item && (
                                                <span className="font-headline text-headline-md tabular-nums">
                                                    {showCurrency(selectedReview.extraction_item.currency, selectedReview.extraction_item.amount)}
                                                </span>
                                            )}
                                        </header>

                                        {selectedReview.reason && (
                                            <div className="st-badge-warning flex items-start gap-3 rounded-lg p-3.5">
                                                <span className="material-symbols-outlined mt-0.5 shrink-0 text-[20px]" aria-hidden="true">info</span>
                                                <div>
                                                    <p className="text-label-md font-label">Alasan Masuk Antrean Review</p>
                                                    <p className="mt-0.5 text-body-sm">{translateReason(selectedReview.reason)}</p>
                                                </div>
                                            </div>
                                        )}

                                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                                            {/* Left: New / Incoming Item */}
                                            <div className="ui-card-subtle flex flex-col gap-3 p-4">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-label-md font-label">Data baru (email / ekstraksi)</span>
                                                    {selectedReview.extraction_item && (
                                                        <span className="font-mono text-mono-sm font-semibold tabular-nums">
                                                            {showCurrency(selectedReview.extraction_item.currency, selectedReview.extraction_item.amount)}
                                                        </span>
                                                    )}
                                                </div>

                                                <dl className="grid grid-cols-1 gap-2.5 text-body-sm">
                                                    <div>
                                                        <dt className="text-label-sm ui-muted">Merchant / Keterangan</dt>
                                                        <dd className="mt-0.5 font-medium">
                                                            {selectedReview.extraction_item?.merchant || selectedReview.source_transaction?.merchant_name || '—'}
                                                            {selectedReview.extraction_item?.description && selectedReview.extraction_item.description !== selectedReview.extraction_item.merchant && (
                                                                <span className="block font-normal ui-muted">{selectedReview.extraction_item.description}</span>
                                                            )}
                                                        </dd>
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Tanggal</dt>
                                                            <dd className="mt-0.5 font-mono text-mono-sm tabular-nums">
                                                                {formatDateId(selectedReview.extraction_item?.transaction_date ?? selectedReview.source_transaction?.transaction_date ?? null)}
                                                            </dd>
                                                        </div>
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Tipe</dt>
                                                            <dd className="mt-0.5">
                                                                {TYPE_LABELS[selectedReview.extraction_item?.transaction_type ?? selectedReview.source_transaction?.transaction_type ?? ''] ?? '—'}
                                                            </dd>
                                                        </div>
                                                    </div>
                                                    <div className="grid grid-cols-2 gap-2">
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Metode / Rekening</dt>
                                                            <dd className="mt-0.5">{selectedReview.extraction_item?.payment_method || selectedReview.source_transaction?.account_name || '—'}</dd>
                                                        </div>
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Kategori</dt>
                                                            <dd className="mt-0.5">{selectedReview.extraction_item?.suggested_category || selectedReview.source_transaction?.category_name || '—'}</dd>
                                                        </div>
                                                    </div>
                                                    <div>
                                                        <dt className="text-label-sm ui-muted">Referensi Eksternal</dt>
                                                        <dd className="mt-0.5 break-all font-mono text-mono-sm">
                                                            {selectedReview.extraction_item?.reference || selectedReview.source_transaction?.external_reference || '—'}
                                                        </dd>
                                                    </div>
                                                    {(selectedReview.extraction_item?.source_subject || selectedReview.extraction_item?.source_sender || selectedReview.extraction_item?.document_name) && (
                                                        <div className="st-border border-t pt-2.5">
                                                            <dt className="text-label-sm ui-muted">Sumber Bukti</dt>
                                                            <dd className="mt-0.5 space-y-0.5">
                                                                {selectedReview.extraction_item.source_subject && (
                                                                    <p className="font-medium break-words">{selectedReview.extraction_item.source_subject}</p>
                                                                )}
                                                                {selectedReview.extraction_item.source_sender && (
                                                                    <p className="text-body-sm ui-muted break-all">Dari: {selectedReview.extraction_item.source_sender}</p>
                                                                )}
                                                                {selectedReview.extraction_item.source_received_at && (
                                                                    <p className="font-mono text-mono-sm ui-muted tabular-nums">
                                                                        Diterima: {new Date(selectedReview.extraction_item.source_received_at).toLocaleString('id-ID')}
                                                                    </p>
                                                                )}
                                                                {selectedReview.extraction_item.document_name && (
                                                                    <p className="text-body-sm ui-muted break-all">Dokumen: {selectedReview.extraction_item.document_name}</p>
                                                                )}
                                                                {selectedReview.extraction_item.source_snippet && (
                                                                    <p className="mt-1 rounded border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] p-2 text-body-sm ui-muted break-words">
                                                                        {selectedReview.extraction_item.source_snippet}
                                                                    </p>
                                                                )}
                                                            </dd>
                                                        </div>
                                                    )}
                                                </dl>
                                                {(selectedReview.extraction_item?.line_items?.length ?? 0) > 0 && (
                                                    <div className="border-t pt-2 text-body-sm">
                                                        <p className="font-semibold">Rincian pembelian</p>
                                                        {selectedReview.extraction_item?.line_items?.map((item, index) => (
                                                            <div key={`${index}-${item.name}`} className="flex justify-between gap-4 py-1">
                                                                <span>{item.name}</span><span>{showCurrency(item.currency, item.amount)}</span>
                                                            </div>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>

                                            {/* Right: Existing Matched Transaction */}
                                            <div className="ui-card-subtle flex flex-col gap-3 p-4">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-label-md font-label">
                                                        Transaksi tercatat {selectedReview.matched_transaction_id ? `#${selectedReview.matched_transaction_id}` : ''}
                                                    </span>
                                                    {selectedReview.matched_transaction && (
                                                        <span className="font-mono text-mono-sm font-semibold tabular-nums">
                                                            {showCurrency(selectedReview.matched_transaction.currency_code, selectedReview.matched_transaction.amount)}
                                                        </span>
                                                    )}
                                                </div>

                                                {selectedReview.matched_transaction ? (
                                                    <dl className="grid grid-cols-1 gap-2.5 text-body-sm">
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Merchant / Keterangan</dt>
                                                            <dd className="mt-0.5 font-medium">
                                                                {selectedReview.matched_transaction.merchant_name || selectedReview.matched_transaction.description || '—'}
                                                                {selectedReview.matched_transaction.description && selectedReview.matched_transaction.description !== selectedReview.matched_transaction.merchant_name && (
                                                                    <span className="block font-normal ui-muted">{selectedReview.matched_transaction.description}</span>
                                                                )}
                                                            </dd>
                                                        </div>
                                                        <div className="grid grid-cols-2 gap-2">
                                                            <div>
                                                                <dt className="text-label-sm ui-muted">Tanggal</dt>
                                                                <dd className="mt-0.5 font-mono text-mono-sm tabular-nums">
                                                                    {formatDateId(selectedReview.matched_transaction.transaction_date)}
                                                                </dd>
                                                            </div>
                                                            <div>
                                                                <dt className="text-label-sm ui-muted">Tipe</dt>
                                                                <dd className="mt-0.5">
                                                                    {TYPE_LABELS[selectedReview.matched_transaction.transaction_type] ?? selectedReview.matched_transaction.transaction_type}
                                                                </dd>
                                                            </div>
                                                        </div>
                                                        <div className="grid grid-cols-2 gap-2">
                                                            <div>
                                                                <dt className="text-label-sm ui-muted">Rekening</dt>
                                                                <dd className="mt-0.5">{selectedReview.matched_transaction.account_name || 'Belum ditetapkan'}</dd>
                                                            </div>
                                                            <div>
                                                                <dt className="text-label-sm ui-muted">Kategori</dt>
                                                                <dd className="mt-0.5">{selectedReview.matched_transaction.category_name || '—'}</dd>
                                                            </div>
                                                        </div>
                                                        <div>
                                                            <dt className="text-label-sm ui-muted">Referensi Eksternal</dt>
                                                            <dd className="mt-0.5 break-all font-mono text-mono-sm">
                                                                {selectedReview.matched_transaction.external_reference || '—'}
                                                            </dd>
                                                        </div>
                                                        <div className="st-border flex flex-wrap items-center gap-4 border-t pt-2.5">
                                                            <button
                                                                type="button"
                                                                onClick={() => openInspector(selectedReview)}
                                                                className="st-text-primary inline-flex items-center gap-1 text-label-md font-semibold hover:underline"
                                                            >
                                                                <span className="material-symbols-outlined text-[16px]" aria-hidden="true">edit</span>
                                                                <span>Edit detail transaksi #{selectedReview.matched_transaction.id}</span>
                                                            </button>
                                                            <Link
                                                                href={`/transactions?transaction=${selectedReview.matched_transaction.id}`}
                                                                className="inline-flex items-center gap-1 text-label-md ui-muted hover:underline"
                                                            >
                                                                <span>Lihat transaksi</span>
                                                                <span className="material-symbols-outlined text-[16px]" aria-hidden="true">open_in_new</span>
                                                            </Link>
                                                        </div>
                                                    </dl>
                                                ) : (
                                                    <p className="text-body-sm ui-muted">
                                                        Detail transaksi kandidat belum tersedia.
                                                    </p>
                                                )}
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-2 text-body-sm ui-muted">
                                            <span>
                                                Tingkat kecocokan:{' '}
                                                <span className="font-mono font-semibold text-[var(--st-on-surface)] tabular-nums">
                                                    {formatConfidence(selectedReview.confidence)}
                                                </span>
                                            </span>
                                            <span>
                                                Kandidat: <span className="font-mono tabular-nums">{selectedReview.candidate_transaction_ids.map((id) => `#${id}`).join(', ') || '—'}</span>
                                            </span>
                                        </div>

                                        <footer className="st-border flex flex-wrap items-center justify-end gap-2 border-t pt-4">
                                            <button type="button" onClick={() => rejectMatch(selectedReview.id)} className="ui-btn-danger text-label-md">
                                                Tolak
                                            </button>
                                            <button type="button" onClick={() => createNewFromMatch(selectedReview.id)} className="ui-btn-secondary text-label-md">
                                                Buat transaksi terpisah
                                            </button>
                                            <button type="button" onClick={() => approveMatch(selectedReview)} className="ui-btn-primary text-label-md">
                                                Hubungkan sebagai duplikat
                                            </button>
                                        </footer>
                                    </article>
                                )}
                            </div>
                        )}
                    </section>
                )}

                {/* Resolved Matches Table */}
                {(activeTab === 'all' || activeTab === 'resolved') && (
                    <section aria-labelledby="history-heading" className="flex flex-col gap-3">
                        <div className="flex items-center justify-between gap-2">
                            <h2 id="history-heading" className="text-title-lg font-title">
                                Kecocokan selesai ({filteredResolved.length})
                            </h2>
                            <span className="text-body-sm ui-muted">Riwayat pencocokan otomatis &amp; manual</span>
                        </div>

                        {filteredResolved.length === 0 ? (
                            <div className="ui-card p-5 text-body-md ui-muted">
                                Belum ada kecocokan yang diselesaikan.
                            </div>
                        ) : (
                            <div className="ui-card w-full overflow-x-auto">
                                <table className="w-full border-collapse text-left">
                                    <thead className="st-border border-b" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                        <tr>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Tanggal</th>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Tipe Pencocokan</th>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Merchant / Sumber</th>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Transaksi</th>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Nominal</th>
                                            <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Kecocokan</th>
                                            <th scope="col" className="px-4 py-3 text-right text-label-md font-label ui-muted">Status</th>
                                        </tr>
                                    </thead>
                                    <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                        {filteredResolved.map((match) => {
                                            const rowAmount = match.extraction_item?.amount ?? match.matched_transaction?.amount ?? match.source_transaction?.amount ?? null;
                                            const rowCurrency = match.extraction_item?.currency ?? match.matched_transaction?.currency_code ?? match.source_transaction?.currency_code ?? 'IDR';
                                            const rowLabel = match.extraction_item?.merchant
                                                ?? match.matched_transaction?.merchant_name
                                                ?? match.matched_transaction?.description
                                                ?? match.extraction_item?.description
                                                ?? match.extraction_item?.source_subject
                                                ?? '—';

                                            return (
                                                <tr
                                                    key={match.id}
                                                    tabIndex={0}
                                                    onClick={() => openInspector(match)}
                                                    onKeyDown={(e) => {
                                                        if (e.key === 'Enter' || e.key === ' ') {
                                                            e.preventDefault();
                                                            openInspector(match);
                                                        }
                                                    }}
                                                    className="st-border cursor-pointer transition-colors hover:bg-[var(--st-surface-low)] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-inset focus-visible:ring-[var(--st-primary)]"
                                                >
                                                    <td className="px-4 py-3 text-body-sm ui-muted tabular-nums whitespace-nowrap">
                                                        {formatDateId(getMatchDate(match))}
                                                    </td>
                                                    <td className="px-4 py-3 text-title-md font-title whitespace-nowrap">
                                                        {MATCH_LABELS[match.match_type] ?? match.match_type}
                                                    </td>
                                                    <td className="max-w-[260px] truncate px-4 py-3 text-body-sm" title={rowLabel}>
                                                        {rowLabel}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-mono-sm ui-muted tabular-nums whitespace-nowrap">
                                                        {match.matched_transaction_id ? `Transaksi #${match.matched_transaction_id}` : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-mono-sm tabular-nums whitespace-nowrap">
                                                        {rowAmount !== null ? showCurrency(rowCurrency, rowAmount) : '—'}
                                                    </td>
                                                    <td className="px-4 py-3 font-mono text-mono-sm ui-muted tabular-nums whitespace-nowrap">
                                                        {formatConfidence(match.confidence)}
                                                    </td>
                                                    <td className="px-4 py-3 text-right whitespace-nowrap">
                                                        <span className={`${match.status === 'rejected' ? 'st-badge-error' : 'st-badge-success'} inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-label-sm font-label`}>
                                                            <span
                                                                className="h-1.5 w-1.5 rounded-full shrink-0"
                                                                style={{ backgroundColor: match.status === 'rejected' ? 'var(--st-error)' : 'var(--st-success)' }}
                                                                aria-hidden="true"
                                                            />
                                                            {MATCH_STATUS_LABELS[match.status] ?? match.status}
                                                        </span>
                                                    </td>
                                                </tr>
                                            );
                                        })}
                                    </tbody>
                                </table>

                                {pagination && pagination.last_page > 1 && (
                                    <nav
                                        aria-label="Navigasi halaman rekonsiliasi"
                                        className="st-border flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-body-sm"
                                        style={{ backgroundColor: 'var(--st-surface-low)' }}
                                    >
                                        <span className="ui-muted tabular-nums">
                                            Menampilkan {pagination.from ?? 0}–{pagination.to ?? 0} dari {pagination.total} riwayat
                                        </span>
                                        <div className="flex items-center gap-2">
                                            <button
                                                type="button"
                                                disabled={pagination.current_page <= 1}
                                                onClick={() => router.get('/reconciliation', { page: pagination.current_page - 1 }, { preserveScroll: true })}
                                                className="ui-btn-secondary min-h-9 px-3 text-label-md"
                                            >
                                                Sebelumnya
                                            </button>
                                            <span className="px-2 font-mono text-mono-sm ui-muted tabular-nums">
                                                Halaman {pagination.current_page} / {pagination.last_page}
                                            </span>
                                            <button
                                                type="button"
                                                disabled={pagination.current_page >= pagination.last_page}
                                                onClick={() => router.get('/reconciliation', { page: pagination.current_page + 1 }, { preserveScroll: true })}
                                                className="ui-btn-secondary min-h-9 px-3 text-label-md"
                                            >
                                                Berikutnya
                                            </button>
                                        </div>
                                    </nav>
                                )}
                            </div>
                        )}
                    </section>
                )}
            </div>

            {/* Detail & Edit Drawer Modal */}
            {inspectedMatch && (
                <div
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="inspector-title"
                    className="fixed inset-0 z-50 flex justify-end bg-black/50 backdrop-blur-[1px]"
                    onClick={closeInspector}
                >
                    <div
                        className="flex h-full w-full max-w-[640px] flex-col border-l border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] shadow-xl"
                        onClick={(e) => e.stopPropagation()}
                    >
                        <header className="st-border flex items-start justify-between gap-4 border-b px-5 py-4">
                            <div className="min-w-0">
                                <h2 id="inspector-title" className="truncate font-headline text-headline-md">
                                    {getMatchTitle(inspectedMatch)}
                                </h2>
                                <p className="mt-0.5 text-body-sm ui-muted">
                                    {MATCH_LABELS[inspectedMatch.match_type] ?? inspectedMatch.match_type}
                                    {inspectedMatch.matched_transaction_id ? ` • Transaksi #${inspectedMatch.matched_transaction_id}` : ''}
                                    {` • Kecocokan ${formatConfidence(inspectedMatch.confidence)}`}
                                </p>
                            </div>
                            <button
                                type="button"
                                onClick={closeInspector}
                                aria-label="Tutup detail"
                                className="ui-btn-secondary h-9 w-9 min-h-9 shrink-0 px-0"
                            >
                                <span className="material-symbols-outlined text-[18px]" aria-hidden="true">close</span>
                            </button>
                        </header>

                        <div className="flex-1 space-y-6 overflow-y-auto px-5 py-5">
                            {/* Source email / extraction evidence */}
                            {inspectedMatch.extraction_item && (
                                <section className="ui-card-subtle space-y-3 p-4">
                                    <h3 className="text-label-md font-label">Bukti email / ekstraksi</h3>
                                    <dl className="grid grid-cols-1 gap-2.5 text-body-sm sm:grid-cols-2">
                                        <div>
                                            <dt className="text-label-sm ui-muted">Merchant</dt>
                                            <dd className="mt-0.5 font-medium">{inspectedMatch.extraction_item.merchant || '—'}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-label-sm ui-muted">Nominal</dt>
                                            <dd className="mt-0.5 font-mono font-semibold tabular-nums">
                                                {showCurrency(inspectedMatch.extraction_item.currency, inspectedMatch.extraction_item.amount)}
                                            </dd>
                                        </div>
                                        <div>
                                            <dt className="text-label-sm ui-muted">Tanggal</dt>
                                            <dd className="mt-0.5 font-mono tabular-nums">{formatDateId(inspectedMatch.extraction_item.transaction_date)}</dd>
                                        </div>
                                        <div>
                                            <dt className="text-label-sm ui-muted">Metode / Kategori saran</dt>
                                            <dd className="mt-0.5">
                                                {[inspectedMatch.extraction_item.payment_method, inspectedMatch.extraction_item.suggested_category].filter(Boolean).join(' • ') || '—'}
                                            </dd>
                                        </div>
                                        {inspectedMatch.extraction_item.source_subject && (
                                            <div className="sm:col-span-2">
                                                <dt className="text-label-sm ui-muted">Subjek Email</dt>
                                                <dd className="mt-0.5 font-medium break-words">{inspectedMatch.extraction_item.source_subject}</dd>
                                            </div>
                                        )}
                                        {inspectedMatch.extraction_item.source_sender && (
                                            <div className="sm:col-span-2">
                                                <dt className="text-label-sm ui-muted">Pengirim</dt>
                                                <dd className="mt-0.5 break-all">{inspectedMatch.extraction_item.source_sender}</dd>
                                            </div>
                                        )}
                                        {inspectedMatch.extraction_item.source_snippet && (
                                            <div className="sm:col-span-2">
                                                <dt className="text-label-sm ui-muted">Cuplikan Email</dt>
                                                <dd className="mt-1 rounded border border-[var(--st-outline-variant)] bg-[var(--st-surface-lowest)] p-2.5 text-body-sm ui-muted break-words">
                                                    {inspectedMatch.extraction_item.source_snippet}
                                                </dd>
                                            </div>
                                        )}
                                    </dl>
                                </section>
                            )}

                            {/* Editable transaction form */}
                            {editTx ? (
                                <section className="space-y-4">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-title-md font-title">Edit Transaksi #{editTx.id}</h3>
                                        <Link
                                            href={`/transactions?transaction=${editTx.id}`}
                                            className="st-text-primary inline-flex items-center gap-1 text-label-md font-semibold hover:underline"
                                        >
                                            <span>Buka di Transaksi</span>
                                            <span className="material-symbols-outlined text-[16px]" aria-hidden="true">open_in_new</span>
                                        </Link>
                                    </div>

                                    {editTx.status === 'posted' || editTx.status === 'reversed' ? (
                                        <div className="st-badge-warning rounded-lg p-3 text-body-sm">
                                            Transaksi berstatus <strong>{editTx.status}</strong> tidak dapat diedit langsung untuk menjaga integritas jurnal double-entry. Gunakan pembalikan (reversal) di halaman Transaksi.
                                        </div>
                                    ) : (
                                        <form onSubmit={submitEditTransaction} className="space-y-4">
                                            <div>
                                                <label htmlFor="edit-description" className="ui-label">Deskripsi / Merchant</label>
                                                <input
                                                    id="edit-description"
                                                    type="text"
                                                    value={editForm.description}
                                                    onChange={(e) => setEditForm((f) => ({ ...f, description: e.target.value }))}
                                                    className="ui-input mt-1"
                                                    placeholder="Contoh: Alfamart QRIS"
                                                />
                                            </div>

                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div>
                                                    <div className="flex items-center justify-between gap-2">
                                                        <label htmlFor="edit-amount" className="ui-label">Nominal ({editTx.currency_code})</label>
                                                        {hideAmounts && (
                                                            <button
                                                                type="button"
                                                                onClick={() => setRevealEditAmount((v) => !v)}
                                                                className="text-xs font-medium st-text-primary hover:underline"
                                                            >
                                                                {revealEditAmount ? 'Sembunyikan' : 'Tampilkan'}
                                                            </button>
                                                        )}
                                                    </div>
                                                    <input
                                                        id="edit-amount"
                                                        type={hideAmounts && !revealEditAmount ? 'password' : 'number'}
                                                        step="0.01"
                                                        min="0.01"
                                                        required
                                                        value={editForm.amount}
                                                        onChange={(e) => setEditForm((f) => ({ ...f, amount: e.target.value }))}
                                                        className="ui-input mt-1 font-mono tabular-nums"
                                                    />
                                                </div>
                                                <div>
                                                    <label htmlFor="edit-date" className="ui-label">Tanggal</label>
                                                    <input
                                                        id="edit-date"
                                                        type="date"
                                                        required
                                                        value={editForm.transaction_date}
                                                        onChange={(e) => setEditForm((f) => ({ ...f, transaction_date: e.target.value }))}
                                                        className="ui-input mt-1 font-mono tabular-nums"
                                                    />
                                                </div>
                                            </div>

                                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                                <div>
                                                    <label htmlFor="edit-account" className="ui-label">Rekening</label>
                                                    <select
                                                        id="edit-account"
                                                        value={editForm.financial_account_id}
                                                        onChange={(e) => setEditForm((f) => ({ ...f, financial_account_id: e.target.value }))}
                                                        className="ui-select mt-1"
                                                    >
                                                        <option value="">Belum ditetapkan</option>
                                                        {accounts.map((acc) => (
                                                            <option key={acc.id} value={String(acc.id)}>
                                                                {acc.name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div>
                                                    <label htmlFor="edit-category" className="ui-label">Kategori</label>
                                                    <select
                                                        id="edit-category"
                                                        value={editForm.category_id}
                                                        onChange={(e) => setEditForm((f) => ({ ...f, category_id: e.target.value }))}
                                                        className="ui-select mt-1"
                                                    >
                                                        <option value="">Tanpa kategori</option>
                                                        {categories.map((cat) => (
                                                            <option key={cat.id} value={String(cat.id)}>
                                                                {cat.name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                            </div>

                                            <div>
                                                <label htmlFor="edit-reference" className="ui-label">Referensi Eksternal</label>
                                                <input
                                                    id="edit-reference"
                                                    type="text"
                                                    value={editForm.external_reference}
                                                    onChange={(e) => setEditForm((f) => ({ ...f, external_reference: e.target.value }))}
                                                    className="ui-input mt-1 font-mono"
                                                />
                                            </div>

                                            <div>
                                                <label htmlFor="edit-notes" className="ui-label">Catatan</label>
                                                <textarea
                                                    id="edit-notes"
                                                    rows={3}
                                                    value={editForm.notes}
                                                    onChange={(e) => setEditForm((f) => ({ ...f, notes: e.target.value }))}
                                                    className="ui-input mt-1 min-h-20"
                                                    placeholder="Catatan tambahan..."
                                                />
                                            </div>

                                            <div className="st-border flex items-center justify-end gap-2 border-t pt-4">
                                                <button type="button" onClick={closeInspector} className="ui-btn-secondary">
                                                    Batal
                                                </button>
                                                <button type="submit" disabled={savingEdit} className="ui-btn-primary">
                                                    {savingEdit ? 'Menyimpan...' : 'Simpan perubahan'}
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </section>
                            ) : (
                                <p className="text-body-sm ui-muted">Tidak ada transaksi tertaut yang dapat diedit pada baris ini.</p>
                            )}
                        </div>
                    </div>
                </div>
            )}
        </AppLayout>
    );
}
