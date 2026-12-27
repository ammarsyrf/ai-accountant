import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import AppLayout from '@/Layouts/AppLayout';
import { t } from '@/lib/i18n';
import { useHideAmounts } from '@/lib/privacy';
import type { AiConversationDto } from '@/types/assistant';
import type { SharedInertiaProps } from '@/types/identity';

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
    const activeLocale = usePage<SharedInertiaProps>().props?.auth?.user?.locale ?? 'id';
    const [hideAmounts] = useHideAmounts();
    const [searchQuery, setSearchQuery] = useState('');
    const activeConversation = conversations[0] ?? null;

    const askForm = useForm({
        conversation_id: activeConversation ? activeConversation.id : '',
        question: '',
    });

    const filteredConversations = conversations.filter((conv) => {
        const needle = searchQuery.trim().toLowerCase();
        if (needle === '') return true;
        return conv.title.toLowerCase().includes(needle)
            || conv.messages.some((m) => m.content.toLowerCase().includes(needle));
    });

    const startNewConversation = () => {
        askForm.setData('conversation_id', '');
    };

    const deleteConversation = (id: number) => {
        router.delete(`/assistant/conversations/${id}`, { preserveScroll: true });
    };

    const submitQuestion = (e: React.FormEvent) => {
        e.preventDefault();
        askForm.post('/assistant/ask', {
            preserveScroll: true,
            onSuccess: () => askForm.reset('question'),
        });
    };

    return (
        <AppLayout title={t('assistant.title', activeLocale)} subtitle={t('assistant.subtitle', activeLocale)}>
            <Head title={t('assistant.title', activeLocale)} />

            <h1 className="sr-only">{t('assistant.sr_heading', activeLocale)}</h1>

            <section aria-labelledby="ask-heading" className="ui-card p-4 sm:p-6">
                <h2 id="ask-heading" className="text-base font-semibold">
                    {t('assistant.ask_heading', activeLocale)}
                </h2>

                <form onSubmit={submitQuestion} className="mt-4 flex flex-col gap-3 sm:flex-row">
                    <label htmlFor="assistant-question" className="sr-only">
                        {t('assistant.question_label', activeLocale)}
                    </label>
                    <input
                        id="assistant-question"
                        type={hideAmounts ? 'password' : 'text'}
                        placeholder="Contoh: beli kopi 8k"
                        value={askForm.data.question}
                        onChange={(e) => askForm.setData('question', e.target.value)}
                        required
                        className="ui-input flex-1"
                    />
                    <button type="submit" disabled={askForm.processing} className="ui-btn-primary shrink-0">
                        {askForm.processing ? 'Memproses...' : 'Tanya asisten'}
                    </button>
                </form>

                <div className="mt-3 flex flex-wrap gap-2" aria-label="Contoh pertanyaan cepat">
                    <button
                        type="button"
                        onClick={() => askForm.setData('question', 'Evaluasi keuangan bulan ini: bandingkan pengeluaran vs bulan lalu, cek budget di atas 80%, tagihan jatuh tempo/telat, anomali, dan beri 2 saran hemat singkat.')}
                        className="rounded-full border border-teal-600/40 bg-teal-50 px-3 py-1 text-xs font-semibold text-teal-900 transition-colors hover:bg-teal-100 dark:border-teal-400/40 dark:bg-teal-500/15 dark:text-teal-100"
                    >
                        ✨ Evaluasi bulan ini
                    </button>
                    {[
                        'beli kopi 15k pakai cash',
                        'beli bakso 25k kemarin',
                        'terima gaji 5jt',
                        'top up gopay 100k dari bca',
                        'batal',
                    ].map((prompt) => (
                        <button
                            key={prompt}
                            type="button"
                            onClick={() => askForm.setData('question', prompt)}
                            className="rounded-full border border-stone-200/90 bg-stone-50 px-3 py-1 text-xs font-medium text-stone-700 transition-colors hover:border-teal-600/40 hover:bg-teal-50 hover:text-teal-900 dark:border-white/10 dark:bg-white/[0.04] dark:text-stone-200 dark:hover:border-teal-400/40 dark:hover:bg-teal-500/15"
                        >
                            {prompt}
                        </button>
                    ))}
                </div>
            </section>

            <section aria-labelledby="history-heading" className="ui-card mt-4 p-4 sm:mt-6 sm:p-6">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 id="history-heading" className="text-base font-semibold">
                            Riwayat percakapan ({filteredConversations.length})
                        </h2>
                        {hideAmounts && (
                            <p className="mt-0.5 text-xs ui-muted">Mode samarkan nominal aktif</p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <input
                            type="search"
                            value={searchQuery}
                            onChange={(e) => setSearchQuery(e.target.value)}
                            placeholder="Cari percakapan..."
                            aria-label="Cari percakapan"
                            className="ui-input min-h-11 w-full py-1 text-xs sm:min-h-9 sm:w-48"
                        />
                        <button
                            type="button"
                            onClick={startNewConversation}
                            className="ui-btn-secondary min-h-9 px-3 py-1 text-xs"
                        >
                            + Percakapan baru
                        </button>
                    </div>
                </div>

                {filteredConversations.length === 0 ? (
                    <p className="mt-4 text-sm ui-muted">
                        Belum ada percakapan. Ajukan pertanyaan pertama Anda di atas.
                    </p>
                ) : (
                    <div className="mt-4 space-y-6">
                        {filteredConversations.map((conv) => (
                            <div key={conv.id} className="ui-card-subtle p-4 sm:p-5">
                                <div className="flex items-center justify-between gap-2">
                                    <h3 className="text-sm font-semibold">{hideAmounts ? 'Percakapan disamarkan' : conv.title}</h3>
                                    <button
                                        type="button"
                                        onClick={() => deleteConversation(conv.id)}
                                        className="text-xs font-medium text-red-700 hover:underline dark:text-red-300"
                                    >
                                        Hapus
                                    </button>
                                </div>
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
                                            {hideAmounts ? (
                                                <p className="mt-1">Isi percakapan disamarkan</p>
                                            ) : msg.role === 'user' ? (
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
                                                                {hideAmounts ? 'Sumber disamarkan' : `${cit.label}: ${cit.value}`}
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
