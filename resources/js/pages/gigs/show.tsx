import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import PublicLayout from '@/layouts/public-layout';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { PackageTier } from '@/types/gig';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check, ChevronDown, Clock, FileText, Globe2, RefreshCw, ShieldCheck, Sparkles, Star } from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';

interface GigShowProps {
    isPreview?: boolean;
    gig: {
        id: number;
        title: string;
        slug: string;
        status: string;
        status_label: string;
        has_three_packages: boolean;
        description_html: string | null;
        category: { id: number; name: string; slug: string } | null;
        subcategory: { id: number; name: string; slug: string } | null;
        service_type: { id: number; name: string; slug: string } | null;
        tags: string[];
        metadata: Record<string, string[]>;
        packages: {
            tier: PackageTier;
            label: string;
            name: string;
            description: string;
            delivery_days: number;
            revisions: number | null;
            price_cents: number;
            features: Record<string, boolean | number>;
        }[];
        feature_labels: Record<string, string>;
        extras: {
            id: number;
            title: string;
            description: string | null;
            price_cents: number;
            extra_days: number;
        }[];
        faqs: { id: number; question: string; answer: string }[];
        requirements_count: number;
        media: {
            id: number;
            type: 'image' | 'video' | 'pdf';
            url: string;
            thumbnail_url: string | null;
            original_name: string;
        }[];
    };
    seller: {
        name: string;
        username: string | null;
        avatar: string | null;
        country_code: string | null;
        tagline: string | null;
        bio: string | null;
        level: string;
        languages: { language: string; level: string }[];
        skills: string[];
        rating_avg: number | null;
        reviews_count: number;
        completed_orders_count: number;
    };
}

export default function GigShow({ isPreview = false, gig, seller }: GigShowProps) {
    const getInitials = useInitials();
    const visualMedia = gig.media.filter((m) => m.type === 'image' || m.type === 'video');
    const pdfs = gig.media.filter((m) => m.type === 'pdf');

    const [activeMediaIdx, setActiveMediaIdx] = useState(0);
    const [selectedTier, setSelectedTier] = useState<PackageTier>(gig.packages[0]?.tier ?? 'basic');
    const [openFaqId, setOpenFaqId] = useState<number | null>(gig.faqs[0]?.id ?? null);

    const activeMedia = visualMedia[activeMediaIdx];
    const activePkg = gig.packages.find((p) => p.tier === selectedTier) ?? gig.packages[0];

    return (
        <PublicLayout>
            <Head title={gig.title} />

            {isPreview && (
                <div className="border-brand-500/30 bg-brand-500/10 border-b">
                    <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-3 px-4 py-2.5 sm:px-6 lg:px-8">
                        <div className="flex items-center gap-2 text-xs font-medium">
                            <Sparkles className="text-brand-500 size-4" />
                            <span>
                                <strong>Seller Preview Mode</strong> · Status: {gig.status_label}
                            </span>
                        </div>
                        <Button size="sm" variant="outline" asChild>
                            <Link href={route('seller.gigs.edit', { gig: gig.id, step: 6 })}>
                                <ArrowLeft className="size-3.5" /> Back to Wizard
                            </Link>
                        </Button>
                    </div>
                </div>
            )}

            <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                {/* Breadcrumb */}
                <div className="text-muted-foreground mb-4 flex flex-wrap items-center gap-2 text-xs">
                    {gig.category && <span>{gig.category.name}</span>}
                    {gig.subcategory && <span>/ {gig.subcategory.name}</span>}
                    {gig.service_type && <span>/ {gig.service_type.name}</span>}
                </div>

                <div className="grid gap-8 lg:grid-cols-12">
                    {/* Left Column */}
                    <div className="space-y-8 lg:col-span-8">
                        <div className="space-y-4">
                            <h1 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">{gig.title}</h1>

                            {/* Seller mini strip */}
                            <div className="flex flex-wrap items-center gap-3 text-sm">
                                <Avatar className="size-9">
                                    <AvatarImage src={seller.avatar ?? undefined} alt={seller.name} />
                                    <AvatarFallback>{getInitials(seller.name)}</AvatarFallback>
                                </Avatar>
                                <div>
                                    <div className="flex items-center gap-2">
                                        <span className="font-semibold">{seller.name}</span>
                                        <Badge variant="secondary" className="text-[11px]">
                                            {seller.level}
                                        </Badge>
                                    </div>
                                    <div className="text-muted-foreground flex items-center gap-2 text-xs">
                                        {seller.rating_avg ? (
                                            <span className="inline-flex items-center gap-1 font-medium text-amber-500">
                                                <Star className="size-3.5 fill-amber-500" /> {seller.rating_avg.toFixed(1)} ({seller.reviews_count})
                                            </span>
                                        ) : (
                                            <span>New Seller on Hirely</span>
                                        )}
                                        {seller.country_code && (
                                            <span className="inline-flex items-center gap-1">
                                                · <Globe2 className="size-3" /> {seller.country_code}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </div>
                        </div>

                        {/* Gallery */}
                        <div className="space-y-3">
                            <div className="border-border bg-muted relative aspect-[1280/769] overflow-hidden rounded-2xl border">
                                {activeMedia ? (
                                    activeMedia.type === 'video' ? (
                                        <video src={activeMedia.url} controls className="size-full bg-black object-contain" />
                                    ) : (
                                        <img src={activeMedia.url} alt={gig.title} className="size-full object-cover" />
                                    )
                                ) : (
                                    <div className="text-muted-foreground flex size-full items-center justify-center text-sm">
                                        No gallery media uploaded yet
                                    </div>
                                )}
                            </div>

                            {visualMedia.length > 1 && (
                                <div className="flex gap-2.5 overflow-x-auto pb-1">
                                    {visualMedia.map((m, idx) => (
                                        <button
                                            key={m.id}
                                            type="button"
                                            onClick={() => setActiveMediaIdx(idx)}
                                            className={cn(
                                                'aspect-[1280/769] w-24 shrink-0 overflow-hidden rounded-lg border-2 transition',
                                                idx === activeMediaIdx ? 'border-brand-600' : 'border-transparent opacity-70 hover:opacity-100',
                                            )}
                                        >
                                            {m.type === 'video' ? (
                                                <div className="flex size-full items-center justify-center bg-slate-900 text-xs font-medium text-white">
                                                    Video
                                                </div>
                                            ) : (
                                                <img src={m.thumbnail_url ?? m.url} alt={m.original_name} className="size-full object-cover" />
                                            )}
                                        </button>
                                    ))}
                                </div>
                            )}
                        </div>

                        {/* Metadata Specs */}
                        {Object.keys(gig.metadata).length > 0 && (
                            <Card>
                                <CardContent className="grid gap-4 p-5 sm:grid-cols-2">
                                    {Object.entries(gig.metadata).map(([attr, values]) => (
                                        <div key={attr}>
                                            <p className="text-muted-foreground text-xs font-medium">{attr}</p>
                                            <p className="mt-0.5 text-sm font-semibold">{values.join(', ')}</p>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Description */}
                        <section className="space-y-3">
                            <h2 className="font-display text-xl font-bold">About this Gig</h2>
                            {gig.description_html ? (
                                <div
                                    className="prose prose-sm dark:prose-invert max-w-none leading-relaxed"
                                    dangerouslySetInnerHTML={{ __html: gig.description_html }}
                                />
                            ) : (
                                <p className="text-muted-foreground text-sm">No description saved yet.</p>
                            )}
                        </section>

                        {/* Portfolio PDFs */}
                        {pdfs.length > 0 && (
                            <section className="space-y-2">
                                <h3 className="text-sm font-semibold">Portfolio Samples (PDF)</h3>
                                <div className="flex flex-wrap gap-2">
                                    {pdfs.map((pdf) => (
                                        <a
                                            key={pdf.id}
                                            href={pdf.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="border-border hover:border-brand-500/50 inline-flex items-center gap-2 rounded-lg border px-3 py-2 text-xs font-medium"
                                        >
                                            <FileText className="text-brand-500 size-4" />
                                            {pdf.original_name}
                                        </a>
                                    ))}
                                </div>
                            </section>
                        )}

                        {/* Seller Card */}
                        <section className="space-y-3">
                            <h2 className="font-display text-xl font-bold">About the Seller</h2>
                            <Card>
                                <CardContent className="space-y-4 p-6">
                                    <div className="flex items-start gap-4">
                                        <Avatar className="size-14">
                                            <AvatarImage src={seller.avatar ?? undefined} alt={seller.name} />
                                            <AvatarFallback>{getInitials(seller.name)}</AvatarFallback>
                                        </Avatar>
                                        <div className="space-y-1">
                                            <h3 className="font-display text-lg font-bold">{seller.name}</h3>
                                            {seller.tagline && <p className="text-muted-foreground text-sm">{seller.tagline}</p>}
                                        </div>
                                    </div>
                                    {seller.bio && <p className="text-sm leading-relaxed">{seller.bio}</p>}
                                    {seller.skills.length > 0 && (
                                        <div className="flex flex-wrap gap-1.5">
                                            {seller.skills.map((skill) => (
                                                <Badge key={skill} variant="secondary">
                                                    {skill}
                                                </Badge>
                                            ))}
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        </section>

                        {/* FAQs */}
                        {gig.faqs.length > 0 && (
                            <section className="space-y-3">
                                <h2 className="font-display text-xl font-bold">Frequently Asked Questions</h2>
                                <div className="divide-border rounded-2xl border">
                                    {gig.faqs.map((faq) => {
                                        const open = openFaqId === faq.id;
                                        return (
                                            <div key={faq.id} className="p-4">
                                                <button
                                                    type="button"
                                                    onClick={() => setOpenFaqId(open ? null : faq.id)}
                                                    className="flex w-full items-center justify-between gap-3 text-left text-sm font-semibold"
                                                >
                                                    <span>{faq.question}</span>
                                                    <ChevronDown className={cn('size-4 transition-transform', open && 'rotate-180')} />
                                                </button>
                                                {open && <p className="text-muted-foreground mt-2 text-sm leading-relaxed">{faq.answer}</p>}
                                            </div>
                                        );
                                    })}
                                </div>
                            </section>
                        )}

                        {/* Search Tags */}
                        {gig.tags.length > 0 && (
                            <div className="flex flex-wrap items-center gap-2 pt-2">
                                <span className="text-muted-foreground text-xs font-semibold uppercase">Tags:</span>
                                {gig.tags.map((tag) => (
                                    <Badge key={tag} variant="outline">
                                        {tag}
                                    </Badge>
                                ))}
                            </div>
                        )}
                    </div>

                    {/* Right Sticky Pricing Card */}
                    <div className="lg:col-span-4">
                        <div className="sticky top-24 space-y-4">
                            {gig.packages.length > 0 ? (
                                <Card className="border-border/80 shadow-soft overflow-hidden">
                                    {gig.packages.length > 1 && (
                                        <div className="bg-muted/40 grid grid-cols-3 border-b">
                                            {gig.packages.map((pkg) => {
                                                const active = pkg.tier === activePkg?.tier;
                                                return (
                                                    <button
                                                        key={pkg.tier}
                                                        type="button"
                                                        onClick={() => setSelectedTier(pkg.tier)}
                                                        className={cn(
                                                            'relative py-3 text-xs font-bold transition-colors',
                                                            active
                                                                ? 'text-brand-600 dark:text-brand-400'
                                                                : 'text-muted-foreground hover:text-foreground',
                                                        )}
                                                    >
                                                        {active && (
                                                            <motion.span
                                                                layoutId="gig-preview-pkg-tab"
                                                                transition={spring.snappy}
                                                                className="bg-brand-600 absolute right-0 bottom-0 left-0 h-0.5"
                                                            />
                                                        )}
                                                        {pkg.label}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    )}

                                    {activePkg && (
                                        <CardContent className="space-y-5 p-6">
                                            <div className="flex items-baseline justify-between gap-2">
                                                <h3 className="font-display text-base font-bold">{activePkg.name}</h3>
                                                <span className="font-display text-2xl font-extrabold">
                                                    ${Math.round(activePkg.price_cents / 100)}
                                                </span>
                                            </div>

                                            <p className="text-muted-foreground text-sm">{activePkg.description}</p>

                                            <div className="flex items-center gap-4 text-xs font-semibold">
                                                <span className="inline-flex items-center gap-1.5">
                                                    <Clock className="text-brand-500 size-4" />
                                                    {activePkg.delivery_days}-day delivery
                                                </span>
                                                <span className="inline-flex items-center gap-1.5">
                                                    <RefreshCw className="text-brand-500 size-4" />
                                                    {activePkg.revisions === null ? 'Unlimited revisions' : `${activePkg.revisions} revisions`}
                                                </span>
                                            </div>

                                            {Object.keys(activePkg.features).length > 0 && (
                                                <ul className="space-y-2 border-t pt-3 text-xs">
                                                    {Object.entries(activePkg.features).map(([key, val]) => {
                                                        if (val === false) return null;
                                                        return (
                                                            <li key={key} className="flex items-center gap-2">
                                                                <Check className="size-3.5 text-emerald-500" />
                                                                <span>
                                                                    {gig.feature_labels[key] ?? key}
                                                                    {typeof val === 'number' ? `: ${val}` : ''}
                                                                </span>
                                                            </li>
                                                        );
                                                    })}
                                                </ul>
                                            )}

                                            <Button disabled className="bg-brand-600 w-full text-white">
                                                Continue (${Math.round(activePkg.price_cents / 100)}) — Checkout in Phase 3
                                            </Button>

                                            <div className="text-muted-foreground flex items-center justify-center gap-1.5 text-xs">
                                                <ShieldCheck className="size-4 text-emerald-500" />
                                                <span>Escrow Protected · {gig.requirements_count} brief questions after order</span>
                                            </div>
                                        </CardContent>
                                    )}
                                </Card>
                            ) : (
                                <Card>
                                    <CardContent className="text-muted-foreground p-6 text-center text-sm">
                                        Complete Step 2 (Scope &amp; Pricing) to preview buyer packages.
                                    </CardContent>
                                </Card>
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
