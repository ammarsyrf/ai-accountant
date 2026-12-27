import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    useForm: (initial: unknown) => ({
        data: initial,
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
        errors: {},
    }),
    usePage: () => ({
        url: '/wealth',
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

describe('Wealth page', () => {
    it('masks saved wealth values and missing FX amounts in privacy mode', () => {
        localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
        const { unmount } = render(<Index summary={{ as_of_date: '2026-12-07', currency_code: 'IDR', liquid_accounts: '1234567.00', tracked_assets: '0.00', total_assets: '1234567.00', total_liabilities: '0.00', net_worth: '1234567.00', is_complete: false, missing_count: 1, unconverted_by_currency: { USD: '9876.54' } }} history={[]} assets={[]} liabilities={[]} assetTypes={['property']} liabilityTypes={['loan']} valuationMethods={['manual']} todayUtc="2026-12-07" />);
        expect(screen.queryByText(/1234567\.00|9876\.54/)).not.toBeInTheDocument();
        expect(screen.getByText(/USD ••••/)).toBeInTheDocument();
        unmount();
        localStorage.removeItem('ai_accountant_hide_amounts_v1');
    });
    it('renders net worth summary and honest empty states for assets and liabilities', () => {
        render(
            <Index
                summary={{
                    as_of_date: '2026-12-07',
                    currency_code: 'IDR',
                    liquid_accounts: '1000000.00',
                    tracked_assets: '0.00',
                    total_assets: '1000000.00',
                    total_liabilities: '0.00',
                    net_worth: '1000000.00',
                }}
                history={[]}
                assets={[]}
                liabilities={[]}
                assetTypes={['property', 'vehicle', 'electronics', 'investment', 'receivable', 'other']}
                liabilityTypes={['loan', 'mortgage', 'credit_card', 'payable', 'other']}
                valuationMethods={['market', 'appraisal', 'manual', 'cost']}
                todayUtc="2026-12-07"
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: /kekayaan dan nilai bersih/i })).toBeInTheDocument();
        expect(screen.getByText(/belum ada aset fisik, investasi, atau piutang tercatat/i)).toBeInTheDocument();
        expect(screen.getByText(/belum ada liabilitas tercatat/i)).toBeInTheDocument();
    });
});
