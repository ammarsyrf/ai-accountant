import { fireEvent, render, screen } from '@testing-library/react';
import { router } from '@inertiajs/react';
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
        post: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/reconciliation',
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

describe('Reconciliation Index page', () => {
    it('sends only displayed anomaly keys when clearing alerts', () => {
        render(<Index matches={[]} anomalies={[{ key: 'one', type: 'duplicate_charge', severity: 'medium', message: 'Duplikat', transaction_ids: [1, 2] }, { key: 'two', type: 'unusual_amount', severity: 'low', message: 'Nominal tidak biasa', transaction_ids: [3] }]} />);
        fireEvent.click(screen.getByRole('button', { name: 'Hapus semua' }));
        expect(router.post).toHaveBeenCalledWith('/reconciliation/anomalies/dismiss', { keys: ['one', 'two'] }, expect.any(Object));
    });
    it('renders held review queue and resolved matches', () => {
        render(
            <Index
                matches={[
                    {
                        id: 1,
                        extraction_item_id: 11,
                        source_transaction_id: null,
                        matched_transaction_id: 42,
                        match_type: 'fuzzy_similarity',
                        status: 'needs_review',
                        confidence: '0.7500',
                        reason: 'Similar amount and date window matched.',
                        candidate_transaction_ids: [42],
                        resolved_at: null,
                        extraction_item: {
                            id: 11,
                            transaction_type: 'expense',
                            merchant: 'Kopi Kenangan',
                            transaction_date: '2026-12-07',
                            amount: '45000.00',
                            currency: 'IDR',
                            reference: null,
                        },
                    },
                    {
                        id: 2,
                        extraction_item_id: 12,
                        source_transaction_id: null,
                        matched_transaction_id: 40,
                        match_type: 'exact_duplicate',
                        status: 'auto_matched',
                        confidence: '1.0000',
                        reason: 'Exact reference matched',
                        candidate_transaction_ids: [],
                        resolved_at: '2026-12-07T10:00:00Z',
                        extraction_item: null,
                    },
                ]}
            />,
        );

        expect(screen.getAllByText(/Kopi Kenangan/).length).toBeGreaterThan(0);
        expect(screen.getByRole('button', { name: 'Hubungkan sebagai duplikat' })).toBeInTheDocument();
        expect(screen.getByRole('button', { name: 'Buat transaksi terpisah' })).toBeInTheDocument();
        expect(screen.getByText(/Duplikat otomatis/)).toBeInTheDocument();
        expect(screen.getByText('Digabung otomatis')).toBeInTheDocument();
    });
});
