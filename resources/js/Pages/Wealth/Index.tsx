import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { formatMoneyInput, parseMoneyInput } from '@/lib/moneyInput';
import { useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type {
    AssetItem,
    AssetType,
    LiabilityItem,
    LiabilityType,
    NetWorthSummary,
    ValuationMethod,
} from '@/types/wealth';

export interface InvestmentHoldingDto {
    id: number;
    symbol: string;
    name: string;
    asset_class: string;
    platform: string | null;
    currency_code: string;
    units: string;
    avg_cost: string;
    cost_basis: string;
    latest_price: string | null;
    latest_price_date: string | null;
    price_source: string | null;
    market_value: string | null;
    unrealized_gain_loss: string | null;
    realized_gain_loss: string;
    total_dividends: string;
    total_fees: string;
    total_return?: string | null;
}

export interface InvestmentTransactionDto {
    id: number;
    holding_id: number;
    symbol: string;
    transaction_type: string;
    transaction_date: string;
    units: string;
    unit_price: string;
    gross_amount: string;
    fee_amount: string;
    realized_gain_loss: string;
    currency_code: string;
    source_reference: string | null;
    notes: string | null;
}

export interface WealthPageProps {
    summary: NetWorthSummary;
    history: NetWorthSummary[];
    assets: AssetItem[];
    liabilities: LiabilityItem[];
    investmentPortfolio?: InvestmentHoldingDto[];
    investmentTransactions?: InvestmentTransactionDto[];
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
    investmentPortfolio = [],
    investmentTransactions = [],
    assetTypes,
    liabilityTypes,
    valuationMethods,
    todayUtc,
}: WealthPageProps) {
    const pageProps = usePage<SharedInertiaProps>().props;
    const [hideAmounts] = useHideAmounts();
    const privateValue = (value: string | null | undefined) => value == null ? '—' : hideAmounts ? '••••' : value;
    const activeLocale = pageProps.auth?.user?.locale ?? 'id';
    const [editingPriceId, setEditingPriceId] = useState<number | null>(null);
    const [priceInput, setPriceInput] = useState('');
    const [priceDate, setPriceDate] = useState(todayUtc);
    const [priceSource, setPriceSource] = useState<'manual' | 'imported'>('manual');

    const submitPriceUpdate = (holdingId: number) => {
        router.post(`/wealth/investments/holdings/${holdingId}/price`, {
            price: priceInput,
            price_date: priceDate,
            price_source: priceSource,
        }, {
            preserveScroll: true,
            onSuccess: () => {
                setEditingPriceId(null);
                setPriceInput('');
            },
        });
    };

    const investmentForm = useForm({
        symbol: '',
        name: '',
        asset_class: 'stock',
        currency_code: 'IDR',
        transaction_type: 'buy',
        transaction_date: todayUtc,
        units: '',
        unit_price: '',
        fee_amount: '0',
    });

    const submitInvestment = (e: React.FormEvent) => {
        e.preventDefault();
        investmentForm.post('/wealth/investments/transactions', {
            preserveScroll: true,
            onSuccess: () => investmentForm.reset('symbol', 'name', 'units', 'unit_price'),
        });
    };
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
        <AppLayout title="Kekayaan & Nilai Bersih" subtitle="Saldo rekening likuid ditambah aset non-tunai dikurangi liabilitas">
            <Head title="Kekayaan & Nilai Bersih" />

            <h1 className="sr-only">Kekayaan dan nilai bersih</h1>

            {ledgerError && (
                <div role="alert" className="ui-alert-error mt-6">
                    {ledgerError}
                </div>
            )}

            {summary.is_complete === false && (
                <div
                    role="status"
                    className="mt-4 flex flex-wrap items-center gap-2 rounded-lg border px-4 py-2.5 text-xs"
                    style={{ borderColor: 'var(--st-warning)', color: 'var(--st-warning)' }}
                >
                    <span className="material-symbols-outlined shrink-0 text-[18px]" aria-hidden="true">warning</span>
                    <span>
                        {summary.missing_count ?? 1} aset/liabilitas valas belum memiliki kurs pada tanggal valuasi sehingga belum masuk nilai bersih:{' '}
                        {Object.entries(summary.unconverted_by_currency ?? {})
                            .map(([cur, amt]) => `${cur} ${hideAmounts ? '••••' : amt}`)
                            .join(', ')}
                        .
                    </span>
                </div>
            )}

            <section aria-labelledby="net-worth-heading" className="ui-card mt-6 overflow-hidden">
                <div className="st-border flex flex-wrap items-center justify-between gap-2 border-b px-5 py-4">
                    <h2 id="net-worth-heading" className="text-base font-semibold">
                        Laporan nilai bersih (per {summary.as_of_date})
                    </h2>
                    <span className="st-text-primary font-mono text-xl font-semibold tabular-nums">
                        {summary.currency_code} {privateValue(summary.net_worth)}
                    </span>
                </div>

                <dl className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                    <div className="st-border flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Rekening likuid (buku besar)</dt>
                        <dd className="font-mono font-medium tabular-nums">{summary.currency_code} {privateValue(summary.liquid_accounts)}</dd>
                    </div>
                    <div className="st-border flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Aset non-tunai (valuasi terbaru)</dt>
                        <dd className="font-mono font-medium tabular-nums">{summary.currency_code} {privateValue(summary.tracked_assets)}</dd>
                    </div>
                    <div className="st-border flex justify-between px-5 py-3 text-sm" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                        <dt className="font-semibold">Total aset</dt>
                        <dd className="font-mono font-semibold tabular-nums">{summary.currency_code} {privateValue(summary.total_assets)}</dd>
                    </div>
                    <div className="st-border flex justify-between px-5 py-3 text-sm">
                        <dt className="ui-muted">Total liabilitas (saldo terbaru)</dt>
                        <dd className="st-text-error font-mono font-medium tabular-nums">{summary.currency_code} {privateValue(summary.total_liabilities)}</dd>
                    </div>
                </dl>
            </section>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="assets-heading" className="ui-card p-4 sm:p-6">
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
                                                {asset.currency_code} {privateValue(asset.current_value)}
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

                    <form onSubmit={submitAsset} className="st-border mt-5 space-y-3 border-t pt-4" noValidate>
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
                                    value={formatMoneyInput(assetForm.data.acquisition_cost)}
                                    onChange={(e) => assetForm.setData('acquisition_cost', parseMoneyInput(e.target.value))}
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

                <section aria-labelledby="liabilities-heading" className="ui-card p-4 sm:p-6">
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
                                                {liability.currency_code} {privateValue(liability.outstanding_amount)}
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

                    <form onSubmit={submitLiability} className="st-border mt-5 space-y-3 border-t pt-4" noValidate>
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
                                    value={formatMoneyInput(liabilityForm.data.original_amount)}
                                    onChange={(e) => liabilityForm.setData('original_amount', parseMoneyInput(e.target.value))}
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
                <div className="st-border border-b px-5 py-3.5">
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
                            <thead className="st-border border-b text-xs font-semibold ui-muted" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                <tr>
                                    <th scope="col" className="px-5 py-3">Tanggal</th>
                                    <th scope="col" className="px-5 py-3">Rekening likuid</th>
                                    <th scope="col" className="px-5 py-3">Aset non-tunai</th>
                                    <th scope="col" className="px-5 py-3">Liabilitas</th>
                                    <th scope="col" className="px-5 py-3">Nilai bersih</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                {history.map((point) => (
                                    <tr key={point.as_of_date}>
                                        <td className="px-5 py-3 font-medium tabular-nums">{point.as_of_date}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{privateValue(point.liquid_accounts)}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{privateValue(point.tracked_assets)}</td>
                                        <td className="px-5 py-3 tabular-nums ui-muted">{privateValue(point.total_liabilities)}</td>
                                        <td className="px-5 py-3 font-semibold tabular-nums">{privateValue(point.net_worth)}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <section aria-labelledby="investments-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <h2 id="investments-heading" className="text-base font-semibold">
                    {t('wealth.investments', activeLocale)} ({investmentPortfolio.length})
                </h2>
                <p className="mt-0.5 text-xs ui-muted">
                    {t('wealth.investments_hint', activeLocale)}
                </p>

                <form onSubmit={submitInvestment} className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-6">
                    <input
                        type="text"
                        placeholder="Simbol (mis. BBCA)"
                        value={investmentForm.data.symbol}
                        onChange={(e) => investmentForm.setData('symbol', e.target.value)}
                        required
                        className="ui-input"
                    />
                    <select
                        aria-label="Jenis transaksi investasi"
                        value={investmentForm.data.transaction_type}
                        onChange={(e) => investmentForm.setData('transaction_type', e.target.value)}
                        className="ui-select"
                    >
                        <option value="buy">Beli</option>
                        <option value="sell">Jual</option>
                        <option value="dividend">Dividen</option>
                    </select>
                    <input
                        type="text"
                        inputMode="decimal"
                        placeholder="Unit"
                        value={investmentForm.data.units}
                        onChange={(e) => investmentForm.setData('units', e.target.value)}
                        className="ui-input tabular-nums"
                    />
                    <input
                        type="text"
                        inputMode="decimal"
                        placeholder="Harga/unit"
                        value={formatMoneyInput(investmentForm.data.unit_price)}
                        onChange={(e) => investmentForm.setData('unit_price', parseMoneyInput(e.target.value))}
                        className="ui-input tabular-nums"
                    />
                    <input
                        type="text"
                        inputMode="decimal"
                        placeholder="Fee"
                        value={formatMoneyInput(investmentForm.data.fee_amount)}
                        onChange={(e) => investmentForm.setData('fee_amount', parseMoneyInput(e.target.value))}
                        className="ui-input tabular-nums"
                    />
                    <button type="submit" disabled={investmentForm.processing} className="ui-btn-primary text-xs">
                        {t('wealth.record_investment', activeLocale)}
                    </button>
                </form>

                {investmentPortfolio.length > 0 && (
                    <div className="mt-4 overflow-x-auto">
                        <table className="w-full text-left text-xs">
                            <thead className="border-b border-stone-200 dark:border-zinc-800">
                                <tr>
                                    <th className="py-2 pr-3">Simbol</th>
                                    <th className="py-2 pr-3">Unit</th>
                                    <th className="py-2 pr-3">Avg Cost</th>
                                    <th className="py-2 pr-3">Harga Terakhir</th>
                                    <th className="py-2 pr-3">Realized P/L</th>
                                    <th className="py-2 pr-3">Unrealized P/L</th>
                                    <th className="py-2 pr-3">Dividen</th>
                                    <th className="py-2 pr-3">{t('wealth.total_return', activeLocale)}</th>
                                    <th className="py-2 text-right">{t('common.update', activeLocale)}</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-stone-200 dark:divide-zinc-800">
                                {investmentPortfolio.map((h) => (
                                    <tr key={h.id}>
                                        <td className="py-2 pr-3 font-medium">{h.symbol} ({h.currency_code})</td>
                                        <td className="py-2 pr-3 tabular-nums">{privateValue(h.units)}</td>
                                        <td className="py-2 pr-3 tabular-nums">{privateValue(h.avg_cost)}</td>
                                        <td className="py-2 pr-3 tabular-nums">
                                            {h.latest_price
                                                ? `${privateValue(h.latest_price)} (${h.price_source ?? 'manual'}${h.latest_price_date ? ` · ${h.latest_price_date}` : ''})`
                                                : t('wealth.price_missing', activeLocale)}
                                        </td>
                                        <td className="py-2 pr-3 tabular-nums">{privateValue(h.realized_gain_loss)}</td>
                                        <td className="py-2 pr-3 tabular-nums">{privateValue(h.unrealized_gain_loss)}</td>
                                        <td className="py-2 pr-3 tabular-nums">{privateValue(h.total_dividends)}</td>
                                        <td className="py-2 pr-3 tabular-nums font-medium">{privateValue(h.total_return)}</td>
                                        <td className="py-2 text-right">
                                            {editingPriceId === h.id ? (
                                                <div className="flex flex-wrap items-center justify-end gap-1.5">
                                                    <input
                                                        type={hideAmounts ? 'password' : 'text'}
                                                        inputMode="decimal"
                                                        placeholder="Harga"
                                                        value={priceInput}
                                                        onChange={(e) => setPriceInput(e.target.value)}
                                                        className="ui-input h-8 w-24 text-xs tabular-nums"
                                                    />
                                                    <input
                                                        type="date"
                                                        value={priceDate}
                                                        onChange={(e) => setPriceDate(e.target.value)}
                                                        className="ui-input h-8 text-xs"
                                                    />
                                                    <select
                                                        value={priceSource}
                                                        onChange={(e) => setPriceSource(e.target.value as 'manual' | 'imported')}
                                                        className="ui-select h-8 text-xs"
                                                    >
                                                        <option value="manual">manual</option>
                                                        <option value="imported">imported</option>
                                                    </select>
                                                    <button type="button" onClick={() => submitPriceUpdate(h.id)} className="ui-btn-primary h-8 px-2 text-xs">
                                                        {t('common.save', activeLocale)}
                                                    </button>
                                                    <button type="button" onClick={() => setEditingPriceId(null)} className="ui-btn-secondary h-8 px-2 text-xs">
                                                        {t('common.cancel', activeLocale)}
                                                    </button>
                                                </div>
                                            ) : (
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setEditingPriceId(h.id);
                                                        setPriceInput(hideAmounts ? '' : h.latest_price ?? '');
                                                        setPriceDate(h.latest_price_date ?? todayUtc);
                                                    }}
                                                    className="ui-btn-secondary h-8 px-2.5 text-xs"
                                                >
                                                    {t('wealth.update_price', activeLocale)}
                                                </button>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}

                {investmentTransactions.length > 0 && (
                    <div className="mt-5 border-t border-stone-200 pt-4 dark:border-zinc-800">
                        <h3 className="text-xs font-semibold uppercase tracking-wide ui-muted">
                            {t('wealth.tx_history', activeLocale)} ({investmentTransactions.length})
                        </h3>
                        <ul className="mt-2 divide-y divide-stone-200 text-xs dark:divide-zinc-800">
                            {investmentTransactions.map((tx) => (
                                <li key={tx.id} className="flex flex-wrap items-center justify-between gap-2 py-2 tabular-nums">
                                    <span>
                                        {tx.transaction_date} · <strong>{tx.symbol}</strong> ({tx.transaction_type}) · {privateValue(tx.units)} unit
                                    </span>
                                    <span>
                                        {tx.currency_code} {privateValue(tx.gross_amount)} (fee {privateValue(tx.fee_amount)})
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
