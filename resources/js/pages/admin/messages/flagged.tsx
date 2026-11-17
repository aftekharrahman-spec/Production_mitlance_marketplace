import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, ChevronLeft, ChevronRight, ShieldAlert } from 'lucide-react';

interface FlaggedMessageRow {
    id: number;
    body: string | null;
    type: string;
    flag_reasons: string[];
    flag_resolution: string | null;
    reviewed_at: string | null;
    reviewer_name: string | null;
    created_at: string | null;
    sender: { id: number; name: string; username: string | null; email: string };
    recipient: { id: number; name: string; username: string | null };
}

interface Props {
    statusFilter: string;
    pendingCount: number;
    messages: FlaggedMessageRow[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
}

export default function AdminFlaggedMessages({ statusFilter, pendingCount, messages, pagination }: Props) {
    const resolveFlag = (id: number, resolution: 'dismissed' | 'warned') => {
        router.post(route('admin.messages.resolve', id), { resolution }, { preserveScroll: true });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Admin Console', href: route('admin.dashboard') },
                { title: 'Flagged Messages', href: route('admin.messages.flagged') },
            ]}
            panel="admin"
        >
            <Head title="Flagged Messages Queue" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Anti-Circumvention Moderation Queue</h1>
                        <p className="text-muted-foreground text-sm">
                            Review chat messages automatically flagged for off-platform emails, phone numbers, or outside payment requests.
                        </p>
                    </div>
                    <Badge variant={pendingCount > 0 ? 'destructive' : 'secondary'}>{pendingCount} pending review</Badge>
                </div>

                <div className="flex gap-2">
                    {[
                        { value: 'pending', label: 'Pending Review' },
                        { value: 'reviewed', label: 'Reviewed' },
                        { value: 'all', label: 'All Flagged' },
                    ].map((tab) => (
                        <Link
                            key={tab.value}
                            href={route('admin.messages.flagged', { status: tab.value })}
                            className={cn(
                                'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors',
                                statusFilter === tab.value
                                    ? 'border-brand-600 bg-brand-600 text-white'
                                    : 'border-border bg-background hover:bg-muted',
                            )}
                        >
                            {tab.label}
                        </Link>
                    ))}
                </div>

                {messages.length > 0 ? (
                    <div className="space-y-4">
                        {messages.map((msg) => (
                            <Card key={msg.id} className="border-border/80">
                                <CardContent className="space-y-4 p-5">
                                    <div className="flex flex-wrap items-start justify-between gap-3">
                                        <div className="space-y-1">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <span className="font-semibold">
                                                    {msg.sender.name} (@{msg.sender.username ?? 'user'})
                                                </span>
                                                <span className="text-muted-foreground">→</span>
                                                <span>
                                                    {msg.recipient.name} (@{msg.recipient.username ?? 'user'})
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5 pt-1">
                                                {msg.flag_reasons.map((reason) => (
                                                    <Badge
                                                        key={reason}
                                                        variant="outline"
                                                        className="border-amber-500/40 text-amber-600 dark:text-amber-300"
                                                    >
                                                        <AlertTriangle className="mr-1 size-3" /> {reason}
                                                    </Badge>
                                                ))}
                                            </div>
                                        </div>

                                        {msg.flag_resolution ? (
                                            <Badge variant="secondary">
                                                Resolved: {msg.flag_resolution}
                                                {msg.reviewer_name ? ` by ${msg.reviewer_name}` : ''}
                                            </Badge>
                                        ) : (
                                            <div className="flex items-center gap-2">
                                                <Button type="button" size="sm" variant="outline" onClick={() => resolveFlag(msg.id, 'dismissed')}>
                                                    <CheckCircle2 className="size-3.5" /> Dismiss Flag
                                                </Button>
                                                <Button type="button" size="sm" variant="destructive" onClick={() => resolveFlag(msg.id, 'warned')}>
                                                    <ShieldAlert className="size-3.5" /> Send Safety Warning
                                                </Button>
                                            </div>
                                        )}
                                    </div>

                                    <div className="bg-muted/40 rounded-xl border p-3.5 text-sm whitespace-pre-line">{msg.body ?? '—'}</div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                ) : (
                    <Card className="border-dashed">
                        <CardContent className="text-muted-foreground py-14 text-center text-sm">No flagged messages in this queue.</CardContent>
                    </Card>
                )}

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between border-t pt-4">
                        <span className="text-muted-foreground text-xs">
                            Page {pagination.current_page} of {pagination.last_page}
                        </span>
                        <div className="flex items-center gap-2">
                            <Button variant="outline" size="sm" disabled={!pagination.prev_url} asChild={Boolean(pagination.prev_url)}>
                                {pagination.prev_url ? (
                                    <Link href={pagination.prev_url}>
                                        <ChevronLeft className="size-4" /> Previous
                                    </Link>
                                ) : (
                                    <span>
                                        <ChevronLeft className="size-4" /> Previous
                                    </span>
                                )}
                            </Button>
                            <Button variant="outline" size="sm" disabled={!pagination.next_url} asChild={Boolean(pagination.next_url)}>
                                {pagination.next_url ? (
                                    <Link href={pagination.next_url}>
                                        Next <ChevronRight className="size-4" />
                                    </Link>
                                ) : (
                                    <span>
                                        Next <ChevronRight className="size-4" />
                                    </span>
                                )}
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
