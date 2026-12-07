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
            <Head title="Planning" />

            <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                Budgets and financial goals
            </h1>
            <p className="mt-2 text-sm leading-6 text-stone-700">
                Track category budgets against posted ledger expenses and monitor savings/debt targets.
            </p>

            <div className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
                <section aria-labelledby="budgets-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <h2 id="budgets-heading" className="text-base font-semibold text-stone-900">
                        Budgets ({budgets.length})
                    </h2>

                    <form onSubmit={submitBudget} className="mt-4 space-y-3 border-b border-stone-200 pb-4">
                        <input
                            type="text"
                            placeholder="Budget name (e.g. Dining)"
                            value={budgetForm.data.name}
                            onChange={(e) => budgetForm.setData('name', e.target.value)}
                            required
                            className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                        />
                        <div className="grid grid-cols-2 gap-3">
                            <select
                                value={budgetForm.data.category_id}
                                onChange={(e) => budgetForm.setData('category_id', e.target.value)}
                                className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                            >
                                <option value="">All expense categories</option>
                                {categories.map((c) => (
                                    <option key={c.id} value={String(c.id)}>{c.name}</option>
                                ))}
                            </select>
                            <input
                                type="text"
                                placeholder="Limit (e.g. 2000000)"
                                value={budgetForm.data.amount_limit}
                                onChange={(e) => budgetForm.setData('amount_limit', e.target.value)}
                                required
                                className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={budgetForm.processing}
                            className="inline-flex min-h-10 items-center rounded-md bg-stone-900 px-4 py-2 text-xs font-medium text-white hover:bg-stone-800"
                        >
                            Create budget
                        </button>
                    </form>

                    {budgets.length === 0 ? (
                        <p className="mt-4 text-sm text-stone-600">No budgets configured yet.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200">
                            {budgets.map((b) => (
                                <li key={b.id} className="py-3 text-sm">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-stone-900">{b.name}</span>
                                        <span className="text-xs font-medium text-stone-700">
                                            {b.utilization_percent}% used
                                        </span>
                                    </div>
                                    <p className="mt-1 text-xs text-stone-600">
                                        Spent {b.currency_code} {b.spent_amount} of {b.amount_limit} ({b.start_date} to {b.end_date})
                                    </p>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>

                <section aria-labelledby="goals-heading" className="rounded-lg border border-stone-300 bg-white p-6">
                    <h2 id="goals-heading" className="text-base font-semibold text-stone-900">
                        Financial goals ({goals.length})
                    </h2>

                    <form onSubmit={submitGoal} className="mt-4 space-y-3 border-b border-stone-200 pb-4">
                        <input
                            type="text"
                            placeholder="Goal name (e.g. Emergency Fund)"
                            value={goalForm.data.name}
                            onChange={(e) => goalForm.setData('name', e.target.value)}
                            required
                            className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                        />
                        <div className="grid grid-cols-2 gap-3">
                            <input
                                type="text"
                                placeholder="Target amount"
                                value={goalForm.data.target_amount}
                                onChange={(e) => goalForm.setData('target_amount', e.target.value)}
                                required
                                className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                            />
                            <input
                                type="text"
                                placeholder="Current amount"
                                value={goalForm.data.current_amount}
                                onChange={(e) => goalForm.setData('current_amount', e.target.value)}
                                className="block min-h-10 w-full rounded-md border border-stone-300 px-3 py-2 text-sm"
                            />
                        </div>
                        <button
                            type="submit"
                            disabled={goalForm.processing}
                            className="inline-flex min-h-10 items-center rounded-md bg-stone-900 px-4 py-2 text-xs font-medium text-white hover:bg-stone-800"
                        >
                            Create goal
                        </button>
                    </form>

                    {goals.length === 0 ? (
                        <p className="mt-4 text-sm text-stone-600">No financial goals created yet.</p>
                    ) : (
                        <ul className="mt-4 divide-y divide-stone-200">
                            {goals.map((g) => (
                                <li key={g.id} className="py-3 text-sm">
                                    <div className="flex items-center justify-between">
                                        <span className="font-semibold text-stone-900">{g.name}</span>
                                        <span className="rounded bg-stone-100 px-2 py-0.5 text-xs font-medium text-stone-800">
                                            {g.status} ({g.progress_percent}%)
                                        </span>
                                    </div>
                                    <p className="mt-1 text-xs text-stone-600">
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
