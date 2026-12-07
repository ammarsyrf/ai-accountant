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
            <Head title="Wealth & Net Worth" />

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Wealth and net worth
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Net worth combines ledger-backed liquid accounts with non-cash asset valuations minus outstanding liabilities. Bank and e-wallet accounts stay in financial accounts so they are never counted twice.
            </p>

            {ledgerError && (
                <div
                    role="alert"
                    className="mt-6 rounded-md border border-red-800 bg-red-950/60 px-4 py-3 text-sm font-medium text-red-200"
                >
                    {ledgerError}
                </div>
            )}

            <section aria-labelledby="net-worth-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="border-b border-blue-950 px-5 py-3.5 flex flex-wrap items-center justify-between gap-2">
                    <h2 id="net-worth-heading" className="text-base font-semibold text-white">
                        Net worth statement (as of {summary.as_of_date})
                    </h2>
                    <span className="text-base font-semibold text-blue-900 tabular-nums">
                        {summary.currency_code} {summary.net_worth}
                    </span>
                </div>

                <dl className="divide-y divide-blue-950">
                    <div className="px-5 py-3 flex justify-between text-sm">
                        <dt className="text-slate-400">Liquid financial accounts (ledger)</dt>
                        <dd className="font-medium text-white tabular-nums">{summary.currency_code} {summary.liquid_accounts}</dd>
                    </div>
                    <div className="px-5 py-3 flex justify-between text-sm">
                        <dt className="text-slate-400">Tracked non-cash assets (latest valuations)</dt>
                        <dd className="font-medium text-white tabular-nums">{summary.currency_code} {summary.tracked_assets}</dd>
                    </div>
                    <div className="px-5 py-3 flex justify-between text-sm bg-[#090d16]">
                        <dt className="font-medium text-white">Total assets</dt>
                        <dd className="font-semibold text-white tabular-nums">{summary.currency_code} {summary.total_assets}</dd>
                    </div>
                    <div className="px-5 py-3 flex justify-between text-sm">
                        <dt className="text-slate-400">Total liabilities (latest snapshots)</dt>
                        <dd className="font-medium text-white tabular-nums">{summary.currency_code} {summary.total_liabilities}</dd>
                    </div>
                </dl>
            </section>

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="assets-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="assets-heading" className="text-base font-semibold text-white">
                        Tracked assets ({assets.length})
                    </h2>

                    {assets.length === 0 ? (
                        <p className="mt-3 text-sm text-slate-400">
                            No physical, investment, or receivable assets tracked yet. Add one below.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-blue-950">
                            {assets.map((asset) => (
                                <li key={asset.id} className="py-3.5 first:pt-0">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-white">{asset.name}</p>
                                            <p className="text-xs text-slate-400">
                                                {asset.asset_type} | Acquired {asset.acquisition_date}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-semibold text-white tabular-nums">
                                                {asset.currency_code} {asset.current_value}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => {
                                                    valuationForm.reset('value', 'source');
                                                    setValuatingAssetId(valuatingAssetId === asset.id ? null : asset.id);
                                                }}
                                                className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-semibold text-white hover:bg-blue-950"
                                            >
                                                Add valuation
                                            </button>
                                        </div>
                                    </div>

                                    {valuatingAssetId === asset.id && (
                                        <form
                                            onSubmit={(e) => submitValuation(e, asset.id)}
                                            className="mt-3 grid grid-cols-1 gap-3 rounded-md border border-blue-900 bg-[#090d16] p-3 sm:grid-cols-3"
                                        >
                                            <div>
                                                <label htmlFor={`val-date-${asset.id}`} className="block text-xs font-medium text-white">
                                                    Date
                                                </label>
                                                <input
                                                    id={`val-date-${asset.id}`}
                                                    type="date"
                                                    required
                                                    value={valuationForm.data.valuation_date}
                                                    onChange={(e) => valuationForm.setData('valuation_date', e.target.value)}
                                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                                />
                                            </div>
                                            <div>
                                                <label htmlFor={`val-amount-${asset.id}`} className="block text-xs font-medium text-white">
                                                    Value (IDR)
                                                </label>
                                                <input
                                                    id={`val-amount-${asset.id}`}
                                                    type="text"
                                                    inputMode="decimal"
                                                    required
                                                    value={valuationForm.data.value}
                                                    onChange={(e) => valuationForm.setData('value', e.target.value)}
                                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                                />
                                            </div>
                                            <div className="flex items-end gap-2">
                                                <button
                                                    type="submit"
                                                    disabled={valuationForm.processing}
                                                    className="inline-flex min-h-11 items-center rounded-md border border-blue-900 bg-blue-900 px-3 text-xs font-semibold text-white"
                                                >
                                                    Save
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setValuatingAssetId(null)}
                                                    className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-medium text-slate-100"
                                                >
                                                    Cancel
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitAsset} className="mt-5 space-y-3 border-t border-blue-950 pt-4" noValidate>
                        <h3 className="text-sm font-semibold text-white">Add non-cash asset</h3>

                        <div>
                            <label htmlFor="asset-name" className="block text-xs font-medium text-white">
                                Asset name
                            </label>
                            <input
                                id="asset-name"
                                type="text"
                                required
                                value={assetForm.data.name}
                                onChange={(e) => assetForm.setData('name', e.target.value)}
                                placeholder="Motorcycle or gold holding"
                                className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {assetForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                    {assetForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label htmlFor="asset-type" className="block text-xs font-medium text-white">
                                    Type
                                </label>
                                <select
                                    id="asset-type"
                                    value={assetForm.data.asset_type}
                                    onChange={(e) => assetForm.setData('asset_type', e.target.value as AssetType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm"
                                >
                                    {assetTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="asset-date" className="block text-xs font-medium text-white">
                                    Acquisition date
                                </label>
                                <input
                                    id="asset-date"
                                    type="date"
                                    required
                                    value={assetForm.data.acquisition_date}
                                    onChange={(e) => assetForm.setData('acquisition_date', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                />
                            </div>
                            <div>
                                <label htmlFor="asset-cost" className="block text-xs font-medium text-white">
                                    Cost (IDR)
                                </label>
                                <input
                                    id="asset-cost"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={assetForm.data.acquisition_cost}
                                    onChange={(e) => assetForm.setData('acquisition_cost', e.target.value)}
                                    placeholder="25000000.00"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={assetForm.processing}
                            className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-blue-900 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-900"
                        >
                            {assetForm.processing ? 'Adding asset...' : 'Add asset'}
                        </button>
                    </form>
                </section>

                <section aria-labelledby="liabilities-heading" className="rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                    <h2 id="liabilities-heading" className="text-base font-semibold text-white">
                        Liabilities ({liabilities.length})
                    </h2>

                    {liabilities.length === 0 ? (
                        <p className="mt-3 text-sm text-slate-400">
                            No liabilities tracked yet. Add loans, credit card balances, or payables below.
                        </p>
                    ) : (
                        <ul className="mt-4 divide-y divide-blue-950">
                            {liabilities.map((liability) => (
                                <li key={liability.id} className="py-3.5 first:pt-0">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <p className="text-sm font-semibold text-white">{liability.name}</p>
                                            <p className="text-xs text-slate-400">
                                                {liability.liability_type} | {liability.status}
                                            </p>
                                        </div>

                                        <div className="flex items-center gap-3">
                                            <span className="text-sm font-semibold text-white tabular-nums">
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
                                                className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-semibold text-white hover:bg-blue-950"
                                            >
                                                Update balance
                                            </button>
                                        </div>
                                    </div>

                                    {snapshottingLiabilityId === liability.id && (
                                        <form
                                            onSubmit={(e) => submitSnapshot(e, liability.id)}
                                            className="mt-3 grid grid-cols-1 gap-3 rounded-md border border-blue-900 bg-[#090d16] p-3 sm:grid-cols-3"
                                        >
                                            <div>
                                                <label htmlFor={`snap-date-${liability.id}`} className="block text-xs font-medium text-white">
                                                    Date
                                                </label>
                                                <input
                                                    id={`snap-date-${liability.id}`}
                                                    type="date"
                                                    required
                                                    value={snapshotForm.data.snapshot_date}
                                                    onChange={(e) => snapshotForm.setData('snapshot_date', e.target.value)}
                                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                                />
                                            </div>
                                            <div>
                                                <label htmlFor={`snap-amount-${liability.id}`} className="block text-xs font-medium text-white">
                                                    Outstanding (IDR)
                                                </label>
                                                <input
                                                    id={`snap-amount-${liability.id}`}
                                                    type="text"
                                                    inputMode="decimal"
                                                    required
                                                    value={snapshotForm.data.outstanding_amount}
                                                    onChange={(e) => snapshotForm.setData('outstanding_amount', e.target.value)}
                                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                                />
                                            </div>
                                            <div className="flex items-end gap-2">
                                                <button
                                                    type="submit"
                                                    disabled={snapshotForm.processing}
                                                    className="inline-flex min-h-11 items-center rounded-md border border-stone-900 bg-blue-900 px-3 text-xs font-semibold text-white"
                                                >
                                                    Save
                                                </button>
                                                <button
                                                    type="button"
                                                    onClick={() => setSnapshottingLiabilityId(null)}
                                                    className="inline-flex min-h-11 items-center rounded-md border border-blue-800 bg-[#0f172a] px-3 text-xs font-medium text-slate-100"
                                                >
                                                    Cancel
                                                </button>
                                            </div>
                                        </form>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}

                    <form onSubmit={submitLiability} className="mt-5 space-y-3 border-t border-blue-950 pt-4" noValidate>
                        <h3 className="text-sm font-semibold text-white">Add liability</h3>

                        <div>
                            <label htmlFor="liab-name" className="block text-xs font-medium text-white">
                                Liability name
                            </label>
                            <input
                                id="liab-name"
                                type="text"
                                required
                                value={liabilityForm.data.name}
                                onChange={(e) => liabilityForm.setData('name', e.target.value)}
                                placeholder="Home mortgage or vehicle loan"
                                className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-3 text-sm text-white"
                            />
                            {liabilityForm.errors.name && (
                                <p role="alert" className="mt-1 text-xs font-medium text-red-300">
                                    {liabilityForm.errors.name}
                                </p>
                            )}
                        </div>

                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <div>
                                <label htmlFor="liab-type" className="block text-xs font-medium text-white">
                                    Type
                                </label>
                                <select
                                    id="liab-type"
                                    value={liabilityForm.data.liability_type}
                                    onChange={(e) => liabilityForm.setData('liability_type', e.target.value as LiabilityType)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm"
                                >
                                    {liabilityTypes.map((t) => (
                                        <option key={t} value={t}>
                                            {t}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="liab-start" className="block text-xs font-medium text-white">
                                    Start date
                                </label>
                                <input
                                    id="liab-start"
                                    type="date"
                                    required
                                    value={liabilityForm.data.start_date}
                                    onChange={(e) => liabilityForm.setData('start_date', e.target.value)}
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                />
                            </div>
                            <div>
                                <label htmlFor="liab-amount" className="block text-xs font-medium text-white">
                                    Original amount (IDR)
                                </label>
                                <input
                                    id="liab-amount"
                                    type="text"
                                    inputMode="decimal"
                                    required
                                    value={liabilityForm.data.original_amount}
                                    onChange={(e) => liabilityForm.setData('original_amount', e.target.value)}
                                    placeholder="10000000.00"
                                    className="mt-1 block min-h-11 w-full rounded-md border border-blue-800 bg-[#0f172a] px-2.5 text-sm tabular-nums"
                                />
                            </div>
                        </div>

                        <button
                            type="submit"
                            disabled={liabilityForm.processing}
                            className="inline-flex min-h-11 w-full items-center justify-center rounded-md border border-stone-800 bg-blue-900 px-4 text-sm font-semibold text-white hover:bg-blue-800"
                        >
                            {liabilityForm.processing ? 'Adding liability...' : 'Add liability'}
                        </button>
                    </form>
                </section>
            </div>

            <section aria-labelledby="history-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a]">
                <div className="border-b border-blue-950 px-5 py-3.5">
                    <h2 id="history-heading" className="text-base font-semibold text-white">
                        Net worth history
                    </h2>
                </div>

                {history.length === 0 ? (
                    <div className="px-5 py-6 text-sm text-slate-400">
                        No historical snapshots recorded yet.
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="border-b border-blue-950 bg-[#090d16] text-xs font-semibold text-slate-300">
                                <tr>
                                    <th scope="col" className="px-5 py-3">Date</th>
                                    <th scope="col" className="px-5 py-3">Liquid accounts</th>
                                    <th scope="col" className="px-5 py-3">Tracked assets</th>
                                    <th scope="col" className="px-5 py-3">Liabilities</th>
                                    <th scope="col" className="px-5 py-3">Net worth</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-blue-950">
                                {history.map((point) => (
                                    <tr key={point.as_of_date}>
                                        <td className="px-5 py-3 font-medium text-white tabular-nums">{point.as_of_date}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{point.liquid_accounts}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{point.tracked_assets}</td>
                                        <td className="px-5 py-3 text-slate-300 tabular-nums">{point.total_liabilities}</td>
                                        <td className="px-5 py-3 font-semibold text-white tabular-nums">{point.net_worth}</td>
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
