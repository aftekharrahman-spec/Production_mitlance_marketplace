import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { readCsrfHeaders } from '@/lib/csrf';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { type SupportChatMessageItem, type SupportChatSummary } from '@/types/support';
import { Link, usePage } from '@inertiajs/react';
import { Headphones, LifeBuoy, MessageCircle, Send, Ticket, X } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

export function LiveChatWidget() {
    const { auth, impersonating, featureFlags } = usePage<SharedData>().props;
    const user = auth?.user;
    const [open, setOpen] = useState(false);
    const [loading, setLoading] = useState(false);
    const [sending, setSending] = useState(false);
    const [chat, setChat] = useState<SupportChatSummary | null>(null);
    const [messages, setMessages] = useState<SupportChatMessageItem[]>([]);
    const [subject, setSubject] = useState('');
    const [body, setBody] = useState('');
    const latestIdRef = useRef(0);
    const bottomRef = useRef<HTMLDivElement>(null);

    const enabled = Boolean(user && !user.is_staff && !impersonating?.active && featureFlags?.live_chat_enabled !== false);

    const loadWidgetState = useCallback(async () => {
        if (!enabled) return;
        setLoading(true);
        try {
            const res = await fetch(route('member.chat.widget'), { headers: { Accept: 'application/json' } });
            if (!res.ok) return;
            const data = await res.json();
            setChat(data.chat ?? null);
            const list = Array.isArray(data.messages) ? (data.messages as SupportChatMessageItem[]) : [];
            setMessages(list);
            latestIdRef.current = list.at(-1)?.id ?? 0;
        } finally {
            setLoading(false);
        }
    }, [enabled]);

    useEffect(() => {
        const handler = () => setOpen(true);
        window.addEventListener('hirely:open-support-chat', handler);
        return () => window.removeEventListener('hirely:open-support-chat', handler);
    }, []);

    useEffect(() => {
        if (open && enabled) {
            void loadWidgetState();
        }
    }, [open, enabled, loadWidgetState]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length, open]);

    useEffect(() => {
        if (!open || !enabled || !chat || chat.status === 'closed') return;
        const timer = window.setInterval(async () => {
            try {
                const res = await fetch(`${route('member.chat.poll', chat.id)}?after_id=${latestIdRef.current}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.chat) setChat(data.chat);
                const incoming = Array.isArray(data.messages) ? (data.messages as SupportChatMessageItem[]) : [];
                if (incoming.length > 0) {
                    setMessages((prev) => {
                        const seen = new Set(prev.map((m) => m.id));
                        const merged = [...prev, ...incoming.filter((m) => !seen.has(m.id))];
                        latestIdRef.current = merged.at(-1)?.id ?? latestIdRef.current;
                        return merged;
                    });
                }
            } catch {
                // ignore transient polling failure
            }
        }, 3500);
        return () => window.clearInterval(timer);
    }, [open, enabled, chat]);

    if (!enabled) {
        return null;
    }

    const handleSend = async (e: React.FormEvent) => {
        e.preventDefault();
        if (sending || !body.trim()) return;
        setSending(true);
        try {
            const url = chat && chat.status !== 'closed' ? route('member.chat.messages.store', chat.id) : route('member.chat.start');
            const payload =
                chat && chat.status !== 'closed'
                    ? { body: body.trim() }
                    : {
                          subject: subject.trim() || 'Live Support Inquiry',
                          page_context: window.location.pathname,
                          body: body.trim(),
                      };

            const res = await fetch(url, {
                method: 'POST',
                headers: {
                    ...readCsrfHeaders(),
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify(payload),
            });

            if (!res.ok) {
                toast.error('Could not send message. Please try again.');
                return;
            }

            const data = await res.json();
            if (data.chat) setChat(data.chat);
            if (data.message) {
                const created = data.message as SupportChatMessageItem;
                setMessages((prev) => {
                    if (prev.some((m) => m.id === created.id)) return prev;
                    const next = [...prev, created];
                    latestIdRef.current = Math.max(latestIdRef.current, created.id);
                    return next;
                });
            }
            setBody('');
            setSubject('');
        } finally {
            setSending(false);
        }
    };

    const handleCloseSession = async () => {
        if (!chat || chat.status === 'closed') return;
        const res = await fetch(route('member.chat.close', chat.id), {
            method: 'POST',
            headers: {
                ...readCsrfHeaders(),
                Accept: 'application/json',
            },
        });
        if (res.ok) {
            setChat({ ...chat, status: 'closed', status_label: 'Closed' });
            toast.success('Live chat ended.');
        }
    };

    return (
        <div className="fixed end-3 bottom-20 z-50 sm:end-5 md:bottom-5">
            <AnimatePresence>
                {open && (
                    <motion.div
                        initial={{ opacity: 0, y: 16, scale: 0.96 }}
                        animate={{ opacity: 1, y: 0, scale: 1 }}
                        exit={{ opacity: 0, y: 12, scale: 0.96 }}
                        transition={{ duration: 0.2 }}
                        className="border-border/80 bg-card mb-3 flex h-[min(430px,calc(100svh-8.5rem))] w-[min(350px,calc(100vw-1.5rem))] flex-col overflow-hidden rounded-2xl border shadow-2xl sm:w-[370px]"
                    >
                        <div className="bg-brand-600 flex items-center justify-between px-4 py-3 text-white">
                            <div className="flex items-center gap-2.5">
                                <Headphones className="size-4.5" />
                                <div>
                                    <p className="text-sm leading-tight font-semibold">Mitlance Live Support</p>
                                    <p className="text-[11px] text-white/80">
                                        {chat
                                            ? chat.assigned_agent
                                                ? `Connected · ${chat.assigned_agent.name}`
                                                : chat.status_label
                                            : 'Fast help from our team'}
                                    </p>
                                </div>
                            </div>
                            <button
                                type="button"
                                onClick={() => setOpen(false)}
                                className="rounded-lg p-1 text-white/80 hover:bg-white/15 hover:text-white"
                                aria-label="Close live support widget"
                            >
                                <X className="size-4" />
                            </button>
                        </div>

                        <div className="bg-muted/40 border-border/60 flex items-center justify-between border-b px-3 py-1.5 text-[11px]">
                            <div className="flex items-center gap-3">
                                <Link href={route('help.index')} className="text-brand-600 inline-flex items-center gap-1 hover:underline">
                                    <LifeBuoy className="size-3" /> Help Center
                                </Link>
                                <Link href={route('tickets.index')} className="text-brand-600 inline-flex items-center gap-1 hover:underline">
                                    <Ticket className="size-3" /> Open Ticket
                                </Link>
                            </div>
                            {chat && chat.status !== 'closed' && (
                                <button type="button" onClick={handleCloseSession} className="text-muted-foreground hover:text-foreground">
                                    End Chat
                                </button>
                            )}
                        </div>

                        <div className="flex-1 space-y-2.5 overflow-y-auto p-3 text-xs">
                            {loading ? (
                                <p className="text-muted-foreground py-8 text-center">Loading conversation...</p>
                            ) : messages.length === 0 ? (
                                <div className="text-muted-foreground space-y-2 py-8 text-center">
                                    <Badge variant="outline" className="mx-auto">
                                        Support Live Chat
                                    </Badge>
                                    <p>Need immediate assistance with an order, payout, or KYC? Send a message below to connect with an agent.</p>
                                </div>
                            ) : (
                                messages.map((m) => (
                                    <div
                                        key={m.id}
                                        className={cn(
                                            'flex flex-col',
                                            m.sender_role === 'system' ? 'items-center' : m.is_mine ? 'items-end' : 'items-start',
                                        )}
                                    >
                                        {m.sender_role === 'system' ? (
                                            <span className="bg-muted text-muted-foreground rounded-full px-2.5 py-0.5 text-[10px]">{m.body}</span>
                                        ) : (
                                            <div
                                                className={cn(
                                                    'max-w-[85%] rounded-2xl px-3 py-2',
                                                    m.is_mine ? 'bg-brand-600 text-white' : 'bg-muted text-foreground',
                                                )}
                                            >
                                                {!m.is_mine && (
                                                    <p className="mb-0.5 text-[10px] font-semibold opacity-75">{m.sender_name} · Support</p>
                                                )}
                                                <p className="leading-relaxed whitespace-pre-wrap">{m.body}</p>
                                            </div>
                                        )}
                                    </div>
                                ))
                            )}
                            <div ref={bottomRef} />
                        </div>

                        <form onSubmit={handleSend} className="border-border/70 bg-background space-y-2 border-t p-2.5">
                            {(!chat || chat.status === 'closed') && (
                                <Input
                                    value={subject}
                                    onChange={(e) => setSubject(e.target.value)}
                                    placeholder="Topic (optional, e.g. Order payout question)"
                                    className="h-8 text-xs"
                                />
                            )}
                            <div className="flex items-center gap-1.5">
                                <Input
                                    value={body}
                                    onChange={(e) => setBody(e.target.value)}
                                    placeholder={chat?.status === 'closed' ? 'Send to start a new chat...' : 'Message support...'}
                                    className="h-9 text-xs"
                                />
                                <Button
                                    type="submit"
                                    size="icon"
                                    disabled={sending || !body.trim()}
                                    className="bg-brand-600 hover:bg-brand-700 size-9 shrink-0 text-white"
                                >
                                    <Send className="size-3.5" />
                                </Button>
                            </div>
                        </form>
                    </motion.div>
                )}
            </AnimatePresence>

            <Button
                type="button"
                onClick={() => setOpen((v) => !v)}
                className="bg-brand-600 hover:bg-brand-700 shadow-glow h-11 gap-2 rounded-full px-4 text-xs font-semibold text-white"
            >
                <MessageCircle className="size-4" />
                {open ? 'Hide Support' : 'Live Support'}
            </Button>
        </div>
    );
}
