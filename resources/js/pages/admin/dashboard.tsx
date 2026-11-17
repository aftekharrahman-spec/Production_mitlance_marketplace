import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head } from '@inertiajs/react';
import { Globe2, ShieldCheck, Store, UserCheck, UserPlus, Users } from 'lucide-react';

interface AdminStats {
    totalUsers: number;
    sellers: number;
    buyers: number;
    staff: number;
    newThisWeek: number;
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

export default function AdminDashboard({ stats, recentUsers }: { stats: AdminStats; recentUsers: RecentMember[] }) {
    const { user, hasRole, permissions } = useAuth();
    const getInitials = useInitials();
    const isSuperAdmin = hasRole('super_admin');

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
                            Welcome, {user.name}. Live marketplace metrics and RBAC status ({permissions.length} permissions active).
                        </p>
                    </div>
                </div>

                <Stagger gap={0.06} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                    <StaggerItem>
                        <StatCard label="Marketplace Members" value={stats.totalUsers} icon={Users} accent="brand" hint="Non-staff accounts" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Buyers" value={stats.buyers} icon={UserCheck} accent="emerald" hint="Active role" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Sellers" value={stats.sellers} icon={Store} accent="amber" hint="Seller enabled" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Staff Team" value={stats.staff} icon={ShieldCheck} accent="brand" hint="Admin & Support" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="New This Week" value={stats.newThisWeek} icon={UserPlus} accent="emerald" hint="Last 7 days" />
                    </StaggerItem>
                </Stagger>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-lg">Recent Marketplace Registrations</CardTitle>
                            <CardDescription>Live records fetched from SQLite via Admin\DashboardController</CardDescription>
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
                                        </div>
                                    </div>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">Architecture Guardrails</CardTitle>
                            <CardDescription>Phase 0 foundation active</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            {[
                                { label: 'Spatie RBAC', status: '5 Roles · 17 Permissions' },
                                { label: 'Strict Eloquent', status: 'N+1 & Mass-assign safe' },
                                { label: 'Session Enforcement', status: 'Auto-logout suspended' },
                                { label: 'Design System', status: 'Tokens + Motion ready' },
                            ].map((row) => (
                                <div
                                    key={row.label}
                                    className="border-border/70 bg-muted/25 flex items-center justify-between rounded-xl border px-3.5 py-2.5"
                                >
                                    <span className="font-medium">{row.label}</span>
                                    <Badge variant="secondary" className="text-[11px]">
                                        {row.status}
                                    </Badge>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
