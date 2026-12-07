import type { ReactNode } from 'react';

interface AuthLayoutProps {
    children: ReactNode;
    eyebrow?: string;
}

export default function AuthLayout({ children, eyebrow = 'Personal Ledger & Wealth' }: AuthLayoutProps) {
    return (
        <div className="min-h-screen bg-[#090d16] text-slate-950 flex flex-col justify-center px-4 py-8 sm:px-6 lg:px-8">
            <div className="mx-auto w-full max-w-4xl overflow-hidden rounded-2xl border border-blue-950 bg-white shadow-sm lg:grid lg:grid-cols-12">
                <aside className="flex flex-col justify-between bg-blue-950 p-8 text-white lg:col-span-5 lg:p-10">
                    <div>
                        <div className="flex items-center gap-3">
                            <span className="inline-flex h-10 w-10 items-center justify-center rounded-lg border border-sky-400/50 bg-slate-950 text-sky-300">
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
                                <p className="text-xs text-sky-300">{eyebrow}</p>
                            </div>
                        </div>

                        <h2 className="mt-8 text-xl font-semibold tracking-tight text-white leading-snug">
                            Balanced double-entry books, grounded in your own evidence.
                        </h2>
                        <p className="mt-3 text-sm leading-6 text-slate-300">
                            Track bank, e-wallet, assets, liabilities, and documents in one private workspace with IDR base currency.
                        </p>
                    </div>

                    <dl className="mt-10 space-y-3 border-t border-blue-900 pt-6 text-xs text-slate-200">
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-sky-300">Accounting</dt>
                            <dd className="font-mono font-medium text-white">DECIMAL(20,2) Ledger</dd>
                        </div>
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-sky-300">Storage & Tokens</dt>
                            <dd className="font-medium text-white">Encrypted & Private</dd>
                        </div>
                        <div className="flex items-center justify-between gap-4">
                            <dt className="text-sky-300">Scope</dt>
                            <dd className="font-medium text-white">Single-Owner Localhost</dd>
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
