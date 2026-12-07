import { Head } from '@inertiajs/react';

export interface FoundationStatusProps {
    appName: string;
    milestone: string;
    baseCurrency: string;
    storageTimezone: string;
    displayTimezone: string;
    queueDriver: string;
    aiEnabled: boolean;
}

export default function Status({
    appName,
    milestone,
    baseCurrency,
    storageTimezone,
    displayTimezone,
    queueDriver,
    aiEnabled,
}: FoundationStatusProps) {
    const facts = [
        { label: 'Active milestone', value: milestone },
        { label: 'Base currency', value: baseCurrency },
        { label: 'Storage timezone', value: storageTimezone },
        { label: 'Display timezone', value: displayTimezone },
        { label: 'Queue driver', value: queueDriver },
        { label: 'External AI pipeline', value: aiEnabled ? 'Enabled' : 'Disabled' },
    ];

    return (
        <div className="min-h-screen bg-stone-50 text-stone-900 flex flex-col">
            <Head title="Foundation Status" />

            <header className="border-b border-stone-200 bg-white">
                <div className="mx-auto max-w-3xl px-6 py-5 flex items-baseline justify-between gap-4">
                    <span className="text-base font-semibold tracking-tight text-stone-900">
                        {appName}
                    </span>
                    <span className="text-sm font-medium text-teal-800">
                        {milestone}
                    </span>
                </div>
            </header>

            <main className="mx-auto w-full max-w-3xl flex-1 px-6 py-12">
                <h1 className="text-2xl font-semibold tracking-tight text-stone-900">
                    Project foundation is ready
                </h1>
                <p className="mt-2 text-sm leading-6 text-stone-700">
                    Core runtime, MySQL strict mode, private document storage, and modular domain boundaries are configured. Feature modules begin in M1 after approval.
                </p>

                <section aria-labelledby="runtime-heading" className="mt-8 border border-stone-200 bg-white rounded-lg">
                    <div className="border-b border-stone-200 px-5 py-3">
                        <h2 id="runtime-heading" className="text-sm font-semibold text-stone-900">
                            Runtime configuration
                        </h2>
                    </div>
                    <dl className="divide-y divide-stone-200">
                        {facts.map((item) => (
                            <div
                                key={item.label}
                                className="px-5 py-3.5 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between"
                            >
                                <dt className="text-sm text-stone-600">{item.label}</dt>
                                <dd className="text-sm font-medium text-stone-900">{item.value}</dd>
                            </div>
                        ))}
                    </dl>
                </section>
            </main>

            <footer className="border-t border-stone-200 bg-white">
                <div className="mx-auto max-w-3xl px-6 py-4 text-xs text-stone-600">
                    Double-entry ledger and wealth modules are not active yet.
                </div>
            </footer>
        </div>
    );
}
