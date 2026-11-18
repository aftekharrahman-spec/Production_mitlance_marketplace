import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { readCsrfHeaders } from '@/lib/csrf';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { type CannedReplyItem, type SupportChatMessageItem, type SupportChatSummary } from '@/types/support';
import { Head, Link, router } from '@inertiajs/react';
import { ExternalLink, Inbox, Send, Sparkles, Ticket, UserCheck, XCircle } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

interface Props {
    chats: SupportChatSummary[];
    activeChat: SupportChatSummary | null;
    messages: SupportChatMessageItem[];
    cannedReplies: CannedReplyItem[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Support Desk', href: '/support' },
    { title: 'Live Chat', href: '/support/chat' },
];

export default function SupportChatDesk({ chats, activeChat, messages: initialMessages, cannedReplies }: Props) {
    const [chatState, setChatState] = useState<SupportChatSummary | null>(activeChat);
    const [mobileShowQueue, setMobileShowQueue] = useState<boolean>(!activeChat);
    const [messages, setMessages] = useState<SupportChatMessageItem[]>(initialMessages);
    const [body, setBody] = useState('');
    const [sending, setSending] = useState(false);
    const latestIdRef = useRef<number>(initialMessages.at(-1)?.id ?? 0);
    const bottomRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        setChatState(activeChat);
        setMobileShowQueue(!activeChat);
        setMessages(initialMessages);
        latestIdRef.current = initialMessages.at(-1)?.id ?? 0;
    }, [activeChat, initialMessages]);

    useEffect(() => {
        bottomRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length]);

    useEffect(() => {
        if (!chatState || chatState.status === 'closed') return;
        const timer = window.setInterval(async () => {
            try {
                const res = await fetch(`${route('support.chat.poll', chatState.id)}?after_id=${latestIdRef.current}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (data.chat) setChatState(data.chat);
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
                // ignore background transient error
            }
        }, 3500);
        return () => window.clearInterval(timer);
    }, [chatState]);

    const sendReply = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!chatState || sending || !body.trim() || chatState.status === 'closed') return;
        setSending(true);
        try {
            const res = await fetch(route('support.chat.messages.store', chatState.id), {
                method: 'POST',
                headers: {
                    ...readCsrfHeaders(),
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                },
                body: JSON.stringify({ body: body.trim() }),
            });
            if (!res.ok) {
                toast.error('Failed to send agent reply.');
                return;
            }
            const data = await res.json();
            if (data.message) {
                const msg = data.message as SupportChatMessageItem;
                setMessages((prev) => {
                    if (prev.some((m) => m.id === msg.id)) return prev;
                    const next = [...prev, msg];
                    latestIdRef.current = Math.max(latestIdRef.current, msg.id);
                    return next;
                });
            }
            setBody('');
        } finally {
            setSending(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="Live Chat Desk · Support" />

            <div className="flex flex-1 flex-col gap-4 p-3 sm:p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <h1 className="font-display text-xl font-bold tracking-tight sm:text-2xl">Live Support Chat Console</h1>
                        <p className="text-muted-foreground text-xs sm:text-sm">
                            Real-time customer assistance with canned replies and 1-click ticket escalation.
                        </p>
                    </div>
                </div>

                <div className="grid min-h-[480px] gap-4 sm:min-h-[540px] lg:grid-cols-12">
                    <Card className={cn('overflow-hidden lg:col-span-4 lg:block', !mobileShowQueue && chatState ? 'hidden lg:block' : 'block')}>
                        <div className="border-b px-4 py-3 text-xs font-semibold tracking-wider uppercase">Queue ({chats.length})</div>
                        <div className="divide-y overflow-y-auto">
                            {chats.length === 0 ? (
                                <p className="text-muted-foreground p-6 text-center text-xs">No live support chats yet.</p>
                            ) : (
                                chats.map((c) => (
                                    <Link
                                        key={c.id}
                                        href={route('support.chat.show', c.id)}
                                        onClick={() => setMobileShowQueue(false)}
                                        className={cn(
                                            'hover:bg-muted/40 block p-3.5 text-xs transition-colors',
                                            chatState?.id === c.id && 'bg-brand-500/8 border-l-brand-600 border-l-2',
                                        )}
                                    >
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="truncate font-semibold">{c.customer.name}</span>
                                            <Badge variant={c.status === 'waiting' ? 'default' : 'secondary'} className="text-[10px]">
                                                {c.status_label}
                                            </Badge>
                                        </div>
                                        <p className="text-muted-foreground mt-1 truncate">{c.last_message_preview || c.subject}</p>
                                    </Link>
                                ))
                            )}
                        </div>
                    </Card>

                    <Card
                        className={cn(
                            'flex flex-col overflow-hidden lg:col-span-8 lg:flex',
                            mobileShowQueue && chatState ? 'hidden lg:flex' : 'flex',
                        )}
                    >
                        {!chatState ? (
                            <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 p-8 text-sm">
                                <Inbox className="size-8 opacity-60" />
                                <p>Select a live chat session from the left queue to begin assisting.</p>
                            </div>
                        ) : (
                            <>
                                <div className="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3 sm:px-5">
                                    <div className="min-w-0">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() => setMobileShowQueue(true)}
                                                className="h-7 px-2 text-xs lg:hidden"
                                            >
                                                ← Queue ({chats.length})
                                            </Button>
                                            <span className="font-mono font-semibold">{chatState.chat_number}</span>
                                            <Badge variant="outline">{chatState.status_label}</Badge>
                                        </div>
                                        <p className="truncate text-sm font-bold">
                                            {chatState.customer.name} ({chatState.customer.email})
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={route('support.users.show', chatState.customer.id)}>
                                                <ExternalLink className="size-3.5" /> Customer 360°
                                            </Link>
                                        </Button>
                                        {chatState.status === 'waiting' && (
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(route('support.chat.claim', chatState.id))}
                                            >
                                                <UserCheck className="size-3.5" /> Claim
                                            </Button>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(route('support.chat.convert-ticket', chatState.id))}
                                        >
                                            <Ticket className="size-3.5" /> Convert to Ticket
                                        </Button>
                                        {chatState.status !== 'closed' && (
                                            <Button size="sm" variant="ghost" onClick={() => router.post(route('support.chat.close', chatState.id))}>
                                                <XCircle className="size-3.5 text-rose-500" /> Close
                                            </Button>
                                        )}
                                    </div>
                                </div>

                                <div className="flex-1 space-y-3 overflow-y-auto p-5 text-sm">
                                    {messages.map((m) => (
                                        <div
                                            key={m.id}
                                            className={cn(
                                                'flex flex-col',
                                                m.sender_role === 'system' ? 'items-center' : m.sender_role === 'agent' ? 'items-end' : 'items-start',
                                            )}
                                        >
                                            {m.sender_role === 'system' ? (
                                                <span className="bg-muted text-muted-foreground rounded-full px-3 py-0.5 text-xs">{m.body}</span>
                                            ) : (
                                                <div
                                                    className={cn(
                                                        'max-w-[75%] rounded-2xl px-4 py-2.5 text-xs',
                                                        m.sender_role === 'agent' ? 'bg-brand-600 text-white' : 'bg-muted text-foreground',
                                                    )}
                                                >
                                                    <p className="mb-0.5 text-[10px] font-semibold opacity-75">{m.sender_name}</p>
                                                    <p className="leading-relaxed whitespace-pre-wrap">{m.body}</p>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                    <div ref={bottomRef} />
                                </div>

                                {chatState.status !== 'closed' && (
                                    <form onSubmit={sendReply} className="space-y-2 border-t p-4">
                                        {cannedReplies.length > 0 && (
                                            <div className="flex items-center gap-2">
                                                <Sparkles className="text-brand-500 size-3.5" />
                                                <select
                                                    value=""
                                                    onChange={(e) => {
                                                        const cr = cannedReplies.find((c) => String(c.id) === e.target.value);
                                                        if (cr) setBody((prev) => (prev ? `${prev} ${cr.body}` : cr.body));
                                                    }}
                                                    className="border-input bg-background h-8 rounded-md border px-2 text-xs"
                                                >
                                                    <option value="">Quick insert Canned Reply...</option>
                                                    {cannedReplies.map((cr) => (
                                                        <option key={cr.id} value={cr.id}>
                                                            {cr.shortcut} — {cr.title}
                                                        </option>
                                                    ))}
                                                </select>
                                            </div>
                                        )}
                                        <div className="flex gap-2">
                                            <Input
                                                value={body}
                                                onChange={(e) => setBody(e.target.value)}
                                                placeholder="Type response to customer..."
                                            />
                                            <Button
                                                type="submit"
                                                disabled={sending || !body.trim()}
                                                className="bg-brand-600 hover:bg-brand-700 text-white"
                                            >
                                                <Send className="size-4" /> Send
                                            </Button>
                                        </div>
                                    </form>
                                )}
                            </>
                        )}
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
