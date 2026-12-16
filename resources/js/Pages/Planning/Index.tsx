import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { BudgetItemDto, FinancialGoalItemDto } from '@/types/planning';

export interface PlanningPageProps {
    budgets: BudgetItemDto[];
    goals: FinancialGoalItemDto[];
    categories: Array<{ id: number; name: string }>;
}

export default function Index({ budgets, goals, categories }: PlanningPageProps) {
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
            onSuccess: () => budgetForm.reset('name', 'amount_limit'),
        });
    };

    const submitGoal = (e: React.FormEvent) => {
        e.preventDefault();
        goalForm.post('/planning/goals', {
            preserveScroll: true,
            onSuccess: () => goalForm.reset('name', 'target_amount'),
        });
    };

    return (
        <AppLayout>
            <Head title="Anggaran & Target" />

            <h1 className="text-2xl font-semibold tracking-tight">
                Anggaran dan target keuangan
            </h1>
            <p className="mt-2 text-sm leading-6 ui-muted">
                Pantau realisasi anggaran per kategori terhadap beban buku besar dan ikuti perkembangan target tabungan.
            </p>

            <div className="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="budgets-heading" className="ui-card p-6">
                    <h2 id="budgets-heading" className="text-base font-semibold">
                        Anggaran ({budgets.length})
                    </h2>

                    <form onSubmit={submitBudget} className="mt-4 space-y-3 border-b border-stone-200 pb-5 dark:border-zinc-800">
                        <div>
                            <label htmlFor="budget-name" className="ui-label text-xs">
                                Nama anggaran
                            </label>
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
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="budget-category" className="ui-label text-xs">
                                    Kategori
                                </label>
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
                                <label htmlFor="budget-limit" className="ui-label text-xs">
                                    Batas anggaran (IDR)
                                </label>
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
                        </div>
                        <button type="submit" disabled={budgetForm.processing} className="ui-btn-primary text-xs">
                            {budgetForm.processing ? 'Menyimpan...' : 'Buat anggaran'}
                        </button>
                    </form>

                    {budgets.length === 0 ? (
                        <p className="mt-4 text-sm ui-muted">Belum ada anggaran dibuat.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                            {budgets.map((b) => (
                                <li key={b.id} className="py-3 text-sm">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold">{b.name}</span>
                                        <span className="text-xs font-semibold tabular-nums text-teal-800 dark:text-teal-300">
                                            {b.utilization_percent}% terpakai
                                        </span>
                                    </div>
                                    <p className="mt-1 text-xs ui-muted tabular-nums">
                                        Terpakai {b.currency_code} {b.spent_amount} dari {b.amount_limit} ({b.start_date} s/d {b.end_date})
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="goals-heading" className="ui-card p-6">
                    <h2 id="goals-heading" className="text-base font-semibold">
                        Target keuangan ({goals.length})
                    </h2>

                    <form onSubmit={submitGoal} className="mt-4 space-y-3 border-b border-stone-200 pb-5 dark:border-zinc-800">
                        <div>
                            <label htmlFor="goal-name" className="ui-label text-xs">
                                Nama target
                            </label>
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
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label htmlFor="goal-target" className="ui-label text-xs">
                                    Nominal target (IDR)
                                </label>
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
                                <label htmlFor="goal-current" className="ui-label text-xs">
                                    Terkumpul saat ini (IDR)
                                </label>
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
                        </div>
                        <button type="submit" disabled={goalForm.processing} className="ui-btn-primary text-xs">
                            {goalForm.processing ? 'Menyimpan...' : 'Buat target'}
                        </button>
                    </form>

                    {goals.length === 0 ? (
                        <p className="mt-4 text-sm ui-muted">Belum ada target keuangan dibuat.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200 dark:divide-zinc-800">
                            {goals.map((g) => (
                                <li key={g.id} className="py-3 text-sm">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-semibold">{g.name}</span>
                                        <span className="rounded-md border border-stone-300 bg-stone-100 px-2 py-0.5 text-xs font-medium tabular-nums text-stone-800 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                            {g.status} ({g.progress_percent}%)
                                        </span>
                                    </div>
                                    <p className="mt-1 text-xs ui-muted tabular-nums">
                                        {g.currency_code} {g.current_amount} / {g.target_amount}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>
        </AppLayout>
    );
}
