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
        'common.empty': 'Belum ada data.',
        'wealth.investments': 'Portofolio Investasi',
        'fx.unavailable': 'Kurs historis tidak tersedia untuk tanggal ini.',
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
        'common.empty': 'No data yet.',
        'wealth.investments': 'Investment Portfolio',
        'fx.unavailable': 'Historical exchange rate is unavailable for this date.',
    },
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
