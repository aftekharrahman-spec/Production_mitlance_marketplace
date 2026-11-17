import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import { useCurrency } from '@/hooks/use-currency';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    BadgeDollarSign,
    Briefcase,
    Gavel,
    Globe2,
    Lock,
    Package,
    ScrollText,
    Settings2,
    ShieldCheck,
    ShoppingBag,
    Store,
    TrendingUp,
    UserPlus,
    Users,
    Wallet,
} from 'lucide-react';

interface AdminStats {
    totalUsers: number;
    sellers: number;
    buyers: number;
    staff: number;
    newThisWeek: number;
}

interface Analytics {
    gmv_cents: number;
    revenue_cents: number;
    escrow_held_cents: number;
    refunded_cents: number;
    active_orders: number;
    completed_orders: number;
    active_contracts: number;
    open_jobs: number;
}

interface PendingQueues {
    pending_kyc: number;
    pending_gigs: number;
    pending_withdrawals: number;
    open_disputes: number;
    open_tickets: number;
}

interface DailyPoint {
    date: string;
    gmv_cents: number;
    orders: number;
}

interface RecentMember {
    id: number;
    name: string;
    username: string | null;
    email: string;
    avatar: string | null;
    country_code: string | null;
    created_at: string;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Admin Console', href: '/admin' }];

export default function AdminDashboard({
    stats,
    analytics,
    queues,
    dailyTrend,
    recentUsers,
}: {
    stats: AdminStats;
    analytics: Analytics;
    queues: PendingQueues;
    dailyTrend: DailyPoint[];
    recentUsers: RecentMember[];
}) {
    const { user, hasRole, permissions } = useAuth();
    const { formatUsd } = useCurrency();
    const getInitials = useInitials();
    const isSuperAdmin = hasRole('super_admin');
    const maxGmv = Math.max(1, ...dailyTrend.map((d) => d.gmv_cents));

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Admin Console" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Platform Control Center</h1>
                            <Badge className="bg-brand-600 text-white">{isSuperAdmin ? 'Super Admin' : 'Admin Staff'}</Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Welcome, {user.name}. Live GMV, escrow liquidity, moderation queues, and RBAC ({permissions.length} active permissions).
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {permissions.includes('settings.manage') && (
                            <Button size="sm" variant="outline" asChild>
                                <Link href={route('admin.settings.index')}>
                                    <Settings2 className="size-3.5" /> Settings
                                </Link>
                            </Button>
                        )}
                        {permissions.includes('audit.view') && (
                            <Button size="sm" variant="outline" asChild>
                                <Link href={route('admin.audit.index')}>
                                    <ScrollText className="size-3.5" /> Audit Log
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Top Financial & Operational KPIs */}
                <Stagger gap={0.05} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StaggerItem>
                        <StatCard
                            label="Total Captured GMV"
                            value={analytics.gmv_cents}
                            format={(n) => formatUsd(n)}
                            icon={BadgeDollarSign}
                            accent="brand"
                            hint="Across Orders, Milestones & Timesheets"
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard
                            label="Platform Net Revenue"
                            value={analytics.revenue_cents}
                            format={(n) => formatUsd(n)}
                            icon={TrendingUp}
                            accent="emerald"
                            hint="Verified system revenue wallet"
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard
                            label="Active Escrow Held"
                            value={analytics.escrow_held_cents}
                            format={(n) => formatUsd(n)}
                            icon={Lock}
                            accent="amber"
                            hint={`Refunded lifetime: ${formatUsd(analytics.refunded_cents)}`}
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard
                            label="Active Orders & Contracts"
                            value={analytics.active_orders + analytics.active_contracts}
                            icon={ShoppingBag}
                            accent="brand"
                            hint={`${analytics.completed_orders} completed orders · ${analytics.open_jobs} open jobs`}
                        />
                    </StaggerItem>
                </Stagger>

                {/* Member Growth Strip */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <StatCard label="Marketplace Members" value={stats.totalUsers} icon={Users} accent="brand" hint="Non-staff accounts" />
                    <StatCard label="Buyers" value={stats.buyers} icon={Users} accent="emerald" hint="Active role" />
                    <StatCard label="Sellers" value={stats.sellers} icon={Store} accent="amber" hint="Seller enabled" />
                    <StatCard label="Staff Team" value={stats.staff} icon={ShieldCheck} accent="brand" hint="Admin & Support" />
                    <StatCard label="New This Week" value={stats.newThisWeek} icon={UserPlus} accent="emerald" hint="Last 7 days" />
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* 7-Day GMV & Orders Trend */}
                    <Card className="lg:col-span-7">
                        <CardHeader>
                            <CardTitle className="text-lg">7-Day GMV &amp; Order Flow</CardTitle>
                            <CardDescription>Daily captured escrow volume and newly created orders across the last 7 days.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid grid-cols-7 items-end gap-3 pt-4" style={{ minHeight: '190px' }}>
                                {dailyTrend.map((point) => {
                                    const heightPct = Math.max(8, Math.round((point.gmv_cents / maxGmv) * 100));
                                    return (
                                        <div key={point.date} className="flex flex-col items-center gap-2 text-center">
                                            <span className="text-muted-foreground text-[10px] font-medium">
                                                {point.gmv_cents > 0 ? formatUsd(point.gmv_cents) : '$0'}
                                            </span>
                                            <div className="bg-muted flex h-28 w-full max-w-[36px] items-end overflow-hidden rounded-lg">
                                                <div
                                                    className="bg-brand-600 w-full rounded-t-md transition-all"
                                                    style={{ height: `${point.gmv_cents === 0 ? 6 : heightPct}%` }}
                                                />
                                            </div>
                                            <div>
                                                <p className="text-[11px] font-semibold">{point.date}</p>
                                                <p className="text-muted-foreground text-[10px]">{point.orders} ord</p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>

                    {/* Moderation & Operations Action Queues */}
                    <Card className="lg:col-span-5">
                        <CardHeader>
                            <CardTitle className="text-lg">Operational Queues</CardTitle>
                            <CardDescription>Items currently awaiting staff moderation or approval.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2.5 text-sm">
                            {[
                                {
                                    label: 'KYC Verifications Pending',
                                    count: queues.pending_kyc,
                                    href: route('admin.kyc.index'),
                                    icon: ShieldCheck,
                                    show: permissions.includes('kyc.review'),
                                },
                                {
                                    label: 'Gigs Pending Review',
                                    count: queues.pending_gigs,
                                    href: route('admin.gigs.index'),
                                    icon: Package,
                                    show: permissions.includes('gigs.moderate'),
                                },
                                {
                                    label: 'Withdrawal Payout Queue',
                                    count: queues.pending_withdrawals,
                                    href: route('admin.withdrawals.index'),
                                    icon: Wallet,
                                    show: permissions.includes('withdrawals.approve'),
                                },
                                {
                                    label: 'Active Disputes',
                                    count: queues.open_disputes,
                                    href: route('support.disputes.index'),
                                    icon: Gavel,
                                    show: permissions.includes('disputes.resolve') || permissions.includes('disputes.mediate'),
                                },
                                {
                                    label: 'Jobs Marketplace Open',
                                    count: analytics.open_jobs,
                                    href: route('admin.jobs.index'),
                                    icon: Briefcase,
                                    show: permissions.includes('jobs.moderate'),
                                },
                            ]
                                .filter((row) => row.show)
                                .map((row) => {
                                    const Icon = row.icon;
                                    return (
                                        <Link
                                            key={row.label}
                                            href={row.href}
                                            className="border-border/70 hover:bg-muted/40 flex items-center justify-between rounded-xl border px-3.5 py-2.5 transition-colors"
                                        >
                                            <span className="flex items-center gap-2.5 text-xs font-medium">
                                                <Icon className="text-brand-500 size-4" />
                                                {row.label}
                                            </span>
                                            <span className="flex items-center gap-2">
                                                <Badge variant={row.count > 0 ? 'default' : 'secondary'}>{row.count}</Badge>
                                                <ArrowRight className="text-muted-foreground size-3.5" />
                                            </span>
                                        </Link>
                                    );
                                })}
                        </CardContent>
                    </Card>
                </div>

                {/* Recent Registrations */}
                <Card>
                    <CardHeader className="flex flex-row items-center justify-between">
                        <div>
                            <CardTitle className="text-lg">Recent Marketplace Registrations</CardTitle>
                            <CardDescription>Newest buyer and seller accounts joined across Mitlance.</CardDescription>
                        </div>
                        {permissions.includes('users.view') && (
                            <Button size="sm" variant="outline" asChild>
                                <Link href={route('admin.users.index')}>
                                    View All Users <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        )}
                    </CardHeader>
                    <CardContent>
                        <div className="divide-border/60 divide-y">
                            {recentUsers.map((member) => (
                                <div key={member.id} className="flex items-center justify-between gap-3 py-3 first:pt-0 last:pb-0">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <Avatar className="size-9 shrink-0">
                                            <AvatarImage src={member.avatar ?? undefined} alt={member.name} />
                                            <AvatarFallback className="bg-brand-500/12 text-brand-600 dark:text-brand-300 text-xs font-semibold">
                                                {getInitials(member.name)}
                                            </AvatarFallback>
                                        </Avatar>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">{member.name}</p>
                                            <p className="text-muted-foreground truncate text-xs">
                                                {member.username ? `@${member.username} · ` : ''}
                                                {member.email}
                                            </p>
                                        </div>
                                    </div>
                                    <div className="flex shrink-0 items-center gap-2">
                                        {member.country_code && (
                                            <Badge variant="outline" className="gap-1 text-xs">
                                                <Globe2 className="size-3" />
                                                {member.country_code}
                                            </Badge>
                                        )}
                                        {permissions.includes('users.view') && (
                                            <Button size="sm" variant="ghost" asChild>
                                                <Link href={route('admin.users.show', member.id)}>Inspect</Link>
                                            </Button>
                                        )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
