import axios from 'axios';
import { useEffect, useRef, useState, type FormEvent, type PointerEvent as ReactPointerEvent } from 'react';

interface BuddyMessage {
    id: string;
    role: 'user' | 'assistant';
    content: string;
    citations?: Array<{ label?: string; source?: string }>;
}

const STORAGE_POS_KEY = 'ai_accountant_buddy_pos_v1';
const STORAGE_HIDDEN_KEY = 'ai_accountant_buddy_hidden_v1';
const BUDDY_SIZE = 72;
const VIEWPORT_MARGIN = 12;

const QUICK_PROMPTS = [
    'Ringkas pengeluaran bulan ini',
    'Berapa net worth saya?',
    'Cek cash flow terbaru',
];

function clampPosition(x: number, y: number): { x: number; y: number } {
    if (typeof window === 'undefined') {
        return { x, y };
    }
    const maxX = Math.max(VIEWPORT_MARGIN, window.innerWidth - BUDDY_SIZE - VIEWPORT_MARGIN);
    const maxY = Math.max(VIEWPORT_MARGIN, window.innerHeight - BUDDY_SIZE - VIEWPORT_MARGIN);
    return {
        x: Math.min(Math.max(VIEWPORT_MARGIN, x), maxX),
        y: Math.min(Math.max(VIEWPORT_MARGIN, y), maxY),
    };
}

function getInitialPosition(): { x: number; y: number } {
    if (typeof window === 'undefined') {
        return { x: 24, y: 24 };
    }
    try {
        const raw = window.localStorage.getItem(STORAGE_POS_KEY);
        if (raw) {
            const parsed = JSON.parse(raw) as { x?: number; y?: number };
            if (typeof parsed.x === 'number' && typeof parsed.y === 'number') {
                return clampPosition(parsed.x, parsed.y);
            }
        }
    } catch {
        // Ignore invalid localStorage state
    }
    return clampPosition(window.innerWidth - BUDDY_SIZE - 24, window.innerHeight - BUDDY_SIZE - 24);
}

export default function FloatingAiBuddy() {
    const [pos, setPos] = useState<{ x: number; y: number }>(getInitialPosition);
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
    const [dragging, setDragging] = useState(false);
    const [question, setQuestion] = useState('');
    const [sending, setSending] = useState(false);
    const [errorText, setErrorText] = useState<string | null>(null);
    const [conversationId, setConversationId] = useState<number | null>(null);
    const [messages, setMessages] = useState<BuddyMessage[]>([
        {
            id: 'welcome',
            role: 'assistant',
            content: 'Halo! Aku AI Buddy kamu. Geser aku ke mana saja, atau tanya soal cash flow, pengeluaran, dan net worth kamu.',
        },
    ]);

    const dragRef = useRef<{
        active: boolean;
        startX: number;
        startY: number;
        originX: number;
        originY: number;
        moved: boolean;
    }>({ active: false, startX: 0, startY: 0, originX: 0, originY: 0, moved: false });

    const scrollRef = useRef<HTMLDivElement | null>(null);

    useEffect(() => {
        const handleResize = () => {
            setPos((prev) => clampPosition(prev.x, prev.y));
        };
        window.addEventListener('resize', handleResize);
        return () => window.removeEventListener('resize', handleResize);
    }, []);

    useEffect(() => {
        if (open && scrollRef.current) {
            scrollRef.current.scrollTop = scrollRef.current.scrollHeight;
        }
    }, [messages, open]);

    const handlePointerDown = (e: ReactPointerEvent<HTMLButtonElement>) => {
        e.currentTarget.setPointerCapture(e.pointerId);
        dragRef.current = {
            active: true,
            startX: e.clientX,
            startY: e.clientY,
            originX: pos.x,
            originY: pos.y,
            moved: false,
        };
        setDragging(true);
    };

    const handlePointerMove = (e: ReactPointerEvent<HTMLButtonElement>) => {
        if (!dragRef.current.active) {
            return;
        }
        const dx = e.clientX - dragRef.current.startX;
        const dy = e.clientY - dragRef.current.startY;
        if (Math.hypot(dx, dy) > 5) {
            dragRef.current.moved = true;
        }
        setPos(clampPosition(dragRef.current.originX + dx, dragRef.current.originY + dy));
    };

    const handlePointerUp = (e: ReactPointerEvent<HTMLButtonElement>) => {
        if (!dragRef.current.active) {
            return;
        }
        if (e.currentTarget.hasPointerCapture(e.pointerId)) {
            e.currentTarget.releasePointerCapture(e.pointerId);
        }
        const wasMoved = dragRef.current.moved;
        dragRef.current.active = false;
        setDragging(false);

        if (wasMoved) {
            try {
                window.localStorage.setItem(STORAGE_POS_KEY, JSON.stringify(pos));
            } catch {
                // Ignore storage failure
            }
            return;
        }

        setOpen((prev) => !prev);
    };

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

        const userMsg: BuddyMessage = {
            id: `u-${Date.now()}`,
            role: 'user',
            content: trimmed,
        };
        setMessages((prev) => [...prev, userMsg]);

        try {
            let activeConversationId = conversationId;
            if (activeConversationId === null) {
                const convRes = await axios.post('/api/v1/ai/conversations', {
                    title: 'Buddy Chat',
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
                    content: reply?.content ?? 'Maaf, belum ada jawaban dari assistant.',
                    citations: Array.isArray(reply?.citations) ? reply.citations : [],
                },
            ]);
        } catch (err: unknown) {
            const msg = axios.isAxiosError(err)
                ? (err.response?.data?.message as string | undefined) ?? 'Gagal menghubungi AI Assistant.'
                : 'Gagal menghubungi AI Assistant.';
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
                className="fixed bottom-4 right-4 z-40 inline-flex items-center gap-2 rounded-full border border-sky-400/50 bg-[#0f172a] px-3.5 py-2 text-xs font-semibold text-sky-300 shadow-lg hover:bg-blue-950 hover:text-white"
            >
                <span className="h-2 w-2 rounded-full bg-sky-400" />
                AI Buddy
            </button>
        );
    }

    const panelOnLeft = typeof window !== 'undefined' ? pos.x > window.innerWidth / 2 : true;
    const panelAbove = typeof window !== 'undefined' ? pos.y > window.innerHeight / 2 : true;

    return (
        <div
            className="fixed z-40 select-none"
            style={{ left: `${pos.x}px`, top: `${pos.y}px` }}
        >
            {open && (
                <section
                    aria-label="AI Buddy chat"
                    className={`absolute w-80 sm:w-96 rounded-2xl border border-blue-900 bg-[#0f172a] text-white shadow-2xl ${
                        panelAbove ? 'bottom-20' : 'top-20'
                    } ${panelOnLeft ? 'right-0' : 'left-0'}`}
                >
                    <div className="flex items-center justify-between border-b border-blue-950 px-4 py-3">
                        <div className="flex items-center gap-2">
                            <span className="h-2.5 w-2.5 rounded-full bg-sky-400" />
                            <div>
                                <p className="text-xs font-semibold text-white">FinBot AI Buddy</p>
                                <p className="text-[11px] text-slate-400">Read-only ledger assistant</p>
                            </div>
                        </div>
                        <button
                            type="button"
                            onClick={() => setOpen(false)}
                            className="rounded-md px-2 py-1 text-xs text-slate-400 hover:bg-blue-950 hover:text-white"
                        >
                            Close
                        </button>
                    </div>

                    <div
                        ref={scrollRef}
                        className="max-h-72 space-y-2.5 overflow-y-auto px-4 py-3 text-xs"
                    >
                        {messages.map((m) => (
                            <div
                                key={m.id}
                                className={`rounded-xl px-3 py-2 ${
                                    m.role === 'user'
                                        ? 'ml-8 bg-sky-400 text-slate-950 font-medium'
                                        : 'mr-6 border border-blue-900 bg-[#090d16] text-slate-100'
                                }`}
                            >
                                <p className="whitespace-pre-wrap leading-relaxed">{m.content}</p>
                                {m.citations && m.citations.length > 0 && (
                                    <p className="mt-1 text-[10px] text-sky-300">
                                        Sumber: {m.citations.map((c) => c.label ?? c.source).filter(Boolean).join(', ')}
                                    </p>
                                )}
                            </div>
                        ))}
                        {sending && (
                            <div className="mr-6 rounded-xl border border-blue-900 bg-[#090d16] px-3 py-2 text-sky-300">
                                Lagi mikir & cek data ledger...
                            </div>
                        )}
                        {errorText && (
                            <div className="rounded-lg border border-rose-500/40 bg-rose-950/60 px-3 py-2 text-rose-200">
                                {errorText}
                            </div>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-1.5 border-t border-blue-950 px-4 pt-2.5">
                        {QUICK_PROMPTS.map((prompt) => (
                            <button
                                key={prompt}
                                type="button"
                                disabled={sending}
                                onClick={() => void sendQuestion(prompt)}
                                className="rounded-full border border-blue-900 bg-[#090d16] px-2.5 py-1 text-[11px] text-sky-300 hover:border-sky-400 hover:text-white disabled:opacity-50"
                            >
                                {prompt}
                            </button>
                        ))}
                    </div>

                    <form onSubmit={handleSubmit} className="flex items-center gap-2 p-3">
                        <input
                            type="text"
                            value={question}
                            onChange={(e) => setQuestion(e.target.value)}
                            placeholder="Tanya AI soal keuanganmu..."
                            disabled={sending}
                            className="flex-1 rounded-xl border border-blue-900 bg-[#090d16] px-3 py-2 text-xs text-white placeholder-slate-500 focus:border-sky-400 focus:outline-none"
                        />
                        <button
                            type="submit"
                            disabled={sending || !question.trim()}
                            className="rounded-xl bg-sky-400 px-3 py-2 text-xs font-semibold text-slate-950 hover:bg-sky-300 disabled:opacity-50"
                        >
                            Kirim
                        </button>
                    </form>
                </section>
            )}

            <div className="relative">
                <button
                    type="button"
                    aria-label="Hide AI Buddy"
                    onClick={() => toggleHidden(true)}
                    className="absolute -right-1 -top-1 z-10 flex h-5 w-5 items-center justify-center rounded-full border border-blue-900 bg-[#090d16] text-[10px] font-bold text-slate-300 shadow hover:border-sky-400 hover:text-white"
                >
                    ×
                </button>

                <button
                    type="button"
                    aria-label="Toggle AI Buddy (drag to move)"
                    onPointerDown={handlePointerDown}
                    onPointerMove={handlePointerMove}
                    onPointerUp={handlePointerUp}
                    className={`group relative flex h-[72px] w-[72px] items-center justify-center rounded-full border border-sky-400/50 bg-[#0f172a] shadow-xl transition-transform ${
                        dragging ? 'cursor-grabbing scale-105 border-sky-400' : 'cursor-grab hover:scale-105 hover:border-sky-400'
                    }`}
                >
                    <span className="pointer-events-none absolute inset-1 rounded-full bg-sky-400/10 blur-sm" />
                    <svg viewBox="0 0 64 64" className="relative h-14 w-14" aria-hidden="true">
                        {/* Dual cyber-owl antennas */}
                        <path d="M22 14 L17 6 M42 14 L47 6" stroke="#38bdf8" strokeWidth="2.5" strokeLinecap="round" />
                        <circle cx="17" cy="6" r="2.5" fill="#7dd3fc" />
                        <circle cx="47" cy="6" r="2.5" fill="#7dd3fc" />

                        {/* Sleek dark-blue & silver chassis */}
                        <rect x="13" y="14" width="38" height="36" rx="16" fill="#090d16" stroke="#38bdf8" strokeWidth="2" />
                        {/* Side thruster ears */}
                        <rect x="8" y="26" width="5" height="12" rx="2.5" fill="#1e3a8a" stroke="#38bdf8" strokeWidth="1.5" />
                        <rect x="51" y="26" width="5" height="12" rx="2.5" fill="#1e3a8a" stroke="#38bdf8" strokeWidth="1.5" />

                        {/* Glowing visor */}
                        <rect x="18" y="22" width="28" height="15" rx="7.5" fill="#0f172a" stroke="#1d4ed8" strokeWidth="1.5" />
                        {/* Expressive glowing sky-blue eyes */}
                        <ellipse cx="26" cy="29.5" rx="3" ry={open ? 3.8 : 3.2} fill="#38bdf8" />
                        <ellipse cx="38" cy="29.5" rx="3" ry={open ? 3.8 : 3.2} fill="#38bdf8" />
                        <circle cx="27" cy="28.3" r="1" fill="#ffffff" />
                        <circle cx="39" cy="28.3" r="1" fill="#ffffff" />

                        {/* Smile / AI core bar */}
                        <path d="M27 42 Q32 45 37 42" fill="none" stroke="#7dd3fc" strokeWidth="2" strokeLinecap="round" />

                        {/* Hover feet */}
                        <ellipse cx="24" cy="54" rx="5" ry="2.5" fill="#1e3a8a" stroke="#38bdf8" strokeWidth="1.2" />
                        <ellipse cx="40" cy="54" rx="5" ry="2.5" fill="#1e3a8a" stroke="#38bdf8" strokeWidth="1.2" />
                    </svg>
                </button>
            </div>
        </div>
    );
}
