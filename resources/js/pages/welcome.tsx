import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { useInitials } from '@/hooks/use-initials';
import PublicLayout from '@/layouts/public-layout';
import { ease, spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { formatJobBudget, type JobCardItem } from '@/types/job';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Bot, Briefcase, Check, Code2, Layers, Lock, Megaphone, Package, Palette, Search, ShieldCheck, Star, Video } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';

interface HomeCategory {
    id: number;
    name: string;
    slug: string;
    icon: string | null;
    description: string | null;
    gigs_count: number;
    subcategories: { id: number; name: string; slug: string }[];
}

interface SpotlightSeller {
    id: number;
    name: string;
    username: string | null;
    avatar: string | null;
    country_code: string | null;
    is_online: boolean;
    level: string;
    is_pro_verified: boolean;
    tagline: string;
    rating_avg: number;
    reviews_count: number;
    completed_orders_count: number;
    skills: string[];
}

const iconMap: Record<string, typeof Code2> = {
    palette: Palette,
    'code-2': Code2,
    bot: Bot,
    megaphone: Megaphone,
    video: Video,
};

const TRENDING_SPECIALTIES = [
    { label: 'Web Application Development', query: 'Web' },
    { label: 'Logo & Brand Identity', query: 'Logo' },
    { label: 'AI Agents & Workflows', query: 'AI' },
    { label: 'Laravel & React SaaS', query: 'Laravel' },
    { label: 'UI/UX Product Design', query: 'UI' },
    { label: 'Technical SEO Audits', query: 'SEO' },
    { label: 'Mobile App Development', query: 'Mobile' },
    { label: 'SaaS Explainer Videos', query: 'Video' },
];

export default function Welcome({
    categories = [],
    featuredGigs = [],
    featuredJobs = [],
    topSellers = [],
    popularTags = [],
    platformStats = { activeGigs: 0, activeSellers: 0, countries: 1, categories: 5 },
}: {
    categories?: HomeCategory[];
    featuredGigs?: GigCardItem[];
    featuredJobs?: JobCardItem[];
    topSellers?: SpotlightSeller[];
    livePulseItems?: string[];
    popularTags?: string[];
    platformStats?: { activeGigs: number; activeSellers: number; countries: number; categories: number };
}) {
    const { auth } = usePage<SharedData>().props;
    const getInitials = useInitials();
    const [searchScope, setSearchScope] = useState<'gigs' | 'jobs'>('gigs');
    const [searchQuery, setSearchQuery] = useState('');
    const [modelTab, setModelTab] = useState<'gigs' | 'jobs'>('gigs');
    const [workflowRole, setWorkflowRole] = useState<'buyer' | 'seller'>('buyer');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        const targetRoute = searchScope === 'jobs' ? 'jobs.index' : 'gigs.index';
        router.get(route(targetRoute), searchQuery.trim() ? { q: searchQuery.trim() } : {});
    };

    const workflowSteps =
        workflowRole === 'buyer'
            ? [
                  {
                      step: '01',
                      title: 'Choose a service or post a brief',
                      desc: 'Browse fixed-price Gigs with upfront turnaround times, or post a custom job to compare vetted freelancer proposals.',
                  },
                  {
                      step: '02',
                      title: 'Fund safely through escrow',
                      desc: 'Your payment stays protected in platform escrow until work begins and milestones are submitted for your review.',
                  },
                  {
                      step: '03',
                      title: 'Review, collaborate, and approve',
                      desc: 'Share files, stream previews, and request revisions directly in workspace chat. Release payment only when satisfied.',
                  },
              ]
            : [
                  {
                      step: '01',
                      title: 'Create your profile & service tiers',
                      desc: 'Package your skills into Basic, Standard, and Premium offerings with clear scope, pricing, and delivery timelines.',
                  },
                  {
                      step: '02',
                      title: 'Win direct orders or bid on projects',
                      desc: 'Receive direct gig bookings from global buyers or apply to qualified fixed-milestone and hourly client briefs.',
                  },
                  {
                      step: '03',
                      title: 'Deliver quality work & get paid reliably',
                      desc: 'Verified escrow funding ensures clear client commitments before you start, with transparent payouts worldwide.',
                  },
              ];

    return (
        <PublicLayout hideHeaderSearch>
            <Head title="Mitlance — Hire Freelancers & Productized Services" />

            {/* 1. Minimal, Crisp Split Editorial Hero (Fiverr + Upwork Architecture) */}
            <section className="border-border/70 bg-card/40 border-b">
                <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 sm:py-16 lg:px-8 lg:py-20">
                    <div className="grid items-center gap-10 lg:grid-cols-12 lg:gap-12">
                        {/* Left Column: Editorial Headline, Unified Search & Quick Links */}
                        <div className="space-y-6 lg:col-span-7">
                            <p className="text-muted-foreground inline-flex items-center gap-2 text-xs font-semibold tracking-wider uppercase">
                                <span className="size-1.5 rounded-full bg-emerald-500" />
                                Global Freelance Marketplace
                            </p>

                            <h1 className="font-display text-foreground text-3xl font-bold tracking-tight sm:text-5xl lg:text-[3.25rem] lg:leading-[1.08]">
                                Find the right freelance talent, right away.
                            </h1>

                            <p className="text-muted-foreground max-w-2xl text-base leading-relaxed sm:text-lg">
                                Hire vetted specialists for fixed-price services or post custom milestone &amp; hourly jobs — all protected under one
                                unified escrow account.
                            </p>

                            {/* Unified Search Bar with Services / Jobs Toggle */}
                            <form
                                onSubmit={handleSearch}
                                className="border-border bg-background focus-within:border-foreground/30 flex flex-col gap-2 rounded-xl border p-1.5 shadow-xs transition-colors sm:flex-row sm:items-center"
                            >
                                <div className="bg-muted/70 inline-flex shrink-0 rounded-lg p-0.5 text-xs font-medium">
                                    <button
                                        type="button"
                                        onClick={() => setSearchScope('gigs')}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 transition-colors',
                                            searchScope === 'gigs'
                                                ? 'bg-background text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Services
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => setSearchScope('jobs')}
                                        className={cn(
                                            'rounded-md px-3 py-1.5 transition-colors',
                                            searchScope === 'jobs'
                                                ? 'bg-background text-foreground shadow-xs'
                                                : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        Jobs
                                    </button>
                                </div>

                                <div className="relative flex-1">
                                    <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                                    <Input
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder={
                                            searchScope === 'jobs'
                                                ? 'Search client briefs (e.g. "React SaaS", "UI redesign")...'
                                                : 'What service are you looking for today?'
                                        }
                                        className="h-10 border-0 bg-transparent ps-9 text-sm shadow-none focus-visible:ring-0"
                                    />
                                </div>

                                <Button
                                    type="submit"
                                    className="bg-brand-600 hover:bg-brand-700 h-10 shrink-0 rounded-lg px-6 font-medium text-white"
                                >
                                    Search
                                </Button>
                            </form>

                            {/* Popular Quick Links */}
                            {popularTags.length > 0 && (
                                <div className="flex flex-wrap items-center gap-2 text-xs">
                                    <span className="text-muted-foreground font-medium">Popular:</span>
                                    {popularTags.map((tag) => (
                                        <Link
                                            key={tag}
                                            href={route('gigs.index', { q: tag })}
                                            className="border-border bg-background hover:border-foreground/30 hover:text-foreground text-muted-foreground rounded-md border px-2.5 py-1 font-medium transition-colors"
                                        >
                                            {tag}
                                        </Link>
                                    ))}
                                </div>
                            )}

                            {/* Clean Inline Trust Row */}
                            <div className="text-muted-foreground flex flex-wrap items-center gap-x-6 gap-y-2 pt-2 text-xs sm:text-sm">
                                <span className="inline-flex items-center gap-1.5">
                                    <Check className="size-4 text-emerald-600 dark:text-emerald-400" />
                                    Escrow-protected payments
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Check className="size-4 text-emerald-600 dark:text-emerald-400" />
                                    KYC-verified sellers
                                </span>
                                <span className="inline-flex items-center gap-1.5">
                                    <Check className="size-4 text-emerald-600 dark:text-emerald-400" />
                                    24/7 dispute mediation
                                </span>
                            </div>
                        </div>

                        {/* Right Column: Grounded Marketplace Workspace Snapshot */}
                        <div className="lg:col-span-5">
                            <div className="border-border bg-background rounded-2xl border p-5 shadow-sm sm:p-6">
                                <div className="flex items-center justify-between border-b pb-4">
                                    <div>
                                        <p className="text-muted-foreground text-[11px] font-semibold tracking-wider uppercase">Dual Hiring Format</p>
                                        <h2 className="font-display mt-0.5 text-base font-semibold">Packages &amp; Custom Contracts</h2>
                                    </div>
                                    <Badge variant="outline" className="gap-1 font-medium">
                                        <ShieldCheck className="size-3.5 text-emerald-600 dark:text-emerald-400" />
                                        Escrow Verified
                                    </Badge>
                                </div>

                                <div className="mt-4 space-y-3">
                                    <Link
                                        href={route('gigs.index')}
                                        className="border-border hover:border-foreground/25 hover:bg-muted/30 flex items-start gap-3.5 rounded-xl border p-3.5 transition-colors"
                                    >
                                        <div className="bg-muted text-foreground flex size-9 shrink-0 items-center justify-center rounded-lg">
                                            <Package className="size-4" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center justify-between gap-2">
                                                <p className="text-sm font-semibold">Fixed-Price Service Gigs</p>
                                                <ArrowRight className="text-muted-foreground size-3.5 shrink-0" />
                                            </div>
                                            <p className="text-muted-foreground mt-0.5 text-xs">
                                                Clear Basic, Standard &amp; Premium scopes with transparent delivery times.
                                            </p>
                                        </div>
                                    </Link>

                                    <Link
                                        href={route('jobs.index')}
                                        className="border-border hover:border-foreground/25 hover:bg-muted/30 flex items-start gap-3.5 rounded-xl border p-3.5 transition-colors"
                                    >
                                        <div className="bg-muted text-foreground flex size-9 shrink-0 items-center justify-center rounded-lg">
                                            <Briefcase className="size-4" />
                                        </div>
                                        <div className="min-w-0 flex-1">
                                            <div className="flex items-center justify-between gap-2">
                                                <p className="text-sm font-semibold">Milestone &amp; Hourly Projects</p>
                                                <ArrowRight className="text-muted-foreground size-3.5 shrink-0" />
                                            </div>
                                            <p className="text-muted-foreground mt-0.5 text-xs">
                                                Post your brief, review proposals, and fund milestones as work ships.
                                            </p>
                                        </div>
                                    </Link>
                                </div>

                                {/* Compact Grounded Marketplace Counters */}
                                <div className="border-border bg-muted/20 mt-5 grid grid-cols-3 divide-x rounded-xl border py-3 text-center">
                                    <div className="px-2">
                                        <p className="font-display text-lg font-bold">{platformStats.categories}</p>
                                        <p className="text-muted-foreground text-[11px]">Categories</p>
                                    </div>
                                    <div className="px-2">
                                        <p className="font-display text-lg font-bold">
                                            {platformStats.activeGigs > 0 ? `${platformStats.activeGigs}+` : `${platformStats.activeSellers}+`}
                                        </p>
                                        <p className="text-muted-foreground text-[11px]">
                                            {platformStats.activeGigs > 0 ? 'Live Services' : 'Specialists'}
                                        </p>
                                    </div>
                                    <div className="px-2">
                                        <p className="font-display text-lg font-bold text-emerald-600 dark:text-emerald-400">100%</p>
                                        <p className="text-muted-foreground text-[11px]">Escrow Held</p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            {/* 2. Fiverr-Style Crisp Category Rail */}
            <section id="categories" className="py-12 sm:py-14">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-wrap items-end justify-between gap-4">
                        <div>
                            <h2 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">Explore by category</h2>
                            <p className="text-muted-foreground mt-1 text-sm">Browse curated talent across core digital disciplines.</p>
                        </div>
                        <Link
                            href={route('categories.index')}
                            className="text-foreground inline-flex items-center gap-1.5 text-sm font-medium hover:underline"
                        >
                            All categories <ArrowRight className="size-4" />
                        </Link>
                    </div>

                    <div className="mt-6 grid grid-cols-2 gap-3.5 sm:grid-cols-3 lg:grid-cols-5">
                        {categories.map((cat) => {
                            const Icon = (cat.icon && iconMap[cat.icon]) || Layers;
                            return (
                                <Link key={cat.id} href={route('categories.show', { category: cat.slug })} className="group">
                                    <div className="border-border bg-card hover:border-foreground/30 hover:bg-muted/30 flex h-full flex-col justify-between rounded-xl border p-4 transition-colors">
                                        <div className="bg-muted text-foreground group-hover:bg-background flex size-10 items-center justify-center rounded-lg transition-colors">
                                            <Icon className="size-5" />
                                        </div>
                                        <div className="mt-4">
                                            <h3 className="text-sm leading-snug font-semibold">{cat.name}</h3>
                                            <p className="text-muted-foreground mt-1 text-xs">
                                                {cat.subcategories.length} specialties · {cat.gigs_count}{' '}
                                                {cat.gigs_count === 1 ? 'service' : 'services'}
                                            </p>
                                        </div>
                                    </div>
                                </Link>
                            );
                        })}
                    </div>

                    {/* Minimal Single-Line Specialty Marquee Strip */}
                    <div className="border-border/70 bg-muted/20 mask-fade-x mt-8 overflow-hidden rounded-xl border py-2.5">
                        <div className="animate-marquee pause-on-hover flex w-max items-center gap-6 px-4 text-xs">
                            {[...TRENDING_SPECIALTIES, ...TRENDING_SPECIALTIES].map((item, idx) => (
                                <Link
                                    key={`${item.label}-${idx}`}
                                    href={route('gigs.index', { q: item.query })}
                                    className="text-muted-foreground hover:text-foreground inline-flex shrink-0 items-center gap-2 font-medium transition-colors"
                                >
                                    <span className="bg-border size-1.5 rounded-full" />
                                    {item.label}
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* 3. Popular Services & Open Client Jobs (With Zero-Void Curated Fallback) */}
            <section id="models" className="border-border/60 bg-muted/20 border-y py-12 sm:py-16">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                        <div>
                            <h2 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">
                                {modelTab === 'gigs' ? 'Popular services' : 'Open client projects'}
                            </h2>
                            <p className="text-muted-foreground mt-1 text-sm">
                                {modelTab === 'gigs'
                                    ? 'Pre-scoped service packages with upfront pricing and clear turnaround times.'
                                    : 'Custom milestone and hourly briefs actively accepting freelancer proposals.'}
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <div className="bg-muted ring-border inline-grid grid-cols-2 rounded-lg p-0.5 ring-1">
                                {(
                                    [
                                        { key: 'gigs', label: 'Services' },
                                        { key: 'jobs', label: 'Client Jobs' },
                                    ] as const
                                ).map((tab) => {
                                    const active = modelTab === tab.key;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => setModelTab(tab.key)}
                                            className={cn(
                                                'rounded-md px-3.5 py-1.5 text-xs font-semibold transition-colors sm:text-sm',
                                                active ? 'bg-background text-foreground shadow-xs' : 'text-muted-foreground hover:text-foreground',
                                            )}
                                        >
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>

                            <Button variant="outline" size="sm" asChild>
                                <Link href={modelTab === 'gigs' ? route('gigs.index') : route('jobs.index')}>
                                    {modelTab === 'gigs' ? 'Explore all services' : 'Browse all jobs'}
                                    <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        </div>
                    </div>

                    <div className="mt-8">
                        <AnimatePresence mode="wait">
                            {modelTab === 'gigs' ? (
                                <motion.div
                                    key="gigs"
                                    initial={{ opacity: 0, y: 8 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0, y: -8 }}
                                    transition={{ duration: 0.2, ease: ease.out }}
                                    className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3"
                                >
                                    {featuredGigs.length > 0 ? (
                                        featuredGigs.map((gig) => <GigCard key={gig.id} gig={gig} />)
                                    ) : (
                                        <>
                                            {categories.slice(0, 3).map((cat) => {
                                                const Icon = (cat.icon && iconMap[cat.icon]) || Layers;
                                                return (
                                                    <Card key={cat.id} className="border-border flex flex-col justify-between p-5">
                                                        <div className="space-y-3">
                                                            <div className="flex items-center justify-between">
                                                                <span className="bg-muted text-foreground flex size-9 items-center justify-center rounded-lg">
                                                                    <Icon className="size-4" />
                                                                </span>
                                                                <Badge variant="outline" className="text-[11px] font-normal">
                                                                    Category Directory
                                                                </Badge>
                                                            </div>
                                                            <div>
                                                                <h3 className="font-display text-base font-semibold">{cat.name}</h3>
                                                                <p className="text-muted-foreground mt-1 line-clamp-2 text-xs leading-relaxed">
                                                                    {cat.description || 'Hire verified specialists with transparent package pricing.'}
                                                                </p>
                                                            </div>
                                                            {cat.subcategories.length > 0 && (
                                                                <div className="flex flex-wrap gap-1.5 pt-1">
                                                                    {cat.subcategories.slice(0, 3).map((sub) => (
                                                                        <Link
                                                                            key={sub.id}
                                                                            href={route('gigs.index', { q: sub.name })}
                                                                            className="bg-muted text-muted-foreground hover:text-foreground rounded px-2 py-0.5 text-[11px] font-medium transition-colors"
                                                                        >
                                                                            {sub.name}
                                                                        </Link>
                                                                    ))}
                                                                </div>
                                                            )}
                                                        </div>
                                                        <div className="border-border mt-5 flex items-center justify-between border-t pt-3.5 text-xs">
                                                            <Link
                                                                href={route('categories.show', { category: cat.slug })}
                                                                className="text-foreground inline-flex items-center gap-1 font-semibold hover:underline"
                                                            >
                                                                Browse category <ArrowRight className="size-3.5" />
                                                            </Link>
                                                            <Link
                                                                href={auth.user ? route('seller.gigs.create') : `${route('register')}?intent=seller`}
                                                                className="text-muted-foreground hover:text-foreground font-medium"
                                                            >
                                                                Offer this service
                                                            </Link>
                                                        </div>
                                                    </Card>
                                                );
                                            })}
                                        </>
                                    )}
                                </motion.div>
                            ) : (
                                <motion.div
                                    key="jobs"
                                    initial={{ opacity: 0, y: 8 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0, y: -8 }}
                                    transition={{ duration: 0.2, ease: ease.out }}
                                    className="grid gap-5 md:grid-cols-3"
                                >
                                    {featuredJobs.length > 0 ? (
                                        featuredJobs.map((job) => (
                                            <Card
                                                key={job.id}
                                                className="border-border hover:border-foreground/25 flex h-full flex-col justify-between p-5 transition-colors"
                                            >
                                                <div className="space-y-3">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <Badge variant="secondary">{job.contract_type_label}</Badge>
                                                        <span className="text-muted-foreground text-xs">{job.proposals_count} proposals</span>
                                                    </div>
                                                    <Link href={route('jobs.show', job.slug)} className="block">
                                                        <h3 className="font-display hover:text-brand-600 dark:hover:text-brand-400 text-base leading-snug font-semibold transition-colors">
                                                            {job.title}
                                                        </h3>
                                                    </Link>
                                                    <div className="flex flex-wrap gap-1.5 pt-1">
                                                        {job.skills.slice(0, 4).map((skill) => (
                                                            <span
                                                                key={skill.id}
                                                                className="bg-muted text-muted-foreground rounded px-2 py-0.5 text-xs font-medium"
                                                            >
                                                                {skill.name}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </div>

                                                <div className="border-border mt-5 flex items-center justify-between border-t pt-3.5">
                                                    <div>
                                                        <span className="text-muted-foreground text-[11px] uppercase">Budget</span>
                                                        <p className="font-display text-sm font-bold text-emerald-600 dark:text-emerald-400">
                                                            {formatJobBudget(job)}
                                                        </p>
                                                    </div>
                                                    <Button size="sm" variant="outline" asChild>
                                                        <Link href={route('jobs.show', job.slug)}>View brief</Link>
                                                    </Button>
                                                </div>
                                            </Card>
                                        ))
                                    ) : (
                                        <Card className="col-span-full flex flex-col items-center justify-between gap-4 border-dashed p-8 text-center sm:flex-row sm:text-left">
                                            <div>
                                                <h3 className="font-display text-base font-semibold">
                                                    Need bespoke engineering, design, or marketing?
                                                </h3>
                                                <p className="text-muted-foreground mt-1 text-sm">
                                                    Post a project brief with milestone or hourly budgets and receive proposals from verified
                                                    freelancers.
                                                </p>
                                            </div>
                                            <Button asChild className="bg-brand-600 hover:bg-brand-700 shrink-0 text-white">
                                                <Link href={auth.user ? route('jobs.create') : route('register')}>
                                                    Post a job <ArrowRight className="ml-1.5 size-4" />
                                                </Link>
                                            </Button>
                                        </Card>
                                    )}
                                </motion.div>
                            )}
                        </AnimatePresence>
                    </div>
                </div>
            </section>

            {/* 4. Top-Rated Verified Talent (Shown cleanly when sellers exist) */}
            {topSellers.length > 0 && (
                <section id="spotlight-talent" className="py-12 sm:py-16">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <div className="flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <h2 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">Featured specialists</h2>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Identity-verified professionals delivering top-rated work across global timezones.
                                </p>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('gigs.index', { sort: 'rating' })}>
                                    Browse top talent <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        </div>

                        <div className="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            {topSellers.map((seller) => {
                                const profileHref = seller.username ? route('sellers.show', { username: seller.username }) : route('gigs.index');
                                return (
                                    <Card
                                        key={seller.id}
                                        className="border-border hover:border-foreground/25 flex h-full flex-col justify-between p-5 transition-colors"
                                    >
                                        <div className="space-y-3">
                                            <div className="flex items-start justify-between gap-2">
                                                <Link href={profileHref} className="flex items-center gap-3">
                                                    <div className="relative shrink-0">
                                                        <Avatar className="size-11">
                                                            <AvatarImage src={seller.avatar ?? undefined} alt={seller.name} />
                                                            <AvatarFallback className="bg-muted text-foreground text-xs font-bold">
                                                                {getInitials(seller.name)}
                                                            </AvatarFallback>
                                                        </Avatar>
                                                        {seller.is_online && (
                                                            <span
                                                                title="Online now"
                                                                className="ring-background absolute right-0 bottom-0 size-2.5 rounded-full bg-emerald-500 ring-2"
                                                            />
                                                        )}
                                                    </div>
                                                    <div className="min-w-0">
                                                        <h3 className="font-display truncate text-sm font-semibold hover:underline">{seller.name}</h3>
                                                        <p className="text-muted-foreground text-xs">
                                                            {seller.level}
                                                            {seller.country_code ? ` · ${seller.country_code}` : ''}
                                                        </p>
                                                    </div>
                                                </Link>
                                                {seller.is_pro_verified && (
                                                    <Badge variant="secondary" className="shrink-0 text-[10px] font-semibold">
                                                        Vetted
                                                    </Badge>
                                                )}
                                            </div>

                                            <p className="text-muted-foreground line-clamp-2 text-xs leading-relaxed">{seller.tagline}</p>

                                            {seller.skills.length > 0 && (
                                                <div className="flex flex-wrap gap-1">
                                                    {seller.skills.slice(0, 3).map((sk) => (
                                                        <span
                                                            key={sk}
                                                            className="bg-muted text-muted-foreground rounded px-2 py-0.5 text-[11px] font-medium"
                                                        >
                                                            {sk}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}
                                        </div>

                                        <div className="border-border mt-4 flex items-center justify-between border-t pt-3 text-xs">
                                            <div className="flex items-center gap-1.5">
                                                <Star className="size-3.5 fill-amber-500 text-amber-500" />
                                                <span className="font-semibold">{seller.rating_avg.toFixed(1)}</span>
                                                <span className="text-muted-foreground">({seller.reviews_count})</span>
                                            </div>
                                            <Link
                                                href={profileHref}
                                                className="text-foreground inline-flex items-center gap-1 font-medium hover:underline"
                                            >
                                                Profile <ArrowRight className="size-3" />
                                            </Link>
                                        </div>
                                    </Card>
                                );
                            })}
                        </div>
                    </div>
                </section>
            )}

            {/* 5. Minimal Editorial Workflow Switcher ("How Mitlance works") */}
            <section id="escrow" className="border-border/60 bg-muted/20 border-t py-14 sm:py-16">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="flex flex-col items-start justify-between gap-4 md:flex-row md:items-end">
                        <div className="max-w-xl">
                            <h2 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">How Mitlance works</h2>
                            <p className="text-muted-foreground mt-1.5 text-sm sm:text-base">
                                Clear scope, protected escrow funds, and accountable milestones for both sides.
                            </p>
                        </div>

                        <div className="bg-muted ring-border inline-grid grid-cols-2 rounded-lg p-0.5 ring-1">
                            {(
                                [
                                    { key: 'buyer', label: 'For Clients' },
                                    { key: 'seller', label: 'For Freelancers' },
                                ] as const
                            ).map((tab) => {
                                const active = workflowRole === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setWorkflowRole(tab.key)}
                                        className={cn(
                                            'relative z-10 rounded-md px-4 py-1.5 text-xs font-semibold transition-colors sm:text-sm',
                                            active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {active && (
                                            <motion.span
                                                layoutId="workflow-role-pill"
                                                transition={spring.snappy}
                                                className="bg-background ring-border absolute inset-0 -z-10 rounded-md shadow-xs ring-1"
                                            />
                                        )}
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>
                    </div>

                    <AnimatePresence mode="wait">
                        <motion.div
                            key={workflowRole}
                            initial={{ opacity: 0, y: 8 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -8 }}
                            transition={{ duration: 0.2 }}
                            className="mt-8 grid gap-5 md:grid-cols-3"
                        >
                            {workflowSteps.map((item) => (
                                <Card key={item.step} className="border-border bg-card h-full">
                                    <CardContent className="space-y-3 p-6">
                                        <span className="font-display text-muted-foreground/60 block text-xs font-bold tracking-widest uppercase">
                                            Step {item.step}
                                        </span>
                                        <h3 className="font-display text-base font-semibold">{item.title}</h3>
                                        <p className="text-muted-foreground text-sm leading-relaxed">{item.desc}</p>
                                    </CardContent>
                                </Card>
                            ))}
                        </motion.div>
                    </AnimatePresence>
                </div>
            </section>

            {/* 6. Restrained Architectural Closing CTA */}
            <section id="cta" className="py-12 sm:py-16">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="border-border dark:bg-card dark:text-foreground rounded-2xl border bg-zinc-950 p-8 text-white sm:p-12">
                        <div className="flex flex-col items-start justify-between gap-6 lg:flex-row lg:items-center">
                            <div className="max-w-xl space-y-2">
                                <div className="inline-flex items-center gap-2 text-xs font-medium text-emerald-400">
                                    <Lock className="size-3.5" />
                                    Escrow-Protected Workspace
                                </div>
                                <h2 className="font-display text-2xl font-bold tracking-tight sm:text-3xl">
                                    Ready to hire top talent or start selling your skills?
                                </h2>
                                <p className="dark:text-muted-foreground text-sm text-zinc-400">
                                    One account lets you switch seamlessly between buying services and managing your freelance studio.
                                </p>
                            </div>
                            <div className="flex flex-wrap gap-3">
                                <Button size="lg" asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                    <Link href={auth.user ? route('dashboard') : route('gigs.index')}>
                                        {auth.user ? 'Go to Dashboard' : 'Explore Services'}
                                        <ArrowRight className="ml-1.5 size-4" />
                                    </Link>
                                </Button>
                                {!auth.user && (
                                    <Button
                                        size="lg"
                                        variant="outline"
                                        asChild
                                        className="dark:border-border dark:text-foreground dark:hover:bg-accent border-zinc-700 bg-transparent text-white hover:bg-zinc-900"
                                    >
                                        <Link href={`${route('register')}?intent=seller`}>Become a Seller</Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
