import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/Layouts/AppLayout';
import type { AiConversationDto } from '@/types/assistant';

export interface AssistantPageProps {
    conversations: AiConversationDto[];
}

function renderFormattedLine(line: string) {
    const parts = line.split(/(\*\*[^*]+\*\*)/g);
    return parts.map((part, idx) =>
        part.startsWith('**') && part.endsWith('**') ? (
            <strong key={idx} className="font-semibold text-stone-950 dark:text-white">
                {part.slice(2, -2)}
            </strong>
        ) : (
            <span key={idx}>{part}</span>
        ),
    );
}

function renderMessageContent(content: string) {
    const lines = content.split('\n');
    return (
        <div className="mt-1.5 space-y-1.5 leading-relaxed">
            {lines.map((line, i) => {
                const trimmed = line.trim();
                if (trimmed === '') return <div key={i} className="h-1" />;
                if (trimmed.startsWith('* ') || trimmed.startsWith('- ')) {
                    return (
                        <div key={i} className="flex gap-2 pl-1">
                            <span aria-hidden="true" className="mt-2 h-1.5 w-1.5 shrink-0 rounded-full bg-teal-500/80" />
                            <span>{renderFormattedLine(trimmed.slice(2))}</span>
                        </div>
                    );
                }
                return <p key={i}>{renderFormattedLine(trimmed)}</p>;
            })}
        </div>
    );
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
            <Head title="Asisten Keuangan AI" />

            <h1 className="text-2xl font-semibold tracking-tight">
                Asisten keuangan AI (baca-saja)
            </h1>
            <p className="mt-2 text-sm leading-6 ui-muted">
                Ajukan pertanyaan seputar pemasukan, pengeluaran, arus kas, kekayaan bersih, anggaran, dan target. Jawaban didasarkan pada data buku besar beserta sumber rujukan.
            </p>

            <section aria-labelledby="ask-heading" className="ui-card mt-6 p-6">
                <h2 id="ask-heading" className="text-base font-semibold">
                    Ajukan pertanyaan keuangan
                </h2>

                <form onSubmit={submitQuestion} className="mt-4 flex flex-col gap-3 sm:flex-row">
                    <label htmlFor="assistant-question" className="sr-only">
                        Pertanyaan keuangan
                    </label>
                    <input
                        id="assistant-question"
                        type="text"
                        placeholder="Berapa pengeluaran saya bulan ini dan kategori terbesar saya?"
                        value={askForm.data.question}
                        onChange={(e) => askForm.setData('question', e.target.value)}
                        required
                        className="ui-input flex-1"
                    />
                    <button type="submit" disabled={askForm.processing} className="ui-btn-primary shrink-0">
                        {askForm.processing ? 'Memproses...' : 'Tanya asisten'}
                    </button>
                </form>
            </section>

            <section aria-labelledby="history-heading" className="ui-card mt-6 p-6">
                <h2 id="history-heading" className="text-base font-semibold">
                    Riwayat percakapan ({conversations.length})
                </h2>

                {conversations.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Belum ada percakapan. Ajukan pertanyaan pertama Anda di atas.
                    </p>
                ) : (
                    <div className="mt-4 space-y-6">
                        {conversations.map((conv) => (
                            <div key={conv.id} className="ui-card-subtle p-4 sm:p-5">
                                <h3 className="text-sm font-semibold">{conv.title}</h3>
                                <ul className="mt-4 space-y-4">
                                    {conv.messages.map((msg) => (
                                        <li
                                            key={msg.id}
                                            className={
                                                msg.role === 'user'
                                                    ? 'ml-auto max-w-xl rounded-2xl rounded-br-sm border border-teal-700/20 bg-teal-700 px-4 py-3 text-sm text-white shadow-xs dark:border-teal-400/25 dark:bg-teal-500/20 dark:text-teal-50'
                                                    : 'max-w-3xl rounded-2xl rounded-bl-sm border border-stone-200/80 bg-white px-4 py-3.5 text-sm dark:border-white/[0.07] dark:bg-[#131922]'
                                            }
                                        >
                                            <p className="text-[11px] font-semibold uppercase tracking-wider opacity-75">
                                                {msg.role === 'user' ? 'Anda' : 'Asisten AI'}
                                            </p>
                                            {msg.role === 'user' ? (
                                                <p className="mt-1 whitespace-pre-line">{msg.content}</p>
                                            ) : (
                                                renderMessageContent(msg.content)
                                            )}
                                            {msg.citations.length > 0 && (
                                                <div className="mt-3 border-t border-stone-200/80 pt-2.5 dark:border-white/[0.07]">
                                                    <p className="text-[11px] font-medium ui-muted">Sumber data:</p>
                                                    <ul className="mt-1 list-disc space-y-0.5 pl-4 text-xs ui-muted">
                                                        {msg.citations.map((cit, idx) => (
                                                            <li key={`${cit.type}-${cit.id}-${idx}`}>
                                                                {cit.label}: {cit.value}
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
