import { describe, expect, it } from 'vitest';
import { formatMoneyInput, parseMoneyInput } from '../moneyInput';

describe('moneyInput helpers', () => {
    it('formats canonical decimal strings with Indonesian thousand dots and decimal comma', () => {
        expect(formatMoneyInput('')).toBe('');
        expect(formatMoneyInput('500000')).toBe('500.000');
        expect(formatMoneyInput('85000.00')).toBe('85.000,00');
        expect(formatMoneyInput('1500000.5')).toBe('1.500.000,5');
        expect(formatMoneyInput('0.00')).toBe('0,00');
    });

    it('parses formatted user input back to clean canonical decimal strings', () => {
        expect(parseMoneyInput('')).toBe('');
        expect(parseMoneyInput('500.000')).toBe('500000');
        expect(parseMoneyInput('1.500.000')).toBe('1500000');
        expect(parseMoneyInput('1.500.000,50')).toBe('1500000.50');
        expect(parseMoneyInput('85.000,')).toBe('85000.');
        expect(parseMoneyInput('85000.00')).toBe('85000.00');
    });
});
