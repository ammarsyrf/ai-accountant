import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    useForm: () => ({
        data: { conversation_id: '', question: '' },
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/assistant',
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

describe('Assistant Index page', () => {
    it('renders grounded assistant answers and cited underlying records', () => {
        render(
            <Index
                conversations={[
                    {
                        id: 1,
                        title: 'Monthly summary',
                        last_message_at: '2026-12-07T10:00:00Z',
                        messages: [
                            {
                                id: 1,
                                role: 'user',
                                content: 'What is my net income?',
                                citations: [],
                                model: null,
                            },
                            {
                                id: 2,
                                role: 'assistant',
                                content: 'Net Income is IDR 3500000.00.',
                                model: 'deterministic-grounded',
                                citations: [
                                    {
                                        type: 'report',
                                        id: 'income-statement:2026-12-01:2026-12-31',
                                        label: 'Income Statement',
                                        value: 'Net IDR 3500000.00',
                                    },
                                ],
                            },
                        ],
                    },
                ]}
            />,
        );

        expect(screen.getByText('Read-only AI financial assistant')).toBeInTheDocument();
        expect(screen.getByText('Net Income is IDR 3500000.00.')).toBeInTheDocument();
        expect(screen.getByText(/Income Statement: Net IDR 3500000.00/)).toBeInTheDocument();
    });
});
