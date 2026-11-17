import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type SupportTicketReplyItem, type SupportTicketSummary } from '@/types/support';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Download, Send } from 'lucide-react';

export default function MemberTicketShow({
    ticket,
    replies,
    canReply,
}: {
    ticket: SupportTicketSummary;
    replies: SupportTicketReplyItem[];
    canReply: boolean;
}) {
    const form = useForm<{ body: string; attachments: File[] }>({
        body: '',
        attachments: [],
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Support Tickets', href: '/tickets' },
        { title: ticket.ticket_number, href: `/tickets/${ticket.id}` },
    ];

    const submitReply = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('tickets.replies.store', ticket.id), {
            forceFormData: true,
            onSuccess: () => form.reset(),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={`Ticket ${ticket.ticket_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <Link href={route('tickets.index')} className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium">
                    <ArrowLeft className="size-3.5" /> Back to My Tickets
                </Link>

                <Card>
                    <CardHeader className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2 text-xs">
                            <span className="font-mono font-semibold">{ticket.ticket_number}</span>
                            <Badge variant="secondary">{ticket.status_label}</Badge>
                            <Badge variant="outline">{ticket.priority_label}</Badge>
                            <span className="text-muted-foreground">{ticket.category_label}</span>
                        </div>
                        <CardTitle className="font-display text-xl font-bold">{ticket.subject}</CardTitle>
                        <div className="text-muted-foreground flex flex-wrap gap-4 text-xs">
                            <span>Agent: {ticket.assigned_agent?.name ?? 'Pending assignment'}</span>
                            {ticket.related_order && (
                                <Link href={route('orders.show', ticket.related_order.id)} className="text-brand-600 underline">
                                    Order {ticket.related_order.order_number}
                                </Link>
                            )}
                            {ticket.related_contract && (
                                <Link href={route('contracts.show', ticket.related_contract.id)} className="text-brand-600 underline">
                                    Contract {ticket.related_contract.contract_number}
                                </Link>
                            )}
                        </div>
                    </CardHeader>
                </Card>

                <div className="space-y-3">
                    {replies.map((r) => (
                        <Card key={r.id} className={r.author_role === 'agent' ? 'border-brand-500/35 bg-brand-500/5' : ''}>
                            <CardContent className="space-y-3 p-4 text-sm">
                                <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                    <div className="flex items-center gap-2">
                                        <span className="font-semibold">{r.author_name}</span>
                                        <Badge variant="outline" className="text-[10px] capitalize">
                                            {r.author_role}
                                        </Badge>
                                    </div>
                                    <span className="text-muted-foreground">
                                        {r.created_at ? new Date(r.created_at).toLocaleString() : ''}
                                    </span>
                                </div>
                                <p className="whitespace-pre-wrap leading-relaxed">{r.body}</p>
                                {r.attachments.length > 0 && (
                                    <div className="flex flex-wrap gap-2 pt-1">
                                        {r.attachments.map((file, idx) => (
                                            <a
                                                key={idx}
                                                href={file.download_url}
                                                className="border-border hover:border-brand-500/50 inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs"
                                            >
                                                <Download className="size-3.5" />
                                                {file.original_name}
                                            </a>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {canReply ? (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Add a Reply</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitReply} className="space-y-3">
                                <Textarea
                                    rows={4}
                                    required
                                    value={form.data.body}
                                    onChange={(e) => form.setData('body', e.target.value)}
                                    placeholder="Share an update or attach additional details..."
                                />
                                {form.errors.body && <p className="text-xs text-rose-500">{form.errors.body}</p>}
                                <div className="space-y-1">
                                    <Label htmlFor="reply-files" className="text-xs">
                                        Attachments (optional)
                                    </Label>
                                    <Input
                                        id="reply-files"
                                        type="file"
                                        multiple
                                        onChange={(e) => form.setData('attachments', Array.from(e.target.files ?? []))}
                                    />
                                </div>
                                <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                    <Send className="size-4" /> Send Reply
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                ) : (
                    <Card className="border-dashed p-5 text-center text-sm">
                        <p className="text-muted-foreground">This ticket is closed. Open a new ticket from My Tickets if you need further help.</p>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
