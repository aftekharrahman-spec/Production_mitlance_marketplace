import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type SupportChatSummary, type SupportTicketSummary } from '@/types/support';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, BookOpen, Clock, Gavel, Inbox, Ticket, Users } from 'lucide-react';

interface SupportStats {
    openTickets: number;
    awaitingReply: number;
    openDisputes: number;
    slaBreaches: number;
    waitingChats: number;
}

const SLA_TONES: Record<string, string> = {
    breached: 'border-rose-500/40 bg-rose-500/12 text-rose-700 dark:text-rose-300',
    at_risk: 'border-amber-500/40 bg-amber-500/12 text-amber-700 dark:text-amber-300',
    on_track: 'border-emerald-500/40 bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
    met: 'border-border bg-muted text-muted-foreground',
};

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Support Desk', href: '/support' }];

export default function SupportDashboard({
    stats,
    recentTickets,
    recentChats,
}: {
    stats: SupportStats;
    recentTickets: SupportTicketSummary[];
    recentChats: SupportChatSummary[];
}) {
    const { user } = useAuth();

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="Support Desk" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Support Desk</h1>
                            <Badge variant="outline" className="border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300">
                                Agent Workspace
                            </Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Signed in as {user.name}. Track ticket SLAs, answer live chats, inspect user accounts, and mediate disputes.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('support.users.index')}>
                                <Users className="size-3.5" /> User Lookup
                            </Link>
                        </Button>
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('support.kb.index')}>
                                <BookOpen className="size-3.5" /> Help KB
                            </Link>
                        </Button>
                    </div>
                </div>

                <Stagger gap={0.05} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <StaggerItem>
                        <StatCard label="Open Tickets" value={stats.openTickets} icon={Ticket} accent="brand" hint="Active queue" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Awaiting Reply" value={stats.awaitingReply} icon={Clock} accent="amber" hint="Needs agent response" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Live Chats" value={stats.waitingChats} icon={Inbox} accent="emerald" hint="Waiting / active" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Open Disputes" value={stats.openDisputes} icon={Gavel} accent="amber" hint="Mediation active" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="SLA Breaches" value={stats.slaBreaches} icon={AlertTriangle} accent="rose" hint="Target: 0" />
                    </StaggerItem>
                </Stagger>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader className="flex flex-row items-center justify-between gap-2">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <Ticket className="text-brand-500 size-5" />
                                    Priority Ticket Queue
                                </CardTitle>
                                <CardDescription>Ordered by SLA urgency and breach risk.</CardDescription>
                            </div>
                            <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                <Link href={route('support.tickets.index')}>
                                    Full Queue <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            {recentTickets.length === 0 ? (
                                <p className="text-muted-foreground rounded-xl border border-dashed p-6 text-center text-sm">
                                    All caught up — zero active tickets awaiting SLA.
                                </p>
                            ) : (
                                <div className="divide-y">
                                    {recentTickets.map((t) => (
                                        <Link
                                            key={t.id}
                                            href={route('support.tickets.show', t.id)}
                                            className="hover:bg-muted/40 flex flex-wrap items-center justify-between gap-3 rounded-lg px-3 py-3 transition-colors"
                                        >
                                            <div className="min-w-0 space-y-0.5">
                                                <div className="flex items-center gap-2 text-xs">
                                                    <span className="font-mono font-semibold">{t.ticket_number}</span>
                                                    <Badge variant="outline" className="text-[10px]">
                                                        {t.priority_label}
                                                    </Badge>
                                                    <Badge
                                                        variant="outline"
                                                        className={`text-[10px] ${SLA_TONES[t.sla_status] ?? SLA_TONES.on_track}`}
                                                    >
                                                        SLA: {t.sla_status.replace('_', ' ')}
                                                    </Badge>
                                                </div>
                                                <p className="truncate text-sm font-medium">{t.subject}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {t.customer.name} · {t.status_label}
                                                    {t.assigned_agent ? ` · Agent: ${t.assigned_agent.name}` : ' · Unassigned'}
                                                </p>
                                            </div>
                                            <ArrowRight className="text-muted-foreground size-4 shrink-0" />
                                        </Link>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <div className="space-y-6">
                        <Card>
                            <CardHeader className="flex flex-row items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Inbox className="size-4 text-emerald-500" />
                                        Live Chats ({stats.waitingChats})
                                    </CardTitle>
                                    <CardDescription>Real-time member conversations</CardDescription>
                                </div>
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={route('support.chat.index')}>Open Console</Link>
                                </Button>
                            </CardHeader>
                            <CardContent>
                                {recentChats.length === 0 ? (
                                    <p className="text-muted-foreground text-xs">No active or waiting live chats right now.</p>
                                ) : (
                                    <div className="space-y-2.5 text-xs">
                                        {recentChats.map((c) => (
                                            <Link
                                                key={c.id}
                                                href={route('support.chat.show', c.id)}
                                                className="border-border/70 hover:bg-muted/40 block rounded-lg border p-2.5 transition-colors"
                                            >
                                                <div className="flex items-center justify-between gap-2 font-semibold">
                                                    <span className="truncate">{c.customer.name}</span>
                                                    <Badge variant="secondary" className="text-[10px]">
                                                        {c.status_label}
                                                    </Badge>
                                                </div>
                                                <p className="text-muted-foreground mt-1 truncate">{c.last_message_preview || c.subject}</p>
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Gavel className="size-4 text-amber-500" />
                                    Dispute Resolution Center
                                </CardTitle>
                                <CardDescription>{stats.openDisputes} open cases awaiting mediation.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <Button size="sm" variant="outline" asChild className="w-full">
                                    <Link href={route('support.disputes.index')}>
                                        Open Disputes Queue <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
