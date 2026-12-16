import type { ReactNode } from 'react';

interface AuthLayoutProps {
    children: ReactNode;
    eyebrow?: string;
}

export default function AuthLayout({ children, eyebrow = 'Keuangan Pribadi & Kekayaan Bersih' }: AuthLayoutProps) {
    return (
        <div className="min-h-screen bg-stone-50 text-stone-900 dark:bg-zinc-950 dark:text-zinc-50 flex flex-col justify-center px-4 py-8 sm:px-6 lg:px-8">
            <div className="mx-auto w-full max-w-4xl overflow-hidden rounded-xl border border-stone-200 bg-white dark:border-zinc-800 dark:bg-zinc-900 lg:grid lg:grid-cols-12">
                <aside className="flex flex-col justify-between bg-stone-900 p-8 text-stone-50 dark:bg-zinc-950 dark:border-r dark:border-zinc-800 lg:col-span-5 lg:p-10">
                    <div>
                        <div className="flex items-center gap-3">
                            <span className="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg border border-teal-400/50 bg-teal-950 text-teal-300">
                                <svg
                                    viewBox="0 0 24 24"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.8"
                                    className="h-5 w-5"
                                    aria-hidden="true"
                                >
                                    <path d="M4 6.5A2.5 2.5 0 0 1 6.5 4H19v16H6.5A2.5 2.5 0 0 1 4 17.5v-11Z" />
                                    <path d="M8 9h7M8 13h7M8 17h4" />
                                </svg>
                            </span>
                            <div>
                                <p className="text-sm font-semibold tracking-tight text-white">AI Accountant</p>
                                <p className="text-xs text-teal-300">{eyebrow}</p>
                            </div>
                        </div>

                        <h2 className="mt-8 text-xl font-semibold tracking-tight text-white leading-snug">
                            Buku besar double-entry yang seimbang dan dapat ditelusuri ke bukti asli.
                        </h2>
                        <p className="mt-3 text-sm leading-6 text-stone-300">
                            Kelola rekening bank, e-wallet, aset, liabilitas, dan dokumen keuangan dalam satu ruang kerja privat bermata uang IDR.
                        </p>
                    </div>

                    <dl className="mt-10 space-y-3 border-t border-stone-700 pt-6 text-xs text-stone-200">
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-teal-300">Akuntansi</dt>
                            <dd className="font-mono font-medium text-white">DECIMAL(20,2) Ledger</dd>
                        </div>
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-teal-300">Penyimpanan &amp; Token</dt>
                            <dd className="font-medium text-white">Terenkripsi &amp; Privat</dd>
                        </div>
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-teal-300">Cakupan</dt>
                            <dd className="font-medium text-white">Pemilik Tunggal Localhost</dd>
                        </div>
                    </dl>
                </aside>

                <main className="p-6 sm:p-10 lg:col-span-7">
                    {children}
                </main>
            </div>
        </div>
    );
}
