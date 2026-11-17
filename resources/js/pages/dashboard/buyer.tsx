import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Briefcase, Compass, MessagesSquare, ShoppingBag, Sparkles, Wallet } from 'lucide-react';

interface BuyerStats {
    activeOrders: number;
    openJobs: number;
    unreadMessages: number;
    totalSpent: number;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Buyer Dashboard', href: '/dashboard' }];

export default function BuyerDashboard({ stats }: { stats: BuyerStats }) {
    const { user } = useAuth();

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Buyer Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {/* Welcome Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Welcome back, {user.name.split(' ')[0]}</h1>
                            <Badge variant="secondary">Buyer Mode</Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage your active gig orders, job postings, and conversations in one workspace.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        {!user.is_seller && (
                            <Button variant="outline" asChild>
                                <Link href={route('seller.activate.show')}>
                                    <Sparkles className="text-brand-500 size-4" />
                                    Become a Seller
                                </Link>
                            </Button>
                        )}
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                            <Link href={route('home')}>
                                <Compass className="size-4" />
                                Browse Marketplace
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* KPI Grid */}
                <Stagger gap={0.06} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StaggerItem>
                        <StatCard label="Active Orders" value={stats.activeOrders} icon={ShoppingBag} accent="brand" hint="Escrow protected" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Open Job Posts" value={stats.openJobs} icon={Briefcase} accent="emerald" hint="Proposals incoming" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Unread Messages" value={stats.unreadMessages} icon={MessagesSquare} accent="amber" hint="Real-time inbox" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Total Spent" value={stats.totalSpent} prefix="$" icon={Wallet} accent="brand" hint="USD settled" />
                    </StaggerItem>
                </Stagger>

                {/* Next Steps & Readiness */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-lg">Active Orders &amp; Contracts</CardTitle>
                            <CardDescription>Your recent gig purchases and milestone contracts will appear here.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="border-border/80 bg-muted/25 flex flex-col items-center justify-center rounded-xl border border-dashed px-6 py-12 text-center">
                                <ShoppingBag className="text-muted-foreground/60 mb-3 size-10" />
                                <p className="font-semibold">No active orders yet</p>
                                <p className="text-muted-foreground mt-1 max-w-md text-sm">
                                    Once the public gig catalog &amp; checkout modules land in Phases 1–3, your live orders, requirements, and
                                    deliveries will show up right here.
                                </p>
                                <Button variant="outline" size="sm" asChild className="mt-4">
                                    <Link href={route('home')}>
                                        Explore services
                                        <ArrowRight className="size-3.5" />
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">Account Overview</CardTitle>
                            <CardDescription>Profile &amp; dual-mode controls</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4 text-sm">
                            <div className="flex items-center justify-between border-b pb-3">
                                <span className="text-muted-foreground">Public Handle</span>
                                <span className="font-medium">@{user.username ?? 'unset'}</span>
                            </div>
                            <div className="flex items-center justify-between border-b pb-3">
                                <span className="text-muted-foreground">Selling Status</span>
                                <Badge variant={user.is_seller ? 'default' : 'secondary'}>{user.is_seller ? 'Enabled' : 'Not activated'}</Badge>
                            </div>
                            <div className="flex items-center justify-between">
                                <span className="text-muted-foreground">Email Verification</span>
                                <Badge variant="outline" className="border-emerald-500/30 text-emerald-600 dark:text-emerald-400">
                                    Verified
                                </Badge>
                            </div>
                            <Button variant="secondary" size="sm" asChild className="w-full">
                                <Link href={route('profile.edit')}>Manage Profile &amp; Security</Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
