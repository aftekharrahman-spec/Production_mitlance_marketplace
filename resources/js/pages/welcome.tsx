import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { AnimatedNumber, Reveal, Stagger, StaggerItem } from '@/components/motion';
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
import {
    Activity,
    ArrowRight,
    Award,
    Bot,
    Briefcase,
    CheckCircle2,
    Clock,
    Code2,
    Flame,
    Globe2,
    Layers,
    Lock,
    Megaphone,
    Palette,
    Radio,
    Rocket,
    Search,
    ShieldCheck,
    Sparkles,
    Star,
    TrendingUp,
    Users,
    Video,
    Wallet,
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

const gradientMap: Record<string, string> = {
    'graphics-design': 'from-fuchsia-500/15 to-pink-500/5 text-fuchsia-600 dark:text-fuchsia-300',
    'programming-tech': 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300',
    'ai-automation': 'from-emerald-500/15 to-teal-500/5 text-emerald-600 dark:text-emerald-300',
    'digital-marketing': 'from-amber-500/15 to-orange-500/5 text-amber-600 dark:text-amber-300',
    'video-animation': 'from-sky-500/15 to-cyan-500/5 text-sky-600 dark:text-sky-300',
};

const DEMAND_SKILLS_SCROLLER = [
    { name: 'Laravel 12 & React SaaS', tag: 'Hot · +185%', query: 'Laravel' },
    { name: 'AI Agents & LangGraph', tag: 'Trending · +240%', query: 'AI' },
    { name: 'Figma Design Systems', tag: '24H Express', query: 'Figma' },
    { name: 'n8n & Make Automation', tag: 'High Demand', query: 'n8n' },
    { name: 'Next.js & TypeScript', tag: 'Enterprise', query: 'Next.js' },
    { name: 'Technical SEO & Schema', tag: 'Top ROI', query: 'SEO' },
    { name: 'SaaS Motion Explainers', tag: 'Mitlance Choice', query: 'SaaS' },
    { name: 'Stripe & FinTech APIs', tag: 'Escrow Verified', query: 'Stripe' },
    { name: 'Brand Identity & Logos', tag: 'Fast Turnaround', query: 'Logo' },
];

const LIVE_DEAL_SCROLLER = [
    {
        project: 'Multi-Tenant Laravel 12 Billing Architecture',
        client: 'FinStack Labs · GB',
        amount: '$1,450',
        delivery: 'Delivered in 3 days',
        rating: '5.0★',
    },
    {
        project: 'Autonomous Support RAG Agent (OpenAI + Vector DB)',
        client: 'NovaCloud AI · US',
        amount: '$980',
        delivery: 'Delivered in 2 days',
        rating: '5.0★',
    },
    {
        project: 'Complete SaaS Design System & Interactive Prototype',
        client: 'Kinetix Studio · DE',
        amount: '$720',
        delivery: 'Delivered in 48h',
        rating: '4.9★',
    },
    {
        project: '60s 3D Motion Product Launch Video & Sound Design',
        client: 'PulseMetrics · CA',
        amount: '$640',
        delivery: 'Delivered in 4 days',
        rating: '5.0★',
    },
    {
        project: 'CRM & Slack Billing Ops Automation via n8n',
        client: 'Apex Ventures · AE',
        amount: '$520',
        delivery: 'Delivered in 24h',
        rating: '5.0★',
    },
    {
        project: 'Deep Technical SEO Audit & Core Web Vitals Overhaul',
        client: 'ScaleGrid · SG',
        amount: '$490',
        delivery: 'Delivered in 2 days',
        rating: '5.0★',
    },
];

const DEFAULT_PULSE_ITEMS = [
    'LIVE PULSE · 100% Double-Entry Escrow Protection Active Across Every Gig & Milestone Contract',
    "RANKING ENGINE · Mitlance's Choice 6-Pillar Bayesian Algorithm Rewards Verified Quality & On-Time Delivery",
    'EXPRESS 24H · Instant Productized Gigs & Custom Milestone Contracts Under One Unified Account',
    'GLOBAL SETTLEMENT · Multi-Currency Pricing (USD, EUR, GBP, BDT, AED) with Instant Sandbox & Stripe Checkout',
];

export default function Welcome({
    categories = [],
    featuredGigs = [],
    featuredJobs = [],
    topSellers = [],
    livePulseItems = DEFAULT_PULSE_ITEMS,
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
    const [modelTab, setModelTab] = useState<'gigs' | 'jobs'>('gigs');
    const [workflowRole, setWorkflowRole] = useState<'buyer' | 'seller'>('buyer');
    const [searchQuery, setSearchQuery] = useState('');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('gigs.index'), searchQuery.trim() ? { q: searchQuery.trim() } : {});
    };

    const pulseNews = livePulseItems.length > 0 ? livePulseItems : DEFAULT_PULSE_ITEMS;

    const stats = [
        { label: 'Live Ranked Services', value: platformStats.activeGigs, suffix: '+', icon: Zap },
        { label: 'Verified Specialists', value: platformStats.activeSellers, suffix: '+', icon: Users },
        { label: 'Global Categories', value: platformStats.categories, suffix: '', icon: Layers },
        { label: 'Escrow Protection', value: 100, suffix: '%', icon: ShieldCheck },
    ];

    const workflowSteps =
        workflowRole === 'buyer'
            ? [
                  {
                      step: '01',
                      badge: 'Instant Discovery',
                      title: 'Pick a 6-Pillar Ranked Gig or Post a Custom Job',
                      desc: 'Compare structured Basic, Standard & Premium packages with transparent turnaround times, or post a custom project brief for tailored proposals.',
                      icon: Search,
                  },
                  {
                      step: '02',
                      badge: 'Zero-Sum Ledger',
                      title: 'Fund Safely into Double-Entry Escrow',
                      desc: 'Your payment is held in an audited escrow account before work begins. Collaborate in real time with inline video, PDF, and image streaming.',
                      icon: Lock,
                  },
                  {
                      step: '03',
                      badge: 'Quality Guaranteed',
                      title: 'Approve Deliverables & Release Funds',
                      desc: 'Review the final output, request structured revisions if needed, and release funds with one click—backed by 24/7 dispute mediation.',
                      icon: CheckCircle2,
                  },
              ]
            : [
                  {
                      step: '01',
                      badge: '6-Step Wizard',
                      title: 'Productize Your Expertise into Tiered Gigs',
                      desc: 'Launch rich service listings with 3 pricing tiers, custom extras, FAQs, and portfolio media—or bid on high-budget client jobs using Connects.',
                      icon: Rocket,
                  },
                  {
                      step: '02',
                      badge: 'Fiverr-Grade Algorithm',
                      title: 'Climb the 6-Pillar Ranking Engine',
                      desc: 'New gigs receive an automatic 14-day Honeymoon Discovery Boost. Track your impressions, CTR %, CVR %, and ranking score in Seller Studio.',
                      icon: TrendingUp,
                  },
                  {
                      step: '03',
                      badge: 'Global Payouts',
                      title: 'Deliver On Time & Withdraw Worldwide',
                      desc: 'Earn Level 1, Level 2, and Top Rated badges as your escrow earnings clear automatically into your withdrawable balance.',
                      icon: Wallet,
                  },
              ];

    return (
        <PublicLayout hideHeaderSearch>
            <Head title="Mitlance — Hire Elite Global Freelancers & Productized Services" />

            {/* 1. Broadcast-Style Live News-Ticker Scroller */}
            <div
                aria-label="Live Marketplace Pulse News Ticker"
                className="border-border/60 relative overflow-hidden border-b bg-slate-950 py-2 text-xs text-white"
            >
                <div className="mx-auto flex max-w-7xl items-center gap-3 px-4 sm:px-6 lg:px-8">
                    <span className="from-brand-600 inline-flex shrink-0 items-center gap-1.5 rounded-full bg-gradient-to-r to-cyan-500 px-2.5 py-0.5 text-[10px] font-extrabold tracking-wider uppercase shadow-sm">
                        <span className="size-1.5 animate-ping rounded-full bg-white" />
                        <Radio className="size-3" />
                        Live Pulse
                    </span>

                    <div className="mask-fade-x relative flex-1 overflow-hidden">
                        <div className="animate-marquee-fast pause-on-hover flex w-max items-center gap-10 whitespace-nowrap">
                            {[...pulseNews, ...pulseNews].map((headline, idx) => (
                                <Link
                                    key={idx}
                                    href={route('gigs.index')}
                                    className="inline-flex items-center gap-2 text-white/85 transition-colors hover:text-cyan-300"
                                >
                                    <Sparkles className="size-3.5 text-cyan-400" />
                                    <span className="font-medium">{headline}</span>
                                </Link>
                            ))}
                        </div>
                    </div>
                </div>
            </div>

            {/* 2. Elevated Aurora Hero with Floating Framer Motion Telemetry Cards */}
            <section className="relative overflow-hidden pt-10 pb-14 sm:pt-20 sm:pb-24 lg:pt-24 lg:pb-28">
                <div className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
                    <div className="bg-grid absolute inset-0 opacity-60 [mask-image:radial-gradient(ellipse_at_center,black_40%,transparent_75%)]" />
                    <div className="animate-aurora bg-brand-500/20 dark:bg-brand-500/25 absolute -top-32 left-1/2 size-[640px] -translate-x-1/2 rounded-full blur-3xl" />
                    <div className="animate-aurora absolute top-20 right-[-10%] size-[420px] rounded-full bg-cyan-500/15 blur-3xl [animation-delay:-7s]" />
                    <div className="animate-aurora absolute bottom-0 left-[-10%] size-[380px] rounded-full bg-fuchsia-500/12 blur-3xl [animation-delay:-12s]" />
                </div>

                {/* Floating Left Telemetry Card (Desktop XL) */}
                <motion.div
                    initial={{ opacity: 0, x: -24 }}
                    animate={{ opacity: 1, x: 0, y: [0, -9, 0] }}
                    transition={{
                        opacity: { duration: 0.6, delay: 0.3 },
                        x: { duration: 0.6, delay: 0.3 },
                        y: { duration: 5.5, repeat: Infinity, ease: 'easeInOut' },
                    }}
                    className="glass shadow-lifted pointer-events-none absolute top-28 left-6 z-10 hidden w-64 rounded-2xl p-3.5 xl:block 2xl:left-14"
                >
                    <div className="flex items-center gap-2.5">
                        <div className="flex size-9 shrink-0 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-500">
                            <ShieldCheck className="size-5" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-[10px] font-bold tracking-wider text-emerald-600 uppercase dark:text-emerald-400">Escrow Protected</p>
                            <p className="truncate text-xs font-bold">Zero-Sum Double-Entry</p>
                        </div>
                    </div>
                    <div className="border-border/60 mt-2.5 flex items-center justify-between border-t pt-2 text-[11px]">
                        <span className="text-muted-foreground">Milestone Release</span>
                        <span className="font-mono font-bold text-emerald-600 dark:text-emerald-400">+$2,450.00</span>
                    </div>
                </motion.div>

                {/* Floating Right Telemetry Card (Desktop XL) */}
                <motion.div
                    initial={{ opacity: 0, x: 24 }}
                    animate={{ opacity: 1, x: 0, y: [0, 9, 0] }}
                    transition={{
                        opacity: { duration: 0.6, delay: 0.4 },
                        x: { duration: 0.6, delay: 0.4 },
                        y: { duration: 6.2, repeat: Infinity, ease: 'easeInOut' },
                    }}
                    className="glass shadow-lifted pointer-events-none absolute top-36 right-6 z-10 hidden w-64 rounded-2xl p-3.5 xl:block 2xl:right-14"
                >
                    <div className="flex items-center gap-2.5">
                        <div className="from-brand-600 flex size-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br to-cyan-500 text-white">
                            <Activity className="size-5" />
                        </div>
                        <div className="min-w-0">
                            <p className="text-brand-600 dark:text-brand-400 text-[10px] font-bold tracking-wider uppercase">
                                6-Pillar Ranking Engine
                            </p>
                            <p className="truncate text-xs font-bold">Mitlance&apos;s Choice</p>
                        </div>
                    </div>
                    <div className="border-border/60 mt-2.5 flex items-center justify-between border-t pt-2 text-[11px]">
                        <span className="text-muted-foreground">On-Time SLA Rate</span>
                        <span className="font-mono font-bold text-amber-500">99.4% · 4.98★</span>
                    </div>
                </motion.div>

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
                                contracts like Upwork — powered by our 6-pillar ranking engine and double-entry escrow.
                            </p>
                        </Reveal>

                        {/* Search Bar */}
                        <Reveal onView={false} delay={0.15}>
                            <form
                                onSubmit={handleSearch}
                                className="glass shadow-lifted focus-within:ring-brand-500/40 mx-auto mt-8 flex max-w-2xl flex-col gap-2 rounded-2xl p-2 transition-shadow focus-within:ring-2 sm:flex-row sm:items-center"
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

                        {/* Quick Tags with Framer Motion Spring Hover */}
                        <Reveal onView={false} delay={0.2}>
                            <div className="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs">
                                <span className="text-muted-foreground inline-flex items-center gap-1 font-medium">
                                    <Flame className="size-3.5 text-amber-500" /> Trending:
                                </span>
                                {popularTags.map((tag) => (
                                    <motion.div key={tag} whileHover={{ scale: 1.06, y: -2 }} whileTap={{ scale: 0.96 }} transition={spring.snappy}>
                                        <Link
                                            href={route('gigs.index', { q: tag })}
                                            className="border-border/80 bg-background/70 hover:border-brand-500/50 hover:text-foreground text-muted-foreground inline-block rounded-full border px-3 py-1 transition"
                                        >
                                            {tag}
                                        </Link>
                                    </motion.div>
                                ))}
                            </div>
                        </Reveal>
                    </div>

                    {/* 4 Animated Platform KPI Cards */}
                    <Stagger gap={0.08} delay={0.25} onView={false} className="mt-12 grid grid-cols-2 gap-3.5 sm:mt-14 sm:grid-cols-4 sm:gap-4">
                        {stats.map((item) => {
                            const Icon = item.icon;
                            return (
                                <StaggerItem key={item.label}>
                                    <motion.div whileHover={{ y: -4 }} transition={spring.snappy}>
                                        <div className="glass hover:border-brand-500/40 rounded-2xl p-4 text-center transition-colors">
                                            <div className="bg-brand-500/10 text-brand-600 dark:text-brand-400 mx-auto mb-2 flex size-8 items-center justify-center rounded-xl">
                                                <Icon className="size-4" />
                                            </div>
                                            <p className="font-display text-2xl font-bold sm:text-3xl">
                                                <AnimatedNumber value={item.value} />
                                                {item.suffix}
                                            </p>
                                            <p className="text-muted-foreground mt-1 text-xs font-medium">{item.label}</p>
                                        </div>
                                    </motion.div>
                                </StaggerItem>
                            );
                        })}
                    </Stagger>
                </div>
            </section>

            {/* 3. Dual-Direction Infinite Velocity Scrollers (Skills Demand + Live Deal Feed) */}
            <section
                aria-label="Trending Skills and Live Marketplace Velocity Scrollers"
                className="border-border/60 bg-muted/20 overflow-hidden border-y py-8"
            >
                <div className="space-y-4">
                    {/* Row 1: Forward Infinite Skill Demand Scroller */}
                    <div className="mask-fade-x relative overflow-hidden">
                        <div className="animate-marquee pause-on-hover flex w-max items-center gap-3.5 px-2">
                            {[...DEMAND_SKILLS_SCROLLER, ...DEMAND_SKILLS_SCROLLER].map((skill, idx) => (
                                <Link
                                    key={`${skill.name}-${idx}`}
                                    href={route('gigs.index', { q: skill.query })}
                                    className="border-border/80 bg-card hover:border-brand-500/50 group flex shrink-0 items-center gap-2.5 rounded-full border px-4 py-2 text-xs shadow-xs transition-all hover:-translate-y-0.5"
                                >
                                    <span className="bg-brand-500 size-2 rounded-full transition-transform group-hover:scale-125" />
                                    <span className="font-semibold">{skill.name}</span>
                                    <Badge variant="secondary" className="px-1.5 py-0 text-[10px] font-semibold">
                                        {skill.tag}
                                    </Badge>
                                </Link>
                            ))}
                        </div>
                    </div>

                    {/* Row 2: Reverse Infinite Live Deal & Delivery Scroller */}
                    <div className="mask-fade-x relative overflow-hidden">
                        <div className="animate-marquee-reverse pause-on-hover flex w-max items-center gap-4 px-2">
                            {[...LIVE_DEAL_SCROLLER, ...LIVE_DEAL_SCROLLER].map((deal, idx) => (
                                <div
                                    key={`${deal.project}-${idx}`}
                                    className="border-border/70 bg-background/90 flex shrink-0 items-center gap-3 rounded-2xl border px-4 py-2.5 text-xs shadow-xs backdrop-blur-md"
                                >
                                    <div className="flex size-8 shrink-0 items-center justify-center rounded-xl bg-emerald-500/12 font-mono text-xs font-extrabold text-emerald-600 dark:text-emerald-400">
                                        {deal.amount}
                                    </div>
                                    <div className="min-w-0">
                                        <p className="max-w-xs truncate font-semibold">{deal.project}</p>
                                        <div className="text-muted-foreground flex items-center gap-2 text-[11px]">
                                            <span>{deal.client}</span>
                                            <span>·</span>
                                            <span className="inline-flex items-center gap-1">
                                                <Clock className="size-3" /> {deal.delivery}
                                            </span>
                                            <span>·</span>
                                            <span className="font-bold text-amber-500">{deal.rating}</span>
                                        </div>
                                    </div>
                                </div>
                            ))}
                        </div>
                    </div>
                </div>
            </section>

            {/* 4. Dual Marketplace Model Showcase (Gigs & Jobs) */}
            <section id="models" className="py-16 sm:py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col items-start justify-between gap-6 md:flex-row md:items-end">
                        <div className="max-w-xl space-y-2">
                            <Badge variant="secondary" className="font-semibold">
                                6-Pillar Ranked Marketplace
                            </Badge>
                            <h2 className="font-display text-3xl font-bold sm:text-4xl">Fixed Gigs or Custom Contracts</h2>
                            <p className="text-muted-foreground text-sm sm:text-base">
                                Browse top-ranked productized services curated by our Bayesian algorithm, or explore open milestone &amp; hourly jobs.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            <div className="bg-muted/60 ring-border relative inline-grid grid-cols-2 rounded-xl p-1 ring-1">
                                {(
                                    [
                                        { key: 'gigs', label: 'Ranked Gigs', icon: Zap },
                                        { key: 'jobs', label: 'Open Client Jobs', icon: Briefcase },
                                    ] as const
                                ).map((tab) => {
                                    const active = modelTab === tab.key;
                                    const Icon = tab.icon;
                                    return (
                                        <button
                                            key={tab.key}
                                            type="button"
                                            onClick={() => setModelTab(tab.key)}
                                            className={`relative z-10 inline-flex items-center gap-2 rounded-lg px-4 py-2 text-xs font-semibold transition-colors sm:text-sm ${
                                                active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {active && (
                                                <motion.span
                                                    layoutId="home-model-tab"
                                                    transition={spring.snappy}
                                                    className="bg-background ring-border absolute inset-0 -z-10 rounded-lg shadow-xs ring-1"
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
                                    {modelTab === 'gigs' ? 'Explore All Gigs' : 'Browse All Jobs'} <ArrowRight className="size-3.5" />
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

            {/* 5. Spotlight Top-Rated & Pro Verified Talent Showcase */}
            {topSellers.length > 0 && (
                <section id="spotlight-talent" className="border-border/60 bg-muted/25 border-y py-16 sm:py-20">
                    <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                        <Reveal className="flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-end">
                            <div className="max-w-xl space-y-2">
                                <Badge variant="outline" className="gap-1.5">
                                    <Award className="text-brand-500 size-3.5" />
                                    Verified Global Talent
                                </Badge>
                                <h2 className="font-display text-3xl font-bold sm:text-4xl">Meet our top-ranked specialists</h2>
                                <p className="text-muted-foreground text-sm sm:text-base">
                                    Every specialist is vetted with KYC verification, real-time completion SLAs, and verified client reviews.
                                </p>
                            </div>
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('gigs.index', { sort: 'rating' })}>
                                    Browse Top Rated <ArrowRight className="size-3.5" />
                                </Link>
                            </Button>
                        </Reveal>

                        <Stagger gap={0.07} className="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                            {topSellers.map((seller) => {
                                const profileHref = seller.username ? route('sellers.show', { username: seller.username }) : route('gigs.index');
                                return (
                                    <StaggerItem key={seller.id}>
                                        <motion.div whileHover={{ y: -6 }} transition={spring.snappy} className="h-full">
                                            <Card className="border-border/70 hover:border-brand-500/40 hover:shadow-lifted flex h-full flex-col justify-between p-5 transition-all">
                                                <div className="space-y-3.5">
                                                    <div className="flex items-start justify-between gap-2">
                                                        <Link href={profileHref} className="flex items-center gap-3">
                                                            <div className="relative shrink-0">
                                                                <Avatar className="size-12">
                                                                    <AvatarImage src={seller.avatar ?? undefined} alt={seller.name} />
                                                                    <AvatarFallback className="bg-brand-500/15 text-brand-700 dark:text-brand-300 font-bold">
                                                                        {getInitials(seller.name)}
                                                                    </AvatarFallback>
                                                                </Avatar>
                                                                {seller.is_online && (
                                                                    <span
                                                                        title="Online now"
                                                                        className="ring-background absolute right-0 bottom-0 size-3 rounded-full bg-emerald-500 ring-2"
                                                                    />
                                                                )}
                                                            </div>
                                                            <div className="min-w-0">
                                                                <h3 className="font-display truncate text-sm font-bold hover:underline">
                                                                    {seller.name}
                                                                </h3>
                                                                <p className="text-muted-foreground text-xs">
                                                                    {seller.level}
                                                                    {seller.country_code ? ` · ${seller.country_code}` : ''}
                                                                </p>
                                                            </div>
                                                        </Link>
                                                        {seller.is_pro_verified && (
                                                            <Badge className="from-brand-600 shrink-0 bg-gradient-to-r to-cyan-500 px-2 py-0 text-[10px] text-white">
                                                                PRO
                                                            </Badge>
                                                        )}
                                                    </div>

                                                    <p className="text-muted-foreground line-clamp-2 text-xs leading-relaxed">{seller.tagline}</p>

                                                    {seller.skills.length > 0 && (
                                                        <div className="flex flex-wrap gap-1">
                                                            {seller.skills.map((sk) => (
                                                                <span
                                                                    key={sk}
                                                                    className="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-[10px] font-medium"
                                                                >
                                                                    {sk}
                                                                </span>
                                                            ))}
                                                        </div>
                                                    )}
                                                </div>

                                                <div className="border-border/60 mt-5 flex items-center justify-between border-t pt-3.5 text-xs">
                                                    <div className="flex items-center gap-2">
                                                        <span className="inline-flex items-center gap-1 font-bold text-amber-500">
                                                            <Star className="size-3.5 fill-amber-500" />
                                                            {seller.rating_avg.toFixed(2)}
                                                        </span>
                                                        <span className="text-muted-foreground">({seller.reviews_count})</span>
                                                    </div>
                                                    <Link
                                                        href={profileHref}
                                                        className="text-brand-600 dark:text-brand-400 inline-flex items-center gap-1 font-semibold hover:underline"
                                                    >
                                                        Portfolio <ArrowRight className="size-3" />
                                                    </Link>
                                                </div>
                                            </Card>
                                        </motion.div>
                                    </StaggerItem>
                                );
                            })}
                        </Stagger>
                    </div>
                </section>
            )}

            {/* 6. Categories */}
            <section id="categories" className="py-16 sm:py-20">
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

            {/* 7. Interactive Buyer vs. Seller Workflow Switcher & Double-Entry Escrow Bento */}
            <section id="escrow" className="border-border/60 bg-muted/25 border-t py-16 sm:py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="mx-auto max-w-2xl text-center">
                        <Badge variant="secondary" className="mb-3 gap-1.5">
                            <ShieldCheck className="size-3.5 text-emerald-500" />
                            Interactive Workflow &amp; Escrow Engine
                        </Badge>
                        <h2 className="font-display text-3xl font-bold sm:text-4xl">How Mitlance works for everyone</h2>
                        <p className="text-muted-foreground mt-3 text-sm sm:text-base">
                            Every dollar moves through an immutable double-entry ledger with automated clearance and 24/7 dispute mediation.
                        </p>

                        <div className="bg-background ring-border mt-6 inline-grid grid-cols-2 rounded-xl p-1 ring-1">
                            {(
                                [
                                    { key: 'buyer', label: 'For Buyers (Hiring)' },
                                    { key: 'seller', label: 'For Freelancers (Selling)' },
                                ] as const
                            ).map((tab) => {
                                const active = workflowRole === tab.key;
                                return (
                                    <button
                                        key={tab.key}
                                        type="button"
                                        onClick={() => setWorkflowRole(tab.key)}
                                        className={cn(
                                            'relative z-10 rounded-lg px-4 py-2 text-xs font-semibold transition-colors sm:text-sm',
                                            active ? 'text-white' : 'text-muted-foreground hover:text-foreground',
                                        )}
                                    >
                                        {active && (
                                            <motion.span
                                                layoutId="workflow-role-pill"
                                                transition={spring.snappy}
                                                className="bg-brand-600 absolute inset-0 -z-10 rounded-lg shadow-xs"
                                            />
                                        )}
                                        {tab.label}
                                    </button>
                                );
                            })}
                        </div>
                    </Reveal>

                    <AnimatePresence mode="wait">
                        <motion.div
                            key={workflowRole}
                            initial={{ opacity: 0, y: 12 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={{ opacity: 0, y: -12 }}
                            transition={{ duration: 0.25 }}
                            className="mt-10 grid gap-6 md:grid-cols-3"
                        >
                            {workflowSteps.map((item) => {
                                const Icon = item.icon;
                                return (
                                    <motion.div key={item.step} whileHover={{ y: -4 }} transition={spring.snappy}>
                                        <Card className="border-border/70 hover:border-brand-500/40 h-full transition-colors">
                                            <CardContent className="space-y-4 p-6">
                                                <div className="flex items-center justify-between">
                                                    <span className="bg-brand-500/10 text-brand-600 dark:text-brand-300 flex size-11 items-center justify-center rounded-xl">
                                                        <Icon className="size-5" />
                                                    </span>
                                                    <div className="flex items-center gap-2">
                                                        <Badge variant="outline" className="text-[10px]">
                                                            {item.badge}
                                                        </Badge>
                                                        <span className="font-display text-muted-foreground/40 text-2xl font-bold">{item.step}</span>
                                                    </div>
                                                </div>
                                                <h3 className="font-display text-lg font-bold">{item.title}</h3>
                                                <p className="text-muted-foreground text-sm leading-relaxed">{item.desc}</p>
                                            </CardContent>
                                        </Card>
                                    </motion.div>
                                );
                            })}
                        </motion.div>
                    </AnimatePresence>
                </div>
            </section>

            {/* 8. Bottom Flagship CTA */}
            <section id="cta" className="py-16 sm:py-20">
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
