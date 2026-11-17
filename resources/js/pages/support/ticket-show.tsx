import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type CannedReplyItem, type SupportTicketReplyItem, type SupportTicketSummary } from '@/types/support';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Clock, Download, ExternalLink, Lock, Send, Sparkles, UserCheck } from 'lucide-react';
import { useState } from 'react';

interface AgentOption {
    id: number;
    name: string;
    email: string;
}

interface StatusOption {
    value: string;
    label: string;
}

interface Props {
    ticket: SupportTicketSummary;
    customerDetail: { id: number; name: string; username: string | null; email: string; status: string };
    relatedOrderDetail: { id: number; order_number: string; title: string; status: string; total_cents: number } | null;
    relatedContractDetail: { id: number; contract_number: string; title: string; status: string; agreed_amount_cents: number } | null;
    replies: SupportTicketReplyItem[];
    cannedReplies: CannedReplyItem[];
    agents: AgentOption[];
    statuses: StatusOption[];
    priorities: StatusOption[];
}

export default function SupportTicketShow({
    ticket,
    customerDetail,
    relatedOrderDetail,
    relatedContractDetail,
    replies,
    cannedReplies,
    agents,
    statuses,
    priorities,
}: Props) {
    const [selectedCanned, setSelectedCanned] = useState('');

    const replyForm = useForm<{
        body: string;
        is_internal_note: boolean;
        next_status: string;
        attachments: File[];
    }>({
        body: '',
        is_internal_note: false,
        next_status: 'waiting_on_customer',
        attachments: [],
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Support Desk', href: '/support' },
        { title: 'Tickets', href: '/support/tickets' },
        { title: ticket.ticket_number, href: `/support/tickets/${ticket.id}` },
    ];

    const applyCanned = (id: string) => {
        setSelectedCanned(id);
        const match = cannedReplies.find((c) => String(c.id) === id);
        if (match) {
            replyForm.setData('body', replyForm.data.body ? `${replyForm.data.body}\n\n${match.body}` : match.body);
        }
    };

    const submitReply = (e: React.FormEvent) => {
        e.preventDefault();
        replyForm.post(route('support.tickets.replies.store', ticket.id), {
            forceFormData: true,
            onSuccess: () => {
                replyForm.setData('body', '');
                replyForm.setData('attachments', []);
                setSelectedCanned('');
            },
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title={`Ticket ${ticket.ticket_number} · Support`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <Link
                    href={route('support.tickets.index')}
                    className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
                >
                    <ArrowLeft className="size-3.5" /> Back to Queue
                </Link>

                <div className="grid gap-6 lg:grid-cols-12">
                    <div className="space-y-4 lg:col-span-8">
                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <span className="font-mono font-semibold">{ticket.ticket_number}</span>
                                    <Badge variant="secondary">{ticket.status_label}</Badge>
                                    <Badge variant="outline">{ticket.priority_label}</Badge>
                                    <Badge variant="outline">SLA: {ticket.sla_status.replace('_', ' ')}</Badge>
                                    <span className="text-muted-foreground">{ticket.category_label}</span>
                                </div>
                                <CardTitle className="font-display mt-2 text-xl font-bold">{ticket.subject}</CardTitle>
                            </CardHeader>
                        </Card>

                        <div className="space-y-3">
                            {replies.map((r) => (
                                <Card
                                    key={r.id}
                                    className={
                                        r.is_internal_note
                                            ? 'border-amber-500/40 bg-amber-500/10'
                                            : r.author_role === 'agent'
                                              ? 'border-brand-500/30 bg-brand-500/5'
                                              : ''
                                    }
                                >
                                    <CardContent className="space-y-2.5 p-4 text-sm">
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div className="flex items-center gap-2">
                                                <span className="font-semibold">{r.author_name}</span>
                                                <Badge variant="outline" className="text-[10px] capitalize">
                                                    {r.author_role}
                                                </Badge>
                                                {r.is_internal_note && (
                                                    <Badge className="gap-1 bg-amber-600 text-[10px] text-white">
                                                        <Lock className="size-2.5" /> Internal Staff Note
                                                    </Badge>
                                                )}
                                            </div>
                                            <span className="text-muted-foreground">
                                                {r.created_at ? new Date(r.created_at).toLocaleString() : ''}
                                            </span>
                                        </div>
                                        <p className="leading-relaxed whitespace-pre-wrap">{r.body}</p>
                                        {r.attachments.length > 0 && (
                                            <div className="flex flex-wrap gap-2 pt-1">
                                                {r.attachments.map((f, idx) => (
                                                    <a
                                                        key={idx}
                                                        href={f.download_url}
                                                        className="border-border hover:border-brand-500/50 inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1 text-xs"
                                                    >
                                                        <Download className="size-3.5" />
                                                        {f.original_name}
                                                    </a>
                                                ))}
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            ))}
                        </div>

                        <Card>
                            <CardHeader>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <CardTitle className="text-base">Respond or Add Internal Note</CardTitle>
                                    {cannedReplies.length > 0 && (
                                        <div className="flex items-center gap-2">
                                            <Sparkles className="text-brand-500 size-3.5" />
                                            <select
                                                value={selectedCanned}
                                                onChange={(e) => applyCanned(e.target.value)}
                                                className="border-input bg-background h-8 rounded-md border px-2 text-xs"
                                            >
                                                <option value="">Insert Canned Reply...</option>
                                                {cannedReplies.map((cr) => (
                                                    <option key={cr.id} value={cr.id}>
                                                        {cr.shortcut} — {cr.title}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                    )}
                                </div>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submitReply} className="space-y-3">
                                    <Textarea
                                        rows={4}
                                        required
                                        value={replyForm.data.body}
                                        onChange={(e) => replyForm.setData('body', e.target.value)}
                                        placeholder={
                                            replyForm.data.is_internal_note
                                                ? 'Write a private staff-only note (hidden from customer)...'
                                                : 'Write your reply to the customer...'
                                        }
                                    />

                                    <div className="flex flex-wrap items-center justify-between gap-3">
                                        <label className="flex items-center gap-2 text-xs font-medium">
                                            <Checkbox
                                                checked={replyForm.data.is_internal_note}
                                                onCheckedChange={(checked) => replyForm.setData('is_internal_note', Boolean(checked))}
                                            />
                                            <span>Post as Internal Staff Note (hidden from customer)</span>
                                        </label>

                                        {!replyForm.data.is_internal_note && (
                                            <div className="flex items-center gap-2 text-xs">
                                                <span className="text-muted-foreground">Status after reply:</span>
                                                <select
                                                    value={replyForm.data.next_status}
                                                    onChange={(e) => replyForm.setData('next_status', e.target.value)}
                                                    className="border-input bg-background h-8 rounded-md border px-2 text-xs"
                                                >
                                                    <option value="waiting_on_customer">Waiting on Customer</option>
                                                    <option value="in_progress">In Progress</option>
                                                    <option value="resolved">Mark Resolved</option>
                                                    <option value="closed">Close Ticket</option>
                                                </select>
                                            </div>
                                        )}
                                    </div>

                                    <div className="space-y-1">
                                        <Label className="text-xs">Attachments</Label>
                                        <Input
                                            type="file"
                                            multiple
                                            onChange={(e) => replyForm.setData('attachments', Array.from(e.target.files ?? []))}
                                        />
                                    </div>

                                    <Button type="submit" disabled={replyForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                        <Send className="size-4" />
                                        {replyForm.data.is_internal_note ? 'Save Internal Note' : 'Send Public Reply'}
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>

                    <div className="space-y-4 lg:col-span-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-sm">Assignment &amp; Triage</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-xs">
                                <div className="space-y-1.5">
                                    <Label className="text-xs">Assigned Agent</Label>
                                    <div className="flex gap-2">
                                        <select
                                            value={ticket.assigned_agent?.id ? String(ticket.assigned_agent.id) : ''}
                                            onChange={(e) =>
                                                router.post(route('support.tickets.assign', ticket.id), {
                                                    assigned_agent_id: e.target.value ? Number(e.target.value) : null,
                                                })
                                            }
                                            className="border-input bg-background h-9 flex-1 rounded-md border px-2 text-xs"
                                        >
                                            <option value="">Unassigned</option>
                                            {agents.map((a) => (
                                                <option key={a.id} value={a.id}>
                                                    {a.name}
                                                </option>
                                            ))}
                                        </select>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => router.post(route('support.tickets.assign', ticket.id), { claim: true })}
                                        >
                                            <UserCheck className="size-3.5" /> Me
                                        </Button>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs">Status</Label>
                                    <select
                                        value={ticket.status}
                                        onChange={(e) => router.patch(route('support.tickets.update', ticket.id), { status: e.target.value })}
                                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                    >
                                        {statuses.map((s) => (
                                            <option key={s.value} value={s.value}>
                                                {s.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs">Priority</Label>
                                    <select
                                        value={ticket.priority}
                                        onChange={(e) => router.patch(route('support.tickets.update', ticket.id), { priority: e.target.value })}
                                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                    >
                                        {priorities.map((p) => (
                                            <option key={p.value} value={p.value}>
                                                {p.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>

                                <div className="bg-muted/40 space-y-1.5 rounded-lg border p-3">
                                    <p className="flex items-center gap-1.5 font-semibold">
                                        <Clock className="size-3.5" /> SLA Timers
                                    </p>
                                    <p className="text-muted-foreground">
                                        First Response Due:{' '}
                                        {ticket.first_response_due_at ? new Date(ticket.first_response_due_at).toLocaleString() : 'N/A'}
                                    </p>
                                    <p className="text-muted-foreground">
                                        Resolution Due: {ticket.resolution_due_at ? new Date(ticket.resolution_due_at).toLocaleString() : 'N/A'}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="text-sm">Customer 360°</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2 text-xs">
                                <p className="font-semibold">{customerDetail.name}</p>
                                <p className="text-muted-foreground">{customerDetail.email}</p>
                                <p className="text-muted-foreground capitalize">Account: {customerDetail.status}</p>
                                <Button size="sm" variant="outline" asChild className="mt-2 w-full">
                                    <Link href={route('support.users.show', customerDetail.id)}>
                                        Open Customer 360° <ExternalLink className="size-3.5" />
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>

                        {relatedOrderDetail && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-sm">Linked Order (Read-Only)</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2 text-xs">
                                    <p className="font-mono font-semibold">{relatedOrderDetail.order_number}</p>
                                    <p>{relatedOrderDetail.title}</p>
                                    <Badge variant="outline">{relatedOrderDetail.status}</Badge>
                                    <Button size="sm" variant="outline" asChild className="mt-2 w-full">
                                        <Link href={route('support.orders.show', relatedOrderDetail.id)}>
                                            Inspect Order Read-Only <ExternalLink className="size-3.5" />
                                        </Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        {relatedContractDetail && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-sm">Linked Contract (Read-Only)</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-2 text-xs">
                                    <p className="font-mono font-semibold">{relatedContractDetail.contract_number}</p>
                                    <p>{relatedContractDetail.title}</p>
                                    <Badge variant="outline">{relatedContractDetail.status}</Badge>
                                    <Button size="sm" variant="outline" asChild className="mt-2 w-full">
                                        <Link href={route('support.contracts.show', relatedContractDetail.id)}>
                                            Inspect Contract Read-Only <ExternalLink className="size-3.5" />
                                        </Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
