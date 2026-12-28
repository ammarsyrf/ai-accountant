import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import { router } from '@inertiajs/react';
import { gooeyToast } from 'goey-toast';
import Index, { currentBudgetPeriod } from '../Index';

vi.mock('goey-toast', () => ({ GooeyToaster: () => null, gooeyToast: { success: vi.fn(), error: vi.fn() } }));
vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    router: { post: vi.fn(), delete: vi.fn(), patch: vi.fn() },
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    useForm: (initial: unknown) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/planning',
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

describe('Planning Index page', () => {
    it('allows selecting the lead time for a new or existing manual bill', () => {
        render(<Index categories={[]} budgets={[]} goals={[]} manualBills={[{ id: 3, name: 'WiFi', amount: '350000', bill_type: 'monthly', first_due_date: '2027-01-01', installments: null, remaining: null, next_due: '2027-01-01', next_cycle: 1, reminder_days: 14, cycles: [{ cycle: 1, due_date: '2027-01-01', paid: false }] }]} />);
        expect(screen.getByRole('combobox', { name: 'Tampilkan pengingat dashboard sebelum jatuh tempo' })).toHaveValue('14');
        fireEvent.change(screen.getByRole('combobox', { name: 'Pengingat sebelum jatuh tempo' }), { target: { value: '7' } });
        fireEvent.click(screen.getByRole('button', { name: 'Simpan pengingat' }));
        expect(router.patch).toHaveBeenCalledWith('/planning/manual-bills/3/reminder', { reminder_days: '7' }, expect.any(Object));
    });
    it('offers to hide old patterns and restore hidden ones', () => {
        render(<Index categories={[]} budgets={[]} goals={[]} recurringBills={[{ id: 7, merchant_name: 'Shopee', category_id: null, average_amount: '10000', currency: 'IDR', interval_days: 30, next_due_date: '2027-01-01', status: 'paid' }]} hiddenRecurringBills={[{ id: 8, merchant_name: 'Go-pay' }]} />);
        fireEvent.click(screen.getByText('Pola transaksi lama (bukan tagihan pasti)'));
        expect(screen.getByRole('button', { name: 'Sembunyikan pola Shopee' })).toBeInTheDocument();
        fireEvent.click(screen.getByText('Pola disembunyikan (1)'));
        expect(screen.getByRole('button', { name: 'Kembalikan pola Go-pay' })).toBeInTheDocument();
    });
    it('requires confirmation before deleting and reports the result', () => {
        HTMLDialogElement.prototype.showModal = function () { this.setAttribute('open', ''); };
        HTMLDialogElement.prototype.close = function () { this.removeAttribute('open'); this.dispatchEvent(new Event('close')); };
        vi.mocked(router.delete).mockClear();
        render(<Index categories={[]} budgets={[]} goals={[]} hiddenRecurringBills={[{ id: 8, merchant_name: 'Go-pay' }]} />);
        fireEvent.click(screen.getByText('Pola transaksi lama (bukan tagihan pasti)'));
        fireEvent.click(screen.getByText('Pola disembunyikan (1)'));
        fireEvent.click(screen.getByRole('button', { name: 'Hapus pola Go-pay' }));
        expect(screen.getByRole('dialog', { name: 'Hapus pola Go-pay?' })).toBeInTheDocument();
        fireEvent.click(screen.getByRole('button', { name: 'Batal' }));
        expect(router.delete).not.toHaveBeenCalled();
        fireEvent.click(screen.getByRole('button', { name: 'Hapus pola Go-pay' }));
        fireEvent.click(screen.getByRole('button', { name: 'Ya, hapus pola' }));
        expect(router.delete).toHaveBeenCalledWith('/planning/bills/8', expect.objectContaining({ onSuccess: expect.any(Function), onNetworkError: expect.any(Function) }));
        const options = vi.mocked(router.delete).mock.calls[0][1]!;
        options.onSuccess!({} as never);
        expect(gooeyToast.success).toHaveBeenCalledWith('Pola berhasil dihapus', expect.any(Object));
        options.onNetworkError!(new Error('offline'));
        expect(gooeyToast.error).toHaveBeenCalled();
    });
    it('uses the current Jakarta month, including leap years and timezone boundaries', () => {
        expect(currentBudgetPeriod(new Date('2028-02-15T00:00:00Z'))).toEqual({ start: '2028-02-01', end: '2028-02-29' });
        expect(currentBudgetPeriod(new Date('2027-12-31T18:00:00Z'))).toEqual({ start: '2028-01-01', end: '2028-01-31' });
    });
    it('renders budget utilization and financial goal progress', () => {
        render(
            <Index
                categories={[]}
                budgets={[
                    {
                        id: 1,
                        category_id: null,
                        category_name: null,
                        name: 'Monthly Dining',
                        period_type: 'monthly',
                        start_date: '2026-12-01',
                        end_date: '2026-12-31',
                        amount_limit: '2000000.00',
                        spent_amount: '500000.00',
                        remaining_amount: '1500000.00',
                        utilization_percent: '25.00',
                        alert_threshold_percent: 80,
                        is_over_budget: false,
                        is_near_limit: false,
                        currency_code: 'IDR',
                        is_active: true,
                    },
                ]}
                goals={[
                    {
                        id: 1,
                        linked_financial_account_id: null,
                        name: 'Emergency Fund',
                        target_amount: '50000000.00',
                        current_amount: '25000000.00',
                        remaining_amount: '25000000.00',
                        progress_percent: '50.00',
                        currency_code: 'IDR',
                        target_date: '2027-12-31',
                        status: 'active',
                        notes: null,
                    },
                ]}
            />,
        );

        expect(screen.getByText('Monthly Dining')).toBeInTheDocument();
        expect(screen.getByText('25.00% terpakai')).toBeInTheDocument();
        expect(screen.getByText('Emergency Fund')).toBeInTheDocument();
        expect(screen.getByText('active (50.00%)')).toBeInTheDocument();
    });

    it('masks budget, goal, and recurring bill amounts and shows reminder controls when hide-amounts mode is active', () => {
        window.localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
        try {
            const { container } = render(
                <Index
                    categories={[]}
                    budgets={[
                        {
                            id: 1,
                            category_id: null,
                            category_name: null,
                            name: 'Monthly Dining',
                            period_type: 'monthly',
                            start_date: '2026-12-01',
                            end_date: '2026-12-31',
                            amount_limit: '2000000.00',
                            spent_amount: '500000.00',
                            remaining_amount: '1500000.00',
                            utilization_percent: '25.00',
                            alert_threshold_percent: 80,
                            is_over_budget: false,
                            is_near_limit: false,
                            currency_code: 'IDR',
                            is_active: true,
                        },
                    ]}
                    goals={[
                        {
                            id: 1,
                            linked_financial_account_id: null,
                            name: 'Emergency Fund',
                            target_amount: '50000000.00',
                            current_amount: '25000000.00',
                            remaining_amount: '25000000.00',
                            progress_percent: '50.00',
                            currency_code: 'IDR',
                            target_date: '2027-12-31',
                            status: 'active',
                            notes: null,
                        },
                    ]}
                    recurringBills={[
                        {
                            id: 9,
                            merchant_name: 'Internet Rumah',
                            category_id: null,
                            average_amount: '375000.00',
                            currency: 'IDR',
                            interval_days: 30,
                            next_due_date: '2027-01-02',
                            status: 'suggested',
                        },
                    ]}
                    billReminderPreferences={{ enabled: true, days: 7 }}
                    billReminderChannels={{
                        in_app: { configured: true, active: true, reason: null },
                        email: { configured: false, active: false, reason: 'SMTP produksi belum dikonfigurasi.' },
                        push: { configured: false, active: false, reason: 'Web Push belum dikonfigurasi.' },
                    }}
                />,
            );

            expect(container.textContent).not.toContain('2.000.000');
            expect(container.textContent).not.toContain('50000000.00');
            expect(container.textContent).not.toContain('375.000');
            expect(screen.getByText('Pengingat tagihan dalam aplikasi')).toBeInTheDocument();
            expect(screen.getByText('Dalam aplikasi: Aktif')).toBeInTheDocument();
            expect(screen.getByText('Email: Belum aktif')).toBeInTheDocument();
            expect(screen.getByText('Push: Belum aktif')).toBeInTheDocument();
            expect(screen.getByText('Perkiraan pola')).toBeInTheDocument();
            expect(screen.getByRole('button', { name: 'Konfirmasi tagihan' })).toBeInTheDocument();
        } finally {
            window.localStorage.removeItem('ai_accountant_hide_amounts_v1');
        }
    });
});
