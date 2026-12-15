import { usePage } from '@inertiajs/react';
import type { SharedInertiaProps } from '@/types/identity';

interface GoogleAuthButtonProps {
    label?: string;
    redirectUri: string;
}

export default function GoogleAuthButton({
    label = 'Continue with Google',
    redirectUri,
}: GoogleAuthButtonProps) {
    const { props } = usePage<SharedInertiaProps>();
    const configured = props.googleAuthAvailable ?? false;

    return (
        <div className="mt-4">
            <div className="relative my-4 flex items-center">
                <span className="flex-1 border-t border-stone-200" />
                <span className="px-3 text-xs font-medium uppercase tracking-wider text-stone-400">or</span>
                <span className="flex-1 border-t border-stone-200" />
            </div>

            {configured ? (
                <a
                    href="/auth/google"
                    className="inline-flex min-h-11 w-full items-center justify-center gap-2.5 rounded-lg border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-900 shadow-xs transition hover:border-blue-900 hover:bg-stone-50"
                >
                    <GoogleMark />
                    {label}
                </a>
            ) : (
                <div className="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3.5">
                    <p className="text-sm font-semibold text-amber-950">
                        Google sign-in is not set up yet
                    </p>
                    <p className="mt-1 text-xs leading-5 text-amber-900">
                        Add <code className="font-mono font-semibold">GOOGLE_CLIENT_ID</code> and{' '}
                        <code className="font-mono font-semibold">GOOGLE_CLIENT_SECRET</code> to your{' '}
                        <code className="font-mono font-semibold">.env</code> file, then reload this page.
                        In the Google Cloud console, set the authorized redirect URI to:
                    </p>
                    <p className="mt-2 break-all rounded border border-amber-200 bg-white px-2 py-1.5 font-mono text-[11px] text-amber-950">
                        {redirectUri}
                    </p>
                </div>
            )}
        </div>
    );
}

function GoogleMark() {
    return (
        <svg className="h-4 w-4" viewBox="0 0 24 24" aria-hidden="true">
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
