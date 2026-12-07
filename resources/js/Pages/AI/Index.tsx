import { Head, router } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { AiUsageSummary, ExtractionResultDto } from '@/types/ai';
import type { DocumentItem } from '@/types/documents';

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
    const runExtraction = (documentId: number) => {
        router.post(`/ai/documents/${documentId}/extract`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="AI Engine" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                AI extraction engine
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Structured transaction candidate extraction with deterministic fallback, schema validation, and daily request/token budget enforcement.
            </p>

            <section aria-labelledby="ai-status-heading" className="mt-8 grid grid-cols-1 gap-4 sm:grid-cols-3">
                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <h2 id="ai-status-heading" className="text-xs font-medium text-stone-600">
                        AI Mode
                    </h2>
                    <p className="mt-1 text-base font-semibold text-stone-900">
                        {aiEnabled ? `Enabled (${provider}: ${model})` : 'Disabled (Deterministic fallback)'}
                    </p>
                </div>

                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Daily Requests</p>
                    <p className="mt-1 text-base font-semibold text-stone-900">
                        {usage.requests} / {usage.daily_request_limit}
                    </p>
                </div>

                <div className="rounded-lg border border-stone-300 bg-white p-4">
                    <p className="text-xs font-medium text-stone-600">Daily Tokens</p>
                    <p className="mt-1 text-base font-semibold text-stone-900">
                        {usage.tokens} / {usage.daily_token_limit}
                    </p>
                </div>
            </section>

            <section aria-labelledby="run-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="run-heading" className="text-base font-semibold text-stone-900">
                    Extract from uploaded documents
                </h2>

                {documents.length === 0 ? (
                    <p className="mt-3 text-sm text-stone-600">
                        No documents uploaded yet. Upload a document first in Documents.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {documents.map((doc) => (
                            <li key={doc.id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                                <div className="min-w-0">
                                    <p className="text-sm font-medium text-stone-900 truncate">{doc.original_filename}</p>
                                    <p className="text-xs text-stone-600">
                                        {doc.document_type} | Status: {doc.status}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onClick={() => runExtraction(doc.id)}
                                    className="inline-flex min-h-10 shrink-0 items-center justify-center rounded-md bg-stone-900 px-4 py-2 text-xs font-medium text-white hover:bg-stone-800"
                                >
                                    Extract candidates
                                </button>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section aria-labelledby="results-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="results-heading" className="text-base font-semibold text-stone-900">
                    Extraction results ({extractions.length})
                </h2>

                {extractions.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">No extraction results recorded yet.</p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {extractions.map((res) => (
                            <li key={res.id} className="py-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <p className="text-sm font-semibold text-stone-900">
                                        #{res.id} | {res.provider} ({res.model})
                                    </p>
                                    <span className="rounded bg-stone-100 px-2 py-1 text-xs font-medium text-stone-900">
                                        {res.validation_status}
                                    </span>
                                </div>

                                {res.error_message && (
                                    <p className="mt-1 text-xs text-red-800">
                                        {res.error_code ? `${res.error_code}: ` : ''}{res.error_message}
                                    </p>
                                )}

                                {res.validation_errors.length > 0 && (
                                    <p className="mt-1 text-xs text-red-800">
                                        Validation: {res.validation_errors.join(', ')}
                                    </p>
                                )}

                                {(res.items ?? []).map((item) => (
                                    <div key={item.id} className="mt-2 rounded border border-stone-200 bg-stone-50 p-3 text-xs text-stone-800">
                                        <span className="font-semibold">{item.transaction_type}</span>
                                        {' | '}
                                        {item.currency} {item.amount ?? 'null'}
                                        {item.merchant ? ` | ${item.merchant}` : ''}
                                        {item.transaction_date ? ` | ${item.transaction_date}` : ''}
                                        {item.reference ? ` | Ref: ${item.reference}` : ''}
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
