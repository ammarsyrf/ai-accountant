import { describe, expect, it } from 'vitest';
import { formatDate, formatMoney, normalizeLocale, t, TRANSLATION_KEYS } from '../i18n';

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

    it('maintains 100% key parity between Indonesian and English dictionaries', () => {
        const idSorted = [...TRANSLATION_KEYS.id].sort();
        const enSorted = [...TRANSLATION_KEYS.en].sort();
        expect(enSorted).toEqual(idSorted);

        for (const key of idSorted) {
            expect(t(key, 'id').trim().length).toBeGreaterThan(0);
            expect(t(key, 'en').trim().length).toBeGreaterThan(0);
        }
    });

    it('reports real t() adoption across core application pages', () => {
        const sources = import.meta.glob(
            [
                '../../Layouts/AppLayout.tsx',
                '../../Pages/Landing.tsx',
                '../../Pages/Legal/Privacy.tsx',
                '../../Pages/Legal/Terms.tsx',
                '../../Pages/Auth/Login.tsx',
                '../../Pages/Auth/Register.tsx',
                '../../Pages/Settings/Profile.tsx',
                '../../Pages/Transactions/Index.tsx',
                '../../Pages/Reconciliation/Index.tsx',
                '../../Pages/Integrations/Index.tsx',
                '../../Pages/Ingestion/Index.tsx',
                '../../Pages/AI/Index.tsx',
                '../../Pages/Assistant/Index.tsx',
                '../../Pages/Reports/Index.tsx',
                '../../Pages/Documents/Index.tsx',
                '../../Pages/Imports/Index.tsx',
                '../../Pages/Planning/Index.tsx',
                '../../Pages/Wealth/Index.tsx',
                '../../Pages/Accounting/Index.tsx',
            ],
            { query: '?raw', import: 'default', eager: true },
        ) as Record<string, string>;

        const paths = Object.keys(sources);
        expect(paths.length).toBe(19);

        for (const [path, content] of Object.entries(sources)) {
            expect(content, `${path} should import t from @/lib/i18n`).toContain("from '@/lib/i18n'");
            expect(content, `${path} should call t(...)`).toMatch(/\bt\(['"][a-z0-9_.]+['"]/i);
        }

        expect(t('fx.partial_warning', 'id')).not.toBe('fx.partial_warning');
        expect(t('fx.partial_warning', 'en')).not.toBe('fx.partial_warning');
    });
});
