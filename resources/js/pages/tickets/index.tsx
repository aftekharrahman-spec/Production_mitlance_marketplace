import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type SupportTicketSummary } from '@/types/support';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowRight, LifeBuoy, Plus, Ticket } from 'lucide-react';
import { useState } from 'react';

interface OptionItem {
    value: string;
    label: string;
}

interface RefOption {
    id: number;
    label: string;
}

interface Props {
    tickets: SupportTicketSummary[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
    options: {
        categories: OptionItem[];
        priorities: OptionItem[];
        orders: RefOption[];
        contracts: RefOption[];
    };
    prefill: { order_id: string; contract_id: string };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Support Tickets', href: '/tickets' }];

export default function MemberTicketsIndex({ tickets, pagination, options, prefill }: Props) {
    const [showCreate, setShowCreate] = useState(Boolean(prefill.order_id || prefill.contract_id));

    const form = useForm<{
        subject: string;
        category: string;
        priority: string;
        related_order_id: string;
        related_contract_id: string;
        body: string;
        attachments: File[];
    }>({
        subject: '',
        category: prefill.order_id ? 'order_issue' : prefill.contract_id ? 'contract_dispute' : 'general',
        priority: 'normal',
        related_order_id: prefill.order_id,
        related_contract_id: prefill.contract_id,
        body: '',
        attachments: [],
    });

    const submitTicket = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            related_order_id: data.related_order_id ? Number(data.related_order_id) : null,
            related_contract_id: data.related_contract_id ? Number(data.related_contract_id) : null,
        }));
        form.post(route('tickets.store'), {
            forceFormData: true,
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Support Tickets" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">My Support Tickets</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Track SLA response guarantees or open a private ticket with our Support Desk.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('help.index')}>
                                <LifeBuoy className="size-4" /> Help Center
                            </Link>
                        </Button>
                        <Button size="sm" onClick={() => setShowCreate((v) => !v)} className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Plus className="size-4" /> {showCreate ? 'Close Form' : 'New Support Ticket'}
                        </Button>
                    </div>
                </div>

                {showCreate && (
                    <Card className="border-brand-500/30">
                        <CardHeader>
                            <CardTitle className="text-lg">Submit a Support Request</CardTitle>
                            <CardDescription>Include order or contract details so an agent can inspect your case immediately.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitTicket} className="space-y-4">
                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="space-y-1.5 md:col-span-2">
                                        <Label htmlFor="ticket-subject">Subject</Label>
                                        <Input
                                            id="ticket-subject"
                                            required
                                            value={form.data.subject}
                                            onChange={(e) => form.setData('subject', e.target.value)}
                                            placeholder="Brief summary of the issue"
                                        />
                                        {form.errors.subject && <p className="text-xs text-rose-500">{form.errors.subject}</p>}
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="ticket-priority">Priority</Label>
                                        <select
                                            id="ticket-priority"
                                            value={form.data.priority}
                                            onChange={(e) => form.setData('priority', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        >
                                            {options.priorities.map((p) => (
                                                <option key={p.value} value={p.value}>
                                                    {p.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>

                                <div className="grid gap-4 md:grid-cols-3">
                                    <div className="space-y-1.5">
                                        <Label htmlFor="ticket-category">Category</Label>
                                        <select
                                            id="ticket-category"
                                            value={form.data.category}
                                            onChange={(e) => form.setData('category', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        >
                                            {options.categories.map((c) => (
                                                <option key={c.value} value={c.value}>
                                                    {c.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="ticket-order">Linked Order (Optional)</Label>
                                        <select
                                            id="ticket-order"
                                            value={form.data.related_order_id}
                                            onChange={(e) => form.setData('related_order_id', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        >
                                            <option value="">None</option>
                                            {options.orders.map((o) => (
                                                <option key={o.id} value={o.id}>
                                                    {o.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label htmlFor="ticket-contract">Linked Contract (Optional)</Label>
                                        <select
                                            id="ticket-contract"
                                            value={form.data.related_contract_id}
                                            onChange={(e) => form.setData('related_contract_id', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        >
                                            <option value="">None</option>
                                            {options.contracts.map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.label}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ticket-body">Message</Label>
                                    <Textarea
                                        id="ticket-body"
                                        rows={4}
                                        required
                                        value={form.data.body}
                                        onChange={(e) => form.setData('body', e.target.value)}
                                        placeholder="Describe what happened, expected outcome, and any relevant timeline..."
                                    />
                                    {form.errors.body && <p className="text-xs text-rose-500">{form.errors.body}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="ticket-files">Attachments (Screenshots / PDFs, up to 5 files)</Label>
                                    <Input
                                        id="ticket-files"
                                        type="file"
                                        multiple
                                        onChange={(e) => form.setData('attachments', Array.from(e.target.files ?? []))}
                                    />
                                </div>

                                <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                    {form.processing ? 'Submitting...' : 'Submit Ticket'}
                                </Button>
                            </form>
                        </CardContent>
                    </Card>
                )}

                {tickets.length === 0 ? (
                    <Card className="border-dashed p-12 text-center">
                        <Ticket className="text-muted-foreground/60 mx-auto mb-3 size-9" />
                        <p className="font-semibold">No support tickets yet</p>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Need help with an escrow order, milestone, or verification? Create a ticket anytime.
                        </p>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {tickets.map((t) => (
                            <Link key={t.id} href={route('tickets.show', t.id)} className="block">
                                <Card className="hover:border-brand-500/40 transition-colors">
                                    <CardContent className="flex flex-wrap items-center justify-between gap-4 p-5">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="font-mono font-semibold">{t.ticket_number}</span>
                                                <Badge variant="secondary">{t.status_label}</Badge>
                                                <Badge variant="outline">{t.priority_label}</Badge>
                                                <span className="text-muted-foreground">{t.category_label}</span>
                                            </div>
                                            <p className="text-base font-bold">{t.subject}</p>
                                            <p className="text-muted-foreground text-xs">
                                                {t.assigned_agent ? `Assigned to ${t.assigned_agent.name}` : 'Waiting for agent assignment'}
                                                {t.related_order ? ` · Order ${t.related_order.order_number}` : ''}
                                                {t.related_contract ? ` · Contract ${t.related_contract.contract_number}` : ''}
                                            </p>
                                        </div>
                                        <ArrowRight className="text-muted-foreground size-4 shrink-0" />
                                    </CardContent>
                                </Card>
                            </Link>
                        ))}
                    </div>
                )}

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between text-xs">
                        <span className="text-muted-foreground">
                            Page {pagination.current_page} of {pagination.last_page} ({pagination.total} tickets)
                        </span>
                        <div className="flex gap-2">
                            {pagination.prev_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.prev_url}>Previous</Link>
                                </Button>
                            )}
                            {pagination.next_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.next_url}>Next</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
