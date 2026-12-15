import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    router: {
        get: vi.fn(),
    },
    useForm: () => ({
        post: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/reports',
        props: {
            auth: {
                user: {
                    id: 1,
                    name: 'Owner',
                    email: 'owner@domain.com',
                    timezone: 'Asia/Jakarta',
                    locale: 'id',
                    last_login_at: null,
                    created_at: null,
                },
            },
            flash: { status: null },
        },
    }),
}));

describe('Reports Index page', () => {
    it('renders ledger-reconciled income statement, balance sheet, and cash flow', () => {
        render(
            <Index
                transactionSummary={{ income: '5000000.00', expenses: '1500000.00', net: '3500000.00', count: 2, unposted_count: 0 }}
                report={{
                    period: { from_date: '2026-12-01', to_date: '2026-12-31' },
                    income_statement: {
                        from_date: '2026-12-01',
                        to_date: '2026-12-31',
                        currency: 'IDR',
                        income_accounts: [],
                        expense_accounts: [],
                        total_income: '5000000.00',
                        total_expenses: '1500000.00',
                        net_income: '3500000.00',
                    },
                    balance_sheet: {
                        as_of_date: '2026-12-31',
                        currency: 'IDR',
                        assets: [],
                        liabilities: [],
                        equity: [],
                        retained_earnings: '3500000.00',
                        total_assets: '8500000.00',
                        total_liabilities: '0.00',
                        total_equity: '8500000.00',
                        is_balanced: true,
                    },
                    cash_flow: {
                        from_date: '2026-12-01',
                        to_date: '2026-12-31',
                        currency: 'IDR',
                        opening_cash: '5000000.00',
                        inflows: '5000000.00',
                        outflows: '1500000.00',
                        net_cash_flow: '3500000.00',
                        closing_cash: '8500000.00',
                    },
                    net_worth: {
                        currency_code: 'IDR',
                        total_assets: '8500000.00',
                        total_liabilities: '0.00',
                        net_worth: '8500000.00',
                    },
                }}
                expenses={{
                    from_date: '2026-12-01',
                    to_date: '2026-12-31',
                    currency: 'IDR',
                    total_expenses: '1500000.00',
                    categories: [{ category_name: 'Food & Dining', total: '1500000.00', count: 3 }],
                }}
            />,
        );

        expect(screen.getByText('Financial reports and dashboard')).toBeInTheDocument();
        expect(screen.getByText('Balanced')).toBeInTheDocument();
        expect(screen.getAllByText('IDR 3500000.00').length).toBeGreaterThan(0);
        expect(screen.getByText('Food & Dining (3)')).toBeInTheDocument();
    });
});
