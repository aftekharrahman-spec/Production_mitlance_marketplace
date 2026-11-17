import { Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { type KbArticleSummary, type KbCategoryItem } from '@/types/support';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, BookOpen, Eye, Gavel, LifeBuoy, MessageCircle, Search, ShieldCheck, Ticket } from 'lucide-react';
import { useState } from 'react';

interface Props {
    filters: { q: string; category: string; audience: string };
    categories: KbCategoryItem[];
    articles: KbArticleSummary[];
}

export default function HelpIndex({ filters, categories, articles }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [q, setQ] = useState(filters.q);

    const submitSearch = (e: React.FormEvent) => {
        e.preventDefault();
        router.get(route('help.index'), { q: q.trim() || undefined, category: filters.category || undefined, audience: filters.audience });
    };

    const setAudience = (audience: string) => {
        router.get(route('help.index'), { q: q.trim() || undefined, category: undefined, audience });
    };

    const setCategory = (slug: string) => {
        router.get(route('help.index'), {
            q: q.trim() || undefined,
            category: filters.category === slug ? undefined : slug,
            audience: filters.audience,
        });
    };

    const canLiveChat = Boolean(auth?.user && !auth.user.is_staff);

    return (
        <PublicLayout>
            <Head title="Help Center & Knowledge Base" />

            <section className="border-border/60 bg-muted/20 border-b py-12">
                <div className="mx-auto max-w-5xl px-4 text-center sm:px-6 lg:px-8">
                    <Badge variant="outline" className="border-brand-500/30 bg-brand-500/10 text-brand-700 dark:text-brand-300 mb-3 gap-1.5">
                        <LifeBuoy className="size-3.5" /> Mitlance Help Center
                    </Badge>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">How can we help you today?</h1>
                    <p className="text-muted-foreground mx-auto mt-2 max-w-2xl text-sm">
                        Search guides on escrow protection, orders, contracts, payouts, seller levels, and dispute mediation.
                    </p>

                    <form onSubmit={submitSearch} className="mx-auto mt-6 flex max-w-xl gap-2">
                        <div className="relative flex-1">
                            <Search className="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2" />
                            <Input
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Search articles (e.g. escrow, payout, seller level, dispute)..."
                                className="h-11 rounded-full ps-10"
                            />
                        </div>
                        <Button type="submit" className="bg-brand-600 hover:bg-brand-700 h-11 rounded-full px-6 text-white">
                            Search
                        </Button>
                    </form>

                    <div className="mt-5 flex flex-wrap justify-center gap-2">
                        {[
                            { value: 'all', label: 'All Guides' },
                            { value: 'buyer', label: 'For Buyers' },
                            { value: 'seller', label: 'For Sellers' },
                        ].map((tab) => (
                            <Button
                                key={tab.value}
                                type="button"
                                size="sm"
                                variant={filters.audience === tab.value ? 'default' : 'outline'}
                                onClick={() => setAudience(tab.value)}
                                className="rounded-full"
                            >
                                {tab.label}
                            </Button>
                        ))}
                    </div>
                </div>
            </section>

            <section className="mx-auto max-w-6xl space-y-10 px-4 py-10 sm:px-6 lg:px-8">
                {categories.length > 0 && (
                    <div className="space-y-4">
                        <h2 className="font-display text-xl font-bold">Browse by Topic</h2>
                        <Stagger gap={0.05} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                            {categories.map((cat) => {
                                const selected = filters.category === cat.slug;
                                return (
                                    <StaggerItem key={cat.id}>
                                        <button
                                            type="button"
                                            onClick={() => setCategory(cat.slug)}
                                            className={`w-full rounded-2xl border p-5 text-left transition-all ${
                                                selected
                                                    ? 'border-brand-500 bg-brand-500/8 shadow-sm'
                                                    : 'border-border/80 bg-card hover:border-brand-500/40'
                                            }`}
                                        >
                                            <div className="flex items-center justify-between gap-2">
                                                <BookOpen className="text-brand-600 size-5" />
                                                <Badge variant="secondary" className="text-[11px]">
                                                    {cat.published_count ?? 0} articles
                                                </Badge>
                                            </div>
                                            <h3 className="font-display mt-3 text-base font-bold">{cat.name}</h3>
                                            {cat.description && (
                                                <p className="text-muted-foreground mt-1 text-xs leading-relaxed">{cat.description}</p>
                                            )}
                                        </button>
                                    </StaggerItem>
                                );
                            })}
                        </Stagger>
                    </div>
                )}

                <div className="space-y-4">
                    <div className="flex items-center justify-between gap-2">
                        <h2 className="font-display text-xl font-bold">
                            {filters.q ? `Search results for "${filters.q}"` : filters.category ? 'Filtered Articles' : 'Knowledge Base Guides'}
                        </h2>
                        {(filters.q || filters.category) && (
                            <Button variant="ghost" size="sm" onClick={() => router.get(route('help.index'))}>
                                Clear Filters
                            </Button>
                        )}
                    </div>

                    {articles.length === 0 ? (
                        <Card className="border-dashed p-10 text-center">
                            <p className="font-semibold">No articles matched your query.</p>
                            <p className="text-muted-foreground mt-1 text-sm">Try another keyword or reach out directly to our Support Desk.</p>
                        </Card>
                    ) : (
                        <div className="grid gap-4 md:grid-cols-2">
                            {articles.map((art) => (
                                <Link key={art.id} href={route('help.articles.show', art.slug)} className="group block">
                                    <Card className="border-border/80 group-hover:border-brand-500/45 h-full transition-colors">
                                        <CardHeader className="pb-2">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <Badge variant="outline">{art.category.name}</Badge>
                                                {art.is_featured && (
                                                    <Badge variant="secondary" className="text-amber-700 dark:text-amber-300">
                                                        Featured
                                                    </Badge>
                                                )}
                                            </div>
                                            <CardTitle className="font-display group-hover:text-brand-600 mt-2 text-base font-bold transition-colors">
                                                {art.title}
                                            </CardTitle>
                                            <CardDescription className="text-xs leading-relaxed">{art.excerpt}</CardDescription>
                                        </CardHeader>
                                        <CardContent className="text-muted-foreground flex items-center justify-between text-xs">
                                            <span className="inline-flex items-center gap-1">
                                                <Eye className="size-3.5" /> {art.views_count} views
                                            </span>
                                            <span className="text-brand-600 inline-flex items-center gap-1 font-medium">
                                                Read Guide <ArrowRight className="size-3.5" />
                                            </span>
                                        </CardContent>
                                    </Card>
                                </Link>
                            ))}
                        </div>
                    )}
                </div>

                <Card className="border-brand-500/25 bg-brand-500/5">
                    <CardContent className="flex flex-col justify-between gap-6 p-6 md:flex-row md:items-center">
                        <div className="space-y-1">
                            <div className="flex items-center gap-2 font-semibold">
                                <ShieldCheck className="text-brand-600 size-5" />
                                <span>Still need direct assistance?</span>
                            </div>
                            <p className="text-muted-foreground text-sm">
                                Open a tracked Support Ticket with SLA guarantees, inspect your Disputes, or start a live chat with our team.
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2.5">
                            {canLiveChat && (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => window.dispatchEvent(new CustomEvent('hirely:open-support-chat'))}
                                >
                                    <MessageCircle className="size-4" /> Start Live Chat
                                </Button>
                            )}
                            {auth?.user ? (
                                !auth.user.is_staff ? (
                                    <>
                                        <Button variant="outline" asChild>
                                            <Link href={route('disputes.index')}>
                                                <Gavel className="size-4" /> My Disputes
                                            </Link>
                                        </Button>
                                        <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Link href={route('tickets.index')}>
                                                <Ticket className="size-4" /> Open Support Ticket
                                            </Link>
                                        </Button>
                                    </>
                                ) : (
                                    <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                        <Link href={route('support.kb.index')}>Manage KB in Support Desk</Link>
                                    </Button>
                                )
                            ) : (
                                <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                    <Link href={route('login')}>Sign In for Support</Link>
                                </Button>
                            )}
                        </div>
                    </CardContent>
                </Card>
            </section>
        </PublicLayout>
    );
}
