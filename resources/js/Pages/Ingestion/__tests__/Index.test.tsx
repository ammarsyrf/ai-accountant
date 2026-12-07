import { fireEvent, render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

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
        url: '/ingestion',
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

describe('Ingestion Index page', () => {
    it('renders empty state when no messages or events exist', () => {
        render(<Index accounts={[]} messages={[]} events={[]} />);

        expect(screen.getByText('Email ingestion metadata')).toBeInTheDocument();
        expect(screen.getByText(/No relevant financial email metadata ingested yet/i)).toBeInTheDocument();
        expect(screen.getByText(/No ingestion events recorded yet/i)).toBeInTheDocument();
    });

    it('renders synced source messages and filters by search query', () => {
        render(
            <Index
                accounts={[
                    {
                        id: 10,
                        provider: 'gmail',
                        display_name: 'Work Gmail',
                        email_address: 'work@gmail.com',
                        provider_account_id: 'sub-1',
                        scopes: ['gmail.readonly'],
                        status: 'active',
                        token_expires_at: null,
                        last_synced_at: null,
                    },
                ]}
                messages={[
                    {
                        id: 1,
                        connected_account_id: 10,
                        account_email: 'work@gmail.com',
                        provider: 'gmail',
                        external_message_id: 'msg-1',
                        thread_id: 'thr-1',
                        sender: 'billing@bca.co.id',
                        subject: 'Bukti Transfer BCA',
                        received_at: '2026-12-07T10:00:00Z',
                        snippet: 'Transfer berhasil Rp 250.000',
                        has_attachments: true,
                        attachment_count: 1,
                        attachment_metadata: [
                            {
                                filename: 'struk.pdf',
                                mime_type: 'application/pdf',
                                size: 12000,
                                external_attachment_id: 'att-1',
                            },
                        ],
                        processing_status: 'queued',
                    },
                    {
                        id: 2,
                        connected_account_id: 10,
                        account_email: 'work@gmail.com',
                        provider: 'gmail',
                        external_message_id: 'msg-2',
                        thread_id: 'thr-2',
                        sender: 'billing@stripe.com',
                        subject: 'Stripe Invoice #1001',
                        received_at: '2026-12-07T09:00:00Z',
                        snippet: 'Your monthly invoice is attached',
                        has_attachments: false,
                        attachment_count: 0,
                        attachment_metadata: [],
                        processing_status: 'queued',
                    },
                ]}
                events={[
                    {
                        id: 5,
                        connected_account_id: 10,
                        source_message_id: 1,
                        sync_run_id: 3,
                        idempotency_key: 'abcdef1234567890abcdef1234567890',
                        event_type: 'email.ingested',
                        status: 'recorded',
                        metadata: {},
                        processed_at: '2026-12-07T10:00:05Z',
                        created_at: '2026-12-07T10:00:05Z',
                    },
                ]}
            />,
        );

        expect(screen.getByText('Bukti Transfer BCA')).toBeInTheDocument();
        expect(screen.getByText('Stripe Invoice #1001')).toBeInTheDocument();
        expect(screen.getByText('1 attachment')).toBeInTheDocument();
        expect(screen.getByText('email.ingested')).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('Search sender or subject'), {
            target: { value: 'Stripe' },
        });

        expect(screen.queryByText('Bukti Transfer BCA')).not.toBeInTheDocument();
        expect(screen.getByText('Stripe Invoice #1001')).toBeInTheDocument();
    });
});
