import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { readCsrfHeaders } from '@/lib/csrf';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowLeft,
    Check,
    CheckCheck,
    Clock,
    Download,
    FileText,
    MessagesSquare,
    Paperclip,
    RefreshCw,
    Search,
    Send,
    Sparkles,
    X,
} from 'lucide-react';
import { useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';

interface ThreadSummary {
    id: number;
    other_user: {
        id: number;
        name: string;
        username: string | null;
        avatar: string | null;
        is_online: boolean;
        headline: string | null;
    };
    context_gig: { id: number; title: string; slug: string } | null;
    last_message_preview: string;
    last_message_at: string | null;
    unread_count: number;
}

interface OfferPayload {
    id: number;
    title: string;
    description: string;
    price_cents: number;
    delivery_days: number;
    revisions: number | null;
    status: string;
    status_label: string;
    expires_at: string | null;
    gig_id: number;
    gig_title: string;
    order_id: number | null;
    can_accept: boolean;
    can_decline: boolean;
    can_withdraw: boolean;
}

interface ChatMessage {
    id: number;
    conversation_id: number;
    sender_id: number;
    is_mine: boolean;
    sender_name: string;
    sender_avatar: string | null;
    type: 'text' | 'custom_offer' | 'system';
    body: string | null;
    is_flagged: boolean;
    flag_reasons: string[];
    created_at: string | null;
    attachments: { original_name: string; size_bytes: number; mime_type: string; download_url: string }[];
    custom_offer: OfferPayload | null;
}

interface SellerGigOption {
    id: number;
    title: string;
    min_price_cents: number;
}

interface Props {
    conversations: ThreadSummary[];
    activeConversation: ThreadSummary | null;
    messages: ChatMessage[];
    counterpartyReadMessageId: number | null;
    canSendCustomOffer: boolean;
    sellerGigs: SellerGigOption[];
}

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function InboxIndex({
    conversations,
    activeConversation,
    messages: initialMessages,
    counterpartyReadMessageId: initialReadId,
    canSendCustomOffer,
    sellerGigs,
}: Props) {
    const getInitials = useInitials();
    const [threadSearch, setThreadSearch] = useState('');
    const [mobileShowThreads, setMobileShowThreads] = useState<boolean>(!activeConversation);
    const [messages, setMessages] = useState<ChatMessage[]>(initialMessages);
    const [counterpartyReadId, setCounterpartyReadId] = useState<number | null>(initialReadId);
    const [otherOnline, setOtherOnline] = useState<boolean>(activeConversation?.other_user.is_online ?? false);

    // Composer state
    const [body, setBody] = useState('');
    const [files, setFiles] = useState<File[]>([]);
    const [sending, setSending] = useState(false);

    // Custom Offer modal state
    const [offerOpen, setOfferOpen] = useState(false);
    const [offerGigId, setOfferGigId] = useState<string>(sellerGigs[0]?.id ? String(sellerGigs[0].id) : '');
    const [offerTitle, setOfferTitle] = useState('');
    const [offerDesc, setOfferDesc] = useState('');
    const [offerPrice, setOfferPrice] = useState('75');
    const [offerDays, setOfferDays] = useState('3');
    const [offerRevisions, setOfferRevisions] = useState('2');
    const [sendingOffer, setSendingOffer] = useState(false);

    const endRef = useRef<HTMLDivElement>(null);
    const fileInputRef = useRef<HTMLInputElement>(null);
    const latestIdRef = useRef<number>(initialMessages.at(-1)?.id ?? 0);

    useEffect(() => {
        setMessages(initialMessages);
        setCounterpartyReadId(initialReadId);
        setOtherOnline(activeConversation?.other_user.is_online ?? false);
        setMobileShowThreads(!activeConversation);
        latestIdRef.current = initialMessages.at(-1)?.id ?? 0;
    }, [activeConversation, activeConversation?.id, activeConversation?.other_user.is_online, initialMessages, initialReadId]);

    useEffect(() => {
        endRef.current?.scrollIntoView({ behavior: 'smooth' });
    }, [messages.length]);

    // Real-time incremental cursor polling (Reverb-compatible fallback)
    useEffect(() => {
        if (!activeConversation) return;
        const convId = activeConversation.id;

        const interval = window.setInterval(async () => {
            try {
                const res = await fetch(`${route('inbox.poll', convId)}?after_id=${latestIdRef.current}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const data = await res.json();

                if (typeof data.counterparty_read_message_id === 'number') {
                    setCounterpartyReadId(data.counterparty_read_message_id);
                }
                if (typeof data.other_is_online === 'boolean') {
                    setOtherOnline(data.other_is_online);
                }

                const incoming = Array.isArray(data.messages) ? (data.messages as ChatMessage[]) : [];
                if (incoming.length > 0) {
                    setMessages((prev) => {
                        const existing = new Set(prev.map((m) => m.id));
                        const merged = [...prev, ...incoming.filter((m) => !existing.has(m.id))];
                        latestIdRef.current = merged.at(-1)?.id ?? latestIdRef.current;
                        return merged;
                    });
                }
            } catch {
                // ignore background transient fetch error
            }
        }, 4000);

        return () => window.clearInterval(interval);
    }, [activeConversation]);

    const filteredThreads = useMemo(() => {
        const term = threadSearch.trim().toLowerCase();
        if (!term) return conversations;
        return conversations.filter(
            (c) =>
                c.other_user.name.toLowerCase().includes(term) ||
                (c.other_user.username ?? '').toLowerCase().includes(term) ||
                c.last_message_preview.toLowerCase().includes(term),
        );
    }, [conversations, threadSearch]);

    const lastMineId = useMemo(() => {
        for (let i = messages.length - 1; i >= 0; i--) {
            if (messages[i].is_mine) return messages[i].id;
        }
        return null;
    }, [messages]);

    const handleSendMessage = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversation || sending) return;
        if (!body.trim() && files.length === 0) return;

        setSending(true);
        const formData = new FormData();
        if (body.trim()) formData.append('body', body.trim());
        files.forEach((f, idx) => formData.append(`attachments[${idx}]`, f));

        try {
            const res = await fetch(route('inbox.messages.store', activeConversation.id), {
                method: 'POST',
                headers: readCsrfHeaders(),
                body: formData,
            });
            if (!res.ok) {
                const err = await res.json().catch(() => null);
                toast.error(err?.message ?? 'Could not send message.');
                return;
            }
            const data = await res.json();
            if (data?.message) {
                const created = data.message as ChatMessage;
                setMessages((prev) => {
                    if (prev.some((m) => m.id === created.id)) return prev;
                    const next = [...prev, created];
                    latestIdRef.current = Math.max(latestIdRef.current, created.id);
                    return next;
                });
            }
            setBody('');
            setFiles([]);
        } catch {
            toast.error('Failed to send message.');
        } finally {
            setSending(false);
        }
    };

    const handleCreateOffer = (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversation || sendingOffer) return;
        setSendingOffer(true);

        router.post(
            route('offers.store', activeConversation.id),
            {
                gig_id: Number(offerGigId),
                title: offerTitle,
                description: offerDesc,
                price_dollars: Number(offerPrice),
                delivery_days: Number(offerDays),
                revisions: offerRevisions !== '' ? Number(offerRevisions) : null,
            },
            {
                onSuccess: () => {
                    setOfferOpen(false);
                    setOfferTitle('');
                    setOfferDesc('');
                },
                onFinish: () => setSendingOffer(false),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={[{ title: 'Messages', href: route('inbox.index') }]} panel="member">
            <Head title="Inbox — Mitlance Messages" />

            <div className="p-2.5 sm:p-6">
                <Card className="grid h-[calc(100dvh-9rem)] min-h-[460px] overflow-hidden md:h-[calc(100vh-8.5rem)] md:min-h-[540px] md:grid-cols-12">
                    {/* Threads Sidebar */}
                    <div
                        className={cn(
                            'flex flex-col border-b md:col-span-4 md:flex md:border-e md:border-b-0',
                            !mobileShowThreads && activeConversation ? 'hidden md:flex' : 'flex',
                        )}
                    >
                        <div className="border-b p-3.5">
                            <div className="relative">
                                <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-3.5 -translate-y-1/2" />
                                <Input
                                    value={threadSearch}
                                    onChange={(e) => setThreadSearch(e.target.value)}
                                    placeholder="Search conversations..."
                                    className="h-9 ps-8 text-xs"
                                />
                            </div>
                        </div>

                        <div className="flex-1 divide-y overflow-y-auto">
                            {filteredThreads.length > 0 ? (
                                filteredThreads.map((conv) => {
                                    const isActive = activeConversation?.id === conv.id;
                                    return (
                                        <Link
                                            key={conv.id}
                                            href={route('inbox.show', conv.id)}
                                            onClick={() => setMobileShowThreads(false)}
                                            className={cn(
                                                'hover:bg-muted/60 flex items-start gap-3 p-3.5 transition-colors',
                                                isActive && 'bg-brand-600/5 border-l-brand-600 border-l-4',
                                            )}
                                        >
                                            <div className="relative shrink-0">
                                                <Avatar className="size-10">
                                                    <AvatarImage src={conv.other_user.avatar ?? undefined} />
                                                    <AvatarFallback>{getInitials(conv.other_user.name)}</AvatarFallback>
                                                </Avatar>
                                                {conv.other_user.is_online && (
                                                    <span className="border-background absolute right-0 bottom-0 size-2.5 rounded-full border-2 bg-emerald-500" />
                                                )}
                                            </div>
                                            <div className="min-w-0 flex-1">
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="truncate text-sm font-semibold">{conv.other_user.name}</p>
                                                    {conv.unread_count > 0 && (
                                                        <span className="bg-brand-600 flex min-w-5 items-center justify-center rounded-full px-1.5 py-0.5 text-[10px] font-bold text-white">
                                                            {conv.unread_count}
                                                        </span>
                                                    )}
                                                </div>
                                                {conv.context_gig && (
                                                    <p className="text-brand-600 dark:text-brand-400 truncate text-[11px] font-medium">
                                                        {conv.context_gig.title}
                                                    </p>
                                                )}
                                                <p className="text-muted-foreground mt-0.5 truncate text-xs">{conv.last_message_preview}</p>
                                            </div>
                                        </Link>
                                    );
                                })
                            ) : (
                                <div className="text-muted-foreground p-8 text-center text-xs">No conversations yet.</div>
                            )}
                        </div>
                    </div>

                    {/* Active Thread */}
                    <div
                        className={cn(
                            'flex flex-col overflow-hidden md:col-span-8 md:flex',
                            mobileShowThreads && activeConversation ? 'hidden md:flex' : 'flex',
                        )}
                    >
                        {activeConversation ? (
                            <>
                                {/* Thread Header */}
                                <div className="flex flex-wrap items-center justify-between gap-2 border-b px-3.5 py-3 sm:px-5 sm:py-3.5">
                                    <div className="flex min-w-0 items-center gap-2 sm:gap-3">
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            onClick={() => setMobileShowThreads(true)}
                                            className="size-8 shrink-0 md:hidden"
                                            aria-label="Back to conversations"
                                        >
                                            <ArrowLeft className="size-4 rtl:rotate-180" />
                                        </Button>
                                        <Avatar className="size-9 shrink-0">
                                            <AvatarImage src={activeConversation.other_user.avatar ?? undefined} />
                                            <AvatarFallback>{getInitials(activeConversation.other_user.name)}</AvatarFallback>
                                        </Avatar>
                                        <div>
                                            <div className="flex items-center gap-2">
                                                <span className="font-display text-sm font-bold">{activeConversation.other_user.name}</span>
                                                <span
                                                    className={cn(
                                                        'inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold',
                                                        otherOnline
                                                            ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                                            : 'bg-muted text-muted-foreground',
                                                    )}
                                                >
                                                    <span
                                                        className={cn(
                                                            'size-1.5 rounded-full',
                                                            otherOnline ? 'bg-emerald-500' : 'bg-muted-foreground/60',
                                                        )}
                                                    />
                                                    {otherOnline ? 'Online' : 'Offline'}
                                                </span>
                                            </div>
                                            {activeConversation.context_gig && (
                                                <p className="text-muted-foreground text-xs">Discussing: {activeConversation.context_gig.title}</p>
                                            )}
                                        </div>
                                    </div>

                                    {canSendCustomOffer && sellerGigs.length > 0 && (
                                        <Dialog open={offerOpen} onOpenChange={setOfferOpen}>
                                            <DialogTrigger asChild>
                                                <Button size="sm" variant="outline" className="gap-1.5">
                                                    <Sparkles className="text-brand-500 size-3.5" /> Create Custom Offer
                                                </Button>
                                            </DialogTrigger>
                                            <DialogContent className="sm:max-w-lg">
                                                <form onSubmit={handleCreateOffer} className="space-y-4">
                                                    <DialogHeader>
                                                        <DialogTitle>Send a Custom Offer</DialogTitle>
                                                        <DialogDescription>
                                                            Propose custom scope, timeline, and fixed pricing directly inside chat.
                                                        </DialogDescription>
                                                    </DialogHeader>

                                                    <div className="space-y-2">
                                                        <Label>Associated Active Gig</Label>
                                                        <Select value={offerGigId} onValueChange={setOfferGigId}>
                                                            <SelectTrigger>
                                                                <SelectValue placeholder="Choose a gig" />
                                                            </SelectTrigger>
                                                            <SelectContent>
                                                                {sellerGigs.map((g) => (
                                                                    <SelectItem key={g.id} value={String(g.id)}>
                                                                        {g.title}
                                                                    </SelectItem>
                                                                ))}
                                                            </SelectContent>
                                                        </Select>
                                                    </div>

                                                    <div className="space-y-2">
                                                        <Label htmlFor="offer-title">Offer Title</Label>
                                                        <Input
                                                            id="offer-title"
                                                            required
                                                            minLength={5}
                                                            maxLength={100}
                                                            value={offerTitle}
                                                            onChange={(e) => setOfferTitle(e.target.value)}
                                                            placeholder="Custom SaaS API integration & deployment"
                                                        />
                                                    </div>

                                                    <div className="grid grid-cols-3 gap-3">
                                                        <div className="space-y-1.5">
                                                            <Label htmlFor="offer-price">Price (USD)</Label>
                                                            <Input
                                                                id="offer-price"
                                                                type="number"
                                                                min={5}
                                                                max={50000}
                                                                required
                                                                value={offerPrice}
                                                                onChange={(e) => setOfferPrice(e.target.value)}
                                                            />
                                                        </div>
                                                        <div className="space-y-1.5">
                                                            <Label htmlFor="offer-days">Delivery (days)</Label>
                                                            <Input
                                                                id="offer-days"
                                                                type="number"
                                                                min={1}
                                                                max={90}
                                                                required
                                                                value={offerDays}
                                                                onChange={(e) => setOfferDays(e.target.value)}
                                                            />
                                                        </div>
                                                        <div className="space-y-1.5">
                                                            <Label htmlFor="offer-rev">Revisions</Label>
                                                            <Input
                                                                id="offer-rev"
                                                                type="number"
                                                                min={0}
                                                                max={20}
                                                                value={offerRevisions}
                                                                onChange={(e) => setOfferRevisions(e.target.value)}
                                                            />
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2">
                                                        <Label htmlFor="offer-desc">Scope Description</Label>
                                                        <Textarea
                                                            id="offer-desc"
                                                            rows={3}
                                                            required
                                                            minLength={15}
                                                            value={offerDesc}
                                                            onChange={(e) => setOfferDesc(e.target.value)}
                                                            placeholder="Outline exact deliverables included in this offer..."
                                                        />
                                                    </div>

                                                    <DialogFooter>
                                                        <Button type="button" variant="ghost" onClick={() => setOfferOpen(false)}>
                                                            Cancel
                                                        </Button>
                                                        <Button type="submit" disabled={sendingOffer} className="bg-brand-600 text-white">
                                                            Send Offer
                                                        </Button>
                                                    </DialogFooter>
                                                </form>
                                            </DialogContent>
                                        </Dialog>
                                    )}
                                </div>

                                {/* Messages List */}
                                <div className="flex-1 space-y-4 overflow-y-auto p-5">
                                    {messages.map((msg) => {
                                        if (msg.type === 'system') {
                                            return (
                                                <div key={msg.id} className="flex justify-center">
                                                    <span className="bg-muted text-muted-foreground rounded-full px-3.5 py-1 text-[11px] font-medium">
                                                        {msg.body}
                                                    </span>
                                                </div>
                                            );
                                        }

                                        if (msg.type === 'custom_offer' && msg.custom_offer) {
                                            const offer = msg.custom_offer;
                                            return (
                                                <div key={msg.id} className={cn('flex', msg.is_mine ? 'justify-end' : 'justify-start')}>
                                                    <div className="border-brand-500/40 bg-card w-full max-w-md space-y-3 rounded-2xl border p-4 shadow-sm">
                                                        <div className="flex items-start justify-between gap-2">
                                                            <div>
                                                                <span className="text-brand-600 dark:text-brand-400 text-[10px] font-bold tracking-wider uppercase">
                                                                    Custom Offer · {offer.gig_title}
                                                                </span>
                                                                <h3 className="font-display text-base font-bold">{offer.title}</h3>
                                                            </div>
                                                            <span className="font-display text-xl font-extrabold">{money(offer.price_cents)}</span>
                                                        </div>
                                                        <p className="text-muted-foreground text-xs leading-relaxed">{offer.description}</p>
                                                        <div className="text-muted-foreground flex items-center gap-4 text-[11px] font-semibold">
                                                            <span className="inline-flex items-center gap-1">
                                                                <Clock className="size-3.5" /> {offer.delivery_days}d delivery
                                                            </span>
                                                            <span className="inline-flex items-center gap-1">
                                                                <RefreshCw className="size-3.5" />
                                                                {offer.revisions === null ? 'Unlimited rev.' : `${offer.revisions} rev.`}
                                                            </span>
                                                            <Badge variant="outline">{offer.status_label}</Badge>
                                                        </div>

                                                        {offer.order_id ? (
                                                            <Button size="sm" variant="secondary" className="w-full" asChild>
                                                                <Link href={route('orders.show', offer.order_id)}>Open Order Workspace</Link>
                                                            </Button>
                                                        ) : (
                                                            <div className="flex flex-wrap gap-2 pt-1">
                                                                {offer.can_accept && (
                                                                    <Button
                                                                        size="sm"
                                                                        className="bg-brand-600 hover:bg-brand-700 flex-1 text-white"
                                                                        onClick={() => router.post(route('offers.accept', offer.id))}
                                                                    >
                                                                        Accept &amp; Pay ({money(offer.price_cents)})
                                                                    </Button>
                                                                )}
                                                                {offer.can_decline && (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() => router.post(route('offers.decline', offer.id))}
                                                                    >
                                                                        Decline
                                                                    </Button>
                                                                )}
                                                                {offer.can_withdraw && (
                                                                    <Button
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() => router.post(route('offers.withdraw', offer.id))}
                                                                    >
                                                                        Withdraw Offer
                                                                    </Button>
                                                                )}
                                                            </div>
                                                        )}
                                                    </div>
                                                </div>
                                            );
                                        }

                                        const seen =
                                            msg.is_mine && lastMineId === msg.id && counterpartyReadId !== null && counterpartyReadId >= msg.id;

                                        return (
                                            <div key={msg.id} className={cn('flex flex-col', msg.is_mine ? 'items-end' : 'items-start')}>
                                                <div
                                                    className={cn(
                                                        'max-w-lg space-y-2 rounded-2xl px-4 py-2.5 text-sm',
                                                        msg.is_mine ? 'bg-brand-600 text-white' : 'bg-muted text-foreground',
                                                    )}
                                                >
                                                    {msg.body && <p className="leading-relaxed whitespace-pre-line">{msg.body}</p>}

                                                    {msg.attachments.length > 0 && (
                                                        <div className="flex flex-wrap gap-1.5 pt-1">
                                                            {msg.attachments.map((att, idx) => (
                                                                <a
                                                                    key={idx}
                                                                    href={att.download_url}
                                                                    className={cn(
                                                                        'inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs font-medium',
                                                                        msg.is_mine
                                                                            ? 'border-white/30 bg-white/10 text-white'
                                                                            : 'border-border bg-background text-foreground',
                                                                    )}
                                                                >
                                                                    <FileText className="size-3.5" />
                                                                    {att.original_name}
                                                                    <Download className="size-3" />
                                                                </a>
                                                            ))}
                                                        </div>
                                                    )}

                                                    {msg.is_flagged && (
                                                        <div
                                                            className={cn(
                                                                'flex items-center gap-1.5 text-[10px]',
                                                                msg.is_mine ? 'text-amber-200' : 'text-amber-600 dark:text-amber-400',
                                                            )}
                                                        >
                                                            <AlertTriangle className="size-3" />
                                                            <span>Safety notice: Keep communication and payments inside Mitlance.</span>
                                                        </div>
                                                    )}
                                                </div>

                                                {msg.is_mine && lastMineId === msg.id && (
                                                    <span className="text-muted-foreground mt-1 inline-flex items-center gap-1 text-[10px]">
                                                        {seen ? (
                                                            <>
                                                                <CheckCheck className="text-brand-500 size-3.5" /> Seen
                                                            </>
                                                        ) : (
                                                            <>
                                                                <Check className="size-3.5" /> Sent
                                                            </>
                                                        )}
                                                    </span>
                                                )}
                                            </div>
                                        );
                                    })}
                                    <div ref={endRef} />
                                </div>

                                {/* Composer */}
                                <form onSubmit={handleSendMessage} className="space-y-2 border-t p-3.5">
                                    {files.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5">
                                            {files.map((f, idx) => (
                                                <Badge key={idx} variant="secondary" className="gap-1.5 pr-1">
                                                    <span className="max-w-44 truncate">{f.name}</span>
                                                    <button
                                                        type="button"
                                                        onClick={() => setFiles((prev) => prev.filter((_, i) => i !== idx))}
                                                        aria-label="Remove file"
                                                    >
                                                        <X className="size-3" />
                                                    </button>
                                                </Badge>
                                            ))}
                                        </div>
                                    )}

                                    <div className="flex items-end gap-2">
                                        <input
                                            ref={fileInputRef}
                                            type="file"
                                            multiple
                                            className="hidden"
                                            onChange={(e) => {
                                                const picked = Array.from(e.target.files ?? []);
                                                setFiles((prev) => [...prev, ...picked].slice(0, 5));
                                                e.target.value = '';
                                            }}
                                        />
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            onClick={() => fileInputRef.current?.click()}
                                            aria-label="Attach files"
                                        >
                                            <Paperclip className="size-4" />
                                        </Button>

                                        <Textarea
                                            rows={1}
                                            value={body}
                                            onChange={(e) => setBody(e.target.value)}
                                            placeholder="Write a message... (Ctrl+Enter to send)"
                                            className="min-h-10 resize-none"
                                            onKeyDown={(e) => {
                                                if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                                                    e.preventDefault();
                                                    void handleSendMessage(e);
                                                }
                                            }}
                                        />

                                        <Button type="submit" disabled={sending} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Send className="size-4" /> Send
                                        </Button>
                                    </div>
                                </form>
                            </>
                        ) : (
                            <div className="text-muted-foreground flex flex-1 flex-col items-center justify-center gap-2 p-8 text-center">
                                <MessagesSquare className="size-10 opacity-50" />
                                <p className="font-display text-foreground text-base font-bold">Select or Start a Conversation</p>
                                <p className="max-w-sm text-xs">
                                    Visit any Gig page or Seller Profile and click Contact Seller to open a 1:1 thread here.
                                </p>
                            </div>
                        )}
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
