import { fireEvent, render, screen } from '@testing-library/react';
import { afterEach, expect, it } from 'vitest';
import FloatingAiBuddy from '../FloatingAiBuddy';

afterEach(() => localStorage.clear());

it('hides floating chat content and typed questions in privacy mode', () => {
    localStorage.setItem('ai_accountant_hide_amounts_v1', '1');
    render(<FloatingAiBuddy />);
    fireEvent.click(screen.getByRole('button', { name: 'Buka Asisten AI' }));
    expect(screen.getByText('Isi percakapan disamarkan')).toBeInTheDocument();
    expect(screen.queryByText(/beli kopi 8k/)).not.toBeInTheDocument();
    expect(screen.getByLabelText('Pertanyaan untuk Asisten AI')).toHaveAttribute('type', 'password');
});
