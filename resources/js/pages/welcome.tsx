import { AnimatedNumber, Reveal, Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { ease, spring } from '@/lib/motion';
import { type SharedData } from '@/types';
import { Head, Link, usePage } from '@inertiajs/react';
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
    Star,
    TrendingUp,
    Video,
    Zap,
} from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';

const popularTags = ['Logo & Brand Identity', 'Laravel SaaS MVP', 'AI Agents & Automation', 'UI/UX Figma System', 'Video Editing'];

const categories = [
    {
        name: 'Programming & Tech',
        count: '14,200+ services',
        icon: Code2,
        gradient: 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300',
    },
    {
        name: 'Design & Creative',
        count: '19,800+ services',
        icon: Palette,
        gradient: 'from-fuchsia-500/15 to-pink-500/5 text-fuchsia-600 dark:text-fuchsia-300',
    },
    {
        name: 'AI & Automation',
        count: '6,400+ services',
        icon: Bot,
        gradient: 'from-emerald-500/15 to-teal-500/5 text-emerald-600 dark:text-emerald-300',
    },
    {
        name: 'Digital Marketing',
        count: '11,500+ services',
        icon: Megaphone,
        gradient: 'from-amber-500/15 to-orange-500/5 text-amber-600 dark:text-amber-300',
    },
    { name: 'Video & Animation', count: '8,900+ services', icon: Video, gradient: 'from-sky-500/15 to-cyan-500/5 text-sky-600 dark:text-sky-300' },
    {
        name: 'Product & Architecture',
        count: '4,700+ services',
        icon: Layers,
        gradient: 'from-violet-500/15 to-purple-500/5 text-violet-600 dark:text-violet-300',
    },
];

const featuredGigs = [
    {
        seller: 'Sofia Rahman',
        level: 'Top Rated',
        country: 'UK',
        title: 'I will architect and build a production Laravel + React SaaS platform',
        rating: 4.98,
        reviews: 184,
        price: 490,
        delivery: '7 days',
        accent: 'from-brand-600 to-violet-600',
    },
    {
        seller: 'Lucas Meyer',
        level: 'Level 2',
        country: 'DE',
        title: 'I will design a modern SaaS design system & interactive prototype in Figma',
        rating: 4.95,
        reviews: 129,
        price: 220,
        delivery: '4 days',
        accent: 'from-fuchsia-600 to-rose-500',
    },
    {
        seller: 'Aisha Khan',
        level: 'Top Rated',
        country: 'SG',
        title: 'I will craft an AI workflow assistant integrated with your CRM & Stripe',
        rating: 5.0,
        reviews: 92,
        price: 350,
        delivery: '5 days',
        accent: 'from-emerald-600 to-teal-500',
    },
];

const featuredJobs = [
    {
        title: 'Senior Full-Stack Engineer for International Fintech Marketplace',
        budget: '$3,500 – $6,000',
        type: 'Fixed Milestones',
        proposals: 14,
        skills: ['Laravel 12', 'React', 'Stripe Connect'],
    },
    {
        title: 'Brand Identity Refresh & Motion Guidelines for AI Startup',
        budget: '$45 – $75 / hr',
        type: 'Hourly Contract',
        proposals: 9,
        skills: ['Brand Design', 'Motion', 'Figma'],
    },
    {
        title: 'Conversion-Focused Landing Page with Interactive 3D & Framer Motion',
        budget: '$1,200',
        type: 'Fixed Milestones',
        proposals: 18,
        skills: ['TypeScript', 'Tailwind CSS', 'Motion'],
    },
];

const stats = [
    { label: 'Countries active', value: 148, suffix: '+' },
    { label: 'Escrow protected (USD)', value: 48, prefix: '$', suffix: 'M+' },
    { label: 'Order completion rate', value: 98, suffix: '%' },
    { label: 'Support response SLA', value: 15, suffix: ' min' },
];

export default function Welcome() {
    const { auth } = usePage<SharedData>().props;
    const [modelTab, setModelTab] = useState<'gigs' | 'jobs'>('gigs');
    const [searchQuery, setSearchQuery] = useState('');

    return (
        <PublicLayout>
            <Head title="Hire Elite Global Freelancers & Productized Services" />

            {/* Hero */}
            <section className="relative overflow-hidden pt-16 pb-20 sm:pt-24 sm:pb-28">
                {/* Ambient Aurora & Grid */}
                <div className="pointer-events-none absolute inset-0 -z-10 overflow-hidden">
                    <div className="bg-grid absolute inset-0 opacity-60 [mask-image:radial-gradient(ellipse_at_center,black_40%,transparent_75%)]" />
                    <div className="animate-aurora bg-brand-500/20 dark:bg-brand-500/25 absolute -top-32 left-1/2 size-[640px] -translate-x-1/2 rounded-full blur-3xl" />
                    <div className="animate-aurora absolute top-20 right-[-10%] size-[420px] rounded-full bg-fuchsia-500/15 blur-3xl [animation-delay:-7s]" />
                </div>

                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <div className="mx-auto max-w-3xl text-center">
                        <Reveal onView={false}>
                            <Badge variant="outline" className="glass mb-6 gap-1.5 px-3.5 py-1 text-xs font-semibold">
                                <Sparkles className="text-brand-500 size-3.5" />
                                Dual-Model International Marketplace · Escrow Protected
                            </Badge>
                        </Reveal>

                        <Reveal onView={false} delay={0.05}>
                            <h1 className="font-display text-4xl font-extrabold tracking-tight sm:text-6xl">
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
                            <div className="glass shadow-lifted mx-auto mt-8 flex max-w-2xl flex-col gap-2 rounded-2xl p-2 sm:flex-row sm:items-center">
                                <div className="relative flex-1">
                                    <Search className="text-muted-foreground pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2" />
                                    <Input
                                        value={searchQuery}
                                        onChange={(e) => setSearchQuery(e.target.value)}
                                        placeholder="Try “Laravel SaaS”, “Brand Identity”, “AI Chatbot”..."
                                        className="border-0 bg-transparent pl-10 shadow-none focus-visible:ring-0"
                                    />
                                </div>
                                <Button asChild className="bg-brand-600 hover:bg-brand-700 shadow-glow h-10 rounded-xl px-5 text-white">
                                    <Link href={auth.user ? route('dashboard') : route('register')}>
                                        Find Talent
                                        <ArrowRight className="size-4" />
                                    </Link>
                                </Button>
                            </div>
                        </Reveal>

                        {/* Quick Tags */}
                        <Reveal onView={false} delay={0.2}>
                            <div className="mt-5 flex flex-wrap items-center justify-center gap-2 text-xs">
                                <span className="text-muted-foreground font-medium">Trending:</span>
                                {popularTags.map((tag) => (
                                    <button
                                        key={tag}
                                        type="button"
                                        onClick={() => setSearchQuery(tag)}
                                        className="border-border/80 bg-background/70 hover:border-brand-500/50 hover:text-foreground text-muted-foreground rounded-full border px-3 py-1 transition"
                                    >
                                        {tag}
                                    </button>
                                ))}
                            </div>
                        </Reveal>
                    </div>

                    {/* Floating Trust Strip */}
                    <Stagger gap={0.08} delay={0.25} onView={false} className="mt-14 grid grid-cols-2 gap-4 sm:grid-cols-4">
                        {stats.map((item) => (
                            <StaggerItem key={item.label}>
                                <div className="glass rounded-2xl p-4 text-center">
                                    <p className="font-display text-2xl font-bold sm:text-3xl">
                                        {item.prefix}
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
                                Two ways to get work done
                            </Badge>
                            <h2 className="font-display text-3xl font-bold sm:text-4xl">Fixed Gigs or Custom Contracts</h2>
                            <p className="text-muted-foreground text-sm sm:text-base">
                                Switch seamlessly between ready-to-buy service packages and tailored proposals from vetted global specialists.
                            </p>
                        </div>

                        {/* Animated Pill Toggle */}
                        <div className="bg-background ring-border relative inline-grid grid-cols-2 rounded-xl p-1 ring-1">
                            {(
                                [
                                    { key: 'gigs', label: 'Instant Gigs', icon: Zap },
                                    { key: 'jobs', label: 'Jobs & Contracts', icon: Briefcase },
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
                                    className="grid gap-6 md:grid-cols-3"
                                >
                                    {featuredGigs.map((gig) => (
                                        <motion.div key={gig.title} whileHover={{ y: -5 }} transition={spring.snappy}>
                                            <Card className="group border-border/70 hover:border-brand-500/40 hover:shadow-lifted h-full overflow-hidden transition-colors">
                                                <div className={`relative h-40 bg-gradient-to-br ${gig.accent} p-5 text-white`}>
                                                    <div className="bg-grid absolute inset-0 opacity-20" />
                                                    <div className="relative flex items-center justify-between">
                                                        <Badge className="border-white/20 bg-white/15 text-white backdrop-blur-md">{gig.level}</Badge>
                                                        <span className="rounded-full bg-black/25 px-2.5 py-0.5 text-xs font-medium backdrop-blur-sm">
                                                            {gig.delivery}
                                                        </span>
                                                    </div>
                                                    <p className="relative mt-8 text-xs font-medium text-white/80">3 Packages · Escrow Included</p>
                                                </div>
                                                <CardContent className="flex flex-1 flex-col justify-between p-5">
                                                    <div>
                                                        <div className="flex items-center justify-between text-xs">
                                                            <span className="font-semibold">
                                                                {gig.seller} · <span className="text-muted-foreground">{gig.country}</span>
                                                            </span>
                                                            <span className="inline-flex items-center gap-1 font-semibold text-amber-500">
                                                                <Star className="size-3.5 fill-amber-500" />
                                                                {gig.rating.toFixed(2)}
                                                                <span className="text-muted-foreground font-normal">({gig.reviews})</span>
                                                            </span>
                                                        </div>
                                                        <h3 className="mt-2.5 line-clamp-2 text-base leading-snug font-semibold">{gig.title}</h3>
                                                    </div>

                                                    <div className="border-border/60 mt-5 flex items-center justify-between border-t pt-4">
                                                        <div>
                                                            <span className="text-muted-foreground text-[11px] uppercase">Starting at</span>
                                                            <p className="font-display text-lg font-bold">${gig.price}</p>
                                                        </div>
                                                        <Button variant="outline" size="sm" asChild>
                                                            <Link href={route('register')}>Preview</Link>
                                                        </Button>
                                                    </div>
                                                </CardContent>
                                            </Card>
                                        </motion.div>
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
                                    {featuredJobs.map((job) => (
                                        <motion.div key={job.title} whileHover={{ y: -5 }} transition={spring.snappy}>
                                            <Card className="border-border/70 hover:border-brand-500/40 hover:shadow-lifted flex h-full flex-col justify-between p-5 transition-colors">
                                                <div className="space-y-3">
                                                    <div className="flex items-center justify-between gap-2">
                                                        <Badge variant="secondary">{job.type}</Badge>
                                                        <span className="text-muted-foreground text-xs">{job.proposals} proposals</span>
                                                    </div>
                                                    <h3 className="font-display text-base leading-snug font-bold">{job.title}</h3>
                                                    <div className="flex flex-wrap gap-1.5 pt-1">
                                                        {job.skills.map((skill) => (
                                                            <span
                                                                key={skill}
                                                                className="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-xs font-medium"
                                                            >
                                                                {skill}
                                                            </span>
                                                        ))}
                                                    </div>
                                                </div>

                                                <div className="border-border/60 mt-6 flex items-center justify-between border-t pt-4">
                                                    <div>
                                                        <span className="text-muted-foreground text-[11px] uppercase">Budget</span>
                                                        <p className="font-display text-base font-bold text-emerald-600 dark:text-emerald-400">
                                                            {job.budget}
                                                        </p>
                                                    </div>
                                                    <Button size="sm" variant="outline" asChild>
                                                        <Link href={route('register')}>Send Proposal</Link>
                                                    </Button>
                                                </div>
                                            </Card>
                                        </motion.div>
                                    ))}
                                </motion.div>
                            )}
                        </AnimatePresence>
                    </div>
                </div>
            </section>

            {/* Categories */}
            <section id="categories" className="py-20">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal className="max-w-xl space-y-2">
                        <Badge variant="outline">Global Taxonomy</Badge>
                        <h2 className="font-display text-3xl font-bold sm:text-4xl">Explore talent by specialty</h2>
                        <p className="text-muted-foreground text-sm sm:text-base">
                            Every category is backed by curated metadata filters, transparent pricing tiers, and verified reviews.
                        </p>
                    </Reveal>

                    <Stagger gap={0.06} className="mt-10 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {categories.map((cat) => {
                            const Icon = cat.icon;
                            return (
                                <StaggerItem key={cat.name}>
                                    <motion.div whileHover={{ y: -4 }} transition={spring.snappy}>
                                        <Card className="border-border/70 hover:border-brand-500/40 hover:shadow-soft transition-colors">
                                            <CardContent className="flex items-center gap-4 p-5">
                                                <div
                                                    className={`flex size-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br ${cat.gradient}`}
                                                >
                                                    <Icon className="size-6" />
                                                </div>
                                                <div className="min-w-0 flex-1">
                                                    <h3 className="truncate font-semibold">{cat.name}</h3>
                                                    <p className="text-muted-foreground text-xs">{cat.count}</p>
                                                </div>
                                                <ArrowRight className="text-muted-foreground size-4 shrink-0" />
                                            </CardContent>
                                        </Card>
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
                                        <Link href={auth.user ? route('dashboard') : route('register')}>
                                            {auth.user ? 'Open Workspace' : 'Get Started Free'}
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
                                            <Link href={route('login')}>Sign in</Link>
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
