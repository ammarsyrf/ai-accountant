import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { AiConversationDto } from '@/types/assistant';

export interface AssistantPageProps {
    conversations: AiConversationDto[];
}

export default function Index({ conversations }: AssistantPageProps) {
    const activeConversation = conversations[0] ?? null;

    const askForm = useForm({
        conversation_id: activeConversation ? activeConversation.id : '',
        question: '',
    });

    const submitQuestion = (e: React.FormEvent) => {
        e.preventDefault();
        askForm.post('/assistant/ask', {
            preserveScroll: true,
            onSuccess: () => askForm.reset('question'),
        });
    };

    return (
        <AppLayout>
            <Head title="Financial Assistant" />

            <h1 className="text-2xl font-semibold tracking-tight text-white">
                Read-only AI financial assistant
            </h1>
            <p className="mt-2 text-sm leading-6 text-slate-300">
                Ask questions about your income, expenses, cash flow, net worth, budgets, and goals. Answers are grounded in read-only ledger queries and cite underlying records.
            </p>

            <section aria-labelledby="ask-heading" className="mt-8 rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                <h2 id="ask-heading" className="text-base font-semibold text-white">
                    Ask a financial question
                </h2>

                <form onSubmit={submitQuestion} className="mt-4 flex flex-col gap-3 sm:flex-row">
                    <input
                        type="text"
                        placeholder="How much did I spend this month and what is my net worth?"
                        value={askForm.data.question}
                        onChange={(e) => askForm.setData('question', e.target.value)}
                        required
                        className="block min-h-11 flex-1 rounded-md border border-blue-900 px-3 py-2 text-sm text-white"
                    />
                    <button
                        type="submit"
                        disabled={askForm.processing}
                        className="inline-flex min-h-11 items-center justify-center rounded-md bg-blue-900 px-5 py-2 text-sm font-medium text-white hover:bg-blue-800 disabled:opacity-50"
                    >
                        {askForm.processing ? 'Thinking...' : 'Ask assistant'}
                    </button>
                </form>
            </section>

            <section aria-labelledby="history-heading" className="mt-6 rounded-lg border border-blue-900 bg-[#0f172a] p-6">
                <h2 id="history-heading" className="text-base font-semibold text-white">
                    Conversation history ({conversations.length})
                </h2>

                {conversations.length === 0 ? (
                    <p className="mt-4 text-sm text-slate-400">
                        No assistant conversations yet. Ask your first question above.
                    </p>
                ) : (
                    <div className="mt-4 space-y-6">
                        {conversations.map((conv) => (
                            <div key={conv.id} className="rounded-md border border-blue-950 p-4">
                                <h3 className="text-sm font-semibold text-white">{conv.title}</h3>
                                <ul className="mt-3 space-y-3">
                                    {conv.messages.map((msg) => (
                                        <li
                                            key={msg.id}
                                            className={msg.role === 'user'
                                                ? 'rounded bg-blue-950 p-3 text-sm text-white'
                                                : 'rounded border border-blue-950 bg-[#0f172a] p-3 text-sm text-slate-100'}
                                        >
                                            <p className="text-xs font-semibold uppercase tracking-wide text-slate-400">
                                                {msg.role}
                                            </p>
                                            <p className="mt-1 whitespace-pre-line">{msg.content}</p>
                                            {msg.citations.length > 0 && (
                                                <div className="mt-2 border-t border-blue-950 pt-2">
                                                    <p className="text-xs font-medium text-slate-400">Citations:</p>
                                                    <ul className="mt-1 list-disc pl-4 text-xs text-slate-300">
                                                        {msg.citations.map((cit, idx) => (
                                                            <li key={`${cit.type}-${cit.id}-${idx}`}>
                                                                [{cit.type}] {cit.label}: {cit.value}
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        ))}
                    </div>
                )}
            </section>
        </AppLayout>
    );
}
