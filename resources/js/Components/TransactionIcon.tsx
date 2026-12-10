interface TransactionIconProps {
    label?: string | null;
    category?: string | null;
    type?: string | null;
    size?: 'sm' | 'md';
}

interface IconSpec {
    badgeClass: string;
    path: string;
}

const RULES: Array<{ test: RegExp; spec: IconSpec }> = [
    {
        test: /shopee|tokopedia|lazada|blibli|belanja|shopping|retail|store/i,
        spec: {
            badgeClass: 'border-orange-500/30 bg-orange-500/15 text-orange-300',
            path: 'M6 7V6a4 4 0 1 1 8 0v1m-9 0h10l1 11H4L5 7Z',
        },
    },
    {
        test: /grab|gojek|uber|transport|fuel|bensin|parkir|toll|travel|tiket/i,
        spec: {
            badgeClass: 'border-sky-500/30 bg-sky-500/15 text-sky-300',
            path: 'M5 13l1.5-4.5A2 2 0 0 1 8.4 7h3.2a2 2 0 0 1 1.9 1.5L15 13m-10 0h10m-10 0v3m10-3v3M7 13h.01M13 13h.01',
        },
    },
    {
        test: /makan|food|dining|kopi|coffee|cafe|resto|gofood|grabfood|grocer|supermarket|indomaret|alfamart/i,
        spec: {
            badgeClass: 'border-amber-500/30 bg-amber-500/15 text-amber-300',
            path: 'M6 4v7a2 2 0 0 0 4 0V4M8 4v12m6-12v12m0-7h2a2 2 0 0 0 0-5h-2',
        },
    },
    {
        test: /listrik|pln|pdam|internet|wifi|telkom|pulsa|utilit|bill|tagihan|netflix|spotify|saas|electric/i,
        spec: {
            badgeClass: 'border-indigo-500/30 bg-indigo-500/15 text-indigo-300',
            path: 'M11 3L5 11h5l-1 6 6-8h-5l1-6Z',
        },
    },
    {
        test: /gaji|salary|payroll|income|bonus|refund|dividen/i,
        spec: {
            badgeClass: 'border-sky-400/40 bg-sky-400/20 text-sky-300',
            path: 'M10 4v12m0 0-4-4m4 4 4-4',
        },
    },
    {
        test: /transfer|qris|bca|mandiri|bni|bri|gopay|ovo|dana|wallet|bank/i,
        spec: {
            badgeClass: 'border-blue-500/30 bg-blue-500/15 text-sky-300',
            path: 'M4 7h11m0 0-3-3m3 3-3 3m4 3H5m0 0 3-3m-3 3 3 3',
        },
    },
    {
        test: /invest|saham|reksa|crypto|bibit|ajaib|asset/i,
        spec: {
            badgeClass: 'border-cyan-500/30 bg-cyan-500/15 text-cyan-300',
            path: 'M4 14l4-4 3 3 5-6m0 0h-4m4 0v4',
        },
    },
    {
        test: /fee|admin|bunga|pajak|tax|cicilan|loan|liability|kredit/i,
        spec: {
            badgeClass: 'border-rose-500/30 bg-rose-500/15 text-rose-300',
            path: 'M4 7h12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Zm0 3h12',
        },
    },
];

const FALLBACK_SPEC: IconSpec = {
    badgeClass: 'border-blue-900 bg-slate-900 text-sky-300',
    path: 'M5 4h10v12l-2.5-1.5L10 16l-2.5-1.5L5 16V4Z',
};

function resolveIconSpec(label?: string | null, category?: string | null, type?: string | null): IconSpec {
    const haystack = [label, category, type].filter(Boolean).join(' ');
    const matched = RULES.find((rule) => rule.test.test(haystack));
    return matched ? matched.spec : FALLBACK_SPEC;
}

export default function TransactionIcon({ label, category, type, size = 'md' }: TransactionIconProps) {
    const spec = resolveIconSpec(label, category, type);
    const boxSize = size === 'sm' ? 'h-6 w-6 rounded-md' : 'h-8 w-8 rounded-lg';
    const svgSize = size === 'sm' ? 'h-3.5 w-3.5' : 'h-4 w-4';

    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center border ${boxSize} ${spec.badgeClass}`}
        >
            <svg viewBox="0 0 20 20" fill="none" stroke="currentColor" strokeWidth={1.75} strokeLinecap="round" strokeLinejoin="round" className={svgSize}>
                <path d={spec.path} />
            </svg>
        </span>
    );
}
