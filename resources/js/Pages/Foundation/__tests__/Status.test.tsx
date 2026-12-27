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
    });
});
