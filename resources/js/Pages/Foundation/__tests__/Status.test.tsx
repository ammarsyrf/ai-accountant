import { render, screen } from '@testing-library/react';
import { describe, expect, it, vi } from 'vitest';
import Status from '../Status';

vi.mock('@inertiajs/react', () => ({
    Head: ({ title }: { title: string }) => <title>{title}</title>,
}));

describe('Foundation Status page', () => {
    it('renders M0 foundation configuration facts without fabricated metrics', () => {
        render(
            <Status
                appName="AI Accountant"
                milestone="M0 Foundation"
                baseCurrency="IDR"
                storageTimezone="UTC"
                displayTimezone="Asia/Jakarta"
                queueDriver="database"
                aiEnabled={false}
            />,
        );

        expect(screen.getByRole('heading', { level: 1, name: /project foundation is ready/i })).toBeInTheDocument();
        expect(screen.getByText('IDR')).toBeInTheDocument();
        expect(screen.getByText('Asia/Jakarta')).toBeInTheDocument();
        expect(screen.getByText('Disabled')).toBeInTheDocument();
    });
});
