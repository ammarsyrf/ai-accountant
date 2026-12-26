import { Head, router, useForm, usePage } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { formatMoneyInput, parseMoneyInput } from '@/lib/moneyInput';
import type { SharedInertiaProps } from '@/types/identity';
import type { ImportAccountOption, ImportBatchDto } from '@/types/imports';

export interface ImportsPageProps {
    batches: ImportBatchDto[];
    accounts: ImportAccountOption[];
}

export default function Index({ batches, accounts }: ImportsPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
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
        <AppLayout title={t('imports.title', activeLocale)} subtitle={t('imports.subtitle', activeLocale)}>
            <Head title={t('imports.title', activeLocale)} />

            <h1 className="sr-only">Impor mutasi CSV/XLSX dan saldo awal</h1>

            <section aria-labelledby="upload-csv-heading" className="ui-card p-4 sm:p-6">
                <h2 id="upload-csv-heading" className="text-base font-semibold">
                    Mulai batch impor CSV / XLSX baru
                </h2>

                <form onSubmit={handleUpload} className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div>
                        <label htmlFor="import-account" className="ui-label text-xs">
                            Rekening tujuan
                        </label>
                        <select
                            id="import-account"
                            value={uploadForm.data.source_account_id}
                            onChange={(e) => uploadForm.setData('source_account_id', e.target.value)}
                            className="ui-select mt-1"
                        >
                            <option value="">Rekening belum ditetapkan</option>
                            {accounts.map((acc) => (
                                <option key={acc.id} value={String(acc.id)}>
                                    {acc.name} ({acc.currency_code})
                                </option>
                            ))}
                        </select>
                    </div>

                    <div>
                        <label htmlFor="import-file" className="ui-label text-xs">
                            File mutasi (CSV atau XLSX)
                        </label>
                        <input
                            id="import-file"
                            type="file"
                            accept=".csv,.xlsx"
                            onChange={(e) => uploadForm.setData('file', e.target.files?.[0] ?? null)}
                            className="ui-input mt-1"
                        />
                    </div>

                    <div>
                        <label htmlFor="opening-amount" className="ui-label text-xs">
                            Saldo awal opsional (IDR)
                        </label>
                        <input
                            id="opening-amount"
                            type="text"
                            inputMode="decimal"
                            value={formatMoneyInput(uploadForm.data.opening_balance_amount)}
                            onChange={(e) => uploadForm.setData('opening_balance_amount', parseMoneyInput(e.target.value))}
                            placeholder="1000000.00"
                            className="ui-input mt-1 tabular-nums"
                        />
                    </div>

                    <div>
                        <label htmlFor="opening-date" className="ui-label text-xs">
                            Tanggal efektif saldo awal
                        </label>
                        <input
                            id="opening-date"
                            type="date"
                            value={uploadForm.data.opening_balance_date}
                            onChange={(e) => uploadForm.setData('opening_balance_date', e.target.value)}
                            className="ui-input mt-1 tabular-nums"
                        />
                    </div>

                    <div className="sm:col-span-2">
                        <button
                            type="submit"
                            disabled={uploadForm.processing || !uploadForm.data.file}
                            className="ui-btn-primary"
                        >
                            {uploadForm.processing ? 'Mengunggah...' : 'Unggah batch CSV'}
                        </button>
                    </div>
                </form>
            </section>

            <section aria-labelledby="batches-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="batches-heading" className="text-base font-semibold">
                    Batch impor ({batches.length})
                </h2>

                {batches.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Belum ada batch impor CSV yang dibuat.
                    </p>
                ) : (
                    <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                        {batches.map((batch) => (
                            <li key={batch.id} className="py-4">
                                <div className="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                    <div className="min-w-0 flex-1">
                                        <p className="text-sm font-semibold">
                                            Batch #{batch.id}: {batch.filename ?? 'Tanpa file'}
                                        </p>
                                        <p className="mt-1 text-xs ui-muted tabular-nums">
                                            Status: {batch.status} · Total: {batch.totals.total_rows ?? 0} · Valid: {batch.totals.valid_rows ?? 0} · Tidak valid: {batch.totals.invalid_rows ?? 0} · Duplikat: {batch.totals.duplicate_rows ?? 0} · Tersimpan: {batch.totals.committed_rows ?? 0}
                                        </p>

                                        {(batch.rows ?? []).filter((r) => r.validation_errors.length > 0).length > 0 && (
                                            <div className="ui-alert-error mt-3 text-xs">
                                                <p className="font-semibold">Baris dengan error atau duplikat:</p>
                                                <ul className="mt-1 list-disc pl-4 space-y-0.5">
                                                    {(batch.rows ?? [])
                                                        .filter((r) => r.validation_errors.length > 0)
                                                        .slice(0, 10)
                                                        .map((row) => (
                                                            <li key={row.id}>
                                                                Baris #{row.row_number} ({row.status}): {row.validation_errors.join('; ')}
                                                            </li>
                                                        ))}
                                                </ul>
                                            </div>
                                        )}
                                    </div>

                                    {batch.status === 'validated' && (
                                        <div className="flex shrink-0 flex-wrap gap-2">
                                            <button type="button" onClick={() => commitBatch(batch.id)} className="ui-btn-primary text-xs">
                                                Simpan baris valid
                                            </button>
                                            <button type="button" onClick={() => cancelBatch(batch.id)} className="ui-btn-secondary text-xs">
                                                Batalkan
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
