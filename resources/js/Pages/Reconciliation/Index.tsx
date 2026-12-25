import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type { ReconciliationMatchItemDto } from '@/types/reconciliation';

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface ReconciliationPageProps {
    matches: ReconciliationMatchItemDto[];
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

export default function Index({ matches, pagination }: ReconciliationPageProps) {
    const [activeTab, setActiveTab] = useState<'all' | 'review' | 'resolved'>('all');
    const [search, setSearch] = useState('');
    const [selectedId, setSelectedId] = useState<number | null>(null);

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
        <AppLayout title="Inbox & Review" subtitle="Tinjau transaksi ambigu dan pantau riwayat pencocokan otomatis">
            <Head title="Rekonsiliasi & Tinjauan" />

            <h1 className="sr-only">Rekonsiliasi dan antrean tinjauan</h1>

            <div className="flex flex-col gap-6">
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
                                                            ? formatCurrency(match.extraction_item.currency, match.extraction_item.amount)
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
                                                    {formatCurrency(selectedReview.extraction_item.currency, selectedReview.extraction_item.amount)}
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
                                                            {formatCurrency(selectedReview.extraction_item.currency, selectedReview.extraction_item.amount)}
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
                                            </div>

                                            {/* Right: Existing Matched Transaction */}
                                            <div className="ui-card-subtle flex flex-col gap-3 p-4">
                                                <div className="flex items-center justify-between gap-2">
                                                    <span className="text-label-md font-label">
                                                        Transaksi tercatat {selectedReview.matched_transaction_id ? `#${selectedReview.matched_transaction_id}` : ''}
                                                    </span>
                                                    {selectedReview.matched_transaction && (
                                                        <span className="font-mono text-mono-sm font-semibold tabular-nums">
                                                            {formatCurrency(selectedReview.matched_transaction.currency_code, selectedReview.matched_transaction.amount)}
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
                                                        <div className="st-border border-t pt-2.5">
                                                            <Link
                                                                href={`/transactions?transaction=${selectedReview.matched_transaction.id}`}
                                                                className="st-text-primary inline-flex items-center gap-1 text-label-md font-semibold hover:underline"
                                                            >
                                                                <span>Lihat transaksi #{selectedReview.matched_transaction.id}</span>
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
                                        {filteredResolved.map((match) => (
                                            <tr key={match.id} className="st-border transition-colors hover:bg-[var(--st-surface-low)]">
                                                <td className="px-4 py-3 text-body-sm ui-muted tabular-nums whitespace-nowrap">
                                                    {formatDateId(match.extraction_item?.transaction_date ?? null)}
                                                </td>
                                                <td className="px-4 py-3 text-title-md font-title whitespace-nowrap">
                                                    {MATCH_LABELS[match.match_type] ?? match.match_type}
                                                </td>
                                                <td className="px-4 py-3 text-body-sm ui-muted">
                                                    {match.extraction_item?.merchant ?? '—'}
                                                </td>
                                                <td className="px-4 py-3 font-mono text-mono-sm ui-muted tabular-nums whitespace-nowrap">
                                                    {match.matched_transaction_id ? `Transaksi #${match.matched_transaction_id}` : '—'}
                                                </td>
                                                <td className="px-4 py-3 font-mono text-mono-sm tabular-nums whitespace-nowrap">
                                                    {match.extraction_item
                                                        ? formatCurrency(match.extraction_item.currency, match.extraction_item.amount)
                                                        : '—'}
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
                                        ))}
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
        </AppLayout>
    );
}
