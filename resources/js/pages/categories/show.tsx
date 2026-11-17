import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { Reveal, Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Layers, RotateCcw, Search } from 'lucide-react';

interface CategoryShowFilters {
    sort: string;
    min_price: string;
    max_price: string;
    delivery: string;
    level: string[];
    online: boolean;
    options: number[];
}

interface Props {
    category: {
        id: number;
        name: string;
        slug: string;
        description: string | null;
        subcategories: { id: number; name: string; slug: string }[];
    };
    activeSubcategory: {
        id: number;
        name: string;
        slug: string;
        metadata_attributes: { id: number; name: string; options: { id: number; label: string }[] }[];
    } | null;
    gigs: GigCardItem[];
    pagination: {
        current_page: number;
        last_page: number;
        total: number;
        prev_url: string | null;
        next_url: string | null;
    };
    filters: CategoryShowFilters;
}

const SORT_OPTIONS = [
    { value: 'recommended', label: 'Recommended' },
    { value: 'best_selling', label: 'Best Selling' },
    { value: 'rating', label: 'Highest Rated' },
    { value: 'newest', label: 'Newest' },
    { value: 'price_asc', label: 'Price: Low to High' },
    { value: 'price_desc', label: 'Price: High to Low' },
];

export default function CategoryShow({ category, activeSubcategory, gigs, pagination, filters }: Props) {
    const baseParams = activeSubcategory ? { category: category.slug, subcategory: activeSubcategory.slug } : { category: category.slug };

    const applyFilters = (patch: Partial<CategoryShowFilters>) => {
        const next: CategoryShowFilters = { ...filters, ...patch };
        const query: Record<string, string | string[] | number[] | boolean> = {};
        if (next.min_price) query.min_price = next.min_price;
        if (next.max_price) query.max_price = next.max_price;
        if (next.delivery) query.delivery = next.delivery;
        if (next.level.length > 0) query.level = next.level;
        if (next.online) query.online = true;
        if (next.options.length > 0) query.options = next.options;
        if (next.sort && next.sort !== 'recommended') query.sort = next.sort;

        router.get(route('categories.show', baseParams), query, {
            preserveState: true,
            replace: true,
        });
    };

    const toggleOption = (optionId: number) => {
        const next = filters.options.includes(optionId) ? filters.options.filter((id) => id !== optionId) : [...filters.options, optionId];
        applyFilters({ options: next });
    };

    const heading = activeSubcategory ? activeSubcategory.name : category.name;

    return (
        <PublicLayout>
            <Head title={`${heading} Services`} />

            <section className="border-border/60 bg-muted/20 border-b">
                <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                    {/* Breadcrumbs */}
                    <div className="text-muted-foreground mb-3 flex flex-wrap items-center gap-2 text-xs">
                        <Link href={route('categories.index')} className="hover:text-foreground transition-colors">
                            Categories
                        </Link>
                        <span>/</span>
                        <Link
                            href={route('categories.show', { category: category.slug })}
                            className={cn('hover:text-foreground transition-colors', !activeSubcategory && 'text-foreground font-semibold')}
                        >
                            {category.name}
                        </Link>
                        {activeSubcategory && (
                            <>
                                <span>/</span>
                                <span className="text-foreground font-semibold">{activeSubcategory.name}</span>
                            </>
                        )}
                    </div>

                    <Reveal className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="space-y-2">
                            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">{heading}</h1>
                            {category.description && <p className="text-muted-foreground max-w-2xl text-sm">{category.description}</p>}
                        </div>
                        <Badge variant="secondary" className="w-fit">
                            {pagination.total} services available
                        </Badge>
                    </Reveal>

                    {/* Subcategory Navigation Pills */}
                    {category.subcategories.length > 0 && (
                        <div className="mt-6 flex flex-wrap items-center gap-2">
                            <Link
                                href={route('categories.show', { category: category.slug })}
                                className={cn(
                                    'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors',
                                    !activeSubcategory ? 'border-brand-600 bg-brand-600 text-white' : 'border-border bg-background hover:bg-muted',
                                )}
                            >
                                All in {category.name}
                            </Link>
                            {category.subcategories.map((sub) => (
                                <Link
                                    key={sub.id}
                                    href={route('categories.show', { category: category.slug, subcategory: sub.slug })}
                                    className={cn(
                                        'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors',
                                        activeSubcategory?.slug === sub.slug
                                            ? 'border-brand-600 bg-brand-600 text-white'
                                            : 'border-border bg-background hover:bg-muted',
                                    )}
                                >
                                    {sub.name}
                                </Link>
                            ))}
                        </div>
                    )}
                </div>
            </section>

            <section className="mx-auto max-w-7xl space-y-6 px-4 py-8 sm:px-6 lg:px-8">
                {/* Inline Filter & Sort Strip */}
                <div className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border p-4">
                    <div className="flex flex-wrap items-center gap-4">
                        <Select value={filters.delivery || 'all'} onValueChange={(v) => applyFilters({ delivery: v === 'all' ? '' : v })}>
                            <SelectTrigger className="w-40">
                                <SelectValue placeholder="Delivery Time" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">Any Delivery</SelectItem>
                                <SelectItem value="1">Express 24H</SelectItem>
                                <SelectItem value="3">Up to 3 days</SelectItem>
                                <SelectItem value="7">Up to 7 days</SelectItem>
                            </SelectContent>
                        </Select>

                        <label className="flex cursor-pointer items-center gap-2 text-xs font-semibold">
                            <Checkbox checked={filters.online} onCheckedChange={(checked) => applyFilters({ online: Boolean(checked) })} />
                            <span className="size-2 rounded-full bg-emerald-500" /> Online Sellers
                        </label>

                        {activeSubcategory?.metadata_attributes.map((attr) => (
                            <div key={attr.id} className="flex flex-wrap items-center gap-1.5">
                                <span className="text-muted-foreground text-xs font-medium">{attr.name}:</span>
                                {attr.options.slice(0, 4).map((opt) => {
                                    const active = filters.options.includes(opt.id);
                                    return (
                                        <button
                                            key={opt.id}
                                            type="button"
                                            onClick={() => toggleOption(opt.id)}
                                            className={cn(
                                                'rounded-full border px-2.5 py-1 text-[11px] font-medium transition-colors',
                                                active
                                                    ? 'border-brand-600 bg-brand-600/10 text-brand-700 dark:text-brand-300'
                                                    : 'border-border hover:bg-muted',
                                            )}
                                        >
                                            {opt.label}
                                        </button>
                                    );
                                })}
                            </div>
                        ))}
                    </div>

                    <div className="flex items-center gap-2">
                        <span className="text-muted-foreground text-xs">Sort:</span>
                        <Select value={filters.sort || 'recommended'} onValueChange={(v) => applyFilters({ sort: v })}>
                            <SelectTrigger className="w-44">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {SORT_OPTIONS.map((opt) => (
                                    <SelectItem key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                    </div>
                </div>

                {/* Results */}
                {gigs.length > 0 ? (
                    <Stagger gap={0.05} onView={false} className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                        {gigs.map((gig) => (
                            <StaggerItem key={gig.id}>
                                <GigCard gig={gig} />
                            </StaggerItem>
                        ))}
                    </Stagger>
                ) : (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center justify-center gap-3 py-16 text-center">
                            <Layers className="text-muted-foreground size-10" />
                            <h2 className="font-display text-lg font-bold">No gigs in this selection yet</h2>
                            <p className="text-muted-foreground max-w-md text-sm">
                                Clear your active filters or browse the full marketplace catalog.
                            </p>
                            <div className="mt-2 flex gap-2">
                                <Button variant="outline" asChild>
                                    <Link href={route('categories.show', baseParams)}>
                                        <RotateCcw className="size-4" /> Clear Filters
                                    </Link>
                                </Button>
                                <Button className="bg-brand-600 text-white" asChild>
                                    <Link href={route('gigs.index')}>
                                        <Search className="size-4" /> Explore All Gigs
                                    </Link>
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between border-t pt-6">
                        <span className="text-muted-foreground text-xs">
                            Page {pagination.current_page} of {pagination.last_page}
                        </span>
                        <div className="flex items-center gap-2">
                            <Button variant="outline" size="sm" disabled={!pagination.prev_url} asChild={Boolean(pagination.prev_url)}>
                                {pagination.prev_url ? (
                                    <Link href={pagination.prev_url}>
                                        <ChevronLeft className="size-4" /> Previous
                                    </Link>
                                ) : (
                                    <span>
                                        <ChevronLeft className="size-4" /> Previous
                                    </span>
                                )}
                            </Button>
                            <Button variant="outline" size="sm" disabled={!pagination.next_url} asChild={Boolean(pagination.next_url)}>
                                {pagination.next_url ? (
                                    <Link href={pagination.next_url}>
                                        Next <ChevronRight className="size-4" />
                                    </Link>
                                ) : (
                                    <span>
                                        Next <ChevronRight className="size-4" />
                                    </span>
                                )}
                            </Button>
                        </div>
                    </div>
                )}
            </section>
        </PublicLayout>
    );
}
