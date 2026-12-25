import { Head, Link, usePage } from '@inertiajs/react';
import GoogleAuthButton from '@/Components/GoogleAuthButton';
import AuthLayout from '@/Layouts/AuthLayout';
import { t } from '@/lib/i18n';
import type { SharedInertiaProps } from '@/types/identity';

export default function Register({ googleRedirectUri = '' }: { googleRedirectUri?: string }) {
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';

    return (
        <AuthLayout eyebrow={t('auth.register_eyebrow', activeLocale)}>
            <Head title={t('auth.register_heading', activeLocale)} />

            <header>
                <h1 className="font-headline text-headline-lg tracking-tight">
                    {t('auth.register_heading', activeLocale)}
                </h1>
                <p className="mt-2 text-body-md ui-muted">
                    {t('auth.register_desc', activeLocale)}
                </p>
            </header>

            <GoogleAuthButton label={t('auth.register_google', activeLocale)} redirectUri={googleRedirectUri} showDivider={false} />

            <p className="st-border mt-6 border-t pt-5 text-center text-body-md ui-muted">
                {t('auth.have_account', activeLocale)}{' '}
                <Link
                    href="/login"
                    className="st-text-primary inline-flex min-h-11 items-center font-semibold underline underline-offset-4 hover:opacity-80"
                >
                    {t('auth.back_to_login', activeLocale)}
                </Link>
            </p>
        </AuthLayout>
    );
}
