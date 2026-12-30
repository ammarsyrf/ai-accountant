import { Head, router, useForm, usePage } from '@inertiajs/react';
import { gooeyToast } from 'goey-toast';
import { useEffect, useState } from 'react';
import TransactionIcon from '@/Components/TransactionIcon';
import AppLayout from '@/Layouts/AppLayout';
import { amountPrefix, amountToneClass, labelAccountType, labelSources, labelStatus, labelType } from '@/lib/format';
import { formatMoney, t } from '@/lib/i18n';
import { formatMoneyInput, parseMoneyInput } from '@/lib/moneyInput';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type {
    CategoryItem,
    FinancialAccountItem,
    FinancialAccountType,
    TransactionItem,
    TransactionType,
} from '@/types/transactions';

export interface PaginationMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

export interface TransactionsPageProps {
    financialAccounts: FinancialAccountItem[];
    categories: CategoryItem[];
    transactions: TransactionItem[];
    pagination?: PaginationMeta;
    accountTypes: FinancialAccountType[];
    transactionTypes: TransactionType[];
    todayUtc: string;
}

export default function Index({
    financialAccounts,
    categories,
    transactions,
    pagination,
    accountTypes,
    transactionTypes,
    todayUtc,
}: TransactionsPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const [reversingId, setReversingId] = useState<number | null>(null);
    const [editingAccountId, setEditingAccountId] = useState<number | null>(null);
    const [accountEditForm, setAccountEditForm] = useState({ name: '', institution: '', account_number: '' });
    const [savingAccountEdit, setSavingAccountEdit] = useState(false);
    const [confirmDeleteAccountId, setConfirmDeleteAccountId] = useState<number | null>(null);
    const [deletingAccountId, setDeletingAccountId] = useState<number | null>(null);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [savingEdit, setSavingEdit] = useState(false);
    const [revealEditAmount, setRevealEditAmount] = useState(false);
    const [editForm, setEditForm] = useState({
        description: '',
        amount: '',
        transaction_date: '',
        financial_account_id: '',
        category_id: '',
        external_reference: '',
        notes: '',
    });
    const [selectedId, setSelectedId] = useState<number | null>(() => {
        if (typeof window === 'undefined') {
            return null;
        }
        const id = Number(new URLSearchParams(window.location.search).get('transaction'));
        return Number.isInteger(id) && id > 0 ? id : null;
    });

    const accountForm = useForm({
        name: '',
        account_type: (accountTypes[1] ?? 'bank') as FinancialAccountType,
        institution: '',
        account_number: '',
        opening_balance: '0.00',
        opening_balance_date: todayUtc,
    });

    const txnForm = useForm({
        transaction_type: 'expense' as TransactionType,
        transaction_date: todayUtc,
        description: '',
        amount: '',
        financial_account_id: financialAccounts[0] ? String(financialAccounts[0].id) : '',
        destination_financial_account_id: '',
        category_id: '',
        merchant_name: '',
        auto_post: true,
    });

    const reversalForm = useForm({ reason: '' });

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setReversingId(null);
                setSelectedId(null);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    const submitAccount = (e: React.FormEvent) => {
        e.preventDefault();
        accountForm.post('/transactions/accounts', {
            preserveScroll: true,
            onSuccess: () => accountForm.reset('name', 'institution', 'account_number', 'opening_balance'),
        });
    };

    const submitTransaction = (e: React.FormEvent) => {
        e.preventDefault();
        txnForm.post('/transactions', {
            preserveScroll: true,
            onSuccess: () => txnForm.reset('description', 'amount', 'merchant_name', 'destination_financial_account_id'),
        });
    };

    const postTransaction = (id: number) => {
        router.post(`/transactions/${id}/post`, {}, { preserveScroll: true });
    };

    const submitReversal = (e: React.FormEvent, id: number) => {
        e.preventDefault();
        reversalForm.post(`/transactions/${id}/reverse`, {
            preserveScroll: true,
            onSuccess: () => {
                reversalForm.reset();
                setReversingId(null);
            },
        });
    };

    const isTransfer = txnForm.data.transaction_type === 'transfer';
    const ledgerError = (txnForm.errors as Record<string, string | undefined>).ledger;

    const [hideAmounts] = useHideAmounts();
    const [searchQuery, setSearchQuery] = useState('');
    const [accountFilter, setAccountFilter] = useState('');
    const [statusFilter, setStatusFilter] = useState('');
    const [categoryFilter, setCategoryFilter] = useState('');
    const [typeFilter, setTypeFilter] = useState<'all' | 'expense' | 'income' | 'transfer'>('all');
    const [sortBy, setSortBy] = useState<'newest' | 'date' | 'highest'>('date');
    const [onlyWhatCounts, setOnlyWhatCounts] = useState(false);

    const typeCounts = transactions.reduce(
        (acc, txn) => {
            acc.all += 1;
            if (txn.transaction_type === 'expense' || txn.transaction_type === 'fee') acc.expense += 1;
            else if (txn.transaction_type === 'income' || txn.transaction_type === 'refund') acc.income += 1;
            else if (txn.transaction_type === 'transfer') acc.transfer += 1;
            return acc;
        },
        { all: 0, expense: 0, income: 0, transfer: 0 },
    );

    const filteredTransactions = transactions
        .filter((txn) => {
            if (typeFilter === 'expense' && txn.transaction_type !== 'expense' && txn.transaction_type !== 'fee') {
                return false;
            }
            if (typeFilter === 'income' && txn.transaction_type !== 'income' && txn.transaction_type !== 'refund') {
                return false;
            }
            if (typeFilter === 'transfer' && txn.transaction_type !== 'transfer') {
                return false;
            }
            if (onlyWhatCounts && (txn.transaction_type === 'transfer' || txn.status === 'excluded')) {
                return false;
            }
            if (accountFilter && txn.financial_account_name !== accountFilter) {
                return false;
            }
            if (statusFilter && txn.status !== statusFilter) {
                return false;
            }
            if (categoryFilter && (txn.category_name ?? 'Belum dikategorikan') !== categoryFilter) {
                return false;
            }
            if (searchQuery.trim() !== '') {
                const q = searchQuery.toLowerCase();
                const hay = [txn.merchant_name, txn.description, txn.category_name, txn.financial_account_name, txn.transaction_type]
                    .filter(Boolean)
                    .join(' ')
                    .toLowerCase();
                if (!hay.includes(q)) {
                    return false;
                }
            }
            return true;
        })
        .sort((a, b) => {
            if (sortBy === 'highest') {
                return Number(b.amount) - Number(a.amount);
            }
            return sortBy === 'date'
                ? (b.transaction_date ?? '').localeCompare(a.transaction_date ?? '') || b.id - a.id
                : b.id - a.id;
        });

    const filteredTotal = filteredTransactions.reduce((sum, txn) => sum + Number(txn.amount), 0);
    const hasActiveFilter = searchQuery !== '' || accountFilter !== '' || statusFilter !== '' || categoryFilter !== '' || typeFilter !== 'all' || sortBy !== 'date' || onlyWhatCounts;
    const selectedTransaction = transactions.find((txn) => txn.id === selectedId);

    return (
        <AppLayout title={t('transactions.title', activeLocale)} subtitle={t('transactions.subtitle', activeLocale)}>
            <Head title="Transaksi" />

            <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                <h1 className="sr-only">Rekening keuangan dan transaksi</h1>
                <p className="text-sm ui-muted">
                    {financialAccounts.length} rekening terhubung • {transactions.length} transaksi tersimpan
                </p>
                <div className="flex shrink-0 flex-wrap gap-2">
                    <a href="/transactions/export.csv" className="ui-btn-secondary text-xs">
                        Export CSV
                    </a>
                    <a href="#accounts-heading" className="ui-btn-secondary text-xs">
                        + Tambah rekening ({financialAccounts.length})
                    </a>
                    <a href="#record-txn-heading" className="ui-btn-primary text-xs">
                        + Catat manual
                    </a>
                </div>
            </div>

            {ledgerError && (
                <div role="alert" className="ui-alert-error mt-6">
                    {ledgerError}
                </div>
            )}

            <div className="flex flex-col">
                <section aria-labelledby="txn-list-heading" className="ui-card order-2 mt-4 overflow-hidden sm:mt-6">
                    <div className="st-border flex flex-col gap-3 border-b px-3.5 py-3.5 sm:px-5 sm:py-4">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                                <h2 id="txn-list-heading" className="text-base font-semibold">
                                    Daftar transaksi ({filteredTransactions.length})
                                </h2>
                                {filteredTransactions.length > 0 && (
                                    <span className="text-xs font-semibold tabular-nums ui-muted">
                                        Total: {maskAmount(`IDR ${filteredTotal.toLocaleString('id-ID', { maximumFractionDigits: 0 })}`, hideAmounts)}
                                    </span>
                                )}
                            </div>
                            {hasActiveFilter && (
                                <button
                                    type="button"
                                    onClick={() => {
                                        setSearchQuery('');
                                        setAccountFilter('');
                                        setStatusFilter('');
                                        setCategoryFilter('');
                                        setTypeFilter('all');
                                        setSortBy('date');
                                        setOnlyWhatCounts(false);
                                    }}
                                    className="st-text-primary inline-flex min-h-10 items-center px-2 text-xs font-semibold hover:underline"
                                >
                                    Reset filter
                                </button>
                            )}
                        </div>

                        <div className="-mx-1 flex flex-nowrap gap-1.5 overflow-x-auto px-1 pb-1 sm:mx-0 sm:flex-wrap sm:overflow-visible sm:px-0 sm:pb-0" role="group" aria-label="Filter tipe transaksi">
                            {(
                                [
                                    { id: 'all', label: 'Semua', count: typeCounts.all },
                                    { id: 'expense', label: 'Pengeluaran', count: typeCounts.expense },
                                    { id: 'income', label: 'Pemasukan', count: typeCounts.income },
                                    { id: 'transfer', label: 'Transfer', count: typeCounts.transfer },
                                ] as const
                            ).map((tab) => {
                                const active = typeFilter === tab.id;
                                return (
                                    <button
                                        key={tab.id}
                                        type="button"
                                        onClick={() => setTypeFilter(tab.id)}
                                        aria-pressed={active}
                                        className={
                                            active
                                                ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold'
                                                : 'ui-btn-secondary min-h-10 px-3.5 text-xs'
                                        }
                                    >
                                        {tab.label} <span className="ml-1 tabular-nums opacity-80">{tab.count}</span>
                                    </button>
                                );
                            })}
                        </div>

                        <div className="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-6">
                            <input
                                type="search"
                                aria-label="Cari transaksi"
                                placeholder="Cari merchant / kategori..."
                                value={searchQuery}
                                onChange={(e) => setSearchQuery(e.target.value)}
                                className="ui-input text-xs sm:col-span-2 xl:col-span-2"
                            />
                            <select
                                aria-label="Filter kategori"
                                value={categoryFilter}
                                onChange={(e) => setCategoryFilter(e.target.value)}
                                className="ui-select text-xs"
                            >
                                <option value="">Semua kategori</option>
                                {Array.from(new Set(transactions.map((txn) => txn.category_name ?? 'Belum dikategorikan')))
                                    .sort()
                                    .map((category) => (
                                        <option key={category} value={category}>
                                            {category}
                                        </option>
                                    ))}
                            </select>
                            <select
                                aria-label="Filter rekening"
                                value={accountFilter}
                                onChange={(e) => setAccountFilter(e.target.value)}
                                className="ui-select text-xs"
                            >
                                <option value="">Semua rekening</option>
                                {financialAccounts.map((acc) => (
                                    <option key={acc.id} value={acc.name}>
                                        {acc.name}
                                    </option>
                                ))}
                            </select>
                            <select
                                aria-label="Filter status"
                                value={statusFilter}
                                onChange={(e) => setStatusFilter(e.target.value)}
                                className="ui-select text-xs"
                            >
                                <option value="">Semua status</option>
                                <option value="candidate">Kandidat</option>
                                <option value="confirmed">Tercatat</option>
                                <option value="posted">Terbukukan</option>
                                <option value="reversed">Dibalikkan</option>
                            </select>
                            <select
                                aria-label="Urutkan transaksi"
                                value={sortBy}
                                onChange={(e) => setSortBy(e.target.value as 'newest' | 'date' | 'highest')}
                                className="ui-select text-xs"
                            >
                                <option value="newest">Terbaru ditambahkan</option>
                                <option value="date">Tanggal transaksi</option>
                                <option value="highest">Nominal tertinggi</option>
                            </select>
                        </div>

                        <div>
                            <button
                                type="button"
                                onClick={() => setOnlyWhatCounts((prev) => !prev)}
                                aria-pressed={onlyWhatCounts}
                                className={
                                    onlyWhatCounts
                                        ? 'st-nav-active min-h-10 rounded-lg px-3.5 text-xs font-semibold'
                                        : 'ui-btn-secondary min-h-10 text-xs'
                                }
                            >
                                Hanya yang dihitung (tanpa transfer)
                            </button>
                        </div>
                    </div>

                    {filteredTransactions.length === 0 ? (
                        <div className="px-5 py-6 text-sm ui-muted">
                            {transactions.length === 0
                                ? 'Belum ada transaksi tercatat. Tambahkan rekening keuangan lalu simpan transaksi pertama Anda di bawah.'
                                : 'Tidak ada transaksi yang cocok dengan pencarian atau filter aktif.'}
                        </div>
                    ) : (
                        <div className="px-3 pb-3 sm:px-5">
                            {filteredTransactions.map((txn, index) => {
                                const showDate = sortBy === 'date' && (index === 0 || filteredTransactions[index - 1].transaction_date !== txn.transaction_date);
                                const name = txn.merchant_name || txn.description;
                                const isTransferRow = txn.transaction_type === 'transfer';
                                const subtitle = txn.category_name ?? (isTransferRow ? 'Pemindahan dana' : 'Belum dikategorikan');
                                return (
                                    <div key={txn.id}>
                                        {showDate && (
                                            <h3 className="px-2 pb-2 pt-5 text-xs font-semibold ui-muted">
                                                {new Date(`${txn.transaction_date}T12:00:00`).toLocaleDateString('id-ID', {
                                                    weekday: 'short',
                                                    day: 'numeric',
                                                    month: 'short',
                                                    year: 'numeric',
                                                })}
                                            </h3>
                                        )}
                                        <button
                                            type="button"
                                            onClick={() => setSelectedId(txn.id)}
                                            className="st-border grid min-h-16 w-full grid-cols-[1fr_auto] items-center gap-3 border-b px-2 py-3 text-left transition-colors last:border-0 hover:bg-[var(--st-surface-low)] sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]"
                                        >
                                            <span className="flex min-w-0 items-center gap-3">
                                                <TransactionIcon label={name} category={txn.category_name} type={txn.transaction_type} />
                                                <span className="min-w-0">
                                                    <span className="block truncate text-sm font-semibold">{name}</span>
                                                    <span className="block truncate text-xs ui-muted sm:hidden">
                                                        {txn.transaction_date} · {subtitle} · {labelType(txn.transaction_type)}
                                                    </span>
                                                </span>
                                            </span>
                                            <span className="hidden truncate text-xs ui-muted sm:block">
                                                {subtitle} · {txn.transaction_date}
                                            </span>
                                            <span className="hidden truncate text-xs ui-muted sm:block">
                                                {txn.financial_account_name ?? labelType(txn.transaction_type)}
                                            </span>
                                            <span className={`text-right text-sm font-semibold tabular-nums ${amountToneClass(txn.transaction_type)}`}>
                                                <span className="block">
                                                    {maskAmount(`${amountPrefix(txn.transaction_type)}${txn.currency_code} ${Number(txn.amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                                                </span>
                                                {txn.base_currency && txn.currency_code !== txn.base_currency && (
                                                    <span className="block text-[11px] font-normal ui-muted">
                                                        {txn.fx_unavailable || txn.converted_amount === null || txn.converted_amount === undefined
                                                            ? `Kurs ${txn.currency_code}→${txn.base_currency} tidak tersedia`
                                                            : maskAmount(`≈ ${txn.base_currency} ${Number(txn.converted_amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })} (${txn.fx_rate} · ${txn.fx_rate_date})`, hideAmounts)}
                                                    </span>
                                                )}
                                            </span>
                                        </button>
                                    </div>
                                );
                            })}
                        </div>
                    )}

                    {pagination && pagination.last_page > 1 && (
                        <nav
                            aria-label="Navigasi halaman transaksi"
                            className="st-border flex flex-wrap items-center justify-between gap-3 border-t px-4 py-3 text-body-sm"
                            style={{ backgroundColor: 'var(--st-surface-low)' }}
                        >
                            <span className="ui-muted tabular-nums">
                                Menampilkan {pagination.from ?? 0}–{pagination.to ?? 0} dari {pagination.total} transaksi
                            </span>
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    disabled={pagination.current_page <= 1}
                                    onClick={() => router.get('/transactions', { page: pagination.current_page - 1 }, { preserveScroll: true })}
                                    className="ui-btn-secondary min-h-9 px-3 text-label-md"
                                >
                                    Sebelumnya
                                </button>
                                <span className="px-2 font-mono text-mono-sm ui-muted tabular-nums">
                                    Halaman {pagination.current_page} / {pagination.last_page}
                                </span>
                                <button
                                    type="button"
                                    disabled={pagination.current_page >= pagination.last_page}
                                    onClick={() => router.get('/transactions', { page: pagination.current_page + 1 }, { preserveScroll: true })}
                                    className="ui-btn-secondary min-h-9 px-3 text-label-md"
                                >
                                    Berikutnya
                                </button>
                            </div>
                        </nav>
                    )}
                </section>

                <div className="order-1 mt-4 flex flex-col gap-5 sm:mt-6">
                    <section id="accounts-section" aria-labelledby="accounts-heading" className="ui-card scroll-mt-6 p-4 sm:p-5">
                        <h2 id="accounts-heading" className="scroll-mt-6 text-base font-semibold">
                            Rekening keuangan ({financialAccounts.length})
                        </h2>

                        {financialAccounts.length === 0 ? (
                            <p className="mt-3 text-sm ui-muted">
                                Belum ada rekening keuangan. Tambahkan rekening tunai, bank, atau e-wallet di bawah ini terlebih dahulu.
                            </p>
                        ) : (
                            <ul className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
                                {financialAccounts.map((acc) => (
                                    <li key={acc.id} className="ui-card-subtle flex flex-col justify-between gap-2.5 p-3.5">
                                        {editingAccountId === acc.id ? (
                                            <form
                                                onSubmit={(e) => {
                                                    e.preventDefault();
                                                    setSavingAccountEdit(true);
                                                    router.put(
                                                        `/transactions/accounts/${acc.id}`,
                                                        {
                                                            name: accountEditForm.name,
                                                            institution: accountEditForm.institution || null,
                                                            account_number: accountEditForm.account_number || null,
                                                        },
                                                        {
                                                            preserveScroll: true,
                                                            onSuccess: () => setEditingAccountId(null),
                                                            onFinish: () => setSavingAccountEdit(false),
                                                        },
                                                    );
                                                }}
                                                className="space-y-2"
                                            >
                                                <input
                                                    type="text"
                                                    required
                                                    aria-label="Nama rekening"
                                                    value={accountEditForm.name}
                                                    onChange={(e) => setAccountEditForm((f) => ({ ...f, name: e.target.value }))}
                                                    placeholder="Nama rekening"
                                                    className="ui-input min-h-9 py-1 text-xs"
                                                />
                                                <div className="grid grid-cols-2 gap-2">
                                                    <input
                                                        type="text"
                                                        aria-label="Institusi"
                                                        value={accountEditForm.institution}
                                                        onChange={(e) => setAccountEditForm((f) => ({ ...f, institution: e.target.value }))}
                                                        placeholder="Bank / E-Wallet"
                                                        className="ui-input min-h-9 py-1 text-xs"
                                                    />
                                                    <input
                                                        type="text"
                                                        aria-label="Nomor rekening"
                                                        value={accountEditForm.account_number}
                                                        onChange={(e) => setAccountEditForm((f) => ({ ...f, account_number: e.target.value }))}
                                                        placeholder="No. rekening (opsional)"
                                                        className="ui-input min-h-9 py-1 font-mono text-xs"
                                                    />
                                                </div>
                                                <div className="flex justify-end gap-1.5">
                                                    <button type="button" onClick={() => setEditingAccountId(null)} className="ui-btn-secondary min-h-8 px-2.5 py-1 text-xs">
                                                        Batal
                                                    </button>
                                                    <button type="submit" disabled={savingAccountEdit} className="ui-btn-primary min-h-8 px-2.5 py-1 text-xs">
                                                        {savingAccountEdit ? 'Menyimpan...' : 'Simpan'}
                                                    </button>
                                                </div>
                                            </form>
                                        ) : (
                                            <div className="flex flex-1 flex-col justify-between gap-2.5">
                                                <div className="flex items-start justify-between gap-3">
                                                    <div className="min-w-0">
                                                        <p className="break-words text-sm font-semibold">{acc.name}</p>
                                                        <p className="text-xs ui-muted">
                                                            {labelAccountType(acc.account_type)}
                                                            {acc.institution ? ` · ${acc.institution}` : ''}
                                                            {acc.account_number_masked ? ` · ${acc.account_number_masked}` : ''}
                                                        </p>
                                                    </div>
                                                    <span className="shrink-0 text-sm font-semibold tabular-nums">
                                                        {maskAmount(formatMoney(acc.ledger_balance, acc.currency_code, activeLocale), hideAmounts)}
                                                    </span>
                                                </div>
                                                <div className="flex items-center justify-end gap-3 border-t border-stone-200/70 pt-2 dark:border-zinc-800/70">
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setAccountEditForm({
                                                                name: acc.name,
                                                                institution: acc.institution ?? '',
                                                                account_number: '',
                                                            });
                                                            setConfirmDeleteAccountId(null);
                                                            setEditingAccountId(acc.id);
                                                        }}
                                                        aria-label={`Edit rekening ${acc.name}`}
                                                        className="text-xs font-medium st-text-primary hover:underline"
                                                    >
                                                        Edit
                                                    </button>
                                                    {confirmDeleteAccountId === acc.id ? (
                                                        <span className="inline-flex items-center gap-2">
                                                            <button
                                                                type="button"
                                                                disabled={deletingAccountId === acc.id}
                                                                onClick={() => {
                                                                    const showError = () => {
                                                                        gooeyToast.error('Rekening belum berhasil dihapus', {
                                                                            description: 'Coba lagi setelah memeriksa koneksi.',
                                                                        });
                                                                    };
                                                                    router.delete(`/transactions/accounts/${acc.id}`, {
                                                                        preserveScroll: true,
                                                                        onStart: () => setDeletingAccountId(acc.id),
                                                                        onSuccess: (page) => {
                                                                            const status = (page.props as { flash?: { status?: string | null } })?.flash?.status ?? '';
                                                                            if (status.includes('dinonaktifkan')) {
                                                                                gooeyToast.success('Rekening dinonaktifkan', {
                                                                                    description: `${acc.name} disembunyikan; riwayat transaksi & jurnal tetap tersimpan.`,
                                                                                });
                                                                            } else {
                                                                                gooeyToast.success('Rekening berhasil dihapus', {
                                                                                    description: `${acc.name} telah dihapus dari daftar rekening.`,
                                                                                });
                                                                            }
                                                                        },
                                                                        onError: showError,
                                                                        onHttpException: showError,
                                                                        onNetworkError: showError,
                                                                        onFinish: () => {
                                                                            setDeletingAccountId(null);
                                                                            setConfirmDeleteAccountId(null);
                                                                        },
                                                                    });
                                                                }}
                                                                className="text-xs font-semibold text-red-700 hover:underline dark:text-red-400"
                                                            >
                                                                {deletingAccountId === acc.id ? 'Menghapus...' : 'Yakin hapus'}
                                                            </button>
                                                            <button
                                                                type="button"
                                                                onClick={() => setConfirmDeleteAccountId(null)}
                                                                className="text-xs ui-muted hover:underline"
                                                            >
                                                                Batal
                                                            </button>
                                                        </span>
                                                    ) : (
                                                        <button
                                                            type="button"
                                                            onClick={() => setConfirmDeleteAccountId(acc.id)}
                                                            aria-label={`Hapus rekening ${acc.name}`}
                                                            className="text-xs font-medium text-red-700 hover:underline dark:text-red-400"
                                                        >
                                                            Hapus
                                                        </button>
                                                    )}
                                                </div>
                                            </div>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}

                        <form onSubmit={submitAccount} className="mt-5 border-t border-stone-200 pt-4 dark:border-zinc-800" noValidate>
                            <h3 className="text-sm font-semibold">Tambah rekening keuangan</h3>

                            <div className="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4 lg:items-end">
                                <div>
                                    <label htmlFor="fa-name" className="ui-label text-xs">
                                        Nama rekening
                                    </label>
                                    <input
                                        id="fa-name"
                                        type="text"
                                        required
                                        value={accountForm.data.name}
                                        onChange={(e) => accountForm.setData('name', e.target.value)}
                                        placeholder="BCA Utama"
                                        className="ui-input mt-1"
                                    />
                                    {accountForm.errors.name && (
                                        <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                            {accountForm.errors.name}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="fa-type" className="ui-label text-xs">
                                        Tipe
                                    </label>
                                    <select
                                        id="fa-type"
                                        value={accountForm.data.account_type}
                                        onChange={(e) => accountForm.setData('account_type', e.target.value as FinancialAccountType)}
                                        className="ui-select mt-1"
                                    >
                                        {accountTypes.map((t) => (
                                            <option key={t} value={t}>
                                                {labelAccountType(t)}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label htmlFor="fa-opening" className="ui-label text-xs">
                                        Saldo awal
                                    </label>
                                    <input
                                        id="fa-opening"
                                        type="text"
                                        inputMode="decimal"
                                        value={formatMoneyInput(accountForm.data.opening_balance)}
                                        onChange={(e) => accountForm.setData('opening_balance', parseMoneyInput(e.target.value))}
                                        className="ui-input mt-1 tabular-nums"
                                    />
                                </div>

                                <button type="submit" disabled={accountForm.processing} className="ui-btn-primary w-full">
                                    {accountForm.processing ? 'Menambahkan...' : 'Tambah rekening'}
                                </button>
                            </div>
                        </form>
                    </section>

                    <section id="record-txn-section" aria-labelledby="record-txn-heading" className="ui-card scroll-mt-6 p-4 sm:p-5">
                        <h2 id="record-txn-heading" className="scroll-mt-6 text-base font-semibold">
                            Catat transaksi manual
                        </h2>

                        <form onSubmit={submitTransaction} className="mt-4 space-y-4" noValidate>
                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
                                <div>
                                    <label htmlFor="txn-type" className="ui-label">
                                        Tipe
                                    </label>
                                    <select
                                        id="txn-type"
                                        value={txnForm.data.transaction_type}
                                        onChange={(e) => txnForm.setData('transaction_type', e.target.value as TransactionType)}
                                        className="ui-select mt-1"
                                    >
                                        {transactionTypes.map((t) => (
                                            <option key={t} value={t}>
                                                {labelType(t)}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div>
                                    <label htmlFor="txn-date" className="ui-label">
                                        Tanggal (UTC)
                                    </label>
                                    <input
                                        id="txn-date"
                                        type="date"
                                        required
                                        value={txnForm.data.transaction_date}
                                        onChange={(e) => txnForm.setData('transaction_date', e.target.value)}
                                        className="ui-input mt-1 tabular-nums"
                                    />
                                </div>

                                <div>
                                    <label htmlFor="txn-amount" className="ui-label">
                                        Nominal (IDR)
                                    </label>
                                    <input
                                        id="txn-amount"
                                        type="text"
                                        inputMode="decimal"
                                        required
                                        value={formatMoneyInput(txnForm.data.amount)}
                                        onChange={(e) => txnForm.setData('amount', parseMoneyInput(e.target.value))}
                                        placeholder="50.000"
                                        className="ui-input mt-1 tabular-nums"
                                    />
                                    {txnForm.errors.amount && (
                                        <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                            {txnForm.errors.amount}
                                        </p>
                                    )}
                                </div>
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="txn-account" className="ui-label">
                                        {isTransfer ? 'Rekening asal' : 'Rekening keuangan'}
                                    </label>
                                    <select
                                        id="txn-account"
                                        required
                                        value={txnForm.data.financial_account_id}
                                        onChange={(e) => txnForm.setData('financial_account_id', e.target.value)}
                                        className="ui-select mt-1"
                                    >
                                        <option value="">Pilih rekening</option>
                                        {financialAccounts.map((acc) => (
                                            <option key={acc.id} value={acc.id}>
                                                {acc.name} ({acc.account_type})
                                            </option>
                                        ))}
                                    </select>
                                    {txnForm.errors.financial_account_id && (
                                        <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                            {txnForm.errors.financial_account_id}
                                        </p>
                                    )}
                                </div>

                                {isTransfer ? (
                                    <div>
                                        <label htmlFor="txn-dest-account" className="ui-label">
                                            Rekening tujuan
                                        </label>
                                        <select
                                            id="txn-dest-account"
                                            required
                                            value={txnForm.data.destination_financial_account_id}
                                            onChange={(e) => txnForm.setData('destination_financial_account_id', e.target.value)}
                                            className="ui-select mt-1"
                                        >
                                            <option value="">Pilih rekening tujuan</option>
                                            {financialAccounts.map((acc) => (
                                                <option key={acc.id} value={acc.id}>
                                                    {acc.name} ({acc.account_type})
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                ) : (
                                    <div>
                                        <label htmlFor="txn-category" className="ui-label">
                                            Kategori
                                        </label>
                                        <select
                                            id="txn-category"
                                            value={txnForm.data.category_id}
                                            onChange={(e) => txnForm.setData('category_id', e.target.value)}
                                            className="ui-select mt-1"
                                        >
                                            <option value="">Kategori default</option>
                                            {categories.map((cat) => (
                                                <option key={cat.id} value={cat.id}>
                                                    {cat.name} ({cat.category_type})
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}
                            </div>

                            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label htmlFor="txn-desc" className="ui-label">
                                        Deskripsi
                                    </label>
                                    <input
                                        id="txn-desc"
                                        type="text"
                                        required
                                        value={txnForm.data.description}
                                        onChange={(e) => txnForm.setData('description', e.target.value)}
                                        placeholder="Belanja harian atau transfer bulanan"
                                        className="ui-input mt-1"
                                    />
                                    {txnForm.errors.description && (
                                        <p role="alert" className="mt-1 text-xs font-medium text-red-800 dark:text-red-300">
                                            {txnForm.errors.description}
                                        </p>
                                    )}
                                </div>

                                <div>
                                    <label htmlFor="txn-merchant" className="ui-label">
                                        Merchant (opsional)
                                    </label>
                                    <input
                                        id="txn-merchant"
                                        type="text"
                                        value={txnForm.data.merchant_name}
                                        onChange={(e) => txnForm.setData('merchant_name', e.target.value)}
                                        placeholder="Nama merchant"
                                        className="ui-input mt-1"
                                    />
                                </div>
                            </div>

                            <div className="flex flex-wrap items-center justify-between gap-4 pt-2">
                                <label className="inline-flex min-h-11 items-center gap-2.5 text-sm text-stone-700 dark:text-zinc-300">
                                    <input
                                        type="checkbox"
                                        checked={txnForm.data.auto_post}
                                        onChange={(e) => txnForm.setData('auto_post', e.target.checked)}
                                        className="h-4 w-4 rounded border-stone-500 accent-teal-800 dark:accent-teal-400"
                                    />
                                    Posting langsung ke buku besar
                                </label>

                                <button
                                    type="submit"
                                    disabled={txnForm.processing || financialAccounts.length === 0}
                                    className="ui-btn-primary"
                                >
                                    {txnForm.processing ? 'Menyimpan...' : 'Simpan transaksi'}
                                </button>
                            </div>
                        </form>
                    </section>
                </div>
            </div>

            {selectedTransaction && (
                <div
                    className="fixed inset-0 z-50 flex justify-end bg-stone-950/60"
                    onClick={() => {
                        setSelectedId(null);
                        setReversingId(null);
                        setEditingId(null);
                    }}
                >
                    <aside
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="transaction-detail-title"
                        className="h-full w-full max-w-md overflow-y-auto border-l border-stone-200 bg-white p-6 text-stone-900 shadow-2xl dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-50"
                        onClick={(event) => event.stopPropagation()}
                    >
                        <div className="flex items-center justify-between">
                            <h2 id="transaction-detail-title" className="text-lg font-semibold">
                                Detail transaksi #{selectedTransaction.id}
                            </h2>
                            <button
                                type="button"
                                onClick={() => {
                                    setSelectedId(null);
                                    setReversingId(null);
                                    setEditingId(null);
                                }}
                                aria-label="Tutup detail"
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-2xl text-stone-600 hover:bg-stone-100 dark:text-zinc-400 dark:hover:bg-zinc-800"
                            >
                                ×
                            </button>
                        </div>

                        <div className="mt-6 flex items-center gap-3">
                            <TransactionIcon
                                label={selectedTransaction.merchant_name || selectedTransaction.description}
                                category={selectedTransaction.category_name}
                                type={selectedTransaction.transaction_type}
                            />
                            <div className="min-w-0">
                                <h3 className="break-words text-lg font-semibold">
                                    {selectedTransaction.merchant_name || selectedTransaction.description}
                                </h3>
                                <p className="text-sm tabular-nums ui-muted">{selectedTransaction.transaction_date}</p>
                            </div>
                        </div>

                        <p className="mt-5 text-2xl font-semibold tabular-nums">
                            {maskAmount(`${selectedTransaction.currency_code} ${Number(selectedTransaction.amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)}
                        </p>

                        {editingId === selectedTransaction.id ? (
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    setSavingEdit(true);
                                    router.put(
                                        `/transactions/${selectedTransaction.id}`,
                                        {
                                            description: editForm.description || null,
                                            amount: editForm.amount || undefined,
                                            transaction_date: editForm.transaction_date || undefined,
                                            financial_account_id: editForm.financial_account_id ? Number(editForm.financial_account_id) : null,
                                            category_id: editForm.category_id ? Number(editForm.category_id) : null,
                                            external_reference: editForm.external_reference || null,
                                            notes: editForm.notes || null,
                                        },
                                        {
                                            preserveScroll: true,
                                            onSuccess: () => setEditingId(null),
                                            onFinish: () => setSavingEdit(false),
                                        },
                                    );
                                }}
                                className="mt-6 space-y-3"
                            >
                                <div>
                                    <label htmlFor="tx-edit-desc" className="ui-label">Deskripsi</label>
                                    <input
                                        id="tx-edit-desc"
                                        type="text"
                                        value={editForm.description}
                                        onChange={(e) => setEditForm((f) => ({ ...f, description: e.target.value }))}
                                        className="ui-input mt-1"
                                    />
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <div className="flex items-center justify-between gap-2">
                                            <label htmlFor="tx-edit-amount" className="ui-label">Nominal ({selectedTransaction.currency_code})</label>
                                            {hideAmounts && (
                                                <button
                                                    type="button"
                                                    onClick={() => setRevealEditAmount((v) => !v)}
                                                    className="text-xs font-medium st-text-primary hover:underline"
                                                >
                                                    {revealEditAmount ? 'Sembunyikan' : 'Tampilkan'}
                                                </button>
                                            )}
                                        </div>
                                        <input
                                            id="tx-edit-amount"
                                            type={hideAmounts && !revealEditAmount ? 'password' : 'text'}
                                            inputMode="decimal"
                                            required
                                            value={formatMoneyInput(editForm.amount)}
                                            onChange={(e) => setEditForm((f) => ({ ...f, amount: parseMoneyInput(e.target.value) }))}
                                            className="ui-input mt-1 font-mono tabular-nums"
                                        />
                                    </div>
                                    <div>
                                        <label htmlFor="tx-edit-date" className="ui-label">Tanggal</label>
                                        <input
                                            id="tx-edit-date"
                                            type="date"
                                            required
                                            value={editForm.transaction_date}
                                            onChange={(e) => setEditForm((f) => ({ ...f, transaction_date: e.target.value }))}
                                            className="ui-input mt-1 font-mono tabular-nums"
                                        />
                                    </div>
                                </div>
                                <div>
                                    <label htmlFor="tx-edit-account" className="ui-label">Rekening</label>
                                    <select
                                        id="tx-edit-account"
                                        value={editForm.financial_account_id}
                                        onChange={(e) => setEditForm((f) => ({ ...f, financial_account_id: e.target.value }))}
                                        className="ui-select mt-1"
                                    >
                                        <option value="">Belum ditetapkan</option>
                                        {financialAccounts.map((acc) => (
                                            <option key={acc.id} value={String(acc.id)}>{acc.name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="tx-edit-category" className="ui-label">Kategori</label>
                                    <select
                                        id="tx-edit-category"
                                        value={editForm.category_id}
                                        onChange={(e) => setEditForm((f) => ({ ...f, category_id: e.target.value }))}
                                        className="ui-select mt-1"
                                    >
                                        <option value="">Tanpa kategori</option>
                                        {categories.map((cat) => (
                                            <option key={cat.id} value={String(cat.id)}>{cat.name}</option>
                                        ))}
                                    </select>
                                </div>
                                <div>
                                    <label htmlFor="tx-edit-ref" className="ui-label">Referensi Eksternal</label>
                                    <input
                                        id="tx-edit-ref"
                                        type="text"
                                        value={editForm.external_reference}
                                        onChange={(e) => setEditForm((f) => ({ ...f, external_reference: e.target.value }))}
                                        className="ui-input mt-1 font-mono"
                                    />
                                </div>
                                <div>
                                    <label htmlFor="tx-edit-notes" className="ui-label">Catatan</label>
                                    <textarea
                                        id="tx-edit-notes"
                                        rows={3}
                                        value={editForm.notes}
                                        onChange={(e) => setEditForm((f) => ({ ...f, notes: e.target.value }))}
                                        className="ui-input mt-1 min-h-20"
                                    />
                                </div>
                                <div className="flex gap-2 pt-2">
                                    <button type="button" onClick={() => setEditingId(null)} className="ui-btn-secondary flex-1">
                                        Batal
                                    </button>
                                    <button type="submit" disabled={savingEdit} className="ui-btn-primary flex-1">
                                        {savingEdit ? 'Menyimpan...' : 'Simpan'}
                                    </button>
                                </div>
                            </form>
                        ) : (
                            <>
                                <dl className="mt-6 space-y-2 text-sm">
                                    {[
                                        ['Deskripsi', selectedTransaction.description],
                                        ['Kategori', selectedTransaction.category_name ?? (selectedTransaction.transaction_type === 'transfer' ? 'Pemindahan dana' : 'Belum dikategorikan')],
                                        ['Tipe', labelType(selectedTransaction.transaction_type)],
                                        ['Rekening', selectedTransaction.financial_account_name ?? 'Belum ditetapkan'],
                                        ...(selectedTransaction.destination_financial_account_name ? [['Tujuan', selectedTransaction.destination_financial_account_name]] : []),
                                        ['Status', labelStatus(selectedTransaction.status)],
                                        ['Sumber', labelSources(selectedTransaction.sources)],
                                        ['Referensi', selectedTransaction.external_reference ?? '—'],
                                        ...(selectedTransaction.notes ? [['Catatan', selectedTransaction.notes]] : []),
                                    ].map(([label, value]) => (
                                        <div key={label} className="ui-card-subtle flex justify-between gap-4 px-4 py-3">
                                            <dt className="ui-muted">{label}</dt>
                                            <dd className="max-w-[65%] break-words text-right font-medium">{value}</dd>
                                        </div>
                                    ))}
                                </dl>

                                {(selectedTransaction.line_items?.length ?? 0) > 0 && (
                                    <section className="mt-4" aria-label="Rincian pembelian">
                                        <h3 className="text-sm font-semibold">Rincian pembelian</h3>
                                        {selectedTransaction.line_items?.map((item, index) => (
                                            <div key={`${index}-${item.name}`} className="flex justify-between gap-4 py-1 text-sm">
                                                <span>{item.name}</span><span>{item.currency} {item.amount}</span>
                                            </div>
                                        ))}
                                    </section>
                                )}

                                {(selectedTransaction.status === 'confirmed' || selectedTransaction.status === 'candidate') && (
                                    <div className="mt-6 space-y-2.5">
                                        <button
                                            type="button"
                                            onClick={() => {
                                                setEditForm({
                                                    description: selectedTransaction.description ?? '',
                                                    amount: selectedTransaction.amount ?? '',
                                                    transaction_date: selectedTransaction.transaction_date ?? '',
                                                    financial_account_id: selectedTransaction.financial_account_id ? String(selectedTransaction.financial_account_id) : '',
                                                    category_id: selectedTransaction.category_id ? String(selectedTransaction.category_id) : '',
                                                    external_reference: selectedTransaction.external_reference ?? '',
                                                    notes: selectedTransaction.notes ?? '',
                                                });
                                                setEditingId(selectedTransaction.id);
                                                setRevealEditAmount(false);
                                            }}
                                            className="ui-btn-secondary w-full"
                                        >
                                            Edit transaksi
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => postTransaction(selectedTransaction.id)}
                                            className="ui-btn-primary w-full"
                                        >
                                            Posting ke buku besar
                                        </button>
                                        <p className="text-xs leading-5 ui-muted">
                                            Mengunci transaksi menjadi jurnal double-entry resmi. Setelah diposting tidak bisa diedit langsung (koreksi lewat reversal).
                                        </p>
                                    </div>
                                )}
                            </>
                        )}

                        {selectedTransaction.status === 'posted' && (
                            <button
                                type="button"
                                onClick={() => {
                                    reversalForm.reset();
                                    setReversingId(selectedTransaction.id);
                                }}
                                className="ui-btn-secondary mt-6 w-full"
                            >
                                Balikkan transaksi
                            </button>
                        )}

                        {reversingId === selectedTransaction.id && (
                            <form onSubmit={(e) => submitReversal(e, selectedTransaction.id)} className="mt-4 space-y-3">
                                <label htmlFor="reversal-reason" className="ui-label">
                                    Alasan pembalikan (reversal)
                                </label>
                                <input
                                    id="reversal-reason"
                                    required
                                    value={reversalForm.data.reason}
                                    onChange={(e) => reversalForm.setData('reason', e.target.value)}
                                    className="ui-input"
                                />
                                <button disabled={reversalForm.processing} className="ui-btn-danger w-full">
                                    Konfirmasi pembalikan
                                </button>
                            </form>
                        )}
                    </aside>
                </div>
            )}
        </AppLayout>
    );
}
