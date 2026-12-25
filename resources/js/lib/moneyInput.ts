/**
 * Indonesian thousand-separator money input helpers (dot thousands, comma decimals).
 * Keeps form state as a clean canonical decimal string ("1500000.50") for backend APIs.
 */
export function parseMoneyInput(raw: string): string {
    const cleaned = raw.replace(/[^\d.,]/g, '');
    if (cleaned === '') {
        return '';
    }

    const lastComma = cleaned.lastIndexOf(',');
    if (lastComma !== -1) {
        const intPart = cleaned.slice(0, lastComma).replace(/\D/g, '');
        const decPart = cleaned.slice(lastComma + 1).replace(/\D/g, '').slice(0, 2);
        return decPart !== '' ? `${intPart || '0'}.${decPart}` : `${intPart || '0'}.`;
    }

    const dots = cleaned.split('.');
    // Treat a single trailing dot with 1-2 digits as a decimal separator (e.g. DB value "85000.00").
    if (dots.length === 2 && dots[1].length <= 2 && dots[0].length >= 1) {
        const intPart = dots[0].replace(/\D/g, '');
        const decPart = dots[1].replace(/\D/g, '');
        return decPart !== '' ? `${intPart || '0'}.${decPart}` : intPart;
    }

    return cleaned.replace(/\D/g, '');
}

export function formatMoneyInput(value: string): string {
    if (value === '') {
        return '';
    }

    const hasTrailingDot = value.endsWith('.');
    const [rawInt, rawDec] = value.split('.');
    const digits = (rawInt ?? '').replace(/\D/g, '');
    if (digits === '' && !rawDec) {
        return '';
    }

    const normalizedInt = digits.replace(/^0+(?=\d)/, '') || '0';
    const formattedInt = normalizedInt.replace(/\B(?=(\d{3})+(?!\d))/g, '.');

    if (rawDec !== undefined) {
        return `${formattedInt},${rawDec.slice(0, 2)}`;
    }

    return hasTrailingDot ? `${formattedInt},` : formattedInt;
}
