import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { AnimatedNumber, Reveal, Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { ease, spring } from '@/lib/motion';
import { type SharedData } from '@/types';
import { formatJobBudget, type JobCardItem } from '@/types/job';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    ArrowRight,
    Bot,
    Briefcase,
    CheckCircle2,
    Code2,
    Globe2,
    Layers,
    Lock,
    Megaphone,
    Palette,
    Search,
    ShieldCheck,
    Sparkles,
    TrendingUp,
    Video,
    Zap,
} from 'lucide-react';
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

const iconMap: Record<string, typeof Code2> = {
    palette: Palette,
    'code-2': Code2,
    bot: Bot,
    megaphone: Megaphone,
    video: Video,
};

const gradientMap: Record<string, string> = {
    'graphics-design': 'from-fuchsia-500/15 to-pink-500/5 text-fuchsia-600 dark:text-fuchsia-300',
    'programming-tech': 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300',
    'ai-automation': 'from-emerald-500/15 to-teal-500/5 text-emerald-600 dark:text-emerald-300',
    'digital-marketing': 'from-amber-500/15 to-orange-500/5 text-amber-600 dark:text-amber-300',
    'video-animation': 'from-sky-500/15 to-cyan-500/5 text-sky-600 dark:text-sky-300',
};

export default function Welcome({
    categories = [],
    featuredGigs = [],
    featuredJobs = [],
    popularTags = [],
    platformStats = { activeGigs: 0, activeSellers: 0, countries: 1, categories: 5 },
}: {
    categories?: HomeCategory[];
    featuredGigs?: GigCardItem[];
    featuredJobs?: JobCardItem[];
    popularTags?: string[];
    platformStats?: { activeGigs: number; activeSellers: number; countries: number; categories: number };
}) {
    const { auth } = usePage<SharedData>().props;
    const [modelTab, setModelTab] = useState<'gigs' | 'jobs'>('gigs');
    const [searchQuery, setSearchQuery] = useState('');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('gigs.index'), searchQuery.trim() ? { q: searchQuery.trim() } : {});
    };

    const stats = [
        { label: 'Live Services', value: platformStats.activeGigs, suffix: '' },
        { label: 'Verified Sellers', value: platformStats.activeSellers, suffix: '' },
        { label: 'Global Categories', value: platformStats.categories, suffix: '' },
        { label: 'Escrow Protection', value: 100, suffix: '%' },
    ];

    return (
        <PublicLayout hideHeaderSearch>
            <Head title="Hire Elite Global Freelancers & Productized Services" />

            {/* Hero */}
            <section className="relative overflow-hidden pt-10 pb-14 sm:pt-20 sm:pb-24 lg:pt-24 lg:pb-28">
                <div className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
                    <div className="bg-grid absolute inset-0 opacity-60 [mask-image:radial-gradient(ellipse_at_center,black_40%,transparent_75%)]" />
                    <div className="animate-aurora bg-brand-500/20 dark:bg-brand-500/25 absolute -top-32 left-1/2 size-[640px] -translate-x-1/2 rounded-full blur-3xl" />
                    <div className="animate-aurora absolute top-20 right-[-10%] size-[420px] rounded-full bg-fuchsia-500/15 blur-3xl [animation-delay:-7s]" />
                </div>

                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <Reveal onView={false}>
                            <Badge
                                variant="outline"
                                className="glass mb-5 max-w-full gap-1.5 px-3 py-1 text-[11px] font-semibold sm:mb-6 sm:px-3.5 sm:text-xs"
                            >
                                <Sparkles className="text-brand-500 size-3.5 shrink-0" />
                                <span className="truncate">Dual-Model International Marketplace · Escrow Protected</span>
                            </Badge>
                        </Reveal>

                        <Reveal onView={false} delay={0.05}>
                            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-5xl lg:text-6xl">
                                Hire global talent. <span className="text-gradient">Ship faster</span> with zero guesswork.
                            </h1>
                        </Reveal>

                        <Reveal onView={false} delay={0.1}>
                            <p className="text-muted-foreground mx-auto mt-5 max-w-2xl text-base leading-relaxed sm:text-lg">
                                Buy productized Gigs with upfront packages like Fiverr, or post custom Jobs and hire via milestone &amp; hourly
                                contracts like Upwork — all backed by double-entry escrow.
                            </p>
                        </Reveal>

                        {/* Search Bar */}
                        <Reveal onView={false} delay={0.15}>
                            <form
                                onSubmit={handleSearch}
                                className="glass shadow-lifted mx-auto mt-8 flex max-w-2xl flex-col gap-2 rounded-2xl p-2 sm:flex-row sm:items-center"
                            >
                                <div className="relative flex-1">
                                    <Search className="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2" />
                                    <Input
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="Try “Laravel SaaS”, “Minimalist Logo”, “AI Assistant”..."
                                        className="border-0 bg-transparent ps-10 shadow-none focus-visible:ring-0"
                                    />
                                </div>
                                <Button type="submit" className="bg-brand-600 hover:bg-brand-700 shadow-glow h-10 rounded-xl px-5 text-white">
                                    Find Talent
                                    <ArrowRight className="size-4" />
                                </Button>
                            </form>
                        </Reveal>

                        {/* Quick Tags */}
                        <Reveal onView={false} delay={0.2}>
                            <div className="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs">
                                <span className="text-muted-foreground font-medium">Trending:</span>
                                {popularTags.map((tag) => (
                                    <Link
                                        key={tag}
                                        href={route('gigs.index', { q: tag })}
                                        className="border-border/80 bg-background/70 hover:border-brand-500/50 hover:text-foreground text-muted-foreground rounded-full border px-3 py-1 transition"
                                    >
                                        {tag}
                                    </Link>
                                ))}
                            </div>
                        </Reveal>
                    </div>

                    <Stagger gap={0.08} delay={0.25} onView={false} className="mt-14 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        {stats.map((item) => (
                            <StaggerItem key={item.label}>
                                <div className="glass rounded-2xl p-4 text-center">
                                    <p className="font-display text-2xl font-bold sm:text-3xl">
                                        <AnimatedNumber value={item.value} />
                                        {item.suffix}
                                    </p>
                                    <p className="text-muted-foreground mt-1 text-xs font-medium">{item.label}</p>
                                </div>
                            </StaggerItem>
                        ))}
                    </Stagger>
                </div>
            </section>

            {/* Dual Marketplace Model Showcase */}
            <section id="models" className="border-border/60 bg-muted/25 border-y py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col items-start justify-between gap-6 md:flex-row md:items-end">
                        <div className="max-w-xl space-y-2">
                            <Badge variant="secondary" className="font-semibold">
                                Trending Marketplace Services
                            </Badge>
                            <h2 className="font-display text-3xl font-bold sm:text-4xl">Fixed Gigs or Custom Contracts</h2>
                            <p className="text-muted-foreground text-sm sm:text-base">
                                Browse live productized services below, or explore custom milestone &amp; hourly contract workflows.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <div className="bg-background ring-border relative inline-grid grid-cols-2 rounded-xl p-1 ring-1">
                                {(
                                    [
                                        { key: 'gigs', label: 'Live Gigs', icon: Zap },
                                        { key: 'jobs', label: 'Jobs (Phase 5)', icon: Briefcase },
                                    ] as const
                                ).map((tab) => {
                                    const active = modelTab === tab.key;
                                    const Icon = tab.icon;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => setModelTab(tab.key)}
                                            className={`relative z-10 inline-flex items-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-colors ${
                                                active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {active && (
                                                <motion.span
                                                    layoutId="home-model-tab"
                                                    transition={spring.snappy}
                                                    className="bg-brand-500/12 ring-brand-500/30 absolute inset-0 -z-10 rounded-lg ring-1"
                                                />
                                            )}
                                            <Icon className={`size-4 ${active ? 'text-brand-600 dark:text-brand-400' : ''}`} />
                                            {tab.label}
                                        </button>
                                    );
                                })}
                            </div>

                            <Button variant="outline" size="sm" asChild>
                                <Link href={modelTab === 'gigs' ? route('gigs.index') : route('jobs.index')}>
                                    {modelTab === 'gigs' ? 'View All' : 'Browse All Jobs'} <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        </div>
                    </Reveal>

                    <div className="mt-10">
                        <AnimatePresence mode="wait">
                            {modelTab === 'gigs' ? (
                                <motion.div
                                    key="gigs"
                                    initial={{ opacity: 0, y: 12 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0, y: -12 }}
                                    transition={{ duration: 0.25, ease: ease.out }}
                                    className="grid gap-6 sm:grid-cols-2 lg:grid-cols-3"
                                >
                                    {featuredGigs.map((gig) => (
                                        <GigCard key={gig.id} gig={gig} />
                                    ))}
                                </motion.div>
                            ) : (
                                <motion.div
                                    key="jobs"
                                    initial={{ opacity: 0, y: 12 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0, y: -12 }}
                                    transition={{ duration: 0.25, ease: ease.out }}
                                    className="grid gap-6 md:grid-cols-3"
                                >
                                    {featuredJobs.length > 0 ? (
                                        featuredJobs.map((job) => (
                                            <motion.div key={job.id} whileHover={{ y: -5 }} transition={spring.snappy}>
                                                <Card className="border-border/70 hover:border-brand-500/40 hover:shadow-lifted flex h-full flex-col justify-between p-5 transition-colors">
                                                    <div className="space-y-3">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <Badge variant="secondary">{job.contract_type_label}</Badge>
                                                            <span className="text-muted-foreground text-xs">{job.proposals_count} proposals</span>
                                                        </div>
                                                        <Link href={route('jobs.show', job.slug)} className="block">
                                                            <h3 className="font-display hover:text-brand-600 dark:hover:text-brand-400 text-base leading-snug font-bold transition-colors">
                                                                {job.title}
                                                            </h3>
                                                        </Link>
                                                        <div className="flex flex-wrap gap-1.5 pt-1">
                                                            {job.skills.slice(0, 4).map((skill) => (
                                                                <span
                                                                    key={skill.id}
                                                                    className="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-xs font-medium"
                                                                >
                                                                    {skill.name}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    </div>

                                                    <div className="border-border/60 mt-6 flex items-center justify-between border-t pt-4">
                                                        <div>
                                                            <span className="text-muted-foreground text-[11px] uppercase">Budget</span>
                                                            <p className="font-display text-base font-bold text-emerald-600 dark:text-emerald-400">
                                                                {formatJobBudget(job)}
                                                            </p>
                                                        </div>
                                                        <Button size="sm" variant="outline" asChild>
                                                            <Link href={route('jobs.show', job.slug)}>Apply Now</Link>
                                                        </Button>
                                                    </div>
                                                </Card>
                                            </motion.div>
                                        ))
                                    ) : (
                                        <Card className="col-span-full border-dashed p-8 text-center">
                                            <p className="text-muted-foreground text-sm">
                                                No public jobs posted yet. Buyers can post fixed-milestone or hourly projects at any time.
                                            </p>
                                        </Card>
                                    )}
                                </motion.div>
                            )}
                        </AnimatePresence>
                    </div>
                </div>
            </section>

            {/* Categories */}
            <section id="categories" className="py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                        <div className="max-w-xl space-y-2">
                            <Badge variant="outline">Global Taxonomy</Badge>
                            <h2 className="font-display text-3xl font-bold sm:text-4xl">Explore talent by specialty</h2>
                            <p className="text-muted-foreground text-sm sm:text-base">
                                Curated 3-level categories with metadata filters, transparent pricing tiers, and verified talent.
                            </p>
                        </div>
                        <Button variant="ghost" asChild>
                            <Link href={route('categories.index')}>
                                All Categories <ArrowRight className="size-4" />
                            </Link>
                        </Button>
                    </Reveal>

                    <Stagger gap={0.06} className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {categories.map((cat) => {
                            const Icon = (cat.icon && iconMap[cat.icon]) || Layers;
                            const gradient = gradientMap[cat.slug] ?? 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300';
                            return (
                                <StaggerItem key={cat.id}>
                                    <motion.div whileHover={{ y: -4 }} transition={spring.snappy}>
                                        <Link href={route('categories.show', { category: cat.slug })}>
                                            <Card className="border-border/70 hover:border-brand-500/40 hover:shadow-soft transition-colors">
                                                <CardContent className="flex items-center gap-4 p-5">
                                                    <div
                                                        className={`flex size-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br ${gradient}`}
                                                    >
                                                        <Icon className="size-6" />
                                                    </div>
                                                    <div className="min-w-0 flex-1">
                                                        <h3 className="truncate font-semibold">{cat.name}</h3>
                                                        <p className="text-muted-foreground text-xs">
                                                            {cat.gigs_count} active {cat.gigs_count === 1 ? 'service' : 'services'} ·{' '}
                                                            {cat.subcategories.length} specialties
                                                        </p>
                                                    </div>
                                                    <ArrowRight className="text-muted-foreground size-4 shrink-0" />
                                                </CardContent>
                                            </Card>
                                        </Link>
                                    </motion.div>
                                </StaggerItem>
                            );
                        })}
                    </Stagger>
                </div>
            </section>

            {/* Escrow & Trust Flow */}
            <section id="escrow" className="border-border/60 bg-muted/25 border-t py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="mx-auto max-w-2xl text-center">
                        <Badge variant="secondary" className="mb-3 gap-1.5">
                            <ShieldCheck className="size-3.5 text-emerald-500" />
                            Double-Entry Escrow Engine
                        </Badge>
                        <h2 className="font-display text-3xl font-bold sm:text-4xl">Protection for buyers and sellers</h2>
                        <p className="text-muted-foreground mt-3 text-sm sm:text-base">
                            Every dollar moves through an immutable double-entry ledger with automated clearance and 24/7 dispute mediation.
                        </p>
                    </Reveal>

                    <Stagger gap={0.08} className="mt-12 grid gap-6 md:grid-cols-3">
                        {[
                            {
                                step: '01',
                                title: 'Fund into Escrow',
                                desc: 'Buyers pay upfront via Stripe or PayPal. Funds are locked safely in escrow before work starts.',
                                icon: Lock,
                            },
                            {
                                step: '02',
                                title: 'Collaborate & Deliver',
                                desc: 'Share requirements, track milestones, message in real time, and review deliverables with clear revision rules.',
                                icon: TrendingUp,
                            },
                            {
                                step: '03',
                                title: 'Approve & Release',
                                desc: 'Funds release to the seller wallet on approval, or our dedicated Support Team mediates any dispute fairly.',
                                icon: CheckCircle2,
                            },
                        ].map((item) => {
                            const Icon = item.icon;
                            return (
                                <StaggerItem key={item.step}>
                                    <Card className="border-border/70 h-full">
                                        <CardContent className="space-y-4 p-6">
                                            <div className="flex items-center justify-between">
                                                <span className="bg-brand-500/10 text-brand-600 dark:text-brand-300 flex size-10 items-center justify-center rounded-xl">
                                                    <Icon className="size-5" />
                                                </span>
                                                <span className="font-display text-muted-foreground/40 text-2xl font-bold">{item.step}</span>
                                            </div>
                                            <h3 className="font-display text-lg font-bold">{item.title}</h3>
                                            <p className="text-muted-foreground text-sm leading-relaxed">{item.desc}</p>
                                        </CardContent>
                                    </Card>
                                </StaggerItem>
                            );
                        })}
                    </Stagger>
                </div>
            </section>

            {/* Bottom CTA */}
            <section id="cta" className="py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal>
                        <div className="bg-brand-950 relative overflow-hidden rounded-3xl p-8 text-white shadow-2xl sm:p-14">
                            <div className="animate-aurora bg-brand-600/35 pointer-events-none absolute -top-24 -right-24 size-96 rounded-full blur-3xl" />
                            <div className="relative flex flex-col items-start justify-between gap-8 lg:flex-row lg:items-center">
                                <div className="max-w-xl space-y-3">
                                    <div className="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/10 px-3 py-1 text-xs font-semibold">
                                        <Globe2 className="text-brand-300 size-3.5" />
                                        One Account · Buyer &amp; Seller Modes
                                    </div>
                                    <h2 className="font-display text-3xl font-bold sm:text-4xl">
                                        Ready to hire top talent or launch your freelance business?
                                    </h2>
                                    <p className="text-sm text-white/75 sm:text-base">
                                        Join in under 60 seconds. Switch between buying and selling anytime with a single click.
                                    </p>
                                </div>
                                <div className="flex flex-wrap gap-3">
                                    <Button size="lg" asChild className="text-brand-950 bg-white hover:bg-white/90">
                                        <Link href={auth.user ? route('dashboard') : route('gigs.index')}>
                                            {auth.user ? 'Open Workspace' : 'Browse Services'}
                                            <ArrowRight className="size-4" />
                                        </Link>
                                    </Button>
                                    {!auth.user && (
                                        <Button
                                            size="lg"
                                            variant="outline"
                                            asChild
                                            className="border-white/25 bg-white/5 text-white hover:bg-white/15"
                                        >
                                            <Link href={route('register')}>Create Account</Link>
                                        </Button>
                                    )}
                                </div>
                            </div>
                        </div>
                    </Reveal>
                </div>
            </section>
        </PublicLayout>
    );
}
