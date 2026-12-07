import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    router: { post: vi.fn() },
    useForm: (initial: unknown) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
        errors: {},
    }),
    usePage: () => ({
        url: '/transactions',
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

describe('Transactions page', () => {
    it('renders empty states cleanly when no accounts or transactions exist', () => {
        render(
            <Index
                financialAccounts={[]}
                categories={[]}
                transactions={[]}
                accountTypes={['cash', 'bank', 'ewallet']}
                transactionTypes={['income', 'expense', 'transfer', 'refund']}
                todayUtc="2026-12-07"
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: /financial accounts and transactions/i })).toBeInTheDocument();
        expect(screen.getByText(/no financial accounts yet/i)).toBeInTheDocument();
        expect(screen.getByText(/no transactions recorded yet/i)).toBeInTheDocument();
    });
});
