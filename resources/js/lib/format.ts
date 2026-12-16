const TYPE_LABELS: Record<string, string> = {
    income: 'Pemasukan',
    expense: 'Pengeluaran',
    transfer: 'Transfer',
    refund: 'Pengembalian',
    fee: 'Biaya',
    adjustment: 'Penyesuaian',
    asset_purchase: 'Pembelian aset',
    liability_payment: 'Pembayaran utang',
    investment: 'Investasi',
};

const STATUS_LABELS: Record<string, string> = {
    candidate: 'Kandidat',
    confirmed: 'Tercatat',
    posted: 'Terbukukan',
    reversed: 'Dibalikkan',
    excluded: 'Dikecualikan',
};

const ACCOUNT_TYPE_LABELS: Record<string, string> = {
    cash: 'Tunai',
    bank: 'Bank',
    ewallet: 'E-Wallet',
    credit_card: 'Kartu kredit',
    investment: 'Investasi',
    liability: 'Kewajiban',
    other: 'Lainnya',
};

const SOURCE_LABELS: Record<string, string> = {
    source_message: 'Email otomatis',
    extraction_item: 'Ekstraksi otomatis',
    document: 'Dokumen',
    import_row: 'Impor CSV',
    manual: 'Input manual',
};

export const labelType = (type: string): string => TYPE_LABELS[type] ?? type;
export const labelStatus = (status: string): string => STATUS_LABELS[status] ?? status;
export const labelAccountType = (type: string): string => ACCOUNT_TYPE_LABELS[type] ?? type;

export const labelSources = (sources: Array<{ source_type: string }>): string => {
    const unique = Array.from(new Set(sources.map((s) => SOURCE_LABELS[s.source_type] ?? s.source_type)));
    return unique.length > 0 ? unique.join(', ') : 'Input manual';
};

export const isOutflow = (type: string): boolean => type === 'expense' || type === 'fee';
export const isInflow = (type: string): boolean => type === 'income' || type === 'refund';

export const amountToneClass = (type: string): string => {
    if (isOutflow(type)) return 'text-rose-700 dark:text-rose-300';
    if (isInflow(type)) return 'text-teal-800 dark:text-teal-300';
    return 'text-stone-700 dark:text-zinc-300';
};

export const amountPrefix = (type: string): string => {
    if (isOutflow(type)) return '−';
    if (isInflow(type)) return '+';
    return '';
};

export const formatCompactIdr = (value: number): string => {
    const abs = Math.abs(value);
    const sign = value < 0 ? '−' : '';
    if (abs >= 1_000_000) return `${sign}Rp${(abs / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    if (abs >= 1_000) return `${sign}Rp${Math.round(abs / 1_000).toLocaleString('id-ID')} rb`;
    return `${sign}Rp${abs.toLocaleString('id-ID')}`;
};
