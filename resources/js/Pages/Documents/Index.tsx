import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { DocumentItem } from '@/types/documents';

export interface DocumentsPageProps {
    documents: DocumentItem[];
    documentTypes: string[];
}

export default function Index({ documents, documentTypes }: DocumentsPageProps) {
    const uploadForm = useForm<{
        file: File | null;
        document_type: string;
    }>({
        file: null,
        document_type: documentTypes[0] ?? 'other',
    });

    const handleUpload = (e: React.FormEvent) => {
        e.preventDefault();
        if (!uploadForm.data.file) {
            return;
        }
        uploadForm.post('/documents', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset('file'),
        });
    };

    const handleReprocess = (id: number) => {
        router.post(`/documents/${id}/reprocess`, {}, { preserveScroll: true });
    };

    const formatBytes = (bytes: number): string => {
        if (bytes < 1024) {
            return `${bytes} B`;
        }
        if (bytes < 1024 * 1024) {
            return `${(bytes / 1024).toFixed(1)} KB`;
        }
        return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
    };

    return (
        <AppLayout>
            <Head title="Documents" />

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Private document pipeline
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Upload PDF, CSV, or receipt images. Files are validated by MIME type and magic signature, stored on a private disk with SHA-256 checksums, and processed for text extraction.
            </p>

            <section aria-labelledby="upload-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                <h2 id="upload-heading" className="text-base font-semibold text-white">
                    Upload financial document
                </h2>

                <form onSubmit={handleUpload} className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-3 sm:items-end">
                    <div>
                        <label htmlFor="doc-file" className="block text-xs font-medium text-slate-300">
                            File (PDF, CSV, JPG, PNG, WEBP, max 10 MB)
                        </label>
                        <input
                            id="doc-file"
                            type="file"
                            accept=".pdf,.csv,.jpg,.jpeg,.png,.webp"
                            onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-blue-900 bg-[#0f172a] px-3 py-2 text-sm text-white"
                        />
                    </div>

                    <div>
                        <label htmlFor="doc-type" className="block text-xs font-medium text-slate-300">
                            Document type
                        </label>
                        <select
                            id="doc-type"
                            value={uploadForm.data.document_type}
                            onChange={(e) => uploadForm.setData('document_type', e.target.value)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-blue-900 bg-[#0f172a] px-3 py-2 text-sm text-white"
                        >
                            {documentTypes.map((type) => (
                                <option key={type} value={type}>
                                    {type}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <button
                            type="submit"
                            disabled={uploadForm.processing || !uploadForm.data.file}
                            className="inline-flex min-h-11 w-full items-center justify-center rounded-md bg-blue-900 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                        >
                            {uploadForm.processing ? 'Uploading...' : 'Upload document'}
                        </button>
                    </div>
                </form>

                {uploadForm.errors.file && (
                    <p role="alert" className="mt-3 text-sm font-medium text-red-300">
                        {uploadForm.errors.file}
                    </p>
                )}
            </section>

            <section aria-labelledby="documents-heading" className="mt-6 rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                <h2 id="documents-heading" className="text-base font-semibold text-white">
                    Stored documents ({documents.length})
                </h2>

                {documents.length === 0 ? (
                    <p className="mt-4 text-sm text-slate-400">
                        No private documents uploaded yet.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-blue-950">
                        {documents.map((doc) => (
                            <li key={doc.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold text-white break-words">
                                            {doc.original_filename}
                                        </p>
                                        <p className="mt-1 text-xs text-slate-300">
                                            Type: {doc.document_type} | MIME: {doc.mime_type} | Size: {formatBytes(doc.file_size)}
                                        </p>
                                        <p className="mt-0.5 font-mono text-[11px] text-slate-400">
                                            SHA-256: {doc.checksum_sha256.slice(0, 16)}...
                                        </p>
                                        {doc.extracted_text && (
                                            <p className="mt-2 rounded bg-[#090d16] p-2 text-xs text-slate-300 line-clamp-3 font-mono">
                                                {doc.extracted_text}
                                            </p>
                                        )}
                                        {doc.extraction_error && (
                                            <p className="mt-2 text-xs font-medium text-red-300">
                                                Error: {doc.extraction_error}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <span className="rounded bg-sky-100 px-2 py-1 text-xs font-medium text-blue-950">
                                            {doc.status}
                                        </span>
                                        <a
                                            href={`/documents/${doc.id}/download`}
                                            className="inline-flex min-h-9 items-center rounded border border-blue-900 bg-[#0f172a] px-3 py-1 text-xs font-medium text-white hover:bg-blue-950"
                                        >
                                            Download
                                        </a>
                                        <button
                                            type="button"
                                            onClick={() => handleReprocess(doc.id)}
                                            className="inline-flex min-h-9 items-center rounded border border-blue-900 bg-[#0f172a] px-3 py-1 text-xs font-medium text-white hover:bg-blue-950"
                                        >
                                            Reprocess
                                        </button>
                                    </div>
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
