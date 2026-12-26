import { Head, router, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import type { AiUsageSummary, ExtractionResultDto } from '@/types/ai';
import type { DocumentItem } from '@/types/documents';
import type { SharedInertiaProps } from '@/types/identity';

export interface AiPageProps {
    aiEnabled: boolean;
    provider: string;
    model: string;
    usage: AiUsageSummary;
    extractions: ExtractionResultDto[];
    documents: DocumentItem[];
}

export default function Index({
    aiEnabled,
    provider,
    model,
    usage,
    extractions,
    documents,
}: AiPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const runExtraction = (documentId: number) => {
        router.post(`/ai/documents/${documentId}/extract`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout title={t('ai.title', activeLocale)} subtitle={t('ai.subtitle', activeLocale)}>
            <Head title={t('ai.title', activeLocale)} />

            <h1 className="sr-only">{t('ai.title', activeLocale)}</h1>

            <section aria-labelledby="ai-status-heading" className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div className="ui-card p-4">
                    <h2 id="ai-status-heading" className="text-xs font-medium ui-muted">
                        {t('ai.mode', activeLocale)}
                    </h2>
                    <p className="mt-1 text-base font-semibold">
                        {aiEnabled ? `Aktif (${provider}: ${model})` : t('ai.mode_disabled', activeLocale)}
                    </p>
                </div>

                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">{t('ai.daily_requests', activeLocale)}</p>
                    <p className="mt-1 text-base font-semibold tabular-nums">
                        {usage.requests} / {usage.daily_request_limit}
                    </p>
                </div>

                <div className="ui-card p-4">
                    <p className="text-xs font-medium ui-muted">{t('ai.daily_tokens', activeLocale)}</p>
                    <p className="mt-1 text-base font-semibold tabular-nums">
                        {usage.tokens} / {usage.daily_token_limit}
                    </p>
                </div>
            </section>

            <section aria-labelledby="run-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="run-heading" className="text-base font-semibold">
                    Ekstrak dari dokumen terunggah
                </h2>

                {documents.length === 0 ? (
                    <p className="mt-3 text-sm ui-muted">
                        Belum ada dokumen diunggah. Unggah dokumen terlebih dahulu di halaman Dokumen.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {documents.map((doc) => (
                            <li key={doc.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="min-w-0">
                                    <p className="truncate text-sm font-medium">{doc.original_filename}</p>
                                    <p className="text-xs ui-muted">
                                        {doc.document_type} · Status: {doc.status}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => runExtraction(doc.id)}
                                    className="ui-btn-primary shrink-0 text-xs"
                                >
                                    Ekstrak kandidat
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="results-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="results-heading" className="text-base font-semibold">
                    Hasil ekstraksi ({extractions.length})
                </h2>

                {extractions.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">Belum ada hasil ekstraksi tercatat.</p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {extractions.map((res) => (
                            <li key={res.id} className="py-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-semibold">
                                        #{res.id} · {res.provider} ({res.model})
                                    </p>
                                    <span className="rounded-lg border border-stone-200 bg-stone-100 px-2.5 py-1 text-xs font-medium text-stone-700 dark:border-white/[0.08] dark:bg-white/[0.05] dark:text-zinc-200">
                                        {({ valid: 'Valid', skipped_ai_disabled: 'Dilewati', failed: 'Gagal', invalid: 'Tidak valid' } as Record<string, string>)[res.validation_status] ?? res.validation_status}
                                    </span>
                                </div>

                                {res.error_message && (
                                    <p
                                        role={res.validation_status === 'skipped_ai_disabled' ? undefined : 'alert'}
                                        className={res.validation_status === 'skipped_ai_disabled' ? 'mt-1 text-xs ui-muted' : 'mt-1 text-xs text-red-800 dark:text-red-300'}
                                    >
                                        {res.error_code === 'NO_TEMPLATE'
                                            ? 'Format email tidak dikenali sebagai transaksi oleh template.'
                                            : `${res.error_code ? `${res.error_code}: ` : ''}${res.error_message}`}
                                    </p>
                                )}

                                {res.validation_errors.length > 0 && (
                                    <p role="alert" className="mt-1 text-xs text-red-800 dark:text-red-300">
                                        Validasi: {res.validation_errors.join(', ')}
                                    </p>
                                )}

                                {(res.items ?? []).map((item) => (
                                    <div key={item.id} className="ui-card-subtle mt-2 p-3 text-xs tabular-nums">
                                        <span className="font-semibold">{item.transaction_type}</span>
                                        {' · '}
                                        {item.currency} {item.amount ?? 'null'}
                                        {item.merchant ? ` · ${item.merchant}` : ''}
                                        {item.transaction_date ? ` · ${item.transaction_date}` : ''}
                                        {item.reference ? ` · Ref: ${item.reference}` : ''}
                                    </div>
                                ))}
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
