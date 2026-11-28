import { Reveal } from '@/components/motion';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { useInitials } from '@/hooks/use-initials';
import PublicLayout from '@/layouts/public-layout';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { PackageTier } from '@/types/gig';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, CheckCircle2, Clock, CreditCard, Lock, RefreshCw, ShieldCheck, Sparkles } from 'lucide-react';
import { motion } from 'motion/react';
import { useMemo, useState } from 'react';

interface CheckoutPackage {
    tier: PackageTier;
    label: string;
    name: string;
    description: string;
    delivery_days: number;
    revisions: number | null;
    price_cents: number;
}

interface CheckoutExtra {
    id: number;
    title: string;
    description: string | null;
    price_cents: number;
    extra_days: number;
}

interface FeeSchedule {
    buyer_fee_percent: number;
    buyer_small_order_fee_cents: number;
    buyer_small_order_threshold_cents: number;
    seller_commission_percent: number;
    clearance_days: number;
    auto_complete_days: number;
}

interface Props {
    gig: {
        id: number;
        title: string;
        slug: string;
        cover_url: string | null;
        requirements_count: number;
        seller: {
            name: string;
            username: string | null;
            avatar: string | null;
            level: string;
        };
        packages: CheckoutPackage[];
        extras: CheckoutExtra[];
    };
    initialTier: PackageTier;
    initialExtraIds: number[];
    feeSchedule: FeeSchedule;
    stripeConfigured: boolean;
    paymentGateway?: {
        mode: string;
        is_stripe_active: boolean;
        is_live_mode: boolean;
        is_sandbox_allowed: boolean;
    };
}

function formatMoney(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

export default function OrderCheckout({ gig, initialTier, initialExtraIds, feeSchedule, stripeConfigured, paymentGateway }: Props) {
    const getInitials = useInitials();
    const sandboxAllowed = paymentGateway?.is_sandbox_allowed ?? true;
    const [selectedTier, setSelectedTier] = useState<PackageTier>(initialTier);
    const [selectedExtraIds, setSelectedExtraIds] = useState<number[]>(initialExtraIds);
    const [gateway, setGateway] = useState<'sandbox' | 'stripe'>(
        !sandboxAllowed || stripeConfigured ? 'stripe' : 'sandbox',
    );
    const [submitting, setSubmitting] = useState(false);

    const activePkg = gig.packages.find((p) => p.tier === selectedTier) ?? gig.packages[0];

    const summary = useMemo(() => {
        const chosenExtras = gig.extras.filter((e) => selectedExtraIds.includes(e.id));
        const extrasCents = chosenExtras.reduce((sum, e) => sum + e.price_cents, 0);
        const extraDays = chosenExtras.reduce((sum, e) => sum + e.extra_days, 0);
        const subtotalCents = (activePkg?.price_cents ?? 0) + extrasCents;

        let buyerFeeCents = Math.round(subtotalCents * (feeSchedule.buyer_fee_percent / 100));
        if (subtotalCents < feeSchedule.buyer_small_order_threshold_cents) {
            buyerFeeCents += feeSchedule.buyer_small_order_fee_cents;
        }

        return {
            extrasCents,
            subtotalCents,
            buyerFeeCents,
            totalCents: subtotalCents + buyerFeeCents,
            deliveryDays: Math.max(1, (activePkg?.delivery_days ?? 1) + extraDays),
        };
    }, [activePkg, gig.extras, selectedExtraIds, feeSchedule]);

    const toggleExtra = (extraId: number) => {
        setSelectedExtraIds((prev) => (prev.includes(extraId) ? prev.filter((id) => id !== extraId) : [...prev, extraId]));
    };

    const handleSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        if (submitting || !activePkg) return;
        setSubmitting(true);

        router.post(
            route('orders.store'),
            {
                gig_id: gig.id,
                tier: activePkg.tier,
                extra_ids: selectedExtraIds,
                gateway,
            },
            {
                onFinish: () => setSubmitting(false),
            },
        );
    };

    return (
        <PublicLayout>
            <Head title={`Checkout — ${gig.title}`} />

            <div className="mx-auto max-w-6xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="mb-6 flex items-center justify-between gap-4">
                    <Button variant="ghost" size="sm" asChild>
                        <Link
                            href={gig.seller.username ? route('gigs.show', { username: gig.seller.username, slug: gig.slug }) : route('gigs.index')}
                        >
                            <ArrowLeft className="size-4" /> Back to Gig Details
                        </Link>
                    </Button>
                    <Badge variant="outline" className="gap-1.5 border-emerald-500/40 text-emerald-600 dark:text-emerald-400">
                        <Lock className="size-3.5" /> 256-bit Escrow Protected Checkout
                    </Badge>
                </div>

                <form onSubmit={handleSubmit} className="grid gap-8 lg:grid-cols-12">
                    {/* Left Configuration */}
                    <div className="space-y-6 lg:col-span-8">
                        <Reveal>
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">1. Confirm Package Tier</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-3 sm:grid-cols-3">
                                    {gig.packages.map((pkg) => {
                                        const active = pkg.tier === activePkg?.tier;
                                        return (
                                            <motion.button
                                                key={pkg.tier}
                                                type="button"
                                                whileHover={{ y: -2 }}
                                                transition={spring.snappy}
                                                onClick={() => setSelectedTier(pkg.tier)}
                                                className={cn(
                                                    'flex flex-col justify-between rounded-xl border p-4 text-left transition-colors',
                                                    active
                                                        ? 'border-brand-600 bg-brand-600/5 ring-brand-600/20 ring-2'
                                                        : 'border-border hover:bg-muted/50',
                                                )}
                                            >
                                                <div>
                                                    <div className="flex items-center justify-between gap-2">
                                                        <span className="text-muted-foreground text-xs font-bold tracking-wider uppercase">
                                                            {pkg.label}
                                                        </span>
                                                        {active && <CheckCircle2 className="text-brand-600 size-4" />}
                                                    </div>
                                                    <p className="font-display mt-1 text-base font-bold">{pkg.name}</p>
                                                    <p className="text-muted-foreground mt-1.5 line-clamp-2 text-xs">{pkg.description}</p>
                                                </div>

                                                <div className="mt-4 border-t pt-3">
                                                    <p className="font-display text-xl font-extrabold">{formatMoney(pkg.price_cents)}</p>
                                                    <p className="text-muted-foreground mt-0.5 text-[11px]">
                                                        {pkg.delivery_days}d · {pkg.revisions === null ? 'Unlimited rev.' : `${pkg.revisions} rev.`}
                                                    </p>
                                                </div>
                                            </motion.button>
                                        );
                                    })}
                                </CardContent>
                            </Card>
                        </Reveal>

                        {gig.extras.length > 0 && (
                            <Reveal delay={0.05}>
                                <Card>
                                    <CardHeader>
                                        <CardTitle className="font-display text-lg">2. Optional Gig Extras</CardTitle>
                                    </CardHeader>
                                    <CardContent className="space-y-3">
                                        {gig.extras.map((extra) => (
                                            <label
                                                key={extra.id}
                                                className="hover:bg-muted/40 flex cursor-pointer items-start justify-between gap-4 rounded-xl border p-4 transition-colors"
                                            >
                                                <span className="flex items-start gap-3">
                                                    <Checkbox
                                                        checked={selectedExtraIds.includes(extra.id)}
                                                        onCheckedChange={() => toggleExtra(extra.id)}
                                                        className="mt-0.5"
                                                    />
                                                    <span>
                                                        <span className="block text-sm font-semibold">{extra.title}</span>
                                                        {extra.description && (
                                                            <span className="text-muted-foreground mt-0.5 block text-xs">{extra.description}</span>
                                                        )}
                                                        {extra.extra_days > 0 && (
                                                            <span className="text-muted-foreground mt-1 inline-block text-[11px]">
                                                                Adds +{extra.extra_days} delivery day(s)
                                                            </span>
                                                        )}
                                                    </span>
                                                </span>
                                                <span className="font-display text-sm font-bold">+{formatMoney(extra.price_cents)}</span>
                                            </label>
                                        ))}
                                    </CardContent>
                                </Card>
                            </Reveal>
                        )}

                        <Reveal delay={0.1}>
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">{gig.extras.length > 0 ? '3.' : '2.'} Payment Method</CardTitle>
                                </CardHeader>
                                <CardContent className="grid gap-3 sm:grid-cols-2">
                                    {sandboxAllowed && (
                                        <button
                                            type="button"
                                            onClick={() => setGateway('sandbox')}
                                            className={cn(
                                                'flex flex-col gap-1.5 rounded-xl border p-4 text-left transition-colors',
                                                gateway === 'sandbox'
                                                    ? 'border-brand-600 bg-brand-600/5 ring-brand-600/20 ring-2'
                                                    : 'border-border hover:bg-muted/50',
                                            )}
                                        >
                                            <span className="flex items-center justify-between text-sm font-semibold">
                                                <span className="inline-flex items-center gap-2">
                                                    <Sparkles className="text-brand-500 size-4" /> Mitlance Escrow Sandbox
                                                </span>
                                                {gateway === 'sandbox' && <CheckCircle2 className="text-brand-600 size-4" />}
                                            </span>
                                            <span className="text-muted-foreground text-xs">
                                                Instant test payment funding our double-entry escrow ledger locally.
                                            </span>
                                        </button>
                                    )}

                                    <button
                                        type="button"
                                        disabled={!stripeConfigured}
                                        onClick={() => stripeConfigured && setGateway('stripe')}
                                        className={cn(
                                            'flex flex-col gap-1.5 rounded-xl border p-4 text-left transition-colors disabled:cursor-not-allowed disabled:opacity-60',
                                            !sandboxAllowed && 'sm:col-span-2',
                                            gateway === 'stripe'
                                                ? 'border-brand-600 bg-brand-600/5 ring-brand-600/20 ring-2'
                                                : 'border-border hover:bg-muted/50',
                                        )}
                                    >
                                        <span className="flex items-center justify-between text-sm font-semibold">
                                            <span className="inline-flex items-center gap-2">
                                                <CreditCard className="size-4" /> Official Stripe Checkout
                                            </span>
                                            {gateway === 'stripe' && <CheckCircle2 className="text-brand-600 size-4" />}
                                        </span>
                                        <span className="text-muted-foreground text-xs">
                                            {stripeConfigured
                                                ? 'Pay securely via Stripe Hosted Checkout (Visa, Mastercard, Apple Pay, Google Pay).'
                                                : 'Super Admin can activate live Stripe Checkout in Admin → Stripe & Payments.'}
                                        </span>
                                    </button>
                                </CardContent>
                            </Card>
                        </Reveal>
                    </div>

                    {/* Sticky Summary */}
                    <div className="lg:col-span-4">
                        <Card className="border-border/80 shadow-soft sticky top-24">
                            <CardContent className="space-y-5 p-6">
                                <div className="flex items-center gap-3 border-b pb-4">
                                    {gig.cover_url && <img src={gig.cover_url} alt={gig.title} className="size-16 rounded-lg object-cover" />}
                                    <div className="min-w-0 space-y-1">
                                        <p className="line-clamp-2 text-sm leading-snug font-bold">{gig.title}</p>
                                        <div className="text-muted-foreground flex items-center gap-2 text-xs">
                                            <Avatar className="size-5">
                                                <AvatarImage src={gig.seller.avatar ?? undefined} />
                                                <AvatarFallback className="text-[9px]">{getInitials(gig.seller.name)}</AvatarFallback>
                                            </Avatar>
                                            <span className="truncate">{gig.seller.name}</span>
                                        </div>
                                    </div>
                                </div>

                                <div className="space-y-2.5 text-sm">
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">{activePkg?.name} Package</span>
                                        <span className="font-semibold">{formatMoney(activePkg?.price_cents ?? 0)}</span>
                                    </div>
                                    {summary.extrasCents > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Gig Extras</span>
                                            <span className="font-semibold">{formatMoney(summary.extrasCents)}</span>
                                        </div>
                                    )}
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Service Fee ({feeSchedule.buyer_fee_percent}%)</span>
                                        <span className="font-semibold">{formatMoney(summary.buyerFeeCents)}</span>
                                    </div>
                                    <div className="flex justify-between border-t pt-3 text-base font-extrabold">
                                        <span>Total</span>
                                        <span className="font-display text-xl">{formatMoney(summary.totalCents)}</span>
                                    </div>
                                </div>

                                <div className="text-muted-foreground flex items-center justify-between text-xs">
                                    <span className="inline-flex items-center gap-1.5">
                                        <Clock className="text-brand-500 size-3.5" /> {summary.deliveryDays}-day delivery
                                    </span>
                                    <span className="inline-flex items-center gap-1.5">
                                        <RefreshCw className="text-brand-500 size-3.5" />
                                        {activePkg?.revisions === null ? 'Unlimited rev.' : `${activePkg?.revisions ?? 0} rev.`}
                                    </span>
                                </div>

                                <Button type="submit" disabled={submitting} className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                    {submitting ? 'Preparing Checkout...' : `Continue to Payment (${formatMoney(summary.totalCents)})`}
                                </Button>

                                <div className="text-muted-foreground bg-muted/50 flex items-start gap-2 rounded-lg p-3 text-xs leading-relaxed">
                                    <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                    <span>
                                        Funds are held safely in Mitlance Escrow and only released after you accept delivery (or after{' '}
                                        {feeSchedule.auto_complete_days} days with no revision request).
                                    </span>
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                </form>
            </div>
        </PublicLayout>
    );
}
