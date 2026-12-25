import { describe, expect, it } from 'vitest';
import { formatDate, formatMoney, normalizeLocale, t } from '../i18n';

describe('i18n helpers', () => {
    it('defaults to Indonesian and translates all navigation keys to English', () => {
        expect(normalizeLocale(undefined)).toBe('id');
        expect(normalizeLocale('en')).toBe('en');

        const navKeys = [
            'nav.dashboard',
            'nav.transactions',
            'nav.accounts',
            'nav.reconciliation',
            'nav.imports',
            'nav.planning',
            'nav.wealth',
            'nav.reports',
            'nav.integrations',
            'nav.ingestion',
            'nav.documents',
            'nav.ai',
            'nav.assistant',
            'nav.settings',
        ];

        for (const key of navKeys) {
            expect(t(key, 'id')).not.toBe(key);
            expect(t(key, 'en')).not.toBe(key);
        }

        expect(t('nav.wealth', 'id')).toBe('Kekayaan');
        expect(t('nav.wealth', 'en')).toBe('Wealth');
    });

    it('formats currency and dates according to currency and locale', () => {
        expect(formatMoney('1500000', 'IDR', 'id')).toContain('1.500.000');
        expect(formatMoney('25.5', 'USD', 'en')).toContain('25.50');
        expect(formatDate('2026-12-25', 'id')).toBe('25/12/2026');
        expect(formatDate('2026-12-25', 'en')).toBe('12/25/2026');
    });
});
