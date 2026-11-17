import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type CannedReplyItem, type SupportTicketSummary } from '@/types/support';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { ArrowRight, MessageSquarePlus, Search, Trash2, UserCheck } from 'lucide-react';
import { useState } from 'react';

interface OptionItem {
    value: string;
    label: string;
}

interface Props {
    filters: { queue: string; priority: string; category: string; q: string };
    summary: { active_count: number; unassigned_count: number; mine_count: number; breached_count: number };
    tickets: SupportTicketSummary[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
    cannedReplies: CannedReplyItem[];
    categories: OptionItem[];
    priorities: OptionItem[];
}

const SLA_STYLES: Record<string, string> = {
    breached: 'border-rose-500/40 bg-rose-500/12 text-rose-700 dark:text-rose-300',
    at_risk: 'border-amber-500/40 bg-amber-500/12 text-amber-700 dark:text-amber-300',
    on_track: 'border-emerald-500/40 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
    met: 'border-border bg-muted text-muted-foreground',
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Support Desk', href: '/support' },
    { title: 'Tickets', href: '/support/tickets' },
];

export default function SupportTicketsIndex({ filters, summary, tickets, pagination, cannedReplies, categories, priorities }: Props) {
    const [q, setQ] = useState(filters.q);
    const [showCanned, setShowCanned] = useState(false);

    const cannedForm = useForm({
        title: '',
        shortcut: '/',
        category: 'general',
        body: '',
    });

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(
            route('support.tickets.index'),
            { ...filters, q: q.trim(), ...patch },
            { preserveState: true },
        );
    };

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilter({});
    };

    const saveCanned = (e: React.FormEvent) => {
        e.preventDefault();
        cannedForm.post(route('support.canned-replies.store'), {
            onSuccess: () => cannedForm.reset(),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="Support Ticket Queue" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Support Ticket Queue</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage SLAs, claim unassigned customer requests, post internal notes, and standardize canned replies.
                        </p>
                    </div>
                    <Button variant="outline" size="sm" onClick={() => setShowCanned((v) => !v)}>
                        <MessageSquarePlus className="size-4" />
                        {showCanned ? 'Hide Canned Replies' : `Manage Canned Replies (${cannedReplies.length})`}
                    </Button>
                </div>

                {showCanned && (
                    <Card className="border-brand-500/30">
                        <CardHeader>
                            <CardTitle className="text-base">Canned Replies Library</CardTitle>
                            <CardDescription>Reusable templates available in both Ticket Replies and Live Support Chat.</CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-6 lg:grid-cols-2">
                            <form onSubmit={saveCanned} className="space-y-3">
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="space-y-1">
                                        <Label className="text-xs">Title</Label>
                                        <Input
                                            required
                                            value={cannedForm.data.title}
                                            onChange={(e) => cannedForm.setData('title', e.target.value)}
                                            placeholder="e.g. Refund SLA ETA"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Shortcut</Label>
                                        <Input
                                            required
                                            value={cannedForm.data.shortcut}
                                            onChange={(e) => cannedForm.setData('shortcut', e.target.value)}
                                            placeholder="/refund-eta"
                                        />
                                        {cannedForm.errors.shortcut && <p className="text-xs text-rose-500">{cannedForm.errors.shortcut}</p>}
                                    </div>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Category</Label>
                                    <select
                                        value={cannedForm.data.category}
                                        onChange={(e) => cannedForm.setData('category', e.target.value)}
                                        className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                    >
                                        {categories.map((c) => (
                                            <option key={c.value} value={c.value}>
                                                {c.label}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Template Body</Label>
                                    <Textarea
                                        rows={3}
                                        required
                                        value={cannedForm.data.body}
                                        onChange={(e) => cannedForm.setData('body', e.target.value)}
                                        placeholder="Standard agent response text..."
                                    />
                                </div>
                                <Button type="submit" size="sm" disabled={cannedForm.processing} className="bg-brand-600 text-white">
                                    Save Canned Reply
                                </Button>
                            </form>

                            <div className="max-h-72 space-y-2 overflow-y-auto pr-1 text-xs">
                                {cannedReplies.map((cr) => (
                                    <div key={cr.id} className="border-border/80 flex items-start justify-between gap-2 rounded-lg border p-3">
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <Badge variant="secondary" className="font-mono text-[10px]">
                                                    {cr.shortcut}
                                                </Badge>
                                                <span className="font-semibold">{cr.title}</span>
                                            </div>
                                            <p className="text-muted-foreground mt-1 line-clamp-2">{cr.body}</p>
                                        </div>
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => router.delete(route('support.canned-replies.destroy', cr.id))}
                                            aria-label="Delete canned reply"
                                        >
                                            <Trash2 className="size-3.5 text-rose-500" />
                                        </Button>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="flex flex-wrap items-center gap-2">
                    {[
                        { key: 'active', label: `All Active (${summary.active_count})` },
                        { key: 'unassigned', label: `Unassigned (${summary.unassigned_count})` },
                        { key: 'mine', label: `Assigned to Me (${summary.mine_count})` },
                        { key: 'breached', label: `SLA Breached (${summary.breached_count})` },
                        { key: 'resolved', label: 'Resolved' },
                        { key: 'closed', label: 'Closed' },
                    ].map((tab) => (
                        <Button
                            key={tab.key}
                            type="button"
                            size="sm"
                            variant={filters.queue === tab.key ? 'default' : 'outline'}
                            onClick={() => applyFilter({ queue: tab.key })}
                        >
                            {tab.label}
                        </Button>
                    ))}
                </div>

                <form onSubmit={submitSearch} className="flex flex-wrap items-center gap-2">
                    <div className="relative min-w-[240px] flex-1">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search TKT-..., subject, customer name or email..."
                            className="pl-9"
                        />
                    </div>
                    <select
                        value={filters.priority}
                        onChange={(e) => applyFilter({ priority: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Priorities</option>
                        {priorities.map((p) => (
                            <option key={p.value} value={p.value}>
                                {p.label}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.category}
                        onChange={(e) => applyFilter({ category: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Categories</option>
                        {categories.map((c) => (
                            <option key={c.value} value={c.value}>
                                {c.label}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" variant="secondary" size="sm">
                        Filter
                    </Button>
                </form>

                {tickets.length === 0 ? (
                    <Card className="border-dashed p-10 text-center text-sm">
                        <p className="font-semibold">No tickets match this filter.</p>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {tickets.map((t) => (
                            <Card key={t.id} className="hover:border-brand-500/40 transition-colors">
                                <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <span className="font-mono font-semibold">{t.ticket_number}</span>
                                            <Badge variant="secondary">{t.status_label}</Badge>
                                            <Badge variant="outline">{t.priority_label}</Badge>
                                            <Badge variant="outline" className={SLA_STYLES[t.sla_status] ?? SLA_STYLES.on_track}>
                                                SLA: {t.sla_status.replace('_', ' ')}
                                            </Badge>
                                            <span className="text-muted-foreground">{t.category_label}</span>
                                        </div>
                                        <Link href={route('support.tickets.show', t.id)} className="hover:text-brand-600 block truncate font-bold">
                                            {t.subject}
                                        </Link>
                                        <p className="text-muted-foreground text-xs">
                                            Customer: {t.customer.name} ({t.customer.email}) ·{' '}
                                            {t.assigned_agent ? `Assigned: ${t.assigned_agent.name}` : 'Unassigned'}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {!t.assigned_agent && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                onClick={() => router.post(route('support.tickets.assign', t.id), { claim: true })}
                                            >
                                                <UserCheck className="size-3.5" /> Claim
                                            </Button>
                                        )}
                                        <Button size="sm" asChild className="bg-brand-600 text-white hover:bg-brand-700">
                                            <Link href={route('support.tickets.show', t.id)}>
                                                Open <ArrowRight className="size-3.5" />
                                            </Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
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
