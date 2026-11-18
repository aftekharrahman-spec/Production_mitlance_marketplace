import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, BarChart3, CheckCircle2, Eye, Package, RefreshCw, SlidersHorizontal, Sparkles, TrendingUp, XCircle } from 'lucide-react';
import { useState } from 'react';

interface PillarMetric {
    score: number;
    max: number;
    normalized: number;
    [key: string]: number | string | boolean;
}

interface RankingBreakdown {
    pillars?: {
        rating: PillarMetric;
        reliability: PillarMetric;
        conversion: PillarMetric;
        authority: PillarMetric;
        quality: PillarMetric;
        freshness: PillarMetric;
    };
    modifiers?: {
        is_featured: boolean;
        featured_boost: number;
        admin_boost_score: number;
    };
    raw_pillar_total?: number;
    final_score?: number;
    tier_label?: string;
    optimization_tips?: string[];
}

interface ModerationGig {
    id: number;
    title: string;
    status: string;
    status_label: string;
    rejection_reason: string | null;
    category: string | null;
    subcategory: string | null;
    min_price_cents: number | null;
    impressions_count: number;
    clicks_count: number;
    orders_count: number;
    saves_count: number;
    ranking_score: number;
    ranking_breakdown: RankingBreakdown | null;
    is_featured: boolean;
    admin_boost_score: number;
    ranked_at: string | null;
    cover_url: string | null;
    seller: { name: string; username: string | null; email: string };
}

interface RankingRules {
    rating_weight: number;
    reliability_weight: number;
    conversion_weight: number;
    authority_weight: number;
    quality_weight: number;
    freshness_weight: number;
    bayesian_prior_weight: number;
    bayesian_prior_mean: number;
    honeymoon_days: number;
    online_boost: number;
    featured_boost: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Gig Moderation & Ranking', href: '/admin/gigs' },
];

const statusTabs = [
    { key: 'pending_review', label: 'Pending Review' },
    { key: 'requires_modification', label: 'Needs Changes' },
    { key: 'active', label: 'Active' },
    { key: 'rejected', label: 'Rejected' },
];

export default function GigModerationIndex({
    gigs,
    activeStatus,
    counts,
    rankingRules,
}: {
    gigs: ModerationGig[];
    activeStatus: string;
    counts: Record<string, number>;
    rankingRules: RankingRules;
}) {
    const [feedbackModal, setFeedbackModal] = useState<{ gig: ModerationGig; decision: 'requires_modification' | 'rejected' } | null>(null);
    const [reason, setReason] = useState('');
    const [showAlgorithmPanel, setShowAlgorithmPanel] = useState(false);
    const [rankingModalGig, setRankingModalGig] = useState<ModerationGig | null>(null);
    const [featuredToggle, setFeaturedToggle] = useState<boolean>(false);
    const [boostInput, setBoostInput] = useState<string>('0');
    const [recomputing, setRecomputing] = useState(false);

    const rulesForm = useForm({
        rating_weight: rankingRules.rating_weight,
        reliability_weight: rankingRules.reliability_weight,
        conversion_weight: rankingRules.conversion_weight,
        authority_weight: rankingRules.authority_weight,
        quality_weight: rankingRules.quality_weight,
        freshness_weight: rankingRules.freshness_weight,
        bayesian_prior_weight: rankingRules.bayesian_prior_weight,
        bayesian_prior_mean: rankingRules.bayesian_prior_mean,
        honeymoon_days: rankingRules.honeymoon_days,
        online_boost: rankingRules.online_boost,
        featured_boost: rankingRules.featured_boost,
    });

    const approve = (gig: ModerationGig) => {
        router.post(route('admin.gigs.moderate', gig.id), { status: 'active' }, { preserveScroll: true });
    };

    const submitFeedback = (e: React.FormEvent) => {
        e.preventDefault();
        if (!feedbackModal) return;
        router.post(
            route('admin.gigs.moderate', feedbackModal.gig.id),
            { status: feedbackModal.decision, reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedbackModal(null);
                    setReason('');
                },
            },
        );
    };

    const openRankingModal = (gig: ModerationGig) => {
        setRankingModalGig(gig);
        setFeaturedToggle(gig.is_featured);
        setBoostInput(String(gig.admin_boost_score ?? 0));
    };

    const submitGigRanking = (e: React.FormEvent) => {
        e.preventDefault();
        if (!rankingModalGig) return;

        router.post(
            route('admin.gigs.ranking', rankingModalGig.id),
            {
                is_featured: featuredToggle,
                admin_boost_score: parseFloat(boostInput || '0'),
            },
            {
                preserveScroll: true,
                onSuccess: () => setRankingModalGig(null),
            },
        );
    };

    const submitRankingRules = (e: React.FormEvent) => {
        e.preventDefault();
        rulesForm.put(route('admin.gigs.ranking-rules'), {
            preserveScroll: true,
        });
    };

    const triggerRecomputeAll = () => {
        setRecomputing(true);
        router.post(
            route('admin.gigs.recompute-rankings'),
            {},
            {
                preserveScroll: true,
                onFinish: () => setRecomputing(false),
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Gig Moderation & Ranking Engine" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Gig Moderation &amp; Ranking Engine</h1>
                        <p className="text-muted-foreground text-sm">
                            Moderate marketplace listings, curate Mitlance&apos;s Choice badges, and govern the 6-pillar Fiverr-grade ranking
                            algorithm.
                        </p>
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setShowAlgorithmPanel((v) => !v)}>
                            <SlidersHorizontal className="size-4" />
                            {showAlgorithmPanel ? 'Hide Algorithm Weights' : 'Ranking Algorithm Weights'}
                        </Button>
                        <Button type="button" size="sm" variant="secondary" disabled={recomputing} onClick={triggerRecomputeAll}>
                            <RefreshCw className={cn('size-4', recomputing && 'animate-spin')} />
                            Recompute All Rankings
                        </Button>
                    </div>
                </div>

                {showAlgorithmPanel && (
                    <Card className="border-brand-500/30 bg-brand-500/[0.02]">
                        <CardHeader className="pb-4">
                            <CardTitle className="flex items-center gap-2 text-base">
                                <TrendingUp className="text-brand-600 size-4" />
                                Mitlance 6-Pillar Ranking Algorithm Configuration
                            </CardTitle>
                            <CardDescription>
                                Adjust the weight of each scoring pillar (standard sum = 100 pts) plus Bayesian smoothing, honeymoon boost window, and
                                live presence bonus. Saving immediately recomputes all marketplace gigs.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitRankingRules} className="space-y-4">
                                <div className="grid gap-4 sm:grid-cols-3 lg:grid-cols-6">
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Bayesian Rating Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.rating_weight}
                                            onChange={(e) => rulesForm.setData('rating_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Reliability Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.reliability_weight}
                                            onChange={(e) => rulesForm.setData('reliability_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Conversion (CTR/CVR) Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.conversion_weight}
                                            onChange={(e) => rulesForm.setData('conversion_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Seller Authority Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.authority_weight}
                                            onChange={(e) => rulesForm.setData('authority_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Listing Quality Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.quality_weight}
                                            onChange={(e) => rulesForm.setData('quality_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Freshness &amp; Queue Wt</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.freshness_weight}
                                            onChange={(e) => rulesForm.setData('freshness_weight', parseFloat(e.target.value || '0'))}
                                        />
                                    </div>
                                </div>

                                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Bayesian Prior Count (m)</Label>
                                        <Input
                                            type="number"
                                            step="1"
                                            value={rulesForm.data.bayesian_prior_weight}
                                            onChange={(e) => rulesForm.setData('bayesian_prior_weight', parseFloat(e.target.value || '5'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Bayesian Prior Mean (C)</Label>
                                        <Input
                                            type="number"
                                            step="0.1"
                                            value={rulesForm.data.bayesian_prior_mean}
                                            onChange={(e) => rulesForm.setData('bayesian_prior_mean', parseFloat(e.target.value || '4.3'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Honeymoon Window (Days)</Label>
                                        <Input
                                            type="number"
                                            value={rulesForm.data.honeymoon_days}
                                            onChange={(e) => rulesForm.setData('honeymoon_days', parseInt(e.target.value || '14', 10))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Live Online Seller Boost</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.online_boost}
                                            onChange={(e) => rulesForm.setData('online_boost', parseFloat(e.target.value || '5'))}
                                        />
                                    </div>
                                    <div className="space-y-1.5">
                                        <Label className="text-xs">Mitlance&apos;s Choice Boost</Label>
                                        <Input
                                            type="number"
                                            step="0.5"
                                            value={rulesForm.data.featured_boost}
                                            onChange={(e) => rulesForm.setData('featured_boost', parseFloat(e.target.value || '12'))}
                                        />
                                    </div>
                                </div>

                                <div className="flex justify-end gap-2">
                                    <Button type="submit" size="sm" disabled={rulesForm.processing}>
                                        Save Weights &amp; Recompute All Gigs
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <div className="flex flex-wrap gap-2 border-b pb-3">
                    {statusTabs.map((tab) => (
                        <Link
                            key={tab.key}
                            href={route('admin.gigs.index', { status: tab.key })}
                            className={cn(
                                'rounded-lg px-3.5 py-1.5 text-xs font-semibold transition',
                                activeStatus === tab.key ? 'bg-brand-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label} ({counts[tab.key] ?? 0})
                        </Link>
                    ))}
                </div>

                {gigs.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                            <Package className="text-muted-foreground/50 mb-2 size-9" />
                            <p className="font-semibold">Queue is clear</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {gigs.map((gig) => (
                            <Card key={gig.id}>
                                <CardContent className="flex flex-col justify-between gap-4 p-4 lg:flex-row lg:items-center">
                                    <div className="flex items-start gap-4">
                                        {gig.cover_url ? (
                                            <img
                                                src={gig.cover_url}
                                                alt={gig.title}
                                                className="aspect-[1280/769] w-28 shrink-0 rounded-lg object-cover"
                                            />
                                        ) : (
                                            <div className="bg-muted aspect-[1280/769] w-28 shrink-0 rounded-lg" />
                                        )}
                                        <div className="space-y-1.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="font-semibold">{gig.title}</p>
                                                {gig.is_featured && (
                                                    <Badge className="from-brand-600 bg-gradient-to-r to-cyan-500 text-[10px] text-white">
                                                        <Sparkles className="mr-1 size-3" /> Mitlance&apos;s Choice
                                                    </Badge>
                                                )}
                                                <Badge variant="secondary" className="font-mono text-[11px]">
                                                    Rank Score: {gig.ranking_score.toFixed(1)}/100
                                                </Badge>
                                                {gig.admin_boost_score !== 0 && (
                                                    <Badge variant="outline" className="font-mono text-[10px]">
                                                        Boost: {gig.admin_boost_score > 0 ? `+${gig.admin_boost_score}` : gig.admin_boost_score}
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
                                                <span>
                                                    by {gig.seller.name} ({gig.seller.username ? `@${gig.seller.username}` : gig.seller.email})
                                                </span>
                                                {gig.category && (
                                                    <Badge variant="outline" className="text-[11px]">
                                                        {gig.category}
                                                    </Badge>
                                                )}
                                                {gig.min_price_cents && <span>· From ${Math.round(gig.min_price_cents / 100)}</span>}
                                                <span>· {gig.impressions_count} impr</span>
                                                <span>· {gig.clicks_count} clicks</span>
                                                <span>· {gig.orders_count} orders</span>
                                                <span>· {gig.saves_count} saves</span>
                                            </div>
                                            {gig.rejection_reason && <p className="text-destructive text-xs">Feedback: {gig.rejection_reason}</p>}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button size="sm" variant="outline" onClick={() => openRankingModal(gig)}>
                                            <BarChart3 className="size-4" /> Ranking ({gig.ranking_score.toFixed(0)})
                                        </Button>
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={route('admin.gigs.preview', gig.id)}>
                                                <Eye className="size-4" /> Inspect
                                            </Link>
                                        </Button>
                                        {gig.status !== 'active' && (
                                            <Button size="sm" className="bg-emerald-600 text-white hover:bg-emerald-700" onClick={() => approve(gig)}>
                                                <CheckCircle2 className="size-4" /> Approve
                                            </Button>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => setFeedbackModal({ gig, decision: 'requires_modification' })}
                                        >
                                            <AlertTriangle className="size-4" /> Request Changes
                                        </Button>
                                        {gig.status !== 'rejected' && (
                                            <Button size="sm" variant="destructive" onClick={() => setFeedbackModal({ gig, decision: 'rejected' })}>
                                                <XCircle className="size-4" /> Reject
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={!!feedbackModal} onOpenChange={(o) => !o && setFeedbackModal(null)}>
                <DialogContent>
                    <form onSubmit={submitFeedback}>
                        <DialogHeader>
                            <DialogTitle>{feedbackModal?.decision === 'rejected' ? 'Reject Gig' : 'Request Modifications'}</DialogTitle>
                            <DialogDescription>
                                Explain clearly what the seller needs to fix for &ldquo;{feedbackModal?.gig.title}&rdquo;.
                            </DialogDescription>
                        </DialogHeader>
                        <div className="py-4">
                            <Textarea
                                value={reason}
                                onChange={(e) => setReason(e.target.value)}
                                placeholder="e.g., Please upload original portfolio work and clarify deliverables in the Basic package."
                                rows={4}
                                required
                            />
                        </div>
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setFeedbackModal(null)}>
                                Cancel
                            </Button>
                            <Button type="submit">Submit Decision</Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            <Dialog open={!!rankingModalGig} onOpenChange={(o) => !o && setRankingModalGig(null)}>
                <DialogContent className="sm:max-w-xl">
                    {rankingModalGig && (
                        <form onSubmit={submitGigRanking}>
                            <DialogHeader>
                                <DialogTitle className="flex items-center gap-2">
                                    <BarChart3 className="text-brand-600 size-5" />
                                    Gig Ranking Diagnostics &amp; Editorial Boost
                                </DialogTitle>
                                <DialogDescription>{rankingModalGig.title}</DialogDescription>
                            </DialogHeader>

                            <div className="space-y-4 py-4">
                                <div className="bg-muted/50 flex items-center justify-between rounded-lg border p-3">
                                    <div>
                                        <p className="text-muted-foreground text-xs font-medium tracking-wider uppercase">Composite Ranking Score</p>
                                        <p className="font-display text-2xl font-bold">{rankingModalGig.ranking_score.toFixed(2)} / 100</p>
                                    </div>
                                    <Badge variant="secondary">{rankingModalGig.ranking_breakdown?.tier_label ?? 'Standard Visibility'}</Badge>
                                </div>

                                {rankingModalGig.ranking_breakdown?.pillars && (
                                    <div className="grid gap-2.5 sm:grid-cols-2">
                                        {Object.entries(rankingModalGig.ranking_breakdown.pillars).map(([key, pillar]) => (
                                            <div key={key} className="rounded-lg border p-2.5 text-xs">
                                                <div className="flex items-center justify-between font-semibold capitalize">
                                                    <span>{key}</span>
                                                    <span className="font-mono">
                                                        {pillar.score} / {pillar.max} pts
                                                    </span>
                                                </div>
                                                <div className="bg-muted mt-1.5 h-1.5 overflow-hidden rounded-full">
                                                    <div
                                                        className="bg-brand-600 h-full rounded-full"
                                                        style={{ width: `${Math.min(100, Math.round((pillar.normalized ?? 0) * 100))}%` }}
                                                    />
                                                </div>
                                            </div>
                                        ))}
                                    </div>
                                )}

                                <div className="flex items-center justify-between rounded-lg border p-3">
                                    <div className="space-y-0.5">
                                        <Label className="text-sm font-semibold">Mitlance&apos;s Choice Badge &amp; Pin</Label>
                                        <p className="text-muted-foreground text-xs">
                                            Pin this gig to top recommended search slots with the official Mitlance&apos;s Choice badge (+
                                            {rankingRules.featured_boost} pts).
                                        </p>
                                    </div>
                                    <Switch checked={featuredToggle} onCheckedChange={setFeaturedToggle} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label className="text-xs font-semibold">Editorial Ranking Boost / Penalty (-25 to +25 pts)</Label>
                                    <Input
                                        type="number"
                                        step="0.5"
                                        min="-25"
                                        max="25"
                                        value={boostInput}
                                        onChange={(e) => setBoostInput(e.target.value)}
                                    />
                                    <p className="text-muted-foreground text-[11px]">
                                        Positive values promote emerging top talent; negative values dampen borderline listings without de-indexing.
                                    </p>
                                </div>
                            </div>

                            <DialogFooter>
                                <Button type="button" variant="outline" onClick={() => setRankingModalGig(null)}>
                                    Cancel
                                </Button>
                                <Button type="submit">Save &amp; Recompute Gig</Button>
                            </DialogFooter>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
