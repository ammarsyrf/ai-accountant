import { router } from '@inertiajs/react';
import { fireEvent, render, screen } from '@testing-library/react';
import { gooeyToast } from 'goey-toast';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('goey-toast', () => ({
    GooeyToaster: () => null,
    gooeyToast: {
        success: vi.fn(),
        error: vi.fn(),
    },
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    router: { post: vi.fn(), delete: vi.fn() },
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

        expect(screen.getByRole('heading', { level: 1, name: /rekening keuangan dan transaksi/i })).toBeInTheDocument();
        expect(screen.getByText(/belum ada rekening keuangan/i)).toBeInTheDocument();
        expect(screen.getByText(/belum ada transaksi tercatat/i)).toBeInTheDocument();
    });

    it('masks financial account balances when hide-amounts mode is active', () => {
        window.localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
        try {
            const { container } = render(
                <Index
                    financialAccounts={[
                        {
                            id: 1,
                            chart_of_account_id: 10,
                            name: 'BCA Utama',
                            account_type: 'bank',
                            institution: 'BCA',
                            account_number_masked: '••••1234',
                            currency_code: 'IDR',
                            opening_balance: '1000000.00',
                            opening_balance_date: '2026-12-01',
                            ledger_balance: '4250000.00',
                            is_active: true,
                        },
                    ]}
                    categories={[]}
                    transactions={[]}
                    accountTypes={['cash', 'bank', 'ewallet']}
                    transactionTypes={['income', 'expense', 'transfer', 'refund']}
                    todayUtc="2026-12-07"
                />,
            );

            expect(container.textContent).not.toContain('4.250.000');
            expect(container.textContent).toContain('Rp ••••••');
            expect(screen.getByRole('button', { name: 'Edit rekening BCA Utama' })).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'Hapus rekening BCA Utama' })).toBeInTheDocument();
        } finally {
            window.localStorage.removeItem('ai_accountant_hide_amounts_v1');
        }
    });

    it('triggers gooeyToast.success when confirming account deletion', () => {
        const deleteMock = vi.mocked(router.delete);
        deleteMock.mockImplementation((_url, options) => {
            options?.onSuccess?.({ props: { flash: { status: 'Rekening berhasil dihapus.' } } } as never);
        });

        render(
            <Index
                financialAccounts={[
                    {
                        id: 7,
                        chart_of_account_id: 10,
                        name: 'Kantong Tes',
                        account_type: 'savings',
                        institution: null,
                        account_number_masked: null,
                        currency_code: 'IDR',
                        opening_balance: '0.00',
                        opening_balance_date: '2026-12-01',
                        ledger_balance: '0.00',
                        is_active: true,
                    },
                ]}
                categories={[]}
                transactions={[]}
                accountTypes={['cash', 'bank', 'ewallet', 'savings']}
                transactionTypes={['income', 'expense', 'transfer', 'refund']}
                todayUtc="2026-12-30"
            />,
        );

        fireEvent.click(screen.getByRole('button', { name: 'Hapus rekening Kantong Tes' }));
        fireEvent.click(screen.getByRole('button', { name: 'Yakin hapus' }));

        expect(deleteMock).toHaveBeenCalledWith('/transactions/accounts/7', expect.any(Object));
        expect(gooeyToast.success).toHaveBeenCalledWith('Rekening berhasil dihapus', {
            description: 'Kantong Tes telah dihapus dari daftar rekening.',
        });
    });
});
