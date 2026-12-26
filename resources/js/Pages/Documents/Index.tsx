import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';
import type { DocumentItem } from '@/types/documents';

export interface DocumentsPageProps {
    documents: DocumentItem[];
    documentTypes: string[];
}

export default function Index({ documents, documentTypes }: DocumentsPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const uploadForm = useForm<{
        file: File | null;
        document_type: string;
        pdf_password: string;
    }>({
        file: null,
        document_type: documentTypes[0] ?? 'other',
        pdf_password: '',
    });

    const handleUpload = (e: React.FormEvent) => {
        e.preventDefault();
        if (!uploadForm.data.file) {
            return;
        }
        uploadForm.post('/documents', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset('file', 'pdf_password'),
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
        <AppLayout title={t('documents.title', activeLocale)} subtitle={t('documents.subtitle', activeLocale)}>
            <Head title={t('documents.title', activeLocale)} />

            <h1 className="sr-only">Dokumen keuangan privat</h1>

            <section aria-labelledby="upload-heading" className="ui-card p-4 sm:p-6">
                <h2 id="upload-heading" className="text-base font-semibold">
                    Unggah dokumen keuangan
                </h2>

                <form onSubmit={handleUpload} className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-4 sm:items-end">
                    <div>
                        <label htmlFor="doc-file" className="ui-label text-xs">
                            File (PDF, CSV, XLSX, JPG, PNG, WEBP, maks 10 MB)
                        </label>
                        <input
                            id="doc-file"
                            type="file"
                            accept=".pdf,.csv,.xlsx,.jpg,.jpeg,.png,.webp"
                            onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                            className="ui-input mt-1"
                        />
                    </div>

                    <div>
                        <label htmlFor="doc-type" className="ui-label text-xs">
                            Tipe dokumen
                        </label>
                        <select
                            id="doc-type"
                            value={uploadForm.data.document_type}
                            onChange={(e) => uploadForm.setData('document_type', e.target.value)}
                            className="ui-select mt-1"
                        >
                            {documentTypes.map((type) => (
                                <option key={type} value={type}>
                                    {type}
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="doc-pdf-password" className="ui-label text-xs">
                            Password PDF (opsional)
                        </label>
                        <input
                            id="doc-pdf-password"
                            type="password"
                            autoComplete="off"
                            value={uploadForm.data.pdf_password}
                            onChange={(e) => uploadForm.setData('pdf_password', e.target.value)}
                            placeholder="Mis. tanggal lahir e-Statement BCA"
                            className="ui-input mt-1"
                        />
                    </div>

                    <div>
                        <button
                            type="submit"
                            disabled={uploadForm.processing || !uploadForm.data.file}
                            className="ui-btn-primary w-full"
                        >
                            {uploadForm.processing ? 'Mengunggah...' : 'Unggah dokumen'}
                        </button>
                    </div>
                </form>

                {uploadForm.errors.file && (
                    <p role="alert" className="mt-3 text-sm font-medium text-red-800 dark:text-red-300">
                        {uploadForm.errors.file}
                    </p>
                )}
            </section>

            <section aria-labelledby="documents-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="documents-heading" className="text-base font-semibold">
                    Dokumen tersimpan ({documents.length})
                </h2>

                {documents.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Belum ada dokumen privat diunggah.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {documents.map((doc) => (
                            <li key={doc.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="break-words text-sm font-semibold">
                                            {doc.original_filename}
                                        </p>
                                        <p className="mt-1 text-xs ui-muted tabular-nums">
                                            Tipe: {doc.document_type} · MIME: {doc.mime_type} · Ukuran: {formatBytes(doc.file_size)}
                                        </p>
                                        <p className="mt-0.5 font-mono text-[11px] ui-muted">
                                            SHA-256: {doc.checksum_sha256.slice(0, 16)}...
                                        </p>
                                        {doc.extracted_text && (
                                            <p className="ui-card-subtle mt-2 line-clamp-3 p-2.5 font-mono text-xs">
                                                {doc.extracted_text}
                                            </p>
                                        )}
                                        {doc.extraction_error && (
                                            <p role="alert" className="mt-2 text-xs font-medium text-red-800 dark:text-red-300">
                                                Error: {doc.extraction_error}
                                            </p>
                                        )}
                                    </div>

                                    <div className="flex shrink-0 flex-wrap items-center gap-2">
                                        <span className="rounded-md border border-teal-700/40 bg-teal-50 px-2 py-1 text-xs font-semibold text-teal-900 dark:border-teal-400/40 dark:bg-teal-950/70 dark:text-teal-200">
                                            {doc.status}
                                        </span>
                                        <a href={`/documents/${doc.id}/download`} className="ui-btn-secondary text-xs">
                                            Unduh
                                        </a>
                                        <button type="button" onClick={() => handleReprocess(doc.id)} className="ui-btn-secondary text-xs">
                                            Proses ulang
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
