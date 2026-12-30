import { fireEvent, render, screen } from '@testing-library/react';
import { router } from '@inertiajs/react';
import { gooeyToast } from 'goey-toast';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

vi.mock('goey-toast', () => ({
    GooeyToaster: () => null,
    gooeyToast: {
        success: vi.fn(),
        error: vi.fn(),
    },
}));

let mockFlashStatus: string | null = null;

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    router: { post: vi.fn() },
    useForm: () => ({
        post: vi.fn(),
        processing: false,
    }),
    usePage: () => ({
        url: '/integrations',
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
            flash: { status: mockFlashStatus },
            errors: {},
        },
    }),
}));

describe('Integrations page', () => {
    it('renders provider configuration notice and empty states honestly', () => {
        mockFlashStatus = null;
        render(
            <Index
                integrations={[]}
                recentSyncRuns={[]}
                providersConfigured={{ gmail: false, outlook: false }}
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: /integrasi email dan oauth/i })).toBeInTheDocument();
        expect(screen.getByText(/belum ada akun email terhubung/i)).toBeInTheDocument();
        expect(screen.getByText(/belum ada riwayat sinkronisasi/i)).toBeInTheDocument();
    });

    it('renders sync notification, diagnostics badges, run notes, and triggers 90-day rescan', () => {
        mockFlashStatus = 'Sinkronisasi Gmail berhasil: 6 dipindai, 2 email baru diproses.';
        render(
            <Index
                integrations={[
                    {
                        id: 2,
                        provider: 'gmail',
                        display_name: 'ZiKRi',
                        email_address: 'zikri@example.com',
                        provider_account_id: 'sub-2',
                        scopes: ['https://www.googleapis.com/auth/gmail.readonly'],
                        status: 'active',
                        token_expires_at: null,
                        last_synced_at: '2026-12-25T13:47:00+00:00',
                    },
                ]}
                accountDiagnostics={{
                    2: {
                        messages_processed: 4,
                        messages_queued: 0,
                        messages_failed: 1,
                        needs_review: 2,
                        total_transactions: 3,
                    },
                }}
                recentSyncRuns={[
                    {
                        id: 150,
                        connected_account_id: 2,
                        status: 'completed',
                        items_scanned: 6,
                        items_processed: 0,
                        error_code: 'PROCESSING_FAILED',
                        error_message: '6 terfilter/sudah ada · 1 gagal diproses · 2 perlu ditinjau',
                        correlation_id: 'abc123',
                        started_at: null,
                        finished_at: null,
                        created_at: null,
                    },
                ]}
                providersConfigured={{ gmail: true, outlook: false }}
            />,
        );

        expect(screen.getAllByText(/Sinkronisasi Gmail berhasil/i).length).toBeGreaterThanOrEqual(1);
        expect(gooeyToast.success).toHaveBeenCalledWith(expect.stringMatching(/Sinkronisasi Gmail berhasil/i));
        expect(screen.getByText('Diproses: 4')).toBeInTheDocument();
        expect(screen.getByText('Gagal: 1')).toBeInTheDocument();
        expect(screen.getByText('Perlu ditinjau: 2')).toBeInTheDocument();
        expect(screen.getByText('Transaksi: 3')).toBeInTheDocument();
        expect(screen.getByText(/6 terfilter\/sudah ada · 1 gagal diproses · 2 perlu ditinjau/i)).toBeInTheDocument();

        fireEvent.change(screen.getByLabelText('Rentang scan'), { target: { value: '365' } });
        fireEvent.click(screen.getByRole('button', { name: /Scan riwayat/i }));
        expect(router.post).toHaveBeenCalledWith(
            '/integrations/2/sync',
            { full_rescan: true, lookback_days: 365 },
            expect.objectContaining({ preserveScroll: true }),
        );
    });
});
