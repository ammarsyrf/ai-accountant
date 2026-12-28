import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Status from '../Status';

vi.mock('react-chartjs-2', () => ({
    Line: () => <div data-testid="net-worth-line-chart" />,
    Doughnut: () => <div data-testid="spend-doughnut-chart" />,
}));

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    useForm: () => ({
        post: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/',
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

describe('Workspace Status page', () => {
    it('shows monthly utility amount without treating it as installments', () => {
        render(<Status appName="AI Accountant" milestone="M1" baseCurrency="IDR" storageTimezone="UTC" displayTimezone="Asia/Jakarta" queueDriver="database" aiEnabled={false} recentAuditLogs={[]} manualBills={[{ id: 2, name: 'PLN', amount: '200000.00', bill_type: 'monthly', first_due_date: '2027-01-31', installments: null, remaining: null, next_due: '2027-01-31', next_cycle: 1, next_amount: '230000.00', cycles: [{ cycle: 1, due_date: '2027-01-31', paid: false, amount: '230000.00' }] }]} />);
        expect(screen.getByText('Tagihan bulanan')).toBeInTheDocument();
        expect(screen.getByText(/230.000 nominal dicatat/)).toBeInTheDocument();
        expect(screen.queryByText(/Sisa.*kali/)).not.toBeInTheDocument();
    });
    it('shows manually entered bills with remaining installments and monthly dates', () => {
        render(<Status appName="AI Accountant" milestone="M1" baseCurrency="IDR" storageTimezone="UTC" displayTimezone="Asia/Jakarta" queueDriver="database" aiEnabled={false} recentAuditLogs={[]} manualBills={[{ id: 1, name: 'Kredivo', amount: '100000.00', first_due_date: '2027-01-01', installments: 2, remaining: 2, next_due: '2027-01-01', next_cycle: 1, cycles: [{ cycle: 1, due_date: '2027-01-01', paid: false }, { cycle: 2, due_date: '2027-02-01', paid: false }] }]} />);
        expect(screen.getByText(/Sisa 2 kali/)).toBeInTheDocument();
        expect(screen.getByText('Jan 2027')).toHaveAttribute('datetime', '2027-01-01');
        expect(screen.queryByText('Feb 2027')).not.toBeInTheDocument();
        expect(screen.getByText('Belum dikonfirmasi')).toBeInTheDocument();
    });
    it('distinguishes a confirmed installment from the next unconfirmed month', () => {
        render(<Status appName="AI Accountant" milestone="M1" baseCurrency="IDR" storageTimezone="UTC" displayTimezone="Asia/Jakarta" queueDriver="database" aiEnabled={false} recentAuditLogs={[]} manualBills={[{ id: 1, name: 'Kredivo', amount: '100000.00', first_due_date: '2027-01-01', installments: 2, remaining: 1, next_due: '2027-02-01', next_cycle: 2, cycles: [{ cycle: 1, due_date: '2027-01-01', paid: true }, { cycle: 2, due_date: '2027-02-01', paid: false }] }]} />);
        expect(screen.queryByText('Jan 2027')).not.toBeInTheDocument();
        expect(screen.getByText('Feb 2027')).toBeInTheDocument();
        expect(screen.queryByText('Ditandai lunas')).not.toBeInTheDocument();
        expect(screen.getByText('Belum dikonfirmasi')).toBeInTheDocument();
    });
    it('hides unconverted currency amounts when privacy mode is active', () => {
        localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
        const { unmount } = render(<Status appName="AI Accountant" milestone="M1" baseCurrency="IDR" storageTimezone="UTC" displayTimezone="Asia/Jakarta" queueDriver="database" aiEnabled={false} recentAuditLogs={[]} fxSummary={{ missing_count: 1, is_complete: false, unconverted_by_currency: { USD: '9876.54' } }} />);
        expect(screen.getByText(/USD ••••/)).toBeInTheDocument();
        expect(screen.queryByText(/9876\.54/)).not.toBeInTheDocument();
        unmount();
        localStorage.removeItem('ai_accountant_hide_amounts_v1');
    });
    it('renders M1 runtime configuration facts and honest empty audit state', () => {
        render(
            <Status
                appName="AI Accountant"
                milestone="M1 Identity & Security"
                baseCurrency="IDR"
                storageTimezone="UTC"
                displayTimezone="Asia/Jakarta"
                queueDriver="database"
                aiEnabled={false}
                recentAuditLogs={[]}
                unpostedTransactionCount={1}
                recurringItems={[{ name: 'Example', kind: 'bill', count: 1, last_date: '2027-01-02', amount: '9.99', currency: 'USD', source: 'estimate' }]}
            />,
        );

        expect(screen.getByRole('heading', { level: 1 })).toBeInTheDocument();
        // Expenses is the default view, so the trend starts on daily spending.
        expect(screen.getByText('Pengeluaran harian')).toBeInTheDocument();
        expect(screen.getByText('Pengeluaran per kategori')).toBeInTheDocument();
        expect(screen.getByTestId('net-worth-line-chart')).toBeInTheDocument();
        expect(screen.getByTestId('spend-doughnut-chart')).toBeInTheDocument();
        expect(screen.getAllByText('IDR').length).toBeGreaterThan(0);
        expect(screen.getByText('Belum ada catatan audit.')).toBeInTheDocument();
        expect(screen.getByText(/1 transaksi tercatat belum dibukukan/)).toBeInTheDocument();
        expect(screen.getByText(/Perkiraan tagihan/)).toHaveTextContent('Perkiraan tanggal: 2027-01-02');
        expect(screen.getByText('USD 9,99')).toBeInTheDocument();
    });
});
