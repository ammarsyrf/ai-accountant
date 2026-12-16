import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Index from '../Index';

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
            flash: { status: null },
            errors: {},
        },
    }),
}));

describe('Integrations page', () => {
    it('renders provider configuration notice and empty states honestly', () => {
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
});
