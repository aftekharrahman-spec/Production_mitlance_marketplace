import { StatCard } from '@/components/dashboard/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Award, Search, ShieldCheck, UserCheck, Users, UserX } from 'lucide-react';
import { useState } from 'react';

interface AdminUserRow {
    id: number;
    name: string;
    username: string | null;
    email: string;
    status: string;
    is_staff: boolean;
    country_code: string | null;
    roles: string[];
    seller_level: string | null;
    seller_level_label: string | null;
    is_pro_verified: boolean;
    orders_count: number;
    gigs_count: number;
    created_at: string | null;
}

interface Props {
    filters: { q: string; role: string; status: string };
    summary: { total_members: number; active_members: number; suspended_count: number; pro_sellers: number };
    users: AdminUserRow[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
    roleOptions: { value: string; label: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Users', href: '/admin/users' },
];

export default function AdminUsersIndex({ filters, summary, users, pagination, roleOptions }: Props) {
    const [q, setQ] = useState(filters.q);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(route('admin.users.index'), { ...filters, q: q.trim(), ...patch }, { preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Users Management · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Users &amp; Account Governance</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Search members, inspect verification status, suspend/ban violating accounts, and adjust seller reputation levels.
                    </p>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StatCard label="Total Members" value={summary.total_members} icon={Users} accent="brand" />
                    <StatCard label="Active Accounts" value={summary.active_members} icon={UserCheck} accent="emerald" />
                    <StatCard label="Suspended / Banned" value={summary.suspended_count} icon={UserX} accent="rose" />
                    <StatCard label="Pro Verified Sellers" value={summary.pro_sellers} icon={Award} accent="amber" />
                </div>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter({});
                    }}
                    className="flex flex-wrap items-center gap-2"
                >
                    <div className="relative min-w-[240px] flex-1">
                        <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2" />
                        <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search name, @username, email, ID..." className="pl-9" />
                    </div>
                    <select
                        value={filters.role}
                        onChange={(e) => applyFilter({ role: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Roles</option>
                        {roleOptions.map((r) => (
                            <option key={r.value} value={r.value}>
                                {r.label}
                            </option>
                        ))}
                    </select>
                    <select
                        value={filters.status}
                        onChange={(e) => applyFilter({ status: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Statuses</option>
                        <option value="active">Active</option>
                        <option value="suspended">Suspended</option>
                        <option value="banned">Banned</option>
                    </select>
                    <Button type="submit" size="sm" className="bg-brand-600 text-white hover:bg-brand-700">
                        Search
                    </Button>
                </form>

                <div className="space-y-2.5">
                    {users.map((u) => (
                        <Card key={u.id} className="hover:border-brand-500/40 transition-colors">
                            <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                                <div className="min-w-0 space-y-1">
                                    <div className="flex flex-wrap items-center gap-2 text-xs">
                                        <span className="font-mono text-muted-foreground">#{u.id}</span>
                                        <span className="text-sm font-bold">{u.name}</span>
                                        {u.username && <span className="text-muted-foreground">@{u.username}</span>}
                                        <Badge variant={u.status === 'active' ? 'secondary' : 'destructive'} className="text-[10px] capitalize">
                                            {u.status}
                                        </Badge>
                                        {u.is_staff && (
                                            <Badge variant="outline" className="gap-1 text-[10px]">
                                                <ShieldCheck className="size-3" /> Staff
                                            </Badge>
                                        )}
                                        {u.seller_level_label && (
                                            <Badge variant="outline" className="text-[10px]">
                                                {u.seller_level_label}
                                            </Badge>
                                        )}
                                        {u.is_pro_verified && (
                                            <Badge className="bg-emerald-600 text-[10px] text-white">Pro Verified</Badge>
                                        )}
                                    </div>
                                    <p className="text-muted-foreground text-xs">
                                        {u.email} · {u.roles.join(', ')} · {u.orders_count} orders · {u.gigs_count} gigs
                                    </p>
                                </div>
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={route('admin.users.show', u.id)}>
                                        Manage <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between text-xs">
                        <span className="text-muted-foreground">
                            Page {pagination.current_page} of {pagination.last_page} ({pagination.total} users)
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
