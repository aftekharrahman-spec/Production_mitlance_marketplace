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
    Eye,
    FileArchive,
    FileAudio,
    FileText,
    Film,
    FolderOpen,
    MessagesSquare,
    Paperclip,
    RefreshCw,
    Search,
    Send,
    Sparkles,
    UploadCloud,
    X,
} from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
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

export type AttachmentKind = 'image' | 'video' | 'audio' | 'pdf' | 'archive' | 'document';

export interface MessageAttachment {
    original_name: string;
    size_bytes: number;
    human_size?: string;
    mime_type: string;
    kind?: AttachmentKind;
    preview_url?: string;
    download_url: string;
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
    attachments: MessageAttachment[];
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

const MAX_FILES_PER_MESSAGE = 5;
const MAX_FILE_SIZE_BYTES = 50 * 1024 * 1024; // 50 MB

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function formatBytesClient(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1048576) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / 1048576).toFixed(2)} MB`;
}

function inferKind(att: { mime_type?: string; original_name?: string; kind?: AttachmentKind }): AttachmentKind {
    if (att.kind) return att.kind;
    const mime = (att.mime_type ?? '').toLowerCase();
    const name = (att.original_name ?? '').toLowerCase();
    if (mime.startsWith('image/') || /\.(jpg|jpeg|png|gif|webp|bmp|avif|svg)$/.test(name)) return 'image';
    if (mime.startsWith('video/') || /\.(mp4|webm|mov|m4v|avi|mkv)$/.test(name)) return 'video';
    if (mime.startsWith('audio/') || /\.(mp3|wav|ogg|m4a|aac)$/.test(name)) return 'audio';
    if (mime === 'application/pdf' || name.endsWith('.pdf')) return 'pdf';
    if (/\.(zip|rar|7z|tar|gz)$/.test(name)) return 'archive';
    return 'document';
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
    const [uploadProgress, setUploadProgress] = useState<number | null>(null);
    const [isDraggingOver, setIsDraggingOver] = useState(false);

    // Media preview & shared files modals
    const [previewAttachment, setPreviewAttachment] = useState<MessageAttachment | null>(null);
    const [sharedFilesOpen, setSharedFilesOpen] = useState(false);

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

    // Generate & revoke object URLs for staged image thumbnails
    const stagedFilePreviews = useMemo(() => {
        return files.map((file) => {
            const isImg = file.type.startsWith('image/');
            return {
                file,
                kind: inferKind({ mime_type: file.type, original_name: file.name }),
                objectUrl: isImg ? URL.createObjectURL(file) : null,
            };
        });
    }, [files]);

    useEffect(() => {
        return () => {
            stagedFilePreviews.forEach((p) => {
                if (p.objectUrl) URL.revokeObjectURL(p.objectUrl);
            });
        };
    }, [stagedFilePreviews]);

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

    const pollNow = useCallback(async () => {
        if (!activeConversation || document.visibilityState === 'hidden') return;
        const convId = activeConversation.id;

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
    }, [activeConversation]);

    // Visibility-aware incremental cursor polling (zero wasted DB queries when tab is hidden)
    useEffect(() => {
        if (!activeConversation) return;

        const interval = window.setInterval(() => {
            void pollNow();
        }, 4000);

        const onVisibility = () => {
            if (document.visibilityState === 'visible') {
                void pollNow();
            }
        };
        document.addEventListener('visibilitychange', onVisibility);

        return () => {
            window.clearInterval(interval);
            document.removeEventListener('visibilitychange', onVisibility);
        };
    }, [activeConversation, pollNow]);

    const addPickedFiles = useCallback((incoming: File[]) => {
        if (incoming.length === 0) return;

        const valid: File[] = [];
        for (const file of incoming) {
            if (file.size > MAX_FILE_SIZE_BYTES) {
                toast.error(`"${file.name}" exceeds the 50 MB limit.`);
                continue;
            }
            valid.push(file);
        }

        if (valid.length === 0) return;

        setFiles((prev) => {
            const combined = [...prev, ...valid];
            if (combined.length > MAX_FILES_PER_MESSAGE) {
                toast.warning(`You can attach up to ${MAX_FILES_PER_MESSAGE} files per message.`);
                return combined.slice(0, MAX_FILES_PER_MESSAGE);
            }
            return combined;
        });
    }, []);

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

    const allSharedAttachments = useMemo(() => {
        const list: { messageId: number; senderName: string; createdAt: string | null; attachment: MessageAttachment }[] = [];
        for (const msg of messages) {
            for (const att of msg.attachments ?? []) {
                list.push({
                    messageId: msg.id,
                    senderName: msg.sender_name,
                    createdAt: msg.created_at,
                    attachment: att,
                });
            }
        }
        return list.reverse();
    }, [messages]);

    const handleSendMessage = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!activeConversation || sending) return;
        if (!body.trim() && files.length === 0) return;

        setSending(true);
        setUploadProgress(files.length > 0 ? 0 : null);

        const formData = new FormData();
        if (body.trim()) formData.append('body', body.trim());
        files.forEach((f, idx) => formData.append(`attachments[${idx}]`, f));

        try {
            const url = route('inbox.messages.store', activeConversation.id);
            const headers = readCsrfHeaders();

            const data = await new Promise<{ message?: ChatMessage }>((resolve, reject) => {
                const xhr = new XMLHttpRequest();
                xhr.open('POST', url, true);
                Object.entries(headers).forEach(([k, v]) => xhr.setRequestHeader(k, v));

                xhr.upload.onprogress = (ev) => {
                    if (ev.lengthComputable && files.length > 0) {
                        setUploadProgress(Math.round((ev.loaded / ev.total) * 100));
                    }
                };

                xhr.onload = () => {
                    let parsed: { message?: ChatMessage; errors?: Record<string, string[]> } | null = null;
                    try {
                        parsed = JSON.parse(xhr.responseText);
                    } catch {
                        parsed = null;
                    }

                    if (xhr.status >= 200 && xhr.status < 300 && parsed) {
                        resolve(parsed);
                    } else {
                        const firstErr =
                            parsed?.errors && Object.values(parsed.errors)[0]?.[0]
                                ? Object.values(parsed.errors)[0][0]
                                : ((parsed as { message?: string } | null)?.message ?? 'Could not send message.');
                        reject(new Error(firstErr));
                    }
                };

                xhr.onerror = () => reject(new Error('Network error while uploading message.'));
                xhr.send(formData);
            });

            if (data?.message) {
                const created = data.message;
                setMessages((prev) => {
                    if (prev.some((m) => m.id === created.id)) return prev;
                    const next = [...prev, created];
                    latestIdRef.current = Math.max(latestIdRef.current, created.id);
                    return next;
                });
            }
            setBody('');
            setFiles([]);
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Failed to send message.');
        } finally {
            setSending(false);
            setUploadProgress(null);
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
                            'relative flex flex-col overflow-hidden md:col-span-8 md:flex',
                            mobileShowThreads && activeConversation ? 'hidden md:flex' : 'flex',
                        )}
                        onDragOver={(e) => {
                            e.preventDefault();
                            if (!isDraggingOver) setIsDraggingOver(true);
                        }}
                        onDragLeave={(e) => {
                            if (e.currentTarget === e.target) setIsDraggingOver(false);
                        }}
                        onDrop={(e) => {
                            e.preventDefault();
                            setIsDraggingOver(false);
                            const dropped = Array.from(e.dataTransfer.files ?? []);
                            addPickedFiles(dropped);
                        }}
                    >
                        {isDraggingOver && activeConversation && (
                            <div className="bg-brand-600/15 border-brand-500 pointer-events-none absolute inset-2 z-30 flex flex-col items-center justify-center gap-2 rounded-2xl border-2 border-dashed backdrop-blur-xs">
                                <UploadCloud className="text-brand-600 size-10 animate-bounce" />
                                <p className="font-display text-sm font-bold">Drop images, videos, PDFs, or files to attach</p>
                                <p className="text-muted-foreground text-xs">Up to 5 files · Max 50 MB per file</p>
                            </div>
                        )}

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
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="font-display truncate text-sm font-bold">{activeConversation.other_user.name}</span>
                                                <span
                                                    className={cn(
                                                        'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold',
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
                                                <p className="text-muted-foreground truncate text-xs">
                                                    Discussing: {activeConversation.context_gig.title}
                                                </p>
                                            )}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        {allSharedAttachments.length > 0 && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="h-8 gap-1.5 text-xs"
                                                onClick={() => setSharedFilesOpen(true)}
                                            >
                                                <FolderOpen className="size-3.5" />
                                                Media &amp; Files ({allSharedAttachments.length})
                                            </Button>
                                        )}

                                        {canSendCustomOffer && sellerGigs.length > 0 && (
                                            <Dialog open={offerOpen} onOpenChange={setOfferOpen}>
                                                <DialogTrigger asChild>
                                                    <Button size="sm" variant="outline" className="h-8 gap-1.5 text-xs">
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
                                </div>

                                {/* Messages List */}
                                <div className="flex-1 space-y-4 overflow-y-auto p-3.5 sm:p-5">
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
                                                        'max-w-xl space-y-2.5 rounded-2xl px-4 py-2.5 text-sm',
                                                        msg.is_mine ? 'bg-brand-600 text-white' : 'bg-muted text-foreground',
                                                    )}
                                                >
                                                    {msg.body && <p className="leading-relaxed whitespace-pre-line">{msg.body}</p>}

                                                    {/* Rich Media & File Attachments */}
                                                    {msg.attachments.length > 0 && (
                                                        <div className="space-y-2 pt-1">
                                                            {msg.attachments.map((att, idx) => {
                                                                const kind = inferKind(att);
                                                                const viewUrl = att.preview_url ?? att.download_url;
                                                                const sizeLabel = att.human_size ?? formatBytesClient(att.size_bytes);

                                                                if (kind === 'image') {
                                                                    return (
                                                                        <div
                                                                            key={idx}
                                                                            className="group relative overflow-hidden rounded-xl border border-black/10 bg-black/10"
                                                                        >
                                                                            <button
                                                                                type="button"
                                                                                onClick={() => setPreviewAttachment(att)}
                                                                                className="block w-full text-left"
                                                                            >
                                                                                <img
                                                                                    src={viewUrl}
                                                                                    alt={att.original_name}
                                                                                    loading="lazy"
                                                                                    decoding="async"
                                                                                    className="max-h-64 w-full rounded-xl object-cover transition-transform duration-300 group-hover:scale-[1.02]"
                                                                                />
                                                                            </button>
                                                                            <div className="flex items-center justify-between gap-2 px-2.5 py-1.5 text-[11px]">
                                                                                <span className="truncate font-medium">{att.original_name}</span>
                                                                                <div className="flex shrink-0 items-center gap-1.5">
                                                                                    <span className="opacity-75">{sizeLabel}</span>
                                                                                    <button
                                                                                        type="button"
                                                                                        onClick={() => setPreviewAttachment(att)}
                                                                                        className="rounded p-1 hover:bg-black/15"
                                                                                        title="Full-screen preview"
                                                                                    >
                                                                                        <Eye className="size-3.5" />
                                                                                    </button>
                                                                                    <a
                                                                                        href={att.download_url}
                                                                                        className="rounded p-1 hover:bg-black/15"
                                                                                        title="Download image"
                                                                                    >
                                                                                        <Download className="size-3.5" />
                                                                                    </a>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    );
                                                                }

                                                                if (kind === 'video') {
                                                                    return (
                                                                        <div
                                                                            key={idx}
                                                                            className="overflow-hidden rounded-xl border border-black/15 bg-black/90 text-white"
                                                                        >
                                                                            <video
                                                                                src={viewUrl}
                                                                                controls
                                                                                preload="metadata"
                                                                                className="max-h-64 w-full bg-black"
                                                                            />
                                                                            <div className="flex items-center justify-between gap-2 px-3 py-1.5 text-[11px]">
                                                                                <span className="inline-flex min-w-0 items-center gap-1.5 truncate font-medium">
                                                                                    <Film className="size-3.5 shrink-0 text-sky-400" />
                                                                                    <span className="truncate">{att.original_name}</span>
                                                                                </span>
                                                                                <div className="flex shrink-0 items-center gap-2">
                                                                                    <span className="text-white/70">{sizeLabel}</span>
                                                                                    <a
                                                                                        href={att.download_url}
                                                                                        className="inline-flex items-center gap-1 rounded bg-white/15 px-2 py-0.5 font-semibold hover:bg-white/25"
                                                                                    >
                                                                                        <Download className="size-3" /> Save
                                                                                    </a>
                                                                                </div>
                                                                            </div>
                                                                        </div>
                                                                    );
                                                                }

                                                                if (kind === 'audio') {
                                                                    return (
                                                                        <div
                                                                            key={idx}
                                                                            className={cn(
                                                                                'space-y-1.5 rounded-xl border p-2.5 text-xs',
                                                                                msg.is_mine
                                                                                    ? 'border-white/25 bg-white/10 text-white'
                                                                                    : 'border-border bg-background text-foreground',
                                                                            )}
                                                                        >
                                                                            <div className="flex items-center justify-between gap-2">
                                                                                <span className="inline-flex items-center gap-1.5 truncate font-medium">
                                                                                    <FileAudio className="size-3.5 shrink-0" />
                                                                                    <span className="truncate">{att.original_name}</span>
                                                                                </span>
                                                                                <span className="shrink-0 text-[10px] opacity-75">{sizeLabel}</span>
                                                                            </div>
                                                                            <audio src={viewUrl} controls preload="metadata" className="h-8 w-full" />
                                                                        </div>
                                                                    );
                                                                }

                                                                if (kind === 'pdf') {
                                                                    return (
                                                                        <div
                                                                            key={idx}
                                                                            className={cn(
                                                                                'flex flex-wrap items-center justify-between gap-2 rounded-xl border p-2.5 text-xs',
                                                                                msg.is_mine
                                                                                    ? 'border-white/30 bg-white/12 text-white'
                                                                                    : 'border-border bg-background text-foreground',
                                                                            )}
                                                                        >
                                                                            <div className="flex min-w-0 items-center gap-2">
                                                                                <div className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-rose-500/20 text-rose-400">
                                                                                    <FileText className="size-4" />
                                                                                </div>
                                                                                <div className="min-w-0">
                                                                                    <p className="truncate font-semibold">{att.original_name}</p>
                                                                                    <p className="text-[10px] opacity-75">
                                                                                        PDF Document · {sizeLabel}
                                                                                    </p>
                                                                                </div>
                                                                            </div>
                                                                            <div className="flex shrink-0 items-center gap-1.5">
                                                                                <button
                                                                                    type="button"
                                                                                    onClick={() => setPreviewAttachment(att)}
                                                                                    className={cn(
                                                                                        'inline-flex items-center gap-1 rounded-lg px-2.5 py-1 text-[11px] font-semibold transition',
                                                                                        msg.is_mine
                                                                                            ? 'bg-white/20 text-white hover:bg-white/30'
                                                                                            : 'bg-brand-600/10 text-brand-600 dark:text-brand-400 hover:bg-brand-600/20',
                                                                                    )}
                                                                                >
                                                                                    <Eye className="size-3" /> Preview PDF
                                                                                </button>
                                                                                <a
                                                                                    href={att.download_url}
                                                                                    className={cn(
                                                                                        'inline-flex items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-semibold transition',
                                                                                        msg.is_mine
                                                                                            ? 'bg-white/15 text-white hover:bg-white/25'
                                                                                            : 'bg-muted hover:bg-muted/80',
                                                                                    )}
                                                                                >
                                                                                    <Download className="size-3" />
                                                                                </a>
                                                                            </div>
                                                                        </div>
                                                                    );
                                                                }

                                                                return (
                                                                    <a
                                                                        key={idx}
                                                                        href={att.download_url}
                                                                        className={cn(
                                                                            'flex items-center justify-between gap-2.5 rounded-xl border px-3 py-2 text-xs font-medium transition',
                                                                            msg.is_mine
                                                                                ? 'border-white/30 bg-white/10 text-white hover:bg-white/20'
                                                                                : 'border-border bg-background text-foreground hover:bg-muted/60',
                                                                        )}
                                                                    >
                                                                        <span className="inline-flex min-w-0 items-center gap-2 truncate">
                                                                            {kind === 'archive' ? (
                                                                                <FileArchive className="size-4 shrink-0" />
                                                                            ) : (
                                                                                <FileText className="size-4 shrink-0" />
                                                                            )}
                                                                            <span className="truncate">{att.original_name}</span>
                                                                        </span>
                                                                        <span className="inline-flex shrink-0 items-center gap-1.5 text-[11px] opacity-85">
                                                                            <span>{sizeLabel}</span>
                                                                            <Download className="size-3.5" />
                                                                        </span>
                                                                    </a>
                                                                );
                                                            })}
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
                                <form onSubmit={handleSendMessage} className="space-y-2.5 border-t p-3 sm:p-3.5">
                                    {/* Staged Attachment Previews */}
                                    {stagedFilePreviews.length > 0 && (
                                        <div className="flex flex-wrap gap-2">
                                            {stagedFilePreviews.map((item, idx) => (
                                                <div
                                                    key={idx}
                                                    className="bg-muted/60 relative flex items-center gap-2 rounded-xl border p-1.5 pr-2.5 text-xs"
                                                >
                                                    {item.objectUrl ? (
                                                        <img src={item.objectUrl} alt={item.file.name} className="size-9 rounded-lg object-cover" />
                                                    ) : (
                                                        <div className="bg-brand-500/10 text-brand-600 dark:text-brand-400 flex size-9 items-center justify-center rounded-lg">
                                                            {item.kind === 'video' ? (
                                                                <Film className="size-4" />
                                                            ) : item.kind === 'pdf' ? (
                                                                <FileText className="size-4 text-rose-500" />
                                                            ) : (
                                                                <Paperclip className="size-4" />
                                                            )}
                                                        </div>
                                                    )}
                                                    <div className="max-w-36 min-w-0">
                                                        <p className="truncate font-semibold">{item.file.name}</p>
                                                        <p className="text-muted-foreground text-[10px]">{formatBytesClient(item.file.size)}</p>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={() => setFiles((prev) => prev.filter((_, i) => i !== idx))}
                                                        aria-label="Remove file"
                                                        className="text-muted-foreground hover:text-foreground ml-1 rounded-full p-0.5"
                                                    >
                                                        <X className="size-3.5" />
                                                    </button>
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    {/* Real-Time Upload Progress Bar */}
                                    {uploadProgress !== null && (
                                        <div className="space-y-1">
                                            <div className="flex items-center justify-between text-[11px] font-medium">
                                                <span className="text-brand-600 dark:text-brand-400">Uploading media &amp; attachments...</span>
                                                <span className="font-mono">{uploadProgress}%</span>
                                            </div>
                                            <div className="bg-muted h-1.5 overflow-hidden rounded-full">
                                                <div
                                                    className="bg-brand-600 h-full rounded-full transition-all"
                                                    style={{ width: `${uploadProgress}%` }}
                                                />
                                            </div>
                                        </div>
                                    )}

                                    <div className="flex items-end gap-2">
                                        <input
                                            ref={fileInputRef}
                                            type="file"
                                            multiple
                                            accept="image/*,video/*,audio/*,.pdf,.doc,.docx,.xls,.xlsx,.ppt,.pptx,.txt,.csv,.md,.json,.zip,.rar,.7z,.psd,.ai,.fig"
                                            className="hidden"
                                            onChange={(e) => {
                                                const picked = Array.from(e.target.files ?? []);
                                                addPickedFiles(picked);
                                                e.target.value = '';
                                            }}
                                        />
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            onClick={() => fileInputRef.current?.click()}
                                            aria-label="Attach files (Images, Videos, PDFs, Docs)"
                                            title="Attach Images, Videos, PDFs, or Documents (up to 50 MB)"
                                        >
                                            <Paperclip className="size-4" />
                                        </Button>

                                        <Textarea
                                            rows={1}
                                            value={body}
                                            onChange={(e) => setBody(e.target.value)}
                                            onPaste={(e) => {
                                                const pastedFiles = Array.from(e.clipboardData?.files ?? []);
                                                if (pastedFiles.length > 0) {
                                                    addPickedFiles(pastedFiles);
                                                }
                                            }}
                                            placeholder="Write a message, drop files, or paste an image... (Ctrl+Enter to send)"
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

            {/* Full-Screen Image Lightbox & In-App PDF Viewer Dialog */}
            <Dialog open={!!previewAttachment} onOpenChange={(o) => !o && setPreviewAttachment(null)}>
                <DialogContent className="sm:max-w-4xl">
                    {previewAttachment && (
                        <>
                            <DialogHeader>
                                <DialogTitle className="flex items-center justify-between gap-3 pr-6 text-sm sm:text-base">
                                    <span className="truncate">{previewAttachment.original_name}</span>
                                    <Button size="sm" variant="outline" asChild>
                                        <a href={previewAttachment.download_url}>
                                            <Download className="size-3.5" /> Download (
                                            {previewAttachment.human_size ?? formatBytesClient(previewAttachment.size_bytes)})
                                        </a>
                                    </Button>
                                </DialogTitle>
                                <DialogDescription className="sr-only">Inline preview for {previewAttachment.original_name}</DialogDescription>
                            </DialogHeader>

                            <div className="mt-2 flex max-h-[75vh] items-center justify-center overflow-hidden rounded-xl border bg-black/5 dark:bg-black/40">
                                {inferKind(previewAttachment) === 'image' ? (
                                    <img
                                        src={previewAttachment.preview_url ?? previewAttachment.download_url}
                                        alt={previewAttachment.original_name}
                                        className="max-h-[72vh] w-auto object-contain"
                                    />
                                ) : inferKind(previewAttachment) === 'pdf' ? (
                                    <iframe
                                        src={previewAttachment.preview_url ?? previewAttachment.download_url}
                                        title={previewAttachment.original_name}
                                        className="h-[72vh] w-full border-0"
                                    />
                                ) : (
                                    <video
                                        src={previewAttachment.preview_url ?? previewAttachment.download_url}
                                        controls
                                        className="max-h-[72vh] w-full"
                                    />
                                )}
                            </div>
                        </>
                    )}
                </DialogContent>
            </Dialog>

            {/* Shared Media & Files Drawer Dialog */}
            <Dialog open={sharedFilesOpen} onOpenChange={setSharedFilesOpen}>
                <DialogContent className="sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <FolderOpen className="text-brand-600 size-5" />
                            Shared Media, Videos, PDFs &amp; Files ({allSharedAttachments.length})
                        </DialogTitle>
                        <DialogDescription>All attachments exchanged in this conversation.</DialogDescription>
                    </DialogHeader>

                    <div className="max-h-[60vh] space-y-2.5 overflow-y-auto py-2">
                        {allSharedAttachments.map((item, i) => {
                            const kind = inferKind(item.attachment);
                            const sizeLabel = item.attachment.human_size ?? formatBytesClient(item.attachment.size_bytes);
                            return (
                                <div key={`${item.messageId}-${i}`} className="flex items-center justify-between gap-3 rounded-xl border p-3 text-xs">
                                    <div className="flex min-w-0 items-center gap-3">
                                        {kind === 'image' ? (
                                            <img
                                                src={item.attachment.preview_url ?? item.attachment.download_url}
                                                alt={item.attachment.original_name}
                                                loading="lazy"
                                                className="size-11 shrink-0 rounded-lg object-cover"
                                            />
                                        ) : (
                                            <div className="bg-brand-500/10 text-brand-600 dark:text-brand-400 flex size-11 shrink-0 items-center justify-center rounded-lg">
                                                {kind === 'video' ? (
                                                    <Film className="size-5" />
                                                ) : kind === 'pdf' ? (
                                                    <FileText className="size-5 text-rose-500" />
                                                ) : kind === 'audio' ? (
                                                    <FileAudio className="size-5" />
                                                ) : (
                                                    <FileArchive className="size-5" />
                                                )}
                                            </div>
                                        )}
                                        <div className="min-w-0">
                                            <p className="truncate font-semibold">{item.attachment.original_name}</p>
                                            <p className="text-muted-foreground text-[11px]">
                                                Shared by {item.senderName} · {sizeLabel} · {kind.toUpperCase()}
                                            </p>
                                        </div>
                                    </div>

                                    <div className="flex shrink-0 items-center gap-1.5">
                                        {(kind === 'image' || kind === 'pdf' || kind === 'video') && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                className="h-7 text-xs"
                                                onClick={() => {
                                                    setSharedFilesOpen(false);
                                                    setPreviewAttachment(item.attachment);
                                                }}
                                            >
                                                <Eye className="size-3.5" /> Preview
                                            </Button>
                                        )}
                                        <Button size="sm" variant="secondary" className="h-7 text-xs" asChild>
                                            <a href={item.attachment.download_url}>
                                                <Download className="size-3.5" /> Download
                                            </a>
                                        </Button>
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
