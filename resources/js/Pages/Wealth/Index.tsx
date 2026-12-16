import { Head, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type {
    AssetItem,
    AssetType,
    LiabilityItem,
    LiabilityType,
    NetWorthSummary,
    ValuationMethod,
} from '@/types/wealth';

export interface WealthPageProps {
    summary: NetWorthSummary;
    history: NetWorthSummary[];
    assets: AssetItem[];
    liabilities: LiabilityItem[];
    assetTypes: AssetType[];
    liabilityTypes: LiabilityType[];
    valuationMethods: ValuationMethod[];
    todayUtc: string;
}

export default function Index({
    summary,
    history,
    assets,
    liabilities,
    assetTypes,
    liabilityTypes,
    valuationMethods,
    todayUtc,
}: WealthPageProps) {
    const [valuatingAssetId, setValuatingAssetId] = useState<number | null>(null);
    const [snapshottingLiabilityId, setSnapshottingLiabilityId] = useState<number | null>(null);

    const assetForm = useForm({
        name: '',
        asset_type: (assetTypes[0] ?? 'property') as AssetType,
        acquisition_date: todayUtc,
        acquisition_cost: '',
        description: '',
    });

    const valuationForm = useForm({
        valuation_date: todayUtc,
        value: '',
        valuation_method: (valuationMethods[2] ?? 'manual') as ValuationMethod,
        source: '',
    });

    const liabilityForm = useForm({
        name: '',
        liability_type: (liabilityTypes[0] ?? 'loan') as LiabilityType,
        original_amount: '',
        outstanding_amount: '',
        start_date: todayUtc,
        due_date: '',
    });

    const snapshotForm = useForm({
        snapshot_date: todayUtc,
        outstanding_amount: '',
        source: '',
    });

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setValuatingAssetId(null);
                setSnapshottingLiabilityId(null);
            }
        };

        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const submitAsset = (e: React.FormEvent) => {
        e.preventDefault();
        assetForm.post('/wealth/assets', {
            preserveScroll: true,
            onSuccess: () => assetForm.reset('name', 'acquisition_cost', 'description'),
        });
    };

    const submitValuation = (e: React.FormEvent, assetId: number) => {
        e.preventDefault();
        valuationForm.post(`/wealth/assets/${assetId}/valuations`, {
            preserveScroll: true,
            onSuccess: () => {
                valuationForm.reset('value', 'source');
                setValuatingAssetId(null);
            },
        });
    };

    const submitLiability = (e: React.FormEvent) => {
        e.preventDefault();
        liabilityForm.post('/wealth/liabilities', {
            preserveScroll: true,
            onSuccess: () => liabilityForm.reset('name', 'original_amount', 'outstanding_amount', 'due_date'),
        });
    };

    const submitSnapshot = (e: React.FormEvent, liabilityId: number) => {
        e.preventDefault();
        snapshotForm.post(`/wealth/liabilities/${liabilityId}/snapshots`, {
            preserveScroll: true,
            onSuccess: () => {
                snapshotForm.reset('outstanding_amount', 'source');
                setSnapshottingLiabilityId(null);
            },
        });
    };

    const ledgerError = (assetForm.errors as Record<string, string | undefined>).ledger;

    return (
        <AppLayout>
            <Head title="Kekayaan & Nilai Bersih" />

            <h1 className="text-2xl font-semibold tracking-tight">
                Kekayaan dan nilai bersih
            </h1>
            <p className="mt-2 text-sm leading-6 ui-muted">
                Kekayaan bersih menggabungkan saldo rekening likuid dari buku besar dengan valuasi aset non-tunai dikurangi liabilitas. Rekening bank dan e-wallet tidak dihitung ganda.
            </p>

            {ledgerError && (
                <div role="alert" className="ui-alert-error mt-6">
                    {ledgerError}
                </div>
            )}

            <section aria-labelledby="net-worth-heading" className="ui-card mt-6 overflow-hidden">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-stone-200 px-5 py-4 dark:border-zinc-800">
                    <h2 id="net-worth-heading" className="text-base font-semibold">
                        Laporan nilai bersih (per {summary.as_of_date})
                    </h2>
                    <span className="text-lg font-semibold tabular-nums text-teal-800 dark:text-teal-300">
                        {summary.currency_code} {summary.net_worth}
                    </span>
                </div>

                <dl className="divide-y divide-stone-200 dark:divide-zinc-800">
                    <div className="flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Rekening likuid (buku besar)</dt>
                        <dd className="font-medium tabular-nums">{summary.currency_code} {summary.liquid_accounts}</dd>
                    </div>
                    <div className="flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Aset non-tunai (valuasi terbaru)</dt>
                        <dd className="font-medium tabular-nums">{summary.currency_code} {summary.tracked_assets}</dd>
                    </div>
                    <div className="flex justify-between bg-stone-50 px-5 py-3 text-sm dark:bg-zinc-950">
                        <dt className="font-semibold">Total aset</dt>
                        <dd className="font-semibold tabular-nums">{summary.currency_code} {summary.total_assets}</dd>
                    </div>
                    <div className="flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Total liabilitas (saldo terbaru)</dt>
                        <dd className="font-medium tabular-nums">{summary.currency_code} {summary.total_liabilities}</dd>
                    </div>
                </dl>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="assets-heading" className="ui-card p-6">
                    <h2 id="assets-heading" className="text-base font-semibold">
                        Aset tercatat ({assets.length})
                    </h2>

                    {assets.length === 0 ? (
                        <p className="mt-3 text-sm ui-muted">
                            Belum ada aset fisik, investasi, atau piutang tercatat. Tambahkan di bawah.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                            {assets.map((asset) => (
                                <li key={asset.id} className="py-3.5 first:pt-0">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold">{asset.name}</p>
                                            <p className="text-xs ui-muted tabular-nums">
                                                {asset.asset_type} · Diperoleh {asset.acquisition_date}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-semibold tabular-nums">
                                                {asset.currency_code} {asset.current_value}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    valuationForm.reset('value', 'source');
                                                    setValuatingAssetId(valuatingAssetId === asset.id ? null : asset.id);
                                                }}
                                                className="ui-btn-secondary text-xs"
                                            >
                                                Tambah valuasi
                                            </button>
                                        </div>
                                    </div>

                                    {valuatingAssetId === asset.id && (
                                        <form
                                            onSubmit={(e) => submitValuation(e, asset.id)}
                                            className="ui-card-subtle mt-3 grid grid-cols-1 gap-3 p-3.5 sm:grid-cols-3"
                                        >
                                            <div>
                                                <label htmlFor={`val-date-${asset.id}`} className="ui-label text-xs">
                                                    Tanggal
                                                </label>
                                                <input
                                                    id={`val-date-${asset.id}`}
                                                    type="date"
                                                    required
                                                    value={valuationForm.data.valuation_date}
                                                    onChange={(e) => valuationForm.setData('valuation_date', e.target.value)}
                                                    className="ui-input mt-1 tabular-nums"
                                                />
                                            </div>
                                            <div>
                                                <label htmlFor={`val-amount-${asset.id}`} className="ui-label text-xs">
                                                    Nilai (IDR)
                                                </label>
                                                <input
                                                    id={`val-amount-${asset.id}`}
                                                    type="text"
                                                    inputMode="decimal"
                                                    required
                                                    value={valuationForm.data.value}
                                                    onChange={(e) => valuationForm.setData('value', e.target.value)}
                                                    className="ui-input mt-1 tabular-nums"
                                                />
                                            </div>
                                            <div className="flex items-end gap-2">
                                                <button type="submit" disabled={valuationForm.processing} className="ui-btn-primary text-xs">
                                                    Simpan
                                                </button>
                                                <button type="button" onClick={() => setValuatingAssetId(null)} className="ui-btn-secondary text-xs">
                                                    Batal
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitAsset} className="mt-5 space-y-3 border-t border-stone-200 pt-4 dark:border-zinc-800" noValidate>
                        <h3 className="text-sm font-semibold">Tambah aset non-tunai</h3>

                        <div>
                            <label htmlFor="asset-name" className="ui-label text-xs">
                                Nama aset
                            </label>
                            <input
                                id="asset-name"
                                type="text"
                                required
                                value={assetForm.data.name}
                                onChange={(e) => assetForm.setData('name', e.target.value)}
                                placeholder="Motor atau simpanan emas"
                                className="ui-input mt-1"
                            />
                            {assetForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                    {assetForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label htmlFor="asset-type" className="ui-label text-xs">
                                    Tipe
                                </label>
                                <select
                                    id="asset-type"
                                    value={assetForm.data.asset_type}
                                    onChange={(e) => assetForm.setData('asset_type', e.target.value as AssetType)}
                                    className="ui-select mt-1"
                                >
                                    {assetTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="asset-date" className="ui-label text-xs">
                                    Tanggal perolehan
                                </label>
                                <input
                                    id="asset-date"
                                    type="date"
                                    required
                                    value={assetForm.data.acquisition_date}
                                    onChange={(e) => assetForm.setData('acquisition_date', e.target.value)}
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                            <div>
                                <label htmlFor="asset-cost" className="ui-label text-xs">
                                    Biaya perolehan (IDR)
                                </label>
                                <input
                                    id="asset-cost"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={assetForm.data.acquisition_cost}
                                    onChange={(e) => assetForm.setData('acquisition_cost', e.target.value)}
                                    placeholder="25000000.00"
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                        </div>

                        <button type="submit" disabled={assetForm.processing} className="ui-btn-primary w-full">
                            {assetForm.processing ? 'Menambahkan...' : 'Tambah aset'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="liabilities-heading" className="ui-card p-6">
                    <h2 id="liabilities-heading" className="text-base font-semibold">
                        Liabilitas ({liabilities.length})
                    </h2>

                    {liabilities.length === 0 ? (
                        <p className="mt-3 text-sm ui-muted">
                            Belum ada liabilitas tercatat. Tambahkan pinjaman, kartu kredit, atau kewajiban di bawah.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                            {liabilities.map((liability) => (
                                <li key={liability.id} className="py-3.5 first:pt-0">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold">{liability.name}</p>
                                            <p className="text-xs ui-muted">
                                                {liability.liability_type} · {liability.status}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-semibold tabular-nums">
                                                {liability.currency_code} {liability.outstanding_amount}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    snapshotForm.reset('outstanding_amount', 'source');
                                                    setSnapshottingLiabilityId(
                                                        snapshottingLiabilityId === liability.id ? null : liability.id,
                                                    );
                                                }}
                                                className="ui-btn-secondary text-xs"
                                            >
                                                Perbarui saldo
                                            </button>
                                        </div>
                                    </div>

                                    {snapshottingLiabilityId === liability.id && (
                                        <form
                                            onSubmit={(e) => submitSnapshot(e, liability.id)}
                                            className="ui-card-subtle mt-3 grid grid-cols-1 gap-3 p-3.5 sm:grid-cols-3"
                                        >
                                            <div>
                                                <label htmlFor={`snap-date-${liability.id}`} className="ui-label text-xs">
                                                    Tanggal
                                                </label>
                                                <input
                                                    id={`snap-date-${liability.id}`}
                                                    type="date"
                                                    required
                                                    value={snapshotForm.data.snapshot_date}
                                                    onChange={(e) => snapshotForm.setData('snapshot_date', e.target.value)}
                                                    className="ui-input mt-1 tabular-nums"
                                                />
                                            </div>
                                            <div>
                                                <label htmlFor={`snap-amount-${liability.id}`} className="ui-label text-xs">
                                                    Sisa kewajiban (IDR)
                                                </label>
                                                <input
                                                    id={`snap-amount-${liability.id}`}
                                                    type="text"
                                                    inputMode="decimal"
                                                    required
                                                    value={snapshotForm.data.outstanding_amount}
                                                    onChange={(e) => snapshotForm.setData('outstanding_amount', e.target.value)}
                                                    className="ui-input mt-1 tabular-nums"
                                                />
                                            </div>
                                            <div className="flex items-end gap-2">
                                                <button type="submit" disabled={snapshotForm.processing} className="ui-btn-primary text-xs">
                                                    Simpan
                                                </button>
                                                <button type="button" onClick={() => setSnapshottingLiabilityId(null)} className="ui-btn-secondary text-xs">
                                                    Batal
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitLiability} className="mt-5 space-y-3 border-t border-stone-200 pt-4 dark:border-zinc-800" noValidate>
                        <h3 className="text-sm font-semibold">Tambah liabilitas</h3>

                        <div>
                            <label htmlFor="liab-name" className="ui-label text-xs">
                                Nama liabilitas
                            </label>
                            <input
                                id="liab-name"
                                type="text"
                                required
                                value={liabilityForm.data.name}
                                onChange={(e) => liabilityForm.setData('name', e.target.value)}
                                placeholder="KPR atau cicilan kendaraan"
                                className="ui-input mt-1"
                            />
                            {liabilityForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                    {liabilityForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label htmlFor="liab-type" className="ui-label text-xs">
                                    Tipe
                                </label>
                                <select
                                    id="liab-type"
                                    value={liabilityForm.data.liability_type}
                                    onChange={(e) => liabilityForm.setData('liability_type', e.target.value as LiabilityType)}
                                    className="ui-select mt-1"
                                >
                                    {liabilityTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="liab-start" className="ui-label text-xs">
                                    Tanggal mulai
                                </label>
                                <input
                                    id="liab-start"
                                    type="date"
                                    required
                                    value={liabilityForm.data.start_date}
                                    onChange={(e) => liabilityForm.setData('start_date', e.target.value)}
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                            <div>
                                <label htmlFor="liab-amount" className="ui-label text-xs">
                                    Pokok awal (IDR)
                                </label>
                                <input
                                    id="liab-amount"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={liabilityForm.data.original_amount}
                                    onChange={(e) => liabilityForm.setData('original_amount', e.target.value)}
                                    placeholder="10000000.00"
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                        </div>

                        <button type="submit" disabled={liabilityForm.processing} className="ui-btn-primary w-full">
                            {liabilityForm.processing ? 'Menambahkan...' : 'Tambah liabilitas'}
                        </button>
                    </form>
                </section>
            </div>

            <section aria-labelledby="history-heading" className="ui-card mt-6 overflow-hidden">
                <div className="border-b border-stone-200 px-5 py-3.5 dark:border-zinc-800">
                    <h2 id="history-heading" className="text-base font-semibold">
                        Riwayat nilai bersih
                    </h2>
                </div>

                {history.length === 0 ? (
                    <div className="px-5 py-6 text-sm ui-muted">
                        Belum ada snapshot historis tercatat.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-stone-200 bg-stone-50 text-xs font-semibold text-stone-700 dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Tanggal</th>
                                    <th scope="col" className="px-5 py-3">Rekening likuid</th>
                                    <th scope="col" className="px-5 py-3">Aset non-tunai</th>
                                    <th scope="col" className="px-5 py-3">Liabilitas</th>
                                    <th scope="col" className="px-5 py-3">Nilai bersih</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {history.map((point) => (
                                    <tr key={point.as_of_date}>
                                        <td className="px-5 py-3 font-medium tabular-nums">{point.as_of_date}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{point.liquid_accounts}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{point.tracked_assets}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{point.total_liabilities}</td>
                                        <td className="px-5 py-3 font-semibold tabular-nums">{point.net_worth}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
