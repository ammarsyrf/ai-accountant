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
            badgeClass: 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-500/40 dark:bg-orange-500/15 dark:text-orange-300',
            path: 'M6 7V6a4 4 0 1 1 8 0v1m-9 0h10l1 11H4L5 7Z',
        },
    },
    {
        test: /grab|gojek|uber|transport|fuel|bensin|parkir|toll|travel|tiket/i,
        spec: {
            badgeClass: 'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-500/40 dark:bg-sky-500/15 dark:text-sky-300',
            path: 'M5 13l1.5-4.5A2 2 0 0 1 8.4 7h3.2a2 2 0 0 1 1.9 1.5L15 13m-10 0h10m-10 0v3m10-3v3M7 13h.01M13 13h.01',
        },
    },
    {
        test: /makan|food|dining|kopi|coffee|cafe|resto|gofood|grabfood|grocer|supermarket|indomaret|alfamart/i,
        spec: {
            badgeClass: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-300',
            path: 'M6 4v7a2 2 0 0 0 4 0V4M8 4v12m6-12v12m0-7h2a2 2 0 0 0 0-5h-2',
        },
    },
    {
        test: /listrik|pln|pdam|internet|wifi|telkom|pulsa|utilit|bill|tagihan|netflix|spotify|saas|electric/i,
        spec: {
            badgeClass: 'border-stone-300 bg-stone-100 text-stone-800 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
            path: 'M11 3L5 11h5l-1 6 6-8h-5l1-6Z',
        },
    },
    {
        test: /gaji|salary|payroll|income|bonus|refund|dividen/i,
        spec: {
            badgeClass: 'border-teal-300 bg-teal-50 text-teal-900 dark:border-teal-500/40 dark:bg-teal-500/15 dark:text-teal-300',
            path: 'M10 4v12m0 0-4-4m4 4 4-4',
        },
    },
    {
        test: /transfer|qris|bca|mandiri|bni|bri|gopay|ovo|dana|wallet|bank/i,
        spec: {
            badgeClass: 'border-stone-300 bg-stone-100 text-stone-800 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
            path: 'M4 7h11m0 0-3-3m3 3-3 3m4 3H5m0 0 3-3m-3 3 3 3',
        },
    },
    {
        test: /invest|saham|reksa|crypto|bibit|ajaib|asset/i,
        spec: {
            badgeClass: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300',
            path: 'M4 14l4-4 3 3 5-6m0 0h-4m4 0v4',
        },
    },
    {
        test: /fee|admin|bunga|pajak|tax|cicilan|loan|liability|kredit/i,
        spec: {
            badgeClass: 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-500/40 dark:bg-rose-500/15 dark:text-rose-300',
            path: 'M4 7h12v7a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V7Zm0 3h12',
        },
    },
];

const FALLBACK_SPEC: IconSpec = {
    badgeClass: 'border-stone-300 bg-stone-100 text-stone-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200',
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
