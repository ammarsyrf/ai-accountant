import { Head, router, useForm, usePage } from '@inertiajs/react';
import { gooeyToast } from 'goey-toast';
import { useEffect, useRef, useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { formatMoneyInput, parseMoneyInput } from '@/lib/moneyInput';
import { maskAmount, useHideAmounts } from '@/lib/privacy';
import type { SharedInertiaProps } from '@/types/identity';
import type { BudgetItemDto, FinancialGoalItemDto } from '@/types/planning';

export interface RecurringBillDto {
    id: number;
    merchant_name: string;
    category_id: number | null;
    average_amount: string;
    currency: string;
    interval_days: number;
    next_due_date: string | null;
    status: string;
}

export interface UserRuleDto {
    id: number;
    match_type: string;
    pattern: string;
    category_id: number;
    priority: number;
    is_active: boolean;
}

export interface BillReminderChannelStatusDto {
    configured: boolean;
    active: boolean;
    reason: string | null;
}

export interface BillReminderChannelsDto {
    in_app: BillReminderChannelStatusDto;
    email: BillReminderChannelStatusDto;
    push: BillReminderChannelStatusDto;
}

export interface BillReminderPreferencesDto {
    enabled: boolean;
    days: number;
    channels?: {
        in_app: boolean;
        email: boolean;
        push: boolean;
    };
}

export interface PlanningPageProps {
    budgets: BudgetItemDto[];
    goals: FinancialGoalItemDto[];
    categories: Array<{ id: number; name: string }>;
    recurringBills?: RecurringBillDto[];
    hiddenRecurringBills?: Array<{ id: number; merchant_name: string }>;
    userRules?: UserRuleDto[];
    billReminderPreferences?: BillReminderPreferencesDto;
    billReminderChannels?: BillReminderChannelsDto;
    manualBills?: ManualBillDto[];
}

export interface ManualBillDto {
    id: number;
    name: string;
    amount: string;
    first_due_date: string;
    bill_type?: 'installment' | 'monthly' | 'prepaid';
    is_active?: boolean;
    reminder_days?: number;
    installments: number | null;
    remaining: number | null;
    next_due: string | null;
    next_cycle: number | null;
    next_amount?: string | null;
    cycles: Array<{ cycle: number; due_date: string; paid: boolean; amount?: string | null }>;
}

const formatRp = (raw: string | number) => {
    const num = Number(raw);
    if (Number.isNaN(num)) return String(raw);
    return `Rp ${Math.abs(num).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
};

export function currentBudgetPeriod(now = new Date()): { start: string; end: string } {
    const parts = new Intl.DateTimeFormat('en-US', { timeZone: 'Asia/Jakarta', year: 'numeric', month: '2-digit' }).formatToParts(now);
    const year = Number(parts.find((part) => part.type === 'year')?.value);
    const month = Number(parts.find((part) => part.type === 'month')?.value);
    const lastDay = new Date(Date.UTC(year, month, 0)).getUTCDate();
    const prefix = `${year}-${String(month).padStart(2, '0')}`;
    return { start: `${prefix}-01`, end: `${prefix}-${lastDay}` };
}

export default function Index({
    budgets,
    goals,
    categories,
    recurringBills = [],
    hiddenRecurringBills = [],
    userRules = [],
    billReminderPreferences = { enabled: true, days: 14 },
    billReminderChannels,
    manualBills = [],
}: PlanningPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const [hideAmounts] = useHideAmounts();
    const showRp = (raw: string | number) => maskAmount(formatRp(raw), hideAmounts);
    const [showBudgetForm, setShowBudgetForm] = useState(budgets.length === 0);
    const [showGoalForm, setShowGoalForm] = useState(goals.length === 0);
    const [patternToDelete, setPatternToDelete] = useState<{ id: number; merchant_name: string } | null>(null);
    const [deletingPattern, setDeletingPattern] = useState(false);
    const deleteDialog = useRef<HTMLDialogElement>(null);
    useEffect(() => {
        if (patternToDelete && deleteDialog.current && !deleteDialog.current.open) deleteDialog.current.showModal();
    }, [patternToDelete]);
    const deletePattern = () => {
        if (!patternToDelete || deletingPattern) return;
        const bill = patternToDelete;
        setDeletingPattern(true);
        deleteDialog.current?.close();
        const showError = () => { gooeyToast.error('Pola belum berhasil dihapus', { description: 'Coba lagi setelah memeriksa koneksi.' }); };
        router.delete(`/planning/bills/${bill.id}`, {
            preserveScroll: true,
            onSuccess: () => gooeyToast.success('Pola berhasil dihapus', { description: `${bill.merchant_name} tidak akan muncul lagi saat deteksi.` }),
            onError: showError,
            onHttpException: showError,
            onNetworkError: showError,
            onFinish: () => setDeletingPattern(false),
        });
    };
    const [filter, setFilter] = useState<'all' | 'safe' | 'warn'>('all');
    const reminderForm = useForm({
        enabled: billReminderPreferences.enabled,
        days: billReminderPreferences.days,
    });
    const [editingManualBill, setEditingManualBill] = useState<number | null>(null);
    const [cycleAmounts, setCycleAmounts] = useState<Record<number, string>>({});
    const [reminderDrafts, setReminderDrafts] = useState<Record<number, string>>({});
    const manualBillForm = useForm({ request_key: crypto.randomUUID(), name: '', amount: '', first_due_date: '', installments: '1', bill_type: 'installment', reminder_days: '14' });
    const editingHasPayments = editingManualBill !== null && (manualBills.find((b) => b.id === editingManualBill)?.cycles.some((c) => c.paid) ?? false);
    const submitManualBill = (e: React.FormEvent) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => { setEditingManualBill(null); manualBillForm.setData({ request_key: crypto.randomUUID(), name: '', amount: '', first_due_date: '', installments: '1', bill_type: 'installment', reminder_days: '14' }); },
        };
        if (editingManualBill !== null) manualBillForm.put(`/planning/manual-bills/${editingManualBill}`, options);
        else manualBillForm.post('/planning/manual-bills', options);
    };
    const submitReminderPrefs = (e: React.FormEvent) => {
        e.preventDefault();
        reminderForm.post('/planning/bills/preferences', { preserveScroll: true });
    };

    const ruleForm = useForm({
        match_type: 'merchant',
        pattern: '',
        category_id: categories[0]?.id ? String(categories[0].id) : '',
        priority: '10',
    });

    const submitRule = (e: React.FormEvent) => {
        e.preventDefault();
        ruleForm.post('/planning/rules', {
            preserveScroll: true,
            onSuccess: () => ruleForm.reset('pattern'),
        });
    };

    const period = currentBudgetPeriod();
    const budgetForm = useForm({
        name: '',
        category_id: '',
        start_date: period.start,
        end_date: period.end,
        amount_limit: '',
    });

    const goalForm = useForm({
        name: '',
        target_amount: '',
        current_amount: '0',
        target_date: '',
    });

    const submitBudget = (e: React.FormEvent) => {
        e.preventDefault();
        budgetForm.post('/planning/budgets', {
            preserveScroll: true,
            onSuccess: () => {
                budgetForm.reset('name', 'amount_limit');
                setShowBudgetForm(false);
            },
        });
    };

    const submitGoal = (e: React.FormEvent) => {
        e.preventDefault();
        goalForm.post('/planning/goals', {
            preserveScroll: true,
            onSuccess: () => {
                goalForm.reset('name', 'target_amount');
                setShowGoalForm(false);
            },
        });
    };

    const totalPlanned = budgets.reduce((acc, b) => acc + Number(b.amount_limit || 0), 0);
    const totalSpent = budgets.reduce((acc, b) => acc + Number(b.spent_amount || 0), 0);
    const totalRemaining = totalPlanned - totalSpent;
    const warnCount = budgets.filter((b) => Number(b.utilization_percent) >= 80).length;
    const safeCount = budgets.length - warnCount;
    const overallPct = totalPlanned > 0 ? ((totalSpent / totalPlanned) * 100).toFixed(1) : '0.0';

    const filteredBudgets = budgets.filter((b) => {
        const pct = Number(b.utilization_percent);
        if (filter === 'safe') return pct < 80;
        if (filter === 'warn') return pct >= 80;
        return true;
    });

    return (
        <AppLayout title={t('planning.title', activeLocale)} subtitle={t('planning.subtitle', activeLocale)}>
            <Head title={t('planning.title', activeLocale)} />

            <h1 className="sr-only">Anggaran dan target keuangan</h1>

            <div className="flex flex-col gap-6">
                {/* Summary Notice (Stitch 07._anggaran parity) */}
                <div
                    className="flex flex-wrap items-center gap-3 rounded-lg px-4 py-3 text-body-sm"
                    style={{ backgroundColor: 'var(--st-secondary-container)', color: 'var(--st-on-surface)' }}
                >
                    <span className="material-symbols-outlined shrink-0 text-[20px] st-text-primary" aria-hidden="true">calculate</span>
                    <p>
                        Realisasi anggaran mencakup pengeluaran tercatat dan dibukukan dalam periode anggaran. Transfer internal tidak dihitung sebagai beban.
                    </p>
                </div>

                {/* 4 KPI Summary Cards (Stitch 07._anggaran parity) */}
                <section aria-label="Ringkasan Anggaran" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Total Rencana (Planned)</span>
                        <p className="font-headline text-headline-md tabular-nums">{showRp(totalPlanned)}</p>
                        <span className="text-body-sm ui-muted">{budgets.length} pos anggaran aktif</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Realisasi (Actual)</span>
                        <p className="font-headline text-headline-md st-text-primary tabular-nums">{showRp(totalSpent)}</p>
                        <span className="text-body-sm ui-muted tabular-nums">{overallPct}% dari total rencana</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Sisa Anggaran (Remaining)</span>
                        <p
                            className="font-headline text-headline-md tabular-nums"
                            style={{ color: totalRemaining >= 0 ? 'var(--st-success)' : 'var(--st-error)' }}
                        >
                            {hideAmounts ? maskAmount('', true) : `${totalRemaining < 0 ? '-' : ''}${formatRp(totalRemaining)}`}
                        </p>
                        <span className="text-body-sm ui-muted">Periode berjalan</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Perlu Perhatian</span>
                        <p
                            className="font-headline text-headline-md tabular-nums"
                            style={{ color: warnCount > 0 ? 'var(--st-warning)' : undefined }}
                        >
                            {warnCount} Pos
                        </p>
                        <span className="text-body-sm ui-muted">Utilisasi di atas 80%</span>
                    </article>
                </section>

                {/* Filter & Add Budget Toolbar */}
                <section aria-label="Filter dan Kontrol Anggaran" className="ui-card flex flex-wrap items-center justify-between gap-3 p-3">
                    <div className="flex flex-wrap items-center gap-1" role="tablist" aria-label="Status Utilisasi">
                        <button
                            type="button"
                            role="tab"
                            aria-selected={filter === 'all'}
                            onClick={() => setFilter('all')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${filter === 'all' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Semua Pos ({budgets.length})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={filter === 'safe'}
                            onClick={() => setFilter('safe')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${filter === 'safe' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Aman &lt; 80% ({safeCount})
                        </button>
                        <button
                            type="button"
                            role="tab"
                            aria-selected={filter === 'warn'}
                            onClick={() => setFilter('warn')}
                            className={`rounded-md px-3 py-2 text-label-md font-label transition-colors ${filter === 'warn' ? 'st-nav-active' : 'st-nav-idle'}`}
                        >
                            Waspada ≥ 80% ({warnCount})
                        </button>
                    </div>

                    <button
                        type="button"
                        onClick={() => setShowBudgetForm((prev) => !prev)}
                        className="ui-btn-secondary min-h-9 px-3 text-label-md"
                    >
                        <span className="material-symbols-outlined text-[18px]" aria-hidden="true">{showBudgetForm ? 'close' : 'add'}</span>
                        <span>{showBudgetForm ? 'Tutup Form' : 'Tambah Pos Anggaran'}</span>
                    </button>
                </section>

                {/* Add Budget Form */}
                {showBudgetForm && (
                    <section aria-labelledby="new-budget-heading" className="ui-card p-4 sm:p-6">
                        <h2 id="new-budget-heading" className="text-title-md font-title">Tambah Pos Anggaran</h2>
                        <form onSubmit={submitBudget} className="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-4">
                            <div className="sm:col-span-2">
                                <label htmlFor="budget-name" className="ui-label text-label-md">Nama anggaran</label>
                                <input
                                    id="budget-name"
                                    type="text"
                                    placeholder="Contoh: Makan & Minum"
                                    value={budgetForm.data.name}
                                    onChange={(e) => budgetForm.setData('name', e.target.value)}
                                    required
                                    className="ui-input mt-1"
                                />
                            </div>
                            <div>
                                <label htmlFor="budget-category" className="ui-label text-label-md">Kategori</label>
                                <select
                                    id="budget-category"
                                    value={budgetForm.data.category_id}
                                    onChange={(e) => budgetForm.setData('category_id', e.target.value)}
                                    className="ui-select mt-1"
                                >
                                    <option value="">Semua kategori pengeluaran</option>
                                    {categories.map((c) => (
                                        <option key={c.id} value={String(c.id)}>{c.name}</option>
                                    ))}
                                </select>
                            </div>
                            <div>
                                <label htmlFor="budget-limit" className="ui-label text-label-md">Batas anggaran (IDR)</label>
                                <input
                                    id="budget-limit"
                                    type="text"
                                    inputMode="decimal"
                                    placeholder="2000000"
                                    value={formatMoneyInput(budgetForm.data.amount_limit)}
                                    onChange={(e) => budgetForm.setData('amount_limit', parseMoneyInput(e.target.value))}
                                    required
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                            <div className="flex justify-end sm:col-span-4">
                                <button type="submit" disabled={budgetForm.processing} className="ui-btn-primary text-label-md">
                                    {budgetForm.processing ? 'Menyimpan...' : 'Buat anggaran'}
                                </button>
                            </div>
                        </form>
                    </section>
                )}

                {/* Budget Utilization Table (Stitch 07._anggaran parity) */}
                <section aria-labelledby="budgets-heading" className="flex flex-col gap-3">
                    <h2 id="budgets-heading" className="text-title-lg font-title">
                        Anggaran ({budgets.length})
                    </h2>

                    {filteredBudgets.length === 0 ? (
                        <div className="ui-card p-6 text-body-md ui-muted">Belum ada anggaran dibuat.</div>
                    ) : (
                        <div className="ui-card w-full overflow-x-auto">
                            <table className="w-full border-collapse text-left">
                                <thead className="st-border border-b" style={{ backgroundColor: 'var(--st-surface-low)' }}>
                                    <tr>
                                        <th scope="col" className="px-4 py-3 text-label-md font-label ui-muted">Kategori &amp; Periode</th>
                                        <th scope="col" className="px-4 py-3 text-right text-label-md font-label ui-muted whitespace-nowrap">Rencana</th>
                                        <th scope="col" className="px-4 py-3 text-right text-label-md font-label ui-muted whitespace-nowrap">Realisasi</th>
                                        <th scope="col" className="px-4 py-3 text-right text-label-md font-label ui-muted whitespace-nowrap">Sisa</th>
                                        <th scope="col" className="min-w-[200px] px-4 py-3 text-label-md font-label ui-muted whitespace-nowrap">Utilisasi</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y" style={{ borderColor: 'var(--st-outline-variant)' }}>
                                    {filteredBudgets.map((b) => {
                                        const pct = Math.min(100, Math.max(0, Number(b.utilization_percent)));
                                        const isWarn = Number(b.utilization_percent) >= 80;
                                        return (
                                            <tr key={b.id} className="st-border transition-colors hover:bg-[var(--st-surface-low)]">
                                                <td className="px-4 py-3">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-title-md font-title">{b.name}</span>
                                                        {isWarn && (
                                                            <span className="st-badge-warning inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-label-sm font-label">
                                                                <span className="h-1.5 w-1.5 rounded-full" style={{ backgroundColor: 'var(--st-warning)' }} aria-hidden="true" />
                                                                Waspada
                                                            </span>
                                                        )}
                                                    </div>
                                                    <p className="font-mono text-mono-sm ui-muted">
                                                        {b.category_name ?? 'Semua kategori'} • {b.start_date} s/d {b.end_date}
                                                    </p>
                                                </td>
                                                <td className="px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap">
                                                    {showRp(b.amount_limit)}
                                                </td>
                                                <td
                                                    className="px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap"
                                                    style={{ color: isWarn ? 'var(--st-warning)' : undefined }}
                                                >
                                                    {showRp(b.spent_amount)}
                                                </td>
                                                <td
                                                    className="px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap"
                                                    style={{ color: Number(b.remaining_amount) >= 0 ? 'var(--st-success)' : 'var(--st-error)' }}
                                                >
                                                    {showRp(b.remaining_amount)}
                                                </td>
                                                <td className="px-4 py-3">
                                                    <div className="flex items-center gap-3">
                                                        <div className="h-2 flex-1 overflow-hidden rounded-full" style={{ backgroundColor: 'var(--st-surface-mid)' }}>
                                                            <div
                                                                className="h-full rounded-full"
                                                                style={{
                                                                    width: `${pct}%`,
                                                                    backgroundColor: isWarn ? 'var(--st-warning)' : 'var(--st-primary)',
                                                                }}
                                                            />
                                                        </div>
                                                        <span className="w-28 text-right font-mono text-mono-sm tabular-nums whitespace-nowrap">
                                                            {b.utilization_percent}% terpakai
                                                        </span>
                                                    </div>
                                                </td>
                                            </tr>
                                        );
                                    })}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>

                {/* Financial Goals Section */}
                <section aria-labelledby="goals-heading" className="ui-card flex flex-col gap-4 p-6">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 id="goals-heading" className="text-title-lg font-title">
                                Target keuangan ({goals.length})
                            </h2>
                            <p className="text-body-sm ui-muted">Progres tabungan dan dana darurat</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => setShowGoalForm((prev) => !prev)}
                            className="ui-btn-secondary min-h-9 px-3 text-label-md"
                        >
                            <span className="material-symbols-outlined text-[18px]" aria-hidden="true">{showGoalForm ? 'close' : 'add'}</span>
                            <span>{showGoalForm ? 'Tutup Form' : 'Tambah Target'}</span>
                        </button>
                    </div>

                    {showGoalForm && (
                        <form onSubmit={submitGoal} className="st-border grid grid-cols-1 gap-4 border-b pb-5 sm:grid-cols-3">
                            <div>
                                <label htmlFor="goal-name" className="ui-label text-label-md">Nama target</label>
                                <input
                                    id="goal-name"
                                    type="text"
                                    placeholder="Contoh: Dana Darurat"
                                    value={goalForm.data.name}
                                    onChange={(e) => goalForm.setData('name', e.target.value)}
                                    required
                                    className="ui-input mt-1"
                                />
                            </div>
                            <div>
                                <label htmlFor="goal-target" className="ui-label text-label-md">Nominal target (IDR)</label>
                                <input
                                    id="goal-target"
                                    type="text"
                                    inputMode="decimal"
                                    placeholder="50000000"
                                    value={formatMoneyInput(goalForm.data.target_amount)}
                                    onChange={(e) => goalForm.setData('target_amount', parseMoneyInput(e.target.value))}
                                    required
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                            <div>
                                <label htmlFor="goal-current" className="ui-label text-label-md">Terkumpul saat ini (IDR)</label>
                                <input
                                    id="goal-current"
                                    type="text"
                                    inputMode="decimal"
                                    placeholder="0"
                                    value={goalForm.data.current_amount}
                                    onChange={(e) => goalForm.setData('current_amount', e.target.value)}
                                    className="ui-input mt-1 tabular-nums"
                                />
                            </div>
                            <div className="flex justify-end sm:col-span-3">
                                <button type="submit" disabled={goalForm.processing} className="ui-btn-primary text-label-md">
                                    {goalForm.processing ? 'Menyimpan...' : 'Buat target'}
                                </button>
                            </div>
                        </form>
                    )}

                    {goals.length === 0 ? (
                        <p className="text-body-md ui-muted">Belum ada target keuangan dibuat.</p>
                    ) : (
                        <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
                            {goals.map((g) => {
                                const pct = Math.min(100, Math.max(0, Number(g.progress_percent)));
                                return (
                                    <article key={g.id} className="ui-card-subtle flex flex-col gap-3 p-4">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="text-title-md font-title">{g.name}</span>
                                            <span className="st-badge-success rounded-full px-2.5 py-0.5 font-mono text-label-sm font-label tabular-nums">
                                                {g.status} ({g.progress_percent}%)
                                            </span>
                                        </div>
                                        <div className="h-2 w-full overflow-hidden rounded-full" style={{ backgroundColor: 'var(--st-surface-mid)' }}>
                                            <div className="h-full rounded-full" style={{ width: `${pct}%`, backgroundColor: 'var(--st-primary)' }} />
                                        </div>
                                        <p className="font-mono text-mono-sm ui-muted tabular-nums">
                                            {maskAmount(`${g.currency_code} ${g.current_amount} / ${g.target_amount}`, hideAmounts)}
                                        </p>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>

                <section aria-labelledby="manual-bills-heading" className="ui-card min-w-0 flex flex-col gap-4 p-4 sm:p-6">
                    <h2 id="manual-bills-heading" className="text-title-lg font-title">Tagihan dan cicilan manual</h2>
                    <p className="text-sm ui-muted">Cicilan punya jumlah pembayaran terbatas. PLN/WiFi bisa dicatat sebagai tagihan bulanan; prabayar sebagai rencana isi ulang. Nominal bulanan adalah rencana dan bisa berubah; periksa tagihan asli. Penandaan lunas tidak membuat transaksi atau membayar tagihan.</p>
                    <form onSubmit={submitManualBill} className="grid min-w-0 gap-4 [grid-template-columns:repeat(auto-fit,minmax(min(100%,17rem),1fr))]">
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Jenis<select className="ui-select min-h-11 min-w-0" value={manualBillForm.data.bill_type} disabled={editingHasPayments} onChange={(e) => manualBillForm.setData('bill_type', e.target.value)}><option value="installment">Cicilan</option><option value="monthly">Tagihan bulanan (PLN / WiFi)</option><option value="prepaid">Rencana isi ulang prabayar</option></select></label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Nama tagihan<input className="ui-input min-h-11 min-w-0" required maxLength={160} value={manualBillForm.data.name} onChange={(e) => manualBillForm.setData('name', e.target.value)} /></label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Nominal rencana per bulan (Rp)<input className="ui-input min-h-11 min-w-0" required type={hideAmounts ? 'password' : 'text'} inputMode="decimal" value={formatMoneyInput(manualBillForm.data.amount)} onChange={(e) => manualBillForm.setData('amount', parseMoneyInput(e.target.value))} /></label>
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Tanggal pembayaran berikutnya<input className="ui-input min-h-11 min-w-0" required type="date" disabled={editingHasPayments} value={manualBillForm.data.first_due_date} onChange={(e) => manualBillForm.setData('first_due_date', e.target.value)} /></label>
                        {manualBillForm.data.bill_type === 'installment' && <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Sisa cicilan (bulan)<input className="ui-input min-h-11 min-w-0" required type="number" min="1" max="120" value={manualBillForm.data.installments} onChange={(e) => manualBillForm.setData('installments', e.target.value)} /></label>}
                        <label className="flex min-w-0 flex-col gap-1.5 text-sm font-medium">Tampilkan pengingat dashboard sebelum jatuh tempo<select className="ui-select min-h-11 min-w-0" value={manualBillForm.data.reminder_days} onChange={(e) => manualBillForm.setData('reminder_days', e.target.value)}><option value="3">3 hari sebelumnya</option><option value="7">7 hari sebelumnya</option><option value="14">14 hari sebelumnya</option><option value="30">30 hari sebelumnya</option></select></label>
                        {Object.values(manualBillForm.errors ?? {}).length > 0 && <p role="alert" className="col-span-full text-sm st-text-error">{(manualBillForm.errors as Record<string, string>).manual_bill ?? 'Periksa kembali nama, nominal, tanggal, dan jumlah cicilan.'}</p>}
                        <div className="col-span-full flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                            {editingManualBill !== null && <button type="button" className="ui-btn-secondary min-h-11" onClick={() => { setEditingManualBill(null); manualBillForm.setData({ request_key: crypto.randomUUID(), name: '', amount: '', first_due_date: '', installments: '1', bill_type: 'installment', reminder_days: '14' }); }}>Batal ubah</button>}
                            <button type="submit" disabled={manualBillForm.processing} className="ui-btn-primary min-h-11 sm:min-w-40">{editingManualBill !== null ? 'Simpan perubahan' : 'Tambah tagihan'}</button>
                        </div>
                    </form>
                    {manualBills.length === 0 ? <p className="text-sm ui-muted">Belum ada tagihan manual.</p> : manualBills.map((bill) => (
                        <article key={bill.id} className="ui-card-subtle p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2"><div><h3 className="font-semibold">{bill.name}</h3><p className="text-sm ui-muted">{bill.bill_type === 'monthly' ? 'Tagihan bulanan' : bill.bill_type === 'prepaid' ? 'Rencana isi ulang' : 'Cicilan'} · {showRp(bill.amount)} rencana / bulan {bill.bill_type === 'monthly' || bill.bill_type === 'prepaid' ? '' : `· Sisa ${bill.remaining} dari ${bill.installments} cicilan`}{bill.is_active === false ? ' · Dijeda' : bill.next_due ? ` · Berikutnya ${bill.next_due}` : ' · Selesai'}</p></div>
                                <div className="flex flex-wrap gap-2">{(bill.bill_type !== 'installment' || bill.remaining === bill.installments) && <button type="button" className="ui-btn-secondary text-xs" onClick={() => { setEditingManualBill(bill.id); manualBillForm.setData({ request_key: crypto.randomUUID(), name: bill.name, amount: bill.amount, first_due_date: bill.first_due_date, installments: String(bill.installments ?? 1), bill_type: bill.bill_type ?? 'installment', reminder_days: String(bill.reminder_days ?? 14) }); }}>Ubah {bill.bill_type === 'installment' ? 'jadwal' : 'nominal'}</button>}{bill.next_cycle !== null && <button type="button" className="ui-btn-secondary text-xs" onClick={() => router.post(`/planning/manual-bills/${bill.id}/pay`, { cycle: bill.next_cycle }, { preserveScroll: true })}>{bill.bill_type === 'prepaid' ? 'Tandai sudah isi ulang' : 'Tandai periode berikutnya lunas'}</button>}<button type="button" className="ui-btn-secondary text-xs" onClick={() => router.post(`/planning/manual-bills/${bill.id}/active`, { is_active: bill.is_active === false }, { preserveScroll: true })}>{bill.is_active === false ? 'Lanjutkan' : 'Jeda'}</button></div>
                            </div>
                            <form className="mt-3 flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); router.patch(`/planning/manual-bills/${bill.id}/reminder`, { reminder_days: reminderDrafts[bill.id] ?? String(bill.reminder_days ?? 14) }, { preserveScroll: true }); }}><label className="min-w-0 flex-1 text-xs">Pengingat sebelum jatuh tempo<select className="ui-select mt-1 min-h-11 min-w-0" value={reminderDrafts[bill.id] ?? String(bill.reminder_days ?? 14)} onChange={(e) => setReminderDrafts((old) => ({ ...old, [bill.id]: e.target.value }))}><option value="3">3 hari</option><option value="7">7 hari</option><option value="14">14 hari</option><option value="30">30 hari</option></select></label><button type="submit" className="ui-btn-secondary min-h-11 text-xs">Simpan pengingat</button></form>
                            {bill.bill_type !== 'installment' && bill.next_cycle !== null && <form className="mt-3 flex min-w-0 flex-col gap-2 sm:flex-row sm:items-end" onSubmit={(e) => { e.preventDefault(); router.post(`/planning/manual-bills/${bill.id}/amount`, { cycle: bill.next_cycle, amount: cycleAmounts[bill.id] ?? '' }, { preserveScroll: true, onSuccess: () => setCycleAmounts((old) => ({ ...old, [bill.id]: '' })) }); }}><label className="min-w-0 flex-1 text-xs">Nominal tagihan untuk {bill.next_due}<input type={hideAmounts ? 'password' : 'text'} className="ui-input mt-1 min-h-11 min-w-0" required inputMode="decimal" value={formatMoneyInput(cycleAmounts[bill.id] ?? '')} onChange={(e) => setCycleAmounts((old) => ({ ...old, [bill.id]: parseMoneyInput(e.target.value) }))} /></label><button type="submit" className="ui-btn-secondary min-h-11 text-xs">Simpan nominal bulan ini</button></form>}
                            <details className="mt-3 text-sm"><summary>Lihat jadwal bulanan</summary><ul className="mt-2 space-y-1">{bill.cycles.map((cycle) => <li key={cycle.cycle}>{cycle.due_date} · {cycle.amount != null ? `${showRp(cycle.amount)} (nominal dicatat) · ` : ''}{cycle.paid ? 'Ditandai selesai' : 'Belum dikonfirmasi'} {cycle.paid && <button type="button" className="st-text-primary underline" onClick={() => router.post(`/planning/manual-bills/${bill.id}/undo`, { cycle: cycle.cycle }, { preserveScroll: true })}>Batalkan tanda selesai</button>}</li>)}</ul></details>
                        </article>
                    ))}
                </section>

                {/* Historical inferred patterns are separate from manually entered bills. */}
                <details className="ui-card p-1">
                <summary className="cursor-pointer p-4 font-semibold">Pola transaksi lama (bukan tagihan pasti)</summary>
                <section aria-labelledby="bills-heading" className="ui-card flex flex-col gap-4 p-6">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 id="bills-heading" className="text-title-lg font-title">
                                Tagihan rutin ({recurringBills.length})
                            </h2>
                            <p className="text-body-sm ui-muted">Jumlah dan tanggal adalah perkiraan dari riwayat transaksi, bukan bukti tagihan atau pembayaran.</p>
                        </div>
                        <button
                            type="button"
                            onClick={() => router.post('/planning/bills/detect', {}, { preserveScroll: true })}
                            className="ui-btn-secondary min-h-9 px-3 text-label-md"
                        >
                            Deteksi ulang
                        </button>
                    </div>
                    <form onSubmit={submitReminderPrefs} className="ui-card-subtle flex flex-wrap items-center justify-between gap-3 p-3.5 text-body-sm">
                        <div className="flex flex-wrap items-center gap-4">
                            <label className="inline-flex items-center gap-2 font-medium">
                                <input
                                    type="checkbox"
                                    checked={reminderForm.data.enabled}
                                    onChange={(e) => reminderForm.setData('enabled', e.target.checked)}
                                />
                                <span>Pengingat tagihan dalam aplikasi</span>
                            </label>
                            <label className="inline-flex items-center gap-2 text-xs ui-muted">
                                <span>Muncul</span>
                                <select
                                    aria-label="Hari pengingat sebelum jatuh tempo"
                                    value={reminderForm.data.days}
                                    onChange={(e) => reminderForm.setData('days', Number(e.target.value))}
                                    className="ui-select min-h-8 w-auto py-1 text-xs"
                                >
                                    {[3, 7, 14, 30].map((d) => (
                                        <option key={d} value={d}>{d} hari</option>
                                    ))}
                                </select>
                                <span>sebelum perkiraan</span>
                            </label>
                        </div>
                        <button type="submit" disabled={reminderForm.processing} className="ui-btn-secondary min-h-8 px-3 py-1 text-xs">
                            Simpan preferensi
                        </button>
                        <div className="flex w-full flex-wrap items-center gap-2 text-xs">
                            <span className="st-badge-success rounded-full px-2.5 py-0.5 font-medium">
                                Dalam aplikasi: {billReminderChannels?.in_app.active === false ? 'Belum aktif' : 'Aktif'}
                            </span>
                            <span className={`${billReminderChannels?.email.active ? 'st-badge-success' : 'st-badge-warning'} rounded-full px-2.5 py-0.5 font-medium`}>
                                Email: {billReminderChannels?.email.active ? 'Aktif' : 'Belum aktif'}
                            </span>
                            <span className={`${billReminderChannels?.push.active ? 'st-badge-success' : 'st-badge-warning'} rounded-full px-2.5 py-0.5 font-medium`}>
                                Push: {billReminderChannels?.push.active ? 'Aktif' : 'Belum aktif'}
                            </span>
                        </div>
                        <p className="w-full text-xs ui-muted">
                            {billReminderChannels?.email.reason ?? 'Pengingat tampil di Dashboard (dalam aplikasi). Pengiriman email otomatis belum aktif karena SMTP produksi belum dikonfigurasi.'}
                            {billReminderChannels?.push.reason ? ` ${billReminderChannels.push.reason}` : ''}
                        </p>
                    </form>
                    {recurringBills.length === 0 ? (
                        <p className="text-body-md ui-muted">Belum ada tagihan rutin terdeteksi.</p>
                    ) : (
                        <div className="divide-y divide-stone-200 dark:divide-zinc-800">
                            {recurringBills.map((bill) => {
                                const originLabel = bill.status === 'suggested'
                                    ? 'Perkiraan pola'
                                    : bill.status === 'paid'
                                        ? 'Lunas (konfirmasi)'
                                        : 'Tagihan aktif';
                                return (
                                    <div key={bill.id} className="flex flex-wrap items-center justify-between gap-3 py-3 text-body-sm">
                                        <div>
                                            <p className="font-semibold">{bill.merchant_name}</p>
                                            <p className="text-xs ui-muted tabular-nums">
                                                {maskAmount(`${bill.currency} ${Number(bill.average_amount).toLocaleString('id-ID', { maximumFractionDigits: 2 })}`, hideAmounts)} / ~{bill.interval_days} hari
                                                {bill.next_due_date ? ` · Perkiraan tanggal: ${bill.next_due_date}` : ''}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="rounded bg-stone-100 px-2 py-0.5 text-[11px] font-medium uppercase dark:bg-zinc-800">
                                                {originLabel}
                                            </span>
                                            {bill.status === 'suggested' && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.patch(`/planning/bills/${bill.id}`, { status: 'active' }, { preserveScroll: true })}
                                                    className="ui-btn-secondary text-xs"
                                                >
                                                    Konfirmasi tagihan
                                                </button>
                                            )}
                                            {bill.status !== 'paid' && (
                                                <button
                                                    type="button"
                                                    onClick={() => router.patch(`/planning/bills/${bill.id}`, { status: 'paid' }, { preserveScroll: true })}
                                                    className="ui-btn-primary text-xs"
                                                >
                                                    Tandai lunas
                                                </button>
                                            )}
                                            <button type="button" onClick={() => router.post(`/planning/bills/${bill.id}/visibility`, { hidden: true }, { preserveScroll: true })} className="ui-btn-secondary text-xs" aria-label={`Sembunyikan pola ${bill.merchant_name}`}>
                                                Sembunyikan pola
                                            </button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    )}
                    {hiddenRecurringBills.length > 0 && <details className="text-sm"><summary>Pola disembunyikan ({hiddenRecurringBills.length})</summary><ul className="mt-2 space-y-2">{hiddenRecurringBills.map((bill) => <li key={bill.id} className="flex flex-wrap items-center justify-between gap-2"><span>{bill.merchant_name}</span><div className="flex flex-wrap gap-2"><button type="button" className="ui-btn-secondary text-xs" onClick={() => router.post(`/planning/bills/${bill.id}/visibility`, { hidden: false }, { preserveScroll: true })} aria-label={`Kembalikan pola ${bill.merchant_name}`}>Kembalikan</button><button type="button" className="ui-btn-secondary text-xs" disabled={deletingPattern} onClick={() => setPatternToDelete(bill)} aria-label={`Hapus pola ${bill.merchant_name}`}>Hapus</button></div></li>)}</ul></details>}
                    <dialog ref={deleteDialog} onClose={() => setPatternToDelete(null)} aria-labelledby="delete-pattern-title" aria-describedby="delete-pattern-description" className="ui-card m-auto w-[calc(100%-2rem)] max-w-md p-0 shadow-2xl backdrop:bg-black/60">
                        <div className="p-5 sm:p-6">
                            <span aria-hidden="true" className="st-badge-error mb-4 inline-flex h-11 w-11 items-center justify-center rounded-xl"><span className="material-symbols-outlined">delete_outline</span></span>
                            <h2 id="delete-pattern-title" className="text-lg font-semibold">Hapus pola {patternToDelete?.merchant_name}?</h2>
                            <p id="delete-pattern-description" className="mt-2 text-sm leading-relaxed ui-muted">Riwayat transaksi tetap aman. Pola dengan nama ini tidak akan terdeteksi otomatis lagi, tetapi tagihan tetap bisa dicatat manual.</p>
                            <div className="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                                <button type="button" autoFocus className="ui-btn-secondary min-h-11" onClick={() => deleteDialog.current?.close()}>Batal</button>
                                <button type="button" disabled={deletingPattern} className="min-h-11 rounded-lg bg-red-700 px-5 text-sm font-semibold text-white hover:bg-red-800 disabled:opacity-60" onClick={deletePattern}>Ya, hapus pola</button>
                            </div>
                        </div>
                    </dialog>
                </section>
                </details>

                {/* User Rules CRUD Section */}
                <section aria-labelledby="rules-heading" className="ui-card flex flex-col gap-4 p-6">
                    <div>
                        <h2 id="rules-heading" className="text-title-lg font-title">
                            Aturan kategori otomatis ({userRules.length})
                        </h2>
                        <p className="text-body-sm ui-muted">Prioritas lebih tinggi daripada regex bawaan; tidak mengubah jurnal yang sudah posted.</p>
                    </div>
                    <form onSubmit={submitRule} className="grid grid-cols-1 gap-3 sm:grid-cols-4">
                        <select
                            aria-label="Jenis kecocokan"
                            value={ruleForm.data.match_type}
                            onChange={(e) => ruleForm.setData('match_type', e.target.value)}
                            className="ui-select"
                        >
                            <option value="merchant">Merchant</option>
                            <option value="description">Deskripsi</option>
                            <option value="any">Keduanya</option>
                        </select>
                        <input
                            type="text"
                            placeholder="Kata kunci (mis. kopi kenangan)"
                            value={ruleForm.data.pattern}
                            onChange={(e) => ruleForm.setData('pattern', e.target.value)}
                            required
                            className="ui-input"
                        />
                        <select
                            aria-label="Kategori tujuan"
                            value={ruleForm.data.category_id}
                            onChange={(e) => ruleForm.setData('category_id', e.target.value)}
                            required
                            className="ui-select"
                        >
                            {categories.map((c) => (
                                <option key={c.id} value={String(c.id)}>{c.name}</option>
                            ))}
                        </select>
                        <button type="submit" disabled={ruleForm.processing} className="ui-btn-primary text-xs">
                            Tambah aturan
                        </button>
                    </form>
                    {userRules.length === 0 ? (
                        <p className="text-body-md ui-muted">Belum ada aturan kategori pribadi.</p>
                    ) : (
                        <div className="divide-y divide-stone-200 dark:divide-zinc-800">
                            {userRules.map((rule) => (
                                <div key={rule.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5 text-body-sm">
                                    <span>
                                        <strong>{rule.pattern}</strong> ({rule.match_type}) → {categories.find((c) => c.id === rule.category_id)?.name ?? `#${rule.category_id}`}
                                    </span>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => router.put(`/planning/rules/${rule.id}`, { is_active: !rule.is_active }, { preserveScroll: true })}
                                            className="ui-btn-secondary text-xs"
                                        >
                                            {rule.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => router.delete(`/planning/rules/${rule.id}`, { preserveScroll: true })}
                                            className="ui-btn-secondary text-xs"
                                        >
                                            Hapus
                                        </button>
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
