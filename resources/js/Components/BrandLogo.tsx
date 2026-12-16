interface BrandLogoProps {
    size?: 'sm' | 'md' | 'lg';
    className?: string;
}

const SIZES = {
    sm: 'h-8 w-8',
    md: 'h-9 w-9',
    lg: 'h-11 w-11',
};

export default function BrandLogo({ size = 'md', className = '' }: BrandLogoProps) {
    return (
        <svg
            xmlns="http://www.w3.org/2000/svg"
            viewBox="0 0 64 64"
            fill="none"
            aria-hidden="true"
            className={`shrink-0 rounded-[10px] shadow-sm ${SIZES[size]} ${className}`}
        >
            <defs>
                <linearGradient id="brand-logo-bg" x1="0" y1="0" x2="64" y2="64" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stopColor="#0F4C5C" />
                    <stop offset="100%" stopColor="#003441" />
                </linearGradient>
                <linearGradient id="brand-logo-accent" x1="16" y1="44" x2="48" y2="18" gradientUnits="userSpaceOnUse">
                    <stop offset="0%" stopColor="#87BBCE" />
                    <stop offset="100%" stopColor="#D1F2E1" />
                </linearGradient>
            </defs>
            <rect width="64" height="64" rx="16" fill="url(#brand-logo-bg)" />
            <rect x="14" y="34" width="7" height="15" rx="3.5" fill="url(#brand-logo-accent)" fillOpacity="0.72" />
            <rect x="26" y="25" width="7" height="24" rx="3.5" fill="url(#brand-logo-accent)" fillOpacity="0.88" />
            <rect x="38" y="16" width="7" height="33" rx="3.5" fill="url(#brand-logo-accent)" />
            <circle cx="48.5" cy="15.5" r="4.5" fill="#FFFFFF" />
            <path d="M16 49H48" stroke="#87BBCE" strokeOpacity="0.35" strokeWidth="2" strokeLinecap="round" />
        </svg>
    );
}
