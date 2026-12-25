import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Login from '../Login';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    usePage: () => ({
        url: '/login',
        props: { googleAuthAvailable: true },
    }),
}));

describe('Auth Login page', () => {
    it('renders Google-only sign in and shows register link only when open', () => {
        const { rerender } = render(<Login canRegister={true} />);

        expect(screen.getByRole('heading', { level: 1, name: /masuk ke buku besar anda/i })).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /lanjutkan dengan google/i })).toHaveAttribute('href', '/auth/google');
        expect(screen.queryByLabelText(/kata sandi/i)).not.toBeInTheDocument();
        expect(screen.getByRole('link', { name: /daftar dengan google/i })).toHaveAttribute('href', '/register');

        rerender(<Login canRegister={false} />);

        expect(screen.queryByRole('link', { name: /daftar dengan google/i })).not.toBeInTheDocument();
    });
});
