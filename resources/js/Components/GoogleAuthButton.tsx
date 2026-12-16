import { usePage } from '@inertiajs/react';
import type { SharedInertiaProps } from '@/types/identity';

interface GoogleAuthButtonProps {
    label?: string;
    redirectUri: string;
}

export default function GoogleAuthButton({
    label = 'Lanjutkan dengan Google',
    redirectUri,
}: GoogleAuthButtonProps) {
    const { props } = usePage<SharedInertiaProps>();
    const configured = props.googleAuthAvailable ?? false;

    return (
        <div className="mt-4">
            <div className="relative my-4 flex items-center">
                <span className="flex-1 border-t border-stone-200 dark:border-zinc-800" />
                <span className="px-3 text-xs font-medium uppercase tracking-wider text-stone-500 dark:text-zinc-400">
                    atau
                </span>
                <span className="flex-1 border-t border-stone-200 dark:border-zinc-800" />
            </div>

            {configured ? (
                <a
                    href="/auth/google"
                    className="ui-btn-secondary w-full"
                >
                    <GoogleMark />
                    {label}
                </a>
            ) : (
                <div className="rounded-lg border border-amber-700/60 bg-amber-50 px-4 py-3.5 dark:border-amber-400/60 dark:bg-amber-950/50">
                    <p className="text-sm font-semibold text-amber-950 dark:text-amber-100">
                        Login Google belum dikonfigurasi
                    </p>
                    <p className="mt-1 text-xs leading-5 text-amber-900 dark:text-amber-200">
                        Tambahkan <code className="font-mono font-semibold">GOOGLE_CLIENT_ID</code> dan{' '}
                        <code className="font-mono font-semibold">GOOGLE_CLIENT_SECRET</code> ke file{' '}
                        <code className="font-mono font-semibold">.env</code>, lalu muat ulang halaman ini.
                        Pada Google Cloud Console, atur authorized redirect URI ke:
                    </p>
                    <p className="mt-2 break-all rounded-md border border-amber-300 bg-white px-2.5 py-1.5 font-mono text-[11px] text-amber-950 dark:border-amber-700 dark:bg-zinc-900 dark:text-amber-100">
                        {redirectUri}
                    </p>
                </div>
            )}
        </div>
    );
}

function GoogleMark() {
    return (
        <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="#4285F4"
                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
            />
            <path
                fill="#34A853"
                d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"
            />
            <path
                fill="#FBBC05"
                d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"
            />
            <path
                fill="#EA4335"
                d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"
            />
        </svg>
    );
}
