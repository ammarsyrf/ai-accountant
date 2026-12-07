import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Login from '../Login';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
    Link: ({ href, children, className }: { href: string; children: React.ReactNode; className?: string }) => (
        <a href={href} className={className}>{children}</a>
    ),
    useForm: () => ({
        data: { email: '', password: '', remember: false },
        setData: vi.fn(),
        post: vi.fn(),
        reset: vi.fn(),
        processing: false,
        errors: {},
    }),
}));

describe('Auth Login page', () => {
    it('renders accessible labels and shows owner setup link only when registration is open', () => {
        const { rerender } = render(<Login canRegister={true} />);

        expect(screen.getByRole('heading', { level: 1, name: /sign in to your ledger/i })).toBeInTheDocument();
        expect(screen.getByLabelText(/email address/i)).toBeInTheDocument();
        expect(screen.getByLabelText(/password/i)).toBeInTheDocument();
        expect(screen.getByRole('link', { name: /initialize owner account/i })).toHaveAttribute('href', '/register');

        rerender(<Login canRegister={false} />);

        expect(screen.queryByRole('link', { name: /initialize owner account/i })).not.toBeInTheDocument();
    });
});
