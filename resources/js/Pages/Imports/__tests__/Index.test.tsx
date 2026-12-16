import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    router: {
        post: vi.fn(),
    },
    useForm: () => ({
        data: { source_account_id: '1', opening_balance_amount: '', opening_balance_date: '', file: null },
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/imports',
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

describe('Imports Index page', () => {
    it('renders batch summary and keeps invalid rows visible with errors', () => {
        render(
            <Index
                accounts={[{ id: 1, name: 'BCA Checking', currency_code: 'IDR', opening_balance: '0.00' }]}
                batches={[
                    {
                        id: 3,
                        source_account_id: 1,
                        filename: 'bca-2026.csv',
                        checksum: 'abc123',
                        status: 'validated',
                        headers: ['date', 'description', 'amount'],
                        mapping: { date: 'date', description: 'description', amount: 'amount' },
                        totals: {
                            total_rows: 2,
                            valid_rows: 1,
                            invalid_rows: 1,
                            duplicate_rows: 0,
                            committed_rows: 0,
                        },
                        opening_balance_amount: null,
                        opening_balance_date: null,
                        committed_at: null,
                        created_at: '2026-12-07T10:00:00Z',
                        rows: [
                            {
                                id: 1,
                                row_number: 1,
                                raw_data: { date: '2026-12-05', description: 'Coffee', amount: '-50000' },
                                normalized_data: null,
                                validation_errors: [],
                                duplicate_key: 'dup-1',
                                status: 'valid',
                                transaction_id: null,
                            },
                            {
                                id: 2,
                                row_number: 2,
                                raw_data: { date: 'bad-date', description: 'Broken', amount: 'abc' },
                                normalized_data: null,
                                validation_errors: ["Invalid date 'bad-date'. Expected YYYY-MM-DD or DD/MM/YYYY."],
                                duplicate_key: null,
                                status: 'invalid',
                                transaction_id: null,
                            },
                        ],
                    },
                ]}
            />,
        );

        expect(screen.getByText(/Batch #3: bca-2026.csv/)).toBeInTheDocument();
        expect(screen.getByText(/Baris #2 \(invalid\): Invalid date 'bad-date'/)).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Simpan baris valid' })).toBeInTheDocument();
    });
});
