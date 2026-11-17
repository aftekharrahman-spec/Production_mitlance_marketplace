import { Stagger, StaggerItem } from '@/components/motion';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, BadgeDollarSign, ChevronLeft, ChevronRight, Clock, Lock, Search, ShoppingBag, Wallet } from 'lucide-react';
import { useState } from 'react';

interface OrderSummary {
    id: number;
    order_number: string;
    gig_title: string;
    gig_slug: string | null;
    cover_url: string | null;
    package_tier: string;
    package_name: string;
    status: string;
    status_label: string;
    is_buyer: boolean;
    counterparty: { name: string; username: string | null; avatar: string | null };
    subtotal_cents: number;
    total_cents: number;
    seller_net_cents: number;
    delivery_days: number;
    due_at: string | null;
    auto_complete_at: string | null;
    created_at: string | null;
}

interface Props {
    roleContext: 'buyer' | 'seller';
    orders: OrderSummary[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
    filters: { status: string; q: string };
    sellerBalances: { pending_clearance_cents: number; available_cents: number; lifetime_net_cents: number } | null;
}

const STATUS_TABS = [
    { value: 'all', label: 'All' },
    { value: 'pending_payment', label: 'Pending Payment' },
    { value: 'requirements_pending', label: 'Awaiting Brief' },
    { value: 'in_progress', label: 'In Progress' },
    { value: 'delivered', label: 'Delivered' },
    { value: 'revision_requested', label: 'Revision' },
    { value: 'completed', label: 'Completed' },
    { value: 'cancelled', label: 'Cancelled' },
];

const STATUS_TONES: Record<string, string> = {
    pending_payment: 'bg-amber-500/10 text-amber-700 dark:text-amber-300 border-amber-500/30',
    requirements_pending: 'bg-sky-500/10 text-sky-700 dark:text-sky-300 border-sky-500/30',
    in_progress: 'bg-brand-600/10 text-brand-700 dark:text-brand-300 border-brand-500/30',
    delivered: 'bg-violet-500/10 text-violet-700 dark:text-violet-300 border-violet-500/30',
    revision_requested: 'bg-orange-500/10 text-orange-700 dark:text-orange-300 border-orange-500/30',
    completed: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    cancelled: 'bg-rose-500/10 text-rose-700 dark:text-rose-300 border-rose-500/30',
};

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function OrdersIndex({ roleContext, orders, pagination, filters, sellerBalances }: Props) {
    const getInitials = useInitials();
    const [searchText, setSearchText] = useState(filters.q ?? '');
    const indexRoute = roleContext === 'seller' ? 'seller.orders.index' : 'orders.index';

    const visit = (next: Partial<{ status: string; q: string }>) => {
        const params: Record<string, string> = {};
        const status = next.status ?? filters.status;
        const q = next.q ?? searchText;
        if (status && status !== 'all') params.status = status;
        if (q.trim()) params.q = q.trim();
        router.get(route(indexRoute), params, { preserveState: true, replace: true });
    };

    const heading = roleContext === 'seller' ? 'Seller Orders & Deliveries' : 'My Purchases & Orders';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: route('dashboard') },
                { title: heading, href: route(indexRoute) },
            ]}
            panel="member"
        >
            <Head title={heading} />

            <div className="space-y-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">{heading}</h1>
                        <p className="text-muted-foreground text-sm">
                            {roleContext === 'seller'
                                ? 'Manage active client deliveries, revision cycles, and escrow earnings.'
                                : 'Track funded escrow orders, submit project requirements, and review deliveries.'}
                        </p>
                    </div>
                    {roleContext === 'buyer' && (
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Link href={route('gigs.index')}>Browse More Gigs</Link>
                        </Button>
                    )}
                </div>

                {/* Seller Derived Ledger Balances */}
                {sellerBalances && (
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Card>
                            <CardContent className="flex items-center justify-between p-5">
                                <div>
                                    <p className="text-muted-foreground text-xs font-medium">Pending Clearance (14d)</p>
                                    <p className="font-display mt-1 text-2xl font-extrabold">{money(sellerBalances.pending_clearance_cents)}</p>
                                </div>
                                <Lock className="size-7 text-amber-500/80" />
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="flex items-center justify-between p-5">
                                <div>
                                    <p className="text-muted-foreground text-xs font-medium">Available Balance</p>
                                    <p className="font-display mt-1 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                        {money(sellerBalances.available_cents)}
                                    </p>
                                </div>
                                <Wallet className="size-7 text-emerald-500/80" />
                            </CardContent>
                        </Card>
                        <Card>
                            <CardContent className="flex items-center justify-between p-5">
                                <div>
                                    <p className="text-muted-foreground text-xs font-medium">Lifetime Net Earnings</p>
                                    <p className="font-display mt-1 text-2xl font-extrabold">{money(sellerBalances.lifetime_net_cents)}</p>
                                </div>
                                <BadgeDollarSign className="text-brand-500/80 size-7" />
                            </CardContent>
                        </Card>
                    </div>
                )}

                {/* Status tabs + search */}
                <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                    <div className="flex flex-wrap gap-1.5">
                        {STATUS_TABS.map((tab) => {
                            const active = filters.status === tab.value;
                            return (
                                <button
                                    key={tab.value}
                                    type="button"
                                    onClick={() => visit({ status: tab.value })}
                                    className={cn(
                                        'rounded-full border px-3 py-1 text-xs font-semibold transition-colors',
                                        active ? 'border-brand-600 bg-brand-600 text-white' : 'border-border bg-background hover:bg-muted',
                                    )}
                                >
                                    {tab.label}
                                </button>
                            );
                        })}
                    </div>

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            visit({ q: searchText });
                        }}
                        className="flex w-full max-w-xs items-center gap-2"
                    >
                        <div className="relative flex-1">
                            <Search className="text-muted-foreground pointer-events-none absolute top-1/2 start-3 size-3.5 -translate-y-1/2" />
                            <Input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder="Order # or gig title..."
                                className="h-9 ps-8 text-xs"
                            />
                        </div>
                        <Button type="submit" size="sm" variant="secondary">
                            Find
                        </Button>
                    </form>
                </div>

                {/* Orders List */}
                {orders.length > 0 ? (
                    <Stagger gap={0.04} onView={false} className="space-y-3">
                        {orders.map((order) => (
                            <StaggerItem key={order.id}>
                                <Link href={route('orders.show', order.id)} className="block">
                                    <Card className="border-border/70 hover:border-brand-500/40 transition-colors">
                                        <CardContent className="flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between">
                                            <div className="flex min-w-0 items-center gap-4">
                                                {order.cover_url ? (
                                                    <img
                                                        src={order.cover_url}
                                                        alt={order.gig_title}
                                                        className="size-14 shrink-0 rounded-lg object-cover"
                                                    />
                                                ) : (
                                                    <div className="bg-muted flex size-14 shrink-0 items-center justify-center rounded-lg">
                                                        <ShoppingBag className="text-muted-foreground size-5" />
                                                    </div>
                                                )}
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="text-muted-foreground font-mono text-xs">{order.order_number}</span>
                                                        <Badge variant="outline" className={STATUS_TONES[order.status] ?? ''}>
                                                            {order.status_label}
                                                        </Badge>
                                                        <span className="text-muted-foreground text-xs">{order.package_name}</span>
                                                    </div>
                                                    <p className="truncate font-semibold">{order.gig_title}</p>
                                                    <div className="text-muted-foreground flex items-center gap-2 text-xs">
                                                        <Avatar className="size-4">
                                                            <AvatarImage src={order.counterparty.avatar ?? undefined} />
                                                            <AvatarFallback className="text-[8px]">
                                                                {getInitials(order.counterparty.name)}
                                                            </AvatarFallback>
                                                        </Avatar>
                                                        <span>
                                                            {roleContext === 'seller' ? 'Buyer' : 'Seller'}: {order.counterparty.name}
                                                        </span>
                                                        {order.due_at && (
                                                            <span className="inline-flex items-center gap-1">
                                                                · <Clock className="size-3" /> Due {new Date(order.due_at).toLocaleDateString()}
                                                            </span>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="flex items-center justify-between gap-4 sm:justify-end">
                                                <div className="text-right">
                                                    <p className="font-display text-lg font-extrabold">
                                                        {money(roleContext === 'seller' ? order.seller_net_cents : order.total_cents)}
                                                    </p>
                                                    <p className="text-muted-foreground text-[11px]">
                                                        {roleContext === 'seller' ? 'Your net' : 'Total paid'}
                                                    </p>
                                                </div>
                                                <ArrowRight className="text-muted-foreground size-4" />
                                            </div>
                                        </CardContent>
                                    </Card>
                                </Link>
                            </StaggerItem>
                        ))}
                    </Stagger>
                ) : (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center justify-center gap-2 py-14 text-center">
                            <ShoppingBag className="text-muted-foreground size-9" />
                            <p className="font-display text-base font-bold">No orders found</p>
                            <p className="text-muted-foreground max-w-md text-xs">
                                {roleContext === 'seller'
                                    ? 'Orders placed by buyers on your active gigs will appear here.'
                                    : 'Explore the marketplace and order a service to get started.'}
                            </p>
                        </CardContent>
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
