interface TransactionIconProps {
    label?: string | null;
    category?: string | null;
    type?: string | null;
    size?: 'sm' | 'md';
}

interface IconSpec {
    badgeClass: string;
    icon: string;
}

const RULES: Array<{ test: RegExp; spec: IconSpec }> = [
    {
        test: /shopee|tokopedia|lazada|blibli|spaylater|belanja|shopping|retail|store/i,
        spec: {
            badgeClass: 'border-orange-300 bg-orange-50 text-orange-800 dark:border-orange-500/40 dark:bg-orange-500/15 dark:text-orange-300',
            icon: 'shopping_bag',
        },
    },
    {
        test: /grab|gojek|uber|transport|fuel|bensin|parkir|toll|travel|tiket/i,
        spec: {
            badgeClass: 'border-sky-300 bg-sky-50 text-sky-800 dark:border-sky-500/40 dark:bg-sky-500/15 dark:text-sky-300',
            icon: 'directions_car',
        },
    },
    {
        test: /makan|food|dining|kopi|coffee|cafe|resto|gofood|grabfood|grocer|supermarket|indomaret|alfamart/i,
        spec: {
            badgeClass: 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/15 dark:text-amber-300',
            icon: 'restaurant',
        },
    },
    {
        test: /listrik|pln|pdam|internet|wifi|telkom|pulsa|utilit|bill|tagihan|netflix|spotify|saas|electric|subscription/i,
        spec: {
            badgeClass: 'border-stone-300 bg-stone-100 text-stone-800 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
            icon: 'bolt',
        },
    },
    {
        test: /gaji|salary|payroll|income|bonus|refund|dividen/i,
        spec: {
            badgeClass: 'border-teal-300 bg-teal-50 text-teal-900 dark:border-teal-500/40 dark:bg-teal-500/15 dark:text-teal-300',
            icon: 'south_west',
        },
    },
    {
        test: /transfer|qris|bca|mandiri|bni|bri|gopay|go-pay|ovo|dana|wallet|bank/i,
        spec: {
            badgeClass: 'border-stone-300 bg-stone-100 text-stone-800 dark:border-zinc-600 dark:bg-zinc-800 dark:text-zinc-200',
            icon: 'swap_horiz',
        },
    },
    {
        test: /invest|saham|reksa|crypto|bibit|ajaib|asset/i,
        spec: {
            badgeClass: 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300',
            icon: 'trending_up',
        },
    },
    {
        test: /fee|admin|bunga|pajak|tax|cicilan|loan|liability|kredit|kredivo/i,
        spec: {
            badgeClass: 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-500/40 dark:bg-rose-500/15 dark:text-rose-300',
            icon: 'credit_card',
        },
    },
];

const FALLBACK_SPEC: IconSpec = {
    badgeClass: 'border-stone-300 bg-stone-100 text-stone-700 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200',
    icon: 'receipt_long',
};

function resolveIconSpec(label?: string | null, category?: string | null, type?: string | null): IconSpec {
    const haystack = [label, category, type].filter(Boolean).join(' ');
    const matched = RULES.find((rule) => rule.test.test(haystack));
    return matched ? matched.spec : FALLBACK_SPEC;
}

export default function TransactionIcon({ label, category, type, size = 'md' }: TransactionIconProps) {
    const spec = resolveIconSpec(label, category, type);
    const boxSize = size === 'sm' ? 'h-7 w-7 rounded-md' : 'h-8 w-8 rounded-lg';
    const iconSize = size === 'sm' ? 'text-[16px]' : 'text-[18px]';

    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center border ${boxSize} ${spec.badgeClass}`}
        >
            <span className={`material-symbols-outlined ${iconSize}`}>{spec.icon}</span>
        </span>
    );
}
