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
        <img
            src="/images/zenerie-logo.jpg"
            alt="Zenerie"
            className={`shrink-0 rounded-[10px] object-cover shadow-sm ${SIZES[size]} ${className}`}
        />
    );
}
