import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Lock } from 'lucide-react';

interface MessageItem {
    id: number;
    sender_name: string;
    type: string;
    body: string | null;
    is_flagged: boolean;
    flag_reasons: string[];
    created_at: string | null;
}

interface Props {
    conversation: {
        id: number;
        participant_one: { id: number; name: string; username: string | null; email: string };
        participant_two: { id: number; name: string; username: string | null; email: string };
        context_gig: { title: string } | null;
    };
    messages: MessageItem[];
}

export default function SupportConversationShow({ conversation, messages }: Props) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Support Desk', href: '/support' },
        { title: 'User Lookup', href: '/support/users' },
        { title: `Conversation #${conversation.id}`, href: `/support/conversations/${conversation.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title={`Inspect Conversation #${conversation.id}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/35 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-200">
                    <span className="inline-flex items-center gap-1.5 font-semibold">
                        <Lock className="size-3.5" /> Read-Only Support Inspection · Staff cannot post into private member threads.
                    </span>
                    <div className="flex items-center gap-3">
                        <Link href={route('support.users.show', conversation.participant_one.id)} className="underline">
                            {conversation.participant_one.name} 360°
                        </Link>
                        <Link href={route('support.users.show', conversation.participant_two.id)} className="underline">
                            {conversation.participant_two.name} 360°
                        </Link>
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <div className="flex items-center justify-between gap-2">
                            <CardTitle className="font-display text-lg">
                                {conversation.participant_one.name} ↔ {conversation.participant_two.name}
                            </CardTitle>
                            <Link
                                href={route('support.users.show', conversation.participant_one.id)}
                                className="text-muted-foreground inline-flex items-center gap-1 text-xs hover:underline"
                            >
                                <ArrowLeft className="size-3.5" /> Back to Customer 360°
                            </Link>
                        </div>
                        {conversation.context_gig && <p className="text-muted-foreground text-xs">Context Gig: {conversation.context_gig.title}</p>}
                    </CardHeader>
                    <CardContent className="space-y-3">
                        {messages.length === 0 ? (
                            <p className="text-muted-foreground text-sm">No messages in this conversation.</p>
                        ) : (
                            messages.map((m) => (
                                <div key={m.id} className="border-border/70 space-y-1.5 rounded-xl border p-3.5 text-sm">
                                    <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                        <div className="flex items-center gap-2">
                                            <span className="font-semibold">{m.sender_name}</span>
                                            <Badge variant="outline" className="text-[10px]">
                                                {m.type}
                                            </Badge>
                                            {m.is_flagged && (
                                                <Badge variant="destructive" className="gap-1 text-[10px]">
                                                    <AlertTriangle className="size-2.5" /> Flagged: {m.flag_reasons.join(', ')}
                                                </Badge>
                                            )}
                                        </div>
                                        <span className="text-muted-foreground">{m.created_at ? new Date(m.created_at).toLocaleString() : ''}</span>
                                    </div>
                                    <p className="leading-relaxed whitespace-pre-wrap">{m.body ?? '[Attachment / Offer]'}</p>
                                </div>
                            ))
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
