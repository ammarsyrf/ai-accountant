import { describe, expect, it } from 'vitest';
import { maskTextAmounts } from '../privacy';

describe('maskTextAmounts', () => {
    it('leaves text untouched when hidden is false', () => {
        const text = 'Belanja Rp 150.000 dan langganan USD 9.99 bulan ini.';
        expect(maskTextAmounts(text, false)).toBe(text);
    });

    it('masks Rp, ISO currency codes, and currency symbols when hidden is true', () => {
        const text = 'Pengeluaran Rp 150.000, IDR 2500000.00, USD 9.99, $12.50, kopi 15rb?';
        const masked = maskTextAmounts(text, true);
        expect(masked).not.toContain('150.000');
        expect(masked).not.toContain('2500000');
        expect(masked).not.toContain('9.99');
        expect(masked).not.toContain('$12.50');
        expect(masked).toContain('••••••');
        expect(masked).toContain('Pengeluaran');
    });
});
