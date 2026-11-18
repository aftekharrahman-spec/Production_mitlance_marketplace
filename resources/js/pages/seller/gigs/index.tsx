import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { GigStatusValue } from '@/types/gig';
import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Edit3, Eye, Package, Pause, Play, Plus, Trash2 } from 'lucide-react';
import { motion } from 'motion/react';

interface GigListItem {
    id: number;
    title: string;
    slug: string;
    status: GigStatusValue;
    status_label: string;
    rejection_reason: string | null;
    current_step: number;
    completed_steps: number[];
    category: string | null;
    subcategory: string | null;
    min_price_cents: number | null;
    cover_url: string | null;
    impressions_count: number;
    clicks_count: number;
    orders_count: number;
    saves_count?: number;
    ranking_score?: number;
    is_featured?: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Seller Studio', href: '/dashboard' },
    { title: 'My Gigs', href: '/seller/gigs' },
];

const tabs: { key: string; label: string }[] = [
    { key: 'all', label: 'All' },
    { key: 'active', label: 'Active' },
    { key: 'pending_review', label: 'In Review' },
    { key: 'draft', label: 'Drafts' },
    { key: 'requires_modification', label: 'Needs Changes' },
    { key: 'paused', label: 'Paused' },
    { key: 'rejected', label: 'Rejected' },
];

function statusStyle(status: GigStatusValue): string {
    switch (status) {
        case 'active':
            return 'bg-emerald-600 text-white';
        case 'pending_review':
            return 'bg-amber-500 text-white';
        case 'requires_modification':
        case 'rejected':
            return 'bg-destructive text-white';
        case 'paused':
            return 'bg-slate-600 text-white';
        default:
            return 'bg-secondary text-secondary-foreground';
    }
}

export default function MyGigs({
    gigs,
    counts,
    activeFilter,
    gigLimit,
}: {
    gigs: GigListItem[];
    counts: Record<string, number>;
    activeFilter: string;
    gigLimit: { used: number; max: number; level: string };
}) {
    const canCreate = gigLimit.used < gigLimit.max;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="My Gigs" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">My Gigs</h1>
                            <Badge variant="outline">
                                {gigLimit.used} / {gigLimit.max} slots ({gigLimit.level})
                            </Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Create productized services with structured Basic, Standard &amp; Premium packages.
                        </p>
                    </div>

                    <Button asChild disabled={!canCreate} className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                        <Link href={route('seller.gigs.create')}>
                            <Plus className="size-4" /> Create a New Gig
                        </Link>
                    </Button>
                </div>

                {/* Filter Tabs */}
                <div className="flex flex-wrap gap-1.5 border-b pb-3">
                    {tabs.map((tab) => {
                        const active = activeFilter === tab.key;
                        return (
                            <Link
                                key={tab.key}
                                href={tab.key === 'all' ? route('seller.gigs.index') : route('seller.gigs.index', { status: tab.key })}
                                preserveScroll
                                className={cn(
                                    'relative rounded-lg px-3 py-1.5 text-xs font-semibold transition-colors',
                                    active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {active && (
                                    <motion.span
                                        layoutId="seller-gigs-tab"
                                        transition={spring.snappy}
                                        className="bg-muted ring-border absolute inset-0 -z-10 rounded-lg ring-1"
                                    />
                                )}
                                {tab.label} ({counts[tab.key] ?? 0})
                            </Link>
                        );
                    })}
                </div>

                {gigs.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-14 text-center">
                            <Package className="text-muted-foreground/50 mb-3 size-10" />
                            <p className="font-semibold">No gigs in this view yet</p>
                            <p className="text-muted-foreground mt-1 max-w-md text-sm">
                                Launch the 6-step Gig Wizard to publish your first service with packages, FAQs, requirements, and gallery media.
                            </p>
                            {canCreate && (
                                <Button asChild className="bg-brand-600 hover:bg-brand-700 mt-4 text-white">
                                    <Link href={route('seller.gigs.create')}>
                                        <Plus className="size-4" /> Create Your First Gig
                                    </Link>
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                ) : (
                    <Stagger gap={0.05} onView={false} className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {gigs.map((gig) => (
                            <StaggerItem key={gig.id}>
                                <Card className="border-border/70 flex h-full flex-col overflow-hidden">
                                    <div className="bg-muted relative aspect-[1280/769]">
                                        {gig.cover_url ? (
                                            <img src={gig.cover_url} alt={gig.title} className="size-full object-cover" />
                                        ) : (
                                            <div className="text-muted-foreground flex size-full items-center justify-center text-xs">
                                                No cover uploaded yet (Step {gig.current_step}/6)
                                            </div>
                                        )}
                                        <Badge className={cn('absolute top-3 left-3', statusStyle(gig.status))}>{gig.status_label}</Badge>
                                        {typeof gig.ranking_score === 'number' && (
                                            <Link
                                                href={route('seller.analytics.index')}
                                                className="absolute top-3 right-3 rounded-full bg-black/65 px-2.5 py-0.5 font-mono text-[11px] font-semibold text-white backdrop-blur-md transition hover:bg-black/80"
                                            >
                                                Rank {gig.ranking_score.toFixed(0)}/100
                                            </Link>
                                        )}
                                    </div>

                                    <CardContent className="flex flex-1 flex-col justify-between gap-4 p-4">
                                        <div className="space-y-2">
                                            {gig.category && (
                                                <p className="text-muted-foreground text-xs">
                                                    {gig.category} {gig.subcategory ? `> ${gig.subcategory}` : ''}
                                                </p>
                                            )}
                                            <h3 className="line-clamp-2 leading-snug font-semibold">{gig.title}</h3>
                                            {gig.rejection_reason && (
                                                <div className="text-destructive flex items-start gap-1.5 text-xs">
                                                    <AlertCircle className="mt-0.5 size-3.5 shrink-0" />
                                                    <span>{gig.rejection_reason}</span>
                                                </div>
                                            )}
                                        </div>

                                        <div className="space-y-3 border-t pt-3">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="text-muted-foreground">
                                                    {gig.orders_count} orders · {gig.impressions_count} views
                                                </span>
                                                <span className="font-display text-sm font-bold">
                                                    {gig.min_price_cents ? `From $${Math.round(gig.min_price_cents / 100)}` : 'Draft'}
                                                </span>
                                            </div>

                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Button size="sm" variant="outline" asChild className="flex-1">
                                                    <Link href={route('seller.gigs.edit', gig.id)}>
                                                        <Edit3 className="size-3.5" /> Edit
                                                    </Link>
                                                </Button>

                                                <Button size="sm" variant="ghost" asChild title="Buyer Preview">
                                                    <Link href={route('seller.gigs.preview', gig.id)}>
                                                        <Eye className="size-4" />
                                                    </Link>
                                                </Button>

                                                {(gig.status === 'active' || gig.status === 'paused') && (
                                                    <Button
                                                        size="sm"
                                                        variant="ghost"
                                                        title={gig.status === 'active' ? 'Pause Gig' : 'Activate Gig'}
                                                        onClick={() =>
                                                            router.patch(route('seller.gigs.toggle-pause', gig.id), {}, { preserveScroll: true })
                                                        }
                                                    >
                                                        {gig.status === 'active' ? <Pause className="size-4" /> : <Play className="size-4" />}
                                                    </Button>
                                                )}

                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="text-destructive"
                                                    title="Delete Gig"
                                                    onClick={() => {
                                                        if (confirm('Delete this gig?')) {
                                                            router.delete(route('seller.gigs.destroy', gig.id), { preserveScroll: true });
                                                        }
                                                    }}
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        </div>
                                    </CardContent>
                                </Card>
                            </StaggerItem>
                        ))}
                    </Stagger>
                )}
            </div>
        </AppLayout>
    );
}
