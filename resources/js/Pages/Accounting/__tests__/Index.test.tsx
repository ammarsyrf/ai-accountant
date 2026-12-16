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
        url: '/accounting',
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

describe('Accounting Core page', () => {
    it('renders CoA, journal posting controls, and honest empty journal state', () => {
        render(
            <Index
                accounts={[
                    {
                        id: 1,
                        parent_id: null,
                        code: '1120',
                        name: 'Bank Accounts',
                        account_type: 'asset',
                        normal_balance: 'debit',
                        currency_code: 'IDR',
                        is_system: true,
                        is_active: true,
                    },
                ]}
                periods={[
                    {
                        id: 1,
                        name: '2026-12',
                        start_date: '2026-12-01',
                        end_date: '2026-12-31',
                        status: 'open',
                        closed_at: null,
                        reopened_at: null,
                    },
                ]}
                journals={[]}
                accountTypes={['asset', 'liability', 'equity', 'income', 'expense']}
                todayUtc="2026-12-07"
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: /inti akuntansi dan buku besar/i })).toBeInTheDocument();
        expect(screen.getByText('Bank Accounts')).toBeInTheDocument();
        expect(screen.getByText('2026-12')).toBeInTheDocument();
        expect(screen.getByText(/belum ada jurnal yang diposting/i)).toBeInTheDocument();
    });
});
