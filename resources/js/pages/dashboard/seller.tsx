import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { KycBadge } from '@/components/seller/verification-modals';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import type { VerificationChecklist } from '@/types/gig';
import { Head, Link } from '@inertiajs/react';
import {
    ArrowRight,
    Award,
    BadgeDollarSign,
    Briefcase,
    CheckCircle2,
    Clock,
    FileSearch,
    Package,
    Plus,
    ShieldCheck,
    ShoppingBag,
    Star,
} from 'lucide-react';

interface SellerStats {
    earnings: number;
    activeOrders: number;
    activeGigs: number;
    draftGigs: number;
    pendingGigs: number;
    maxGigs: number;
    sellerLevel: string;
    rating: number | null;
}

interface RecentSellerOrder {
    id: number;
    order_number: string;
    gig_title: string;
    status_label: string;
    seller_net_cents: number;
    counterparty: { name: string };
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Seller Studio', href: '/dashboard' }];

export default function SellerDashboard({
    stats,
    recentOrders = [],
    onboardingComplete,
    verifications,
}: {
    stats: SellerStats;
    recentOrders?: RecentSellerOrder[];
    onboardingComplete: boolean;
    verifications: VerificationChecklist;
}) {
    const { user } = useAuth();

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Seller Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Seller Studio</h1>
                            <Badge className="bg-brand-600 text-white">Seller Mode</Badge>
                            <Badge variant="outline">{stats.sellerLevel}</Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Welcome, {user.name}. Manage your gigs, verification status, and client work.
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2.5">
                        <Button variant="outline" asChild>
                            <Link href={route('jobs.index')}>
                                <FileSearch className="size-4" />
                                Find Work
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('contracts.index')}>
                                <Briefcase className="size-4" />
                                Contracts
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('seller.earnings.index')}>
                                <BadgeDollarSign className="size-4" />
                                Earnings
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('seller.orders.index')}>
                                <ShoppingBag className="size-4" />
                                Orders ({stats.activeOrders})
                            </Link>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={route('seller.gigs.index')}>
                                <Package className="size-4" />
                                My Gigs
                            </Link>
                        </Button>
                        <Button asChild className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                            <Link href={route('seller.gigs.create')}>
                                <Plus className="size-4" />
                                Create a Gig
                            </Link>
                        </Button>
                    </div>
                </div>

                {/* Onboarding Callout if incomplete */}
                {!onboardingComplete && (
                    <Card className="border-brand-500/30 bg-brand-500/5">
                        <CardContent className="flex flex-col items-start justify-between gap-4 p-5 sm:flex-row sm:items-center">
                            <div className="space-y-1">
                                <p className="font-display font-bold">Finish your Seller Onboarding</p>
                                <p className="text-muted-foreground text-sm">
                                    Add your bio, skills, verifications, and payout method so your gigs can be published cleanly.
                                </p>
                            </div>
                            <Button asChild className="bg-brand-600 hover:bg-brand-700 shrink-0 text-white">
                                <Link href={route('seller.onboarding.show')}>
                                    Continue Onboarding
                                    <ArrowRight className="size-4" />
                                </Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}

                {/* KPI Grid */}
                <Stagger gap={0.06} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <StaggerItem>
                        <StatCard
                            label="Net Earnings"
                            value={stats.earnings}
                            prefix="$"
                            icon={BadgeDollarSign}
                            accent="emerald"
                            hint="Available + clearing"
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Active Orders" value={stats.activeOrders} icon={ShoppingBag} accent="brand" hint="In progress" />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard
                            label="Active Gigs"
                            value={stats.activeGigs}
                            suffix={` / ${stats.maxGigs}`}
                            icon={Package}
                            accent="amber"
                            hint={`${stats.draftGigs} draft · ${stats.pendingGigs} in review`}
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Seller Rating" value={stats.rating} icon={Star} accent="amber" hint="No reviews yet" />
                    </StaggerItem>
                </Stagger>

                {/* Verification & Level */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader className="flex flex-row items-center justify-between gap-4">
                            <div>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <ShieldCheck className="text-brand-500 size-5" />
                                    Publishing Readiness
                                </CardTitle>
                                <CardDescription>Required verifications before publishing live gigs</CardDescription>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('seller.onboarding.show')}>Manage</Link>
                            </Button>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2">
                                <div className="border-border/70 flex items-center justify-between rounded-xl border px-4 py-3 text-sm">
                                    <span>Email Address</span>
                                    {verifications.email_verified ? (
                                        <Badge className="bg-emerald-600 text-white">Verified</Badge>
                                    ) : (
                                        <Badge variant="secondary">Pending</Badge>
                                    )}
                                </div>
                                <div className="border-border/70 flex items-center justify-between rounded-xl border px-4 py-3 text-sm">
                                    <span>Phone SMS OTP</span>
                                    {verifications.phone_verified ? (
                                        <Badge className="bg-emerald-600 text-white">Verified</Badge>
                                    ) : (
                                        <Badge variant="secondary">Required</Badge>
                                    )}
                                </div>
                                <div className="border-border/70 flex items-center justify-between rounded-xl border px-4 py-3 text-sm">
                                    <span>Identity (KYC)</span>
                                    <KycBadge status={verifications.kyc_status} />
                                </div>
                                <div className="border-border/70 flex items-center justify-between rounded-xl border px-4 py-3 text-sm">
                                    <span>Tax Declaration</span>
                                    {verifications.tax_completed ? (
                                        <Badge className="bg-emerald-600 text-white">Saved</Badge>
                                    ) : (
                                        <Badge variant="secondary">Required</Badge>
                                    )}
                                </div>
                            </div>

                            <div className="mt-4 flex items-center gap-2 text-xs">
                                {verifications.can_publish ? (
                                    <span className="inline-flex items-center gap-1.5 font-medium text-emerald-600 dark:text-emerald-400">
                                        <CheckCircle2 className="size-4" /> All verifications passed — ready to publish gigs!
                                    </span>
                                ) : (
                                    <span className="text-muted-foreground inline-flex items-center gap-1.5">
                                        <Clock className="size-4 text-amber-500" /> Complete pending checks in Onboarding or during Gig Step 6.
                                    </span>
                                )}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Award className="size-5 text-amber-500" />
                                Level Progression
                            </CardTitle>
                            <CardDescription>New → Level 1 → Level 2 → Top Rated</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="space-y-1.5">
                                <div className="flex justify-between text-xs font-medium">
                                    <span>Current Level</span>
                                    <span>{stats.sellerLevel}</span>
                                </div>
                                <div className="bg-muted h-2 overflow-hidden rounded-full">
                                    <div className="bg-brand-600 h-full w-1/4 rounded-full" />
                                </div>
                            </div>
                            <p className="text-muted-foreground text-xs leading-relaxed">
                                Maintain high on-time delivery &amp; response rates to unlock higher gig slots (up to 30 active gigs).
                            </p>
                            <Button variant="outline" size="sm" asChild className="w-full">
                                <Link href={route('seller.gigs.create')}>Launch 6-Step Gig Wizard</Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>

                {recentOrders.length > 0 && (
                    <Card>
                        <CardHeader className="flex flex-row items-center justify-between gap-4">
                            <div>
                                <CardTitle className="text-lg">Active Client Orders</CardTitle>
                                <CardDescription>Orders currently funded in escrow needing brief review or delivery.</CardDescription>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('seller.orders.index')}>Manage All Orders</Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            {recentOrders.map((order) => (
                                <Link
                                    key={order.id}
                                    href={route('orders.show', order.id)}
                                    className="hover:border-brand-500/40 flex items-center justify-between gap-4 rounded-xl border p-3.5 transition-colors"
                                >
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2 text-xs">
                                            <span className="text-muted-foreground font-mono">{order.order_number}</span>
                                            <Badge variant="secondary">{order.status_label}</Badge>
                                        </div>
                                        <p className="mt-1 truncate text-sm font-semibold">{order.gig_title}</p>
                                        <p className="text-muted-foreground text-xs">Buyer: {order.counterparty.name}</p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <span className="font-display font-bold text-emerald-600 dark:text-emerald-400">
                                            ${(order.seller_net_cents / 100).toFixed(2)} net
                                        </span>
                                        <ArrowRight className="text-muted-foreground size-4" />
                                    </div>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
