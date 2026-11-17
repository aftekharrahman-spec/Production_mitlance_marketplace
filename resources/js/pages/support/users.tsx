import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, Search, ShieldCheck, Users } from 'lucide-react';
import { useState } from 'react';

interface UserRow {
    id: number;
    name: string;
    username: string | null;
    email: string;
    status: string;
    is_staff: boolean;
    roles: string[];
    seller_level: string | null;
    orders_count: number;
    tickets_count: number;
    last_seen_at: string | null;
    created_at: string | null;
}

interface Props {
    filters: { q: string; role: string; status: string };
    users: UserRow[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
    roleOptions: { value: string; label: string }[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Support Desk', href: '/support' },
    { title: 'User Lookup', href: '/support/users' },
];

export default function SupportUsersLookup({ filters, users, pagination, roleOptions }: Props) {
    const [q, setQ] = useState(filters.q);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(route('support.users.index'), { ...filters, q: q.trim(), ...patch }, { preserveState: true });
    };

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilter({});
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="User Lookup · Support Desk" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Customer &amp; Account Lookup</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Search accounts by name, @username, email, or numeric ID to inspect orders, contracts, KYC, and conversations read-only.
                    </p>
                </div>

                <form onSubmit={submitSearch} className="flex flex-wrap items-center gap-2">
                    <div className="relative min-w-[260px] flex-1">
                        <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                        <Input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            placeholder="Search name, @username, email, or user ID..."
                            className="ps-9"
                        />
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
                    <Button type="submit" size="sm" className="bg-brand-600 hover:bg-brand-700 text-white">
                        Search
                    </Button>
                </form>

                {users.length === 0 ? (
                    <Card className="border-dashed p-10 text-center text-sm">
                        <Users className="text-muted-foreground/60 mx-auto mb-2 size-8" />
                        <p className="font-semibold">No accounts matched your filters.</p>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {users.map((u) => (
                            <Card key={u.id} className="hover:border-brand-500/40 transition-colors">
                                <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                                    <div className="min-w-0 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <span className="text-muted-foreground font-mono">#{u.id}</span>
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
                                            {u.seller_level && (
                                                <Badge variant="outline" className="text-[10px]">
                                                    {u.seller_level}
                                                </Badge>
                                            )}
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            {u.email} · Roles: {u.roles.join(', ') || 'buyer'} · {u.orders_count} orders · {u.tickets_count} tickets
                                        </p>
                                    </div>
                                    <Button size="sm" variant="outline" asChild>
                                        <Link href={route('support.users.show', u.id)}>
                                            Inspect 360° <ArrowRight className="size-3.5" />
                                        </Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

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
