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
        data: { file: null, document_type: 'invoice' },
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
        errors: {},
    }),
    usePage: () => ({
        url: '/documents',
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

describe('Documents Index page', () => {
    it('renders empty state and private document details', () => {
        const { rerender } = render(
            <Index documents={[]} documentTypes={['invoice', 'receipt', 'bank_statement', 'csv_export', 'other']} />,
        );

        expect(screen.getByText('Private document pipeline')).toBeInTheDocument();
        expect(screen.getByText('No private documents uploaded yet.')).toBeInTheDocument();

        rerender(
            <Index
                documentTypes={['invoice', 'receipt', 'bank_statement', 'csv_export', 'other']}
                documents={[
                    {
                        id: 7,
                        source_message_id: null,
                        original_filename: 'mutasi-bca.csv',
                        mime_type: 'text/csv',
                        file_size: 2048,
                        checksum_sha256: 'deadbeef12345678deadbeef12345678',
                        document_type: 'csv_export',
                        status: 'extracted',
                        extracted_text: 'date | description | amount',
                        extraction_metadata: { method: 'csv_reader', row_count: 1 },
                        extraction_error: null,
                        extracted_at: '2026-12-07T12:00:00Z',
                        created_at: '2026-12-07T12:00:00Z',
                    },
                ]}
            />,
        );

        expect(screen.getByText('mutasi-bca.csv')).toBeInTheDocument();
        expect(screen.getByText('extracted')).toBeInTheDocument();
        expect(screen.getByText('date | description | amount')).toBeInTheDocument();
        expect(screen.getByRole('link', { name: 'Download' })).toHaveAttribute('href', '/documents/7/download');
    });
});
