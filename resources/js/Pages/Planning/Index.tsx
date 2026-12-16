import { Head, useForm } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import type { BudgetItemDto, FinancialGoalItemDto } from '@/types/planning';

export interface PlanningPageProps {
    budgets: BudgetItemDto[];
    goals: FinancialGoalItemDto[];
    categories: Array<{ id: number; name: string }>;
}

const formatRp = (raw: string | number) => {
    const num = Number(raw);
    if (Number.isNaN(num)) return String(raw);
    return `Rp ${Math.abs(num).toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 })}`;
};

export default function Index({ budgets, goals, categories }: PlanningPageProps) {
    const [showBudgetForm, setShowBudgetForm] = useState(budgets.length === 0);
    const [showGoalForm, setShowGoalForm] = useState(goals.length === 0);
    const [filter, setFilter] = useState<'all' | 'safe' | 'warn'>('all');

    const budgetForm = useForm({
        name: '',
        category_id: '',
        start_date: '2026-12-01',
        end_date: '2026-12-31',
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
        <AppLayout title="Anggaran & Target" subtitle="Pantau realisasi anggaran per kategori dan target tabungan">
            <Head title="Anggaran & Target" />

            <h1 className="sr-only">Anggaran dan target keuangan</h1>

            <div className="flex flex-col gap-6">
                {/* Summary Notice (Stitch 07._anggaran parity) */}
                <div
                    className="flex flex-wrap items-center gap-3 rounded-lg px-4 py-3 text-body-sm"
                    style={{ backgroundColor: 'var(--st-secondary-container)', color: 'var(--st-on-surface)' }}
                >
                    <span className="material-symbols-outlined shrink-0 text-[20px] st-text-primary" aria-hidden="true">calculate</span>
                    <p>
                        Realisasi anggaran dihitung otomatis dari transaksi terkonfirmasi pada periode berjalan. Transfer internal tidak dihitung sebagai beban.
                    </p>
                </div>

                {/* 4 KPI Summary Cards (Stitch 07._anggaran parity) */}
                <section aria-label="Ringkasan Anggaran" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Total Rencana (Planned)</span>
                        <p className="font-headline text-headline-md tabular-nums">{formatRp(totalPlanned)}</p>
                        <span className="text-body-sm ui-muted">{budgets.length} pos anggaran aktif</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Realisasi (Actual)</span>
                        <p className="font-headline text-headline-md st-text-primary tabular-nums">{formatRp(totalSpent)}</p>
                        <span className="text-body-sm ui-muted tabular-nums">{overallPct}% dari total rencana</span>
                    </article>

                    <article className="ui-card flex flex-col justify-between gap-2 p-4">
                        <span className="text-label-md font-label ui-muted">Sisa Anggaran (Remaining)</span>
                        <p
                            className="font-headline text-headline-md tabular-nums"
                            style={{ color: totalRemaining >= 0 ? 'var(--st-success)' : 'var(--st-error)' }}
                        >
                            {totalRemaining < 0 ? '-' : ''}{formatRp(totalRemaining)}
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
                    <section aria-labelledby="new-budget-heading" className="ui-card p-6">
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
                                    value={budgetForm.data.amount_limit}
                                    onChange={(e) => budgetForm.setData('amount_limit', e.target.value)}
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
                                                    {formatRp(b.amount_limit)}
                                                </td>
                                                <td
                                                    className="px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap"
                                                    style={{ color: isWarn ? 'var(--st-warning)' : undefined }}
                                                >
                                                    {formatRp(b.spent_amount)}
                                                </td>
                                                <td
                                                    className="px-4 py-3 text-right font-mono text-mono-md tabular-nums whitespace-nowrap"
                                                    style={{ color: Number(b.remaining_amount) >= 0 ? 'var(--st-success)' : 'var(--st-error)' }}
                                                >
                                                    {formatRp(b.remaining_amount)}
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
                                    value={goalForm.data.target_amount}
                                    onChange={(e) => goalForm.setData('target_amount', e.target.value)}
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
                                            {g.currency_code} {g.current_amount} / {g.target_amount}
                                        </p>
                                    </article>
                                );
                            })}
                        </div>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
