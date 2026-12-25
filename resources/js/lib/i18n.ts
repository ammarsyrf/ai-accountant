export type AppLocale = 'id' | 'en';

export const DEFAULT_LOCALE: AppLocale = 'id';

const MESSAGES: Record<AppLocale, Record<string, string>> = {
    id: {
        'nav.dashboard': 'Dashboard',
        'nav.transactions': 'Transaksi & Jurnal',
        'nav.accounts': 'Akun & COA',
        'nav.reconciliation': 'Inbox & Review',
        'nav.imports': 'Impor Mutasi',
        'nav.planning': 'Anggaran',
        'nav.wealth': 'Kekayaan',
        'nav.reports': 'Laporan',
        'nav.integrations': 'Koneksi Email',
        'nav.ingestion': 'Kotak Masuk Email',
        'nav.documents': 'Dokumen',
        'nav.ai': 'Ekstraksi AI',
        'nav.assistant': 'Asisten AI',
        'nav.settings': 'Pengaturan',
        'common.save': 'Simpan',
        'common.cancel': 'Batal',
        'common.update': 'Perbarui',
        'common.delete': 'Hapus',
        'common.empty': 'Belum ada data.',
        'common.language': 'Bahasa',
        'common.base_currency': 'Mata Uang Dasar',
        'wealth.investments': 'Portofolio Investasi',
        'wealth.investments_hint': 'Harga pasar tidak pernah dikarang. Valuasi belum dihitung sampai harga manual/impor diisi.',
        'wealth.record_investment': 'Catat investasi',
        'wealth.update_price': 'Update harga',
        'wealth.price_missing': 'Belum ada harga',
        'wealth.tx_history': 'Riwayat Transaksi Investasi',
        'wealth.total_return': 'Total Return',
        'fx.title': 'Kurs Historis (FX Rates)',
        'fx.hint': 'Nominal transaksi asli tidak pernah diubah. Konversi memakai kurs historis tersimpan.',
        'fx.save': 'Simpan kurs',
        'fx.unavailable': 'Kurs historis tidak tersedia untuk tanggal ini.',
        'fx.pair': 'Pasangan',
        'fx.rate': 'Kurs',
        'fx.effective_date': 'Tanggal Efektif',
        'fx.source': 'Sumber',
        'planning.bills': 'Tagihan rutin',
        'planning.rules': 'Aturan kategori otomatis',
        'reconciliation.anomalies': 'Deteksi anomali',
        'reconciliation.transfers': 'Kandidat transfer internal',
        'integrations.providers': 'Persetujuan provider pengirim',
        'reports.title': 'Laporan Keuangan',
        'reports.subtitle': 'Ringkasan aktivitas transaksi dan laporan akuntansi periode terpilih',
        'documents.title': 'Dokumen',
        'documents.subtitle': 'Unggah PDF, CSV, XLSX, atau gambar struk untuk diekstrak secara aman',
        'imports.title': 'Impor Mutasi',
        'imports.subtitle': 'Impor rekening koran CSV atau XLSX dengan pratinjau dan deteksi duplikat',
        'transactions.title': 'Transaksi & Jurnal',
        'transactions.subtitle': 'Kelola pemasukan, pengeluaran, transfer, dan posting buku besar',
    },
    en: {
        'nav.dashboard': 'Dashboard',
        'nav.transactions': 'Transactions & Journal',
        'nav.accounts': 'Accounts & COA',
        'nav.reconciliation': 'Inbox & Review',
        'nav.imports': 'Import Statements',
        'nav.planning': 'Budgets & Goals',
        'nav.wealth': 'Wealth',
        'nav.reports': 'Reports',
        'nav.integrations': 'Email Connections',
        'nav.ingestion': 'Email Inbox',
        'nav.documents': 'Documents',
        'nav.ai': 'AI Extraction',
        'nav.assistant': 'AI Assistant',
        'nav.settings': 'Settings',
        'common.save': 'Save',
        'common.cancel': 'Cancel',
        'common.update': 'Update',
        'common.delete': 'Delete',
        'common.empty': 'No data yet.',
        'common.language': 'Language',
        'common.base_currency': 'Base Currency',
        'wealth.investments': 'Investment Portfolio',
        'wealth.investments_hint': 'Market prices are never fabricated. Valuation stays blank until a manual/imported price is entered.',
        'wealth.record_investment': 'Record investment',
        'wealth.update_price': 'Update price',
        'wealth.price_missing': 'No price yet',
        'wealth.tx_history': 'Investment Transaction History',
        'wealth.total_return': 'Total Return',
        'fx.title': 'Historical FX Rates',
        'fx.hint': 'Original transaction amounts are never altered. Conversions use stored historical rates.',
        'fx.save': 'Save rate',
        'fx.unavailable': 'Historical exchange rate is unavailable for this date.',
        'fx.pair': 'Pair',
        'fx.rate': 'Rate',
        'fx.effective_date': 'Effective Date',
        'fx.source': 'Source',
        'planning.bills': 'Recurring bills',
        'planning.rules': 'Automatic category rules',
        'reconciliation.anomalies': 'Anomaly detection',
        'reconciliation.transfers': 'Internal transfer candidates',
        'integrations.providers': 'Sender provider approvals',
        'reports.title': 'Financial Reports',
        'reports.subtitle': 'Summary of transaction activity and accounting reports for the selected period',
        'documents.title': 'Documents',
        'documents.subtitle': 'Upload PDF, CSV, XLSX, or receipt images for safe extraction',
        'imports.title': 'Import Statements',
        'imports.subtitle': 'Import CSV or XLSX bank statements with preview and duplicate detection',
        'transactions.title': 'Transactions & Journal',
        'transactions.subtitle': 'Manage income, expenses, transfers, and ledger posting',
    },
};

export const TRANSLATION_KEYS = {
    id: Object.keys(MESSAGES.id),
    en: Object.keys(MESSAGES.en),
};

export function normalizeLocale(raw?: string | null): AppLocale {
    return raw === 'en' ? 'en' : 'id';
}

export function t(key: string, locale?: string | null): string {
    const resolved = normalizeLocale(locale);
    return MESSAGES[resolved][key] ?? MESSAGES.id[key] ?? key;
}

export function formatMoney(amount: string | number, currency = 'IDR', locale?: string | null): string {
    const num = Number(amount);
    if (Number.isNaN(num)) {
        return `${currency} ${String(amount)}`;
    }
    const intlLocale = normalizeLocale(locale) === 'en' ? 'en-US' : 'id-ID';
    return new Intl.NumberFormat(intlLocale, {
        style: 'currency',
        currency,
        minimumFractionDigits: currency === 'IDR' || currency === 'JPY' || currency === 'KRW' ? 0 : 2,
        maximumFractionDigits: currency === 'IDR' || currency === 'JPY' || currency === 'KRW' ? 0 : 2,
    }).format(num);
}

export function formatDate(iso: string | null | undefined, locale?: string | null): string {
    if (!iso) return '—';
    const d = new Date(iso.length === 10 ? `${iso}T00:00:00` : iso);
    if (Number.isNaN(d.getTime())) return iso;
    const intlLocale = normalizeLocale(locale) === 'en' ? 'en-US' : 'id-ID';
    return d.toLocaleDateString(intlLocale, {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
    });
}
