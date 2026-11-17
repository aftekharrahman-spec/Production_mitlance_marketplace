import { StatCard } from '@/components/dashboard/stat-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link } from '@inertiajs/react';
import { Award, BadgeDollarSign, CheckCircle2, Package, Plus, ShoppingBag, Star } from 'lucide-react';

interface SellerStats {
    earnings: number;
    activeOrders: number;
    activeGigs: number;
    rating: number | null;
}

const breadcrumbs: BreadcrumbItem[] = [{ title: 'Seller Studio', href: '/dashboard' }];

const gigSteps = [
    '1. Overview (Title "I will...", Category, 5 Tags)',
    '2. Scope & Pricing (3-Package Toggle, Min $5)',
    '3. Description (700–1,200 chars) & FAQs',
    '4. Buyer Requirements Questionnaire',
    '5. Gallery (1280×769 images, ≤75s video)',
    '6. Verification & Publish',
];

export default function SellerDashboard({ stats }: { stats: SellerStats }) {
    const { user } = useAuth();

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Seller Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Seller Studio</h1>
                            <Badge className="bg-brand-600 text-white">Seller Mode</Badge>
                            <Badge variant="outline">New Seller</Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Welcome, {user.name}. Track orders, earnings, and publish gigs to reach global buyers.
                        </p>
                    </div>

                    <div className="flex items-center gap-2.5">
                        <Button disabled title="6-step Gig Wizard arrives in Phase 2" className="bg-brand-600 text-white opacity-80">
                            <Plus className="size-4" />
                            Create a Gig (Phase 2)
                        </Button>
                    </div>
                </div>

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
                            label="Published Gigs"
                            value={stats.activeGigs}
                            suffix=" / 7"
                            icon={Package}
                            accent="amber"
                            hint="New Seller limit"
                        />
                    </StaggerItem>
                    <StaggerItem>
                        <StatCard label="Seller Rating" value={stats.rating} icon={Star} accent="amber" hint="No reviews yet" />
                    </StaggerItem>
                </Stagger>

                {/* Seller Level & Gig Creation Roadmap */}
                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Package className="text-brand-500 size-5" />
                                6-Step Gig Creation Wizard (Phase 2)
                            </CardTitle>
                            <CardDescription>Your gig builder will enforce every quality guardrail from our PRD specification.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-3 sm:grid-cols-2">
                                {gigSteps.map((step) => (
                                    <div
                                        key={step}
                                        className="border-border/70 bg-muted/25 flex items-center gap-2.5 rounded-xl border px-3.5 py-2.5 text-sm"
                                    >
                                        <CheckCircle2 className="text-brand-500 size-4 shrink-0" />
                                        <span>{step}</span>
                                    </div>
                                ))}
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
                                    <span>New Seller</span>
                                </div>
                                <div className="bg-muted h-2 overflow-hidden rounded-full">
                                    <div className="bg-brand-600 h-full w-1/6 rounded-full" />
                                </div>
                            </div>
                            <p className="text-muted-foreground text-xs leading-relaxed">
                                Complete orders on time, keep high response rates, and maintain a 4.7+ rating to unlock Level 1 &amp; higher gig
                                slots.
                            </p>
                            <Button variant="outline" size="sm" asChild className="w-full">
                                <Link href={route('profile.edit')}>Complete Profile Details</Link>
                            </Button>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
