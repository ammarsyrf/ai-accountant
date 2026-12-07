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
        post: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/ai',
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

describe('AI Engine Index page', () => {
    it('renders AI disabled mode, usage budget, and validated extraction items', () => {
        render(
            <Index
                aiEnabled={false}
                provider="gemini"
                model="gemini-2.5-flash"
                usage={{ requests: 2, tokens: 1500, daily_request_limit: 100, daily_token_limit: 250000 }}
                documents={[]}
                extractions={[
                    {
                        id: 4,
                        document_id: 7,
                        source_message_id: null,
                        provider: 'gemini',
                        model: 'gemini-2.5-flash',
                        prompt_version: 'v1',
                        schema_version: '1.0',
                        confidence: '0.9700',
                        validation_status: 'valid',
                        validation_errors: [],
                        error_code: null,
                        error_message: null,
                        processed_at: '2026-12-07T12:00:00Z',
                        items: [
                            {
                                id: 9,
                                transaction_type: 'expense',
                                merchant: 'Example Hosting',
                                transaction_date: '2026-12-05',
                                amount: '350000.00',
                                currency: 'IDR',
                                description: 'Monthly hosting subscription',
                                payment_status: 'paid',
                                payment_method: 'bank_transfer',
                                reference: 'INV-2026-001',
                                tax_amount: null,
                                fee_amount: null,
                                suggested_category: 'Hosting & Server',
                                confidence: '0.9700',
                            },
                        ],
                    },
                ]}
            />,
        );

        expect(screen.getByText('Disabled (Deterministic fallback)')).toBeInTheDocument();
        expect(screen.getByText('2 / 100')).toBeInTheDocument();
        expect(screen.getByText('1500 / 250000')).toBeInTheDocument();
        expect(screen.getByText(/Example Hosting/)).toBeInTheDocument();
        expect(screen.getByText(/IDR 350000.00/)).toBeInTheDocument();
    });
});
