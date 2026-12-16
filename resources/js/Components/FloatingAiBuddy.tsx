import axios from 'axios';
import { useEffect, useRef, useState, type FormEvent } from 'react';

interface BuddyMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    citations?: Array<{ label?: string; source?: string }>;
}

const STORAGE_HIDDEN_KEY = 'ai_accountant_buddy_hidden_v1';

const QUICK_PROMPTS = [
    'Ringkas pengeluaran bulan ini',
    'Berapa net worth saya?',
    'Cek arus kas terbaru',
];

export default function FloatingAiBuddy() {
    const [hidden, setHidden] = useState<boolean>(() => {
        if (typeof window === 'undefined') {
            return false;
        }
        try {
            return window.localStorage.getItem(STORAGE_HIDDEN_KEY) === '1';
        } catch {
            return false;
        }
    });
    const [open, setOpen] = useState(false);
    const [question, setQuestion] = useState('');
    const [sending, setSending] = useState(false);
    const [errorText, setErrorText] = useState<string | null>(null);
    const [conversationId, setConversationId] = useState<number | null>(null);
    const [messages, setMessages] = useState<BuddyMessage[]>([
        {
            id: 'welcome',
            role: 'assistant',
            content: 'Halo! Tanyakan ringkasan pengeluaran, arus kas, atau kekayaan bersih Anda. Asisten ini hanya membaca data buku besar.',
        },
    ]);

    const scrollRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        if (open && scrollRef.current) {
            scrollRef.current.scrollTop = scrollRef.current.scrollHeight;
        }
    }, [messages, open]);

    useEffect(() => {
        if (!open) {
            return;
        }
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                setOpen(false);
            }
        };
        window.addEventListener('keydown', onKeyDown);
        return () => window.removeEventListener('keydown', onKeyDown);
    }, [open]);

    const toggleHidden = (nextHidden: boolean) => {
        setHidden(nextHidden);
        if (nextHidden) {
            setOpen(false);
        }
        try {
            window.localStorage.setItem(STORAGE_HIDDEN_KEY, nextHidden ? '1' : '0');
        } catch {
            // Ignore storage failure
        }
    };

    const sendQuestion = async (rawQuestion: string) => {
        const trimmed = rawQuestion.trim();
        if (!trimmed || sending) {
            return;
        }

        setErrorText(null);
        setSending(true);
        setQuestion('');

        setMessages((prev) => [
            ...prev,
            { id: `u-${Date.now()}`, role: 'user', content: trimmed },
        ]);

        try {
            let activeConversationId = conversationId;
            if (activeConversationId === null) {
                const convRes = await axios.post('/api/v1/ai/conversations', {
                    title: 'Obrolan Asisten AI',
                });
                activeConversationId = convRes.data?.data?.item?.id ?? null;
                if (typeof activeConversationId !== 'number') {
                    throw new Error('Conversation creation failed');
                }
                setConversationId(activeConversationId);
            }

            const msgRes = await axios.post(`/api/v1/ai/conversations/${activeConversationId}/messages`, {
                question: trimmed,
            });
            const reply = msgRes.data?.data?.message;
            setMessages((prev) => [
                ...prev,
                {
                    id: `a-${reply?.id ?? Date.now()}`,
                    role: 'assistant',
                    content: reply?.content ?? 'Maaf, belum ada jawaban dari asisten.',
                    citations: Array.isArray(reply?.citations) ? reply.citations : [],
                },
            ]);
        } catch (err: unknown) {
            const msg = axios.isAxiosError(err)
                ? (err.response?.data?.message as string | undefined) ?? 'Gagal menghubungi Asisten AI.'
                : 'Gagal menghubungi Asisten AI.';
            setErrorText(msg);
        } finally {
            setSending(false);
        }
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        void sendQuestion(question);
    };

    if (hidden) {
        return (
            <button
                type="button"
                onClick={() => toggleHidden(false)}
                className="fixed bottom-4 right-4 z-40 ui-btn-secondary shadow-md"
            >
                Asisten AI
            </button>
        );
    }

    return (
        <div className="fixed bottom-4 right-4 z-40 flex flex-col items-end gap-2">
            {open && (
                <section
                    aria-label="Obrolan Asisten AI"
                    className="ui-card w-[calc(100vw-2rem)] max-w-sm shadow-lg"
                >
                    <div className="flex items-center justify-between border-b border-stone-200 px-4 py-2.5 dark:border-zinc-800">
                        <div className="flex items-center gap-2.5">
                            <span className="h-2 w-2 rounded-full bg-teal-700 dark:bg-teal-400" aria-hidden="true" />
                            <div>
                                <p className="text-sm font-semibold text-stone-900 dark:text-zinc-50">Asisten AI</p>
                                <p className="text-xs ui-muted">Baca-saja · berbasis buku besar</p>
                            </div>
                        </div>
                        <div className="flex items-center gap-1">
                            <button
                                type="button"
                                onClick={() => toggleHidden(true)}
                                aria-label="Sembunyikan tombol Asisten AI"
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-xs font-medium text-stone-600 hover:bg-stone-100 hover:text-stone-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                            >
                                Lipat
                            </button>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                aria-label="Tutup panel Asisten AI"
                                className="inline-flex min-h-11 min-w-11 items-center justify-center rounded-lg text-lg text-stone-600 hover:bg-stone-100 hover:text-stone-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-50"
                            >
                                ×
                            </button>
                        </div>
                    </div>

                    <div
                        ref={scrollRef}
                        className="max-h-72 space-y-2.5 overflow-y-auto px-4 py-3 text-xs"
                    >
                        {messages.map((m) => (
                            <div
                                key={m.id}
                                className={
                                    m.role === 'user'
                                        ? 'ml-8 rounded-lg bg-teal-800 px-3 py-2 font-medium text-white dark:bg-teal-400 dark:text-teal-950'
                                        : 'mr-6 ui-card-subtle px-3 py-2'
                                }
                            >
                                <p className="whitespace-pre-wrap leading-relaxed">{m.content}</p>
                                {m.citations && m.citations.length > 0 && (
                                    <p className="mt-1.5 text-[11px] ui-muted">
                                        Sumber: {m.citations.map((c) => c.label ?? c.source).filter(Boolean).join(', ')}
                                    </p>
                                )}
                            </div>
                        ))}
                        {sending && (
                            <div className="mr-6 ui-card-subtle px-3 py-2 ui-muted">
                                Memeriksa data buku besar...
                            </div>
                        )}
                        {errorText && (
                            <div role="alert" className="ui-alert-error text-xs">
                                {errorText}
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-1.5 border-t border-stone-200 px-4 pt-2.5 dark:border-zinc-800">
                        {QUICK_PROMPTS.map((prompt) => (
                            <button
                                key={prompt}
                                type="button"
                                disabled={sending}
                                onClick={() => void sendQuestion(prompt)}
                                className="min-h-11 rounded-lg border border-stone-300 bg-stone-50 px-2.5 py-1 text-xs text-stone-700 hover:border-teal-800 hover:text-stone-900 disabled:opacity-50 dark:border-zinc-600 dark:bg-zinc-950 dark:text-zinc-300 dark:hover:border-teal-400 dark:hover:text-zinc-50"
                            >
                                {prompt}
                            </button>
                        ))}
                    </div>

                    <form onSubmit={handleSubmit} className="flex items-center gap-2 p-3">
                        <label htmlFor="floating-ai-input" className="sr-only">
                            Pertanyaan untuk Asisten AI
                        </label>
                        <input
                            id="floating-ai-input"
                            type="text"
                            value={question}
                            onChange={(e) => setQuestion(e.target.value)}
                            placeholder="Tanya soal keuangan Anda..."
                            disabled={sending}
                            className="ui-input flex-1 text-xs"
                        />
                        <button
                            type="submit"
                            disabled={sending || !question.trim()}
                            className="ui-btn-primary shrink-0 px-3.5 text-xs"
                        >
                            Kirim
                        </button>
                    </form>
                </section>
            )}

            <button
                type="button"
                aria-expanded={open}
                aria-label={open ? 'Tutup Asisten AI' : 'Buka Asisten AI'}
                onClick={() => setOpen((prev) => !prev)}
                className="ui-btn-primary shadow-lg"
            >
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" className="h-4 w-4 shrink-0" aria-hidden="true">
                    <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z" />
                </svg>
                <span>Asisten AI</span>
            </button>
        </div>
    );
}
