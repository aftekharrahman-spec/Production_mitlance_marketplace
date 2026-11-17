import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { AlertTriangle, ArrowRight, Clock, Gavel, Inbox, LifeBuoy, Ticket } from 'lucide-react';

interface SupportStats {
    openTickets: number;
    awaitingReply: number;
    openDisputes: number;
    slaBreaches: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Support Desk', href: '/support' }];

export default function SupportDashboard({ stats }: { stats: SupportStats }) {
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
                            Signed in as {user.name}. Assist buyers and sellers, manage SLA queues, and mediate disputes.
                        </p>
                    </div>
                </div>

                <Stagger gap={0.06} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StaggerItem>
                        <StatCard label="Open Tickets" value={stats.openTickets} icon={Ticket} accent="brand" hint="Active queue" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Awaiting Reply" value={stats.awaitingReply} icon={Clock} accent="amber" hint="Needs response" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Open Disputes" value={stats.openDisputes} icon={Gavel} accent="rose" hint="Mediation active" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="SLA Breaches" value={stats.slaBreaches} icon={AlertTriangle} accent="rose" hint="Target: 0" />
                    </StaggerItem>
                </Stagger>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Inbox className="text-brand-500 size-5" />
                                Ticket Queue
                            </CardTitle>
                            <CardDescription>Full ticketing, canned replies, and internal notes arrive in Phase 8.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="border-border/80 bg-muted/25 flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-10 text-center">
                                <LifeBuoy className="text-muted-foreground/60 mb-3 size-9" />
                                <p className="font-semibold">Queue is clear</p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    RBAC guard verified: only Support, Admin, and Super Admin roles can access this panel.
                                </p>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Gavel className="size-5 text-amber-500" />
                                Dispute Resolution Center
                            </CardTitle>
                            <CardDescription>Review active evidence threads, mediate, and escalate complex disputes.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="border-border/70 bg-muted/20 rounded-xl border p-3.5">
                                <p className="font-medium">Live Mediation Queue Ready ({stats.openDisputes} Active)</p>
                                <ul className="text-muted-foreground mt-2 list-inside list-disc space-y-1 text-xs">
                                    <li>Inspect disputed orders &amp; contract milestones read-only</li>
                                    <li>Post internal mediation notes &amp; escalate cases to Admin</li>
                                </ul>
                            </div>
                            <Link
                                href={route('support.disputes.index')}
                                className="bg-brand-600 hover:bg-brand-700 inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold text-white transition-colors"
                            >
                                Open Disputes Queue
                                <ArrowRight className="size-3.5" />
                            </Link>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
