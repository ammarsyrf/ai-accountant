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

        expect(screen.getByText('Asisten keuangan AI')).toBeInTheDocument();
        expect(screen.getByText('Net Income is IDR 3500000.00.')).toBeInTheDocument();
        expect(screen.getByText(/Income Statement: Net IDR 3500000.00/)).toBeInTheDocument();
    });

    it('masks monetary figures in chat messages and citations when hide-amounts mode is active', () => {
        window.localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
        try {
            const { container } = render(
                <Index
                    conversations={[
                        {
                            id: 1,
                            title: 'Saldo 7654321',
                            last_message_at: '2026-12-07T10:00:00Z',
                            messages: [
                                {
                                    id: 1,
                                    role: 'user',
                                    content: 'Catat beli kopi 25000',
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
                                            label: 'Saldo 1234567',
                                            value: 'Net IDR 3500000.00',
                                        },
                                    ],
                                },
                            ],
                        },
                    ]}
                />,
            );

            expect(screen.getByText('Mode samarkan nominal aktif')).toBeInTheDocument();
            expect(container.textContent).not.toContain('3500000.00');
            expect(container.textContent).not.toContain('25000');
            expect(container.textContent).not.toContain('7654321');
            expect(container.textContent).not.toContain('1234567');
            expect(container.textContent).toContain('Isi percakapan disamarkan');
        } finally {
            window.localStorage.removeItem('ai_accountant_hide_amounts_v1');
        }
    });
});
