import { Head, router, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { ImportAccountOption, ImportBatchDto } from '@/types/imports';

export interface ImportsPageProps {
    batches: ImportBatchDto[];
    accounts: ImportAccountOption[];
}

export default function Index({ batches, accounts }: ImportsPageProps) {
    const uploadForm = useForm<{
        source_account_id: string;
        opening_balance_amount: string;
        opening_balance_date: string;
        file: File | null;
    }>({
        source_account_id: accounts[0] ? String(accounts[0].id) : '',
        opening_balance_amount: '',
        opening_balance_date: '',
        file: null,
    });

    const handleUpload = (e: React.FormEvent) => {
        e.preventDefault();
        if (!uploadForm.data.file) {
            return;
        }
        uploadForm.post('/imports', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => uploadForm.reset('file'),
        });
    };

    const commitBatch = (id: number) => {
        router.post(`/imports/${id}/commit`, {}, { preserveScroll: true });
    };

    const cancelBatch = (id: number) => {
        router.post(`/imports/${id}/cancel`, {}, { preserveScroll: true });
    };

    return (
        <AppLayout>
            <Head title="Historical Imports" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Historical CSV import and opening balances
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Upload historical bank or e-wallet CSV statements, map columns, inspect invalid rows with explicit error reasons, and commit idempotently without double-counting opening balances.
            </p>

            <section aria-labelledby="upload-csv-heading" className="mt-8 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="upload-csv-heading" className="text-base font-semibold text-stone-900">
                    Start new CSV import batch
                </h2>

                <form onSubmit={handleUpload} className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label htmlFor="import-account" className="block text-xs font-medium text-stone-700">
                            Target financial account
                        </label>
                        <select
                            id="import-account"
                            value={uploadForm.data.source_account_id}
                            onChange={(e) => uploadForm.setData('source_account_id', e.target.value)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        >
                            <option value="">Unassigned account</option>
                            {accounts.map((acc) => (
                                <option key={acc.id} value={String(acc.id)}>
                                    {acc.name} ({acc.currency_code})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="import-file" className="block text-xs font-medium text-stone-700">
                            CSV statement file
                        </label>
                        <input
                            id="import-file"
                            type="file"
                            accept=".csv"
                            onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        />
                    </div>

                    <div>
                        <label htmlFor="opening-amount" className="block text-xs font-medium text-stone-700">
                            Optional opening balance (IDR)
                        </label>
                        <input
                            id="opening-amount"
                            type="text"
                            value={uploadForm.data.opening_balance_amount}
                            onChange={(e) => uploadForm.setData('opening_balance_amount', e.target.value)}
                            placeholder="1000000.00"
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        />
                    </div>

                    <div>
                        <label htmlFor="opening-date" className="block text-xs font-medium text-stone-700">
                            Opening balance effective date
                        </label>
                        <input
                            id="opening-date"
                            type="date"
                            value={uploadForm.data.opening_balance_date}
                            onChange={(e) => uploadForm.setData('opening_balance_date', e.target.value)}
                            className="mt-1 block min-h-11 w-full rounded-md border border-stone-300 bg-white px-3 py-2 text-sm text-stone-900"
                        />
                    </div>

                    <div className="sm:col-span-2">
                        <button
                            type="submit"
                            disabled={uploadForm.processing || !uploadForm.data.file}
                            className="inline-flex min-h-11 items-center justify-center rounded-md bg-stone-900 px-5 py-2 text-sm font-medium text-white hover:bg-stone-800 disabled:opacity-50"
                        >
                            {uploadForm.processing ? 'Uploading...' : 'Upload CSV batch'}
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="batches-heading" className="mt-6 rounded-lg border border-stone-300 bg-white p-6">
                <h2 id="batches-heading" className="text-base font-semibold text-stone-900">
                    Import batches ({batches.length})
                </h2>

                {batches.length === 0 ? (
                    <p className="mt-4 text-sm text-stone-600">
                        No CSV import batches created yet.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200">
                        {batches.map((batch) => (
                            <li key={batch.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold text-stone-900">
                                            Batch #{batch.id}: {batch.filename ?? 'No file uploaded'}
                                        </p>
                                        <p className="mt-1 text-xs text-stone-700">
                                            Status: {batch.status} | Total: {batch.totals.total_rows ?? 0} | Valid: {batch.totals.valid_rows ?? 0} | Invalid: {batch.totals.invalid_rows ?? 0} | Duplicates: {batch.totals.duplicate_rows ?? 0} | Committed: {batch.totals.committed_rows ?? 0}
                                        </p>

                                        {(batch.rows ?? []).filter((r) => r.validation_errors.length > 0).length > 0 && (
                                            <div className="mt-2 rounded border border-red-200 bg-red-50 p-3 text-xs text-red-900">
                                                <p className="font-semibold">Rows with errors or duplicates:</p>
                                                <ul className="mt-1 list-disc pl-4">
                                                    {(batch.rows ?? [])
                                                        .filter((r) => r.validation_errors.length > 0)
                                                        .slice(0, 10)
                                                        .map((row) => (
                                                            <li key={row.id}>
                                                                Row #{row.row_number} ({row.status}): {row.validation_errors.join('; ')}
                                                            </li>
                                                        ))}
                                                </ul>
                                            </div>
                                        )}
                                    </div>

                                    {batch.status === 'validated' && (
                                        <div className="flex shrink-0 flex-wrap gap-2">
                                            <button
                                                type="button"
                                                onClick={() => commitBatch(batch.id)}
                                                className="inline-flex min-h-10 items-center rounded bg-stone-900 px-3 py-1.5 text-xs font-medium text-white hover:bg-stone-800"
                                            >
                                                Commit valid rows
                                            </button>
                                            <button
                                                type="button"
                                                onClick={() => cancelBatch(batch.id)}
                                                className="inline-flex min-h-10 items-center rounded border border-stone-300 bg-white px-3 py-1.5 text-xs font-medium text-stone-900 hover:bg-stone-100"
                                            >
                                                Cancel
                                            </button>
                                        </div>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                )}
            </section>
        </AppLayout>
    );
}
