import { Head, Link, usePage } from '@inertiajs/react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

export interface LoginPageProps {
    canRegister: boolean;
    googleRedirectUri?: string;
}

export default function Login({ canRegister, googleRedirectUri = '' }: LoginPageProps) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';

    return (
        <AuthLayout>
            <Head title={t('auth.login', activeLocale)} />

            <header>
                <h1 className="font-headline text-headline-lg tracking-tight">
                    {t('auth.login_heading', activeLocale)}
                </h1>
                <p className="mt-2 text-body-md ui-muted">
                    {t('auth.login_desc', activeLocale)}
                </p>
            </header>

            <GoogleAuthButton label={t('auth.google_continue', activeLocale)} redirectUri={googleRedirectUri} showDivider={false} />

            {canRegister && (
                <p className="st-border mt-6 border-t pt-5 text-center text-body-md ui-muted">
                    {t('auth.first_time', activeLocale)}{' '}
                    <Link
                        href="/register"
                        className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                    >
                        {t('auth.register_google', activeLocale)}
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}
