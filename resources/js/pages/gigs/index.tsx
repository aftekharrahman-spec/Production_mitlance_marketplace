import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { Reveal, Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import PublicLayout from '@/layouts/public-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Filter, RotateCcw, Search, SlidersHorizontal, Sparkles, X } from 'lucide-react';
import { useEffect, useState } from 'react';

interface SubcategoryItem {
    id: number;
    name: string;
    slug: string;
}

interface TaxonomyCategory {
    id: number;
    name: string;
    slug: string;
    subcategories: SubcategoryItem[];
}

interface MetadataFilter {
    id: number;
    name: string;
    options: { id: number; label: string }[];
}

interface GigCatalogFilters {
    q: string;
    category: string;
    subcategory: string;
    min_price: string;
    max_price: string;
    delivery: string;
    level: string[];
    country: string;
    online: boolean;
    options: number[];
    sort: string;
}

interface PaginationData {
    current_page: number;
    last_page: number;
    total: number;
    prev_url: string | null;
    next_url: string | null;
}

interface Props {
    gigs: GigCardItem[];
    pagination: PaginationData;
    taxonomy: TaxonomyCategory[];
    metadataFilters: MetadataFilter[];
    countries: string[];
    filters: GigCatalogFilters;
}

const SELLER_LEVEL_OPTIONS = [
    { value: 'top_rated', label: 'Top Rated Seller' },
    { value: 'level_2', label: 'Level 2 Seller' },
    { value: 'level_1', label: 'Level 1 Seller' },
    { value: 'new', label: 'New Seller' },
];

const DELIVERY_OPTIONS = [
    { value: '1', label: 'Express 24H' },
    { value: '3', label: 'Up to 3 days' },
    { value: '7', label: 'Up to 7 days' },
    { value: '', label: 'Anytime' },
];

const SORT_OPTIONS = [
    { value: 'recommended', label: 'Recommended (Best Match)' },
    { value: 'trending', label: 'Trending Now' },
    { value: 'best_selling', label: 'Best Selling' },
    { value: 'rating', label: 'Highest Rated' },
    { value: 'newest', label: 'Newest Arrivals' },
    { value: 'price_asc', label: 'Price: Low to High' },
    { value: 'price_desc', label: 'Price: High to Low' },
];

function serializeFilters(next: GigCatalogFilters): Record<string, string | string[] | number[] | boolean> {
    const query: Record<string, string | string[] | number[] | boolean> = {};
    if (next.q.trim()) query.q = next.q.trim();
    if (next.category) query.category = next.category;
    if (next.subcategory) query.subcategory = next.subcategory;
    if (next.min_price) query.min_price = next.min_price;
    if (next.max_price) query.max_price = next.max_price;
    if (next.delivery) query.delivery = next.delivery;
    if (next.level.length > 0) query.level = next.level;
    if (next.country) query.country = next.country;
    if (next.online) query.online = true;
    if (next.options.length > 0) query.options = next.options;
    if (next.sort && next.sort !== 'recommended') query.sort = next.sort;
    return query;
}

export default function GigCatalogIndex({ gigs, pagination, taxonomy, metadataFilters, countries, filters }: Props) {
    const [searchText, setSearchText] = useState(filters.q ?? '');
    const [minPrice, setMinPrice] = useState(filters.min_price ?? '');
    const [maxPrice, setMaxPrice] = useState(filters.max_price ?? '');
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        setSearchText(filters.q ?? '');
        setMinPrice(filters.min_price ?? '');
        setMaxPrice(filters.max_price ?? '');
    }, [filters.q, filters.min_price, filters.max_price]);

    const applyFilters = (patch: Partial<GigCatalogFilters>) => {
        const next: GigCatalogFilters = {
            ...filters,
            ...patch,
        };
        router.get(route('gigs.index'), serializeFilters(next), {
            preserveState: true,
            preserveScroll: false,
            replace: true,
        });
    };

    const resetAll = () => {
        setSearchText('');
        setMinPrice('');
        setMaxPrice('');
        router.get(route('gigs.index'));
    };

    const activeCategory = taxonomy.find((c) => c.slug === filters.category) ?? null;
    const subcategories = activeCategory?.subcategories ?? [];

    const activeFilterCount =
        (filters.q ? 1 : 0) +
        (filters.category ? 1 : 0) +
        (filters.subcategory ? 1 : 0) +
        (filters.min_price || filters.max_price ? 1 : 0) +
        (filters.delivery ? 1 : 0) +
        filters.level.length +
        (filters.country ? 1 : 0) +
        (filters.online ? 1 : 0) +
        filters.options.length;

    const toggleLevel = (value: string) => {
        const next = filters.level.includes(value) ? filters.level.filter((v) => v !== value) : [...filters.level, value];
        applyFilters({ level: next });
    };

    const toggleMetadataOption = (optionId: number) => {
        const next = filters.options.includes(optionId) ? filters.options.filter((id) => id !== optionId) : [...filters.options, optionId];
        applyFilters({ options: next });
    };

    const handleSearchSubmit = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ q: searchText });
    };

    const handlePriceApply = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilters({ min_price: minPrice.trim(), max_price: maxPrice.trim() });
    };

    const FilterPanel = (
        <div className="space-y-6">
            {/* Category */}
            <div className="space-y-2">
                <Label className="text-xs font-semibold tracking-wider uppercase">Category</Label>
                <Select
                    value={filters.category || 'all'}
                    onValueChange={(value) => applyFilters({ category: value === 'all' ? '' : value, subcategory: '', options: [] })}
                >
                    <SelectTrigger>
                        <SelectValue placeholder="All Categories" />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem value="all">All Categories</SelectItem>
                        {taxonomy.map((cat) => (
                            <SelectItem key={cat.id} value={cat.slug}>
                                {cat.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
            </div>

            {/* Subcategory */}
            {subcategories.length > 0 && (
                <div className="space-y-2">
                    <Label className="text-xs font-semibold tracking-wider uppercase">Subcategory</Label>
                    <Select
                        value={filters.subcategory || 'all'}
                        onValueChange={(value) => applyFilters({ subcategory: value === 'all' ? '' : value, options: [] })}
                    >
                        <SelectTrigger>
                            <SelectValue placeholder="All Subcategories" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Subcategories</SelectItem>
                            {subcategories.map((sub) => (
                                <SelectItem key={sub.id} value={sub.slug}>
                                    {sub.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </div>
            )}

            {/* Budget */}
            <form onSubmit={handlePriceApply} className="space-y-2.5 border-t pt-5">
                <Label className="text-xs font-semibold tracking-wider uppercase">Budget (USD)</Label>
                <div className="grid grid-cols-2 gap-2">
                    <Input type="number" min={1} placeholder="Min $" value={minPrice} onChange={(e) => setMinPrice(e.target.value)} />
                    <Input type="number" min={1} placeholder="Max $" value={maxPrice} onChange={(e) => setMaxPrice(e.target.value)} />
                </div>
                <div className="flex items-center gap-2">
                    <Button type="submit" variant="secondary" size="sm" className="w-full">
                        Apply Budget
                    </Button>
                </div>
            </form>

            {/* Delivery Time */}
            <div className="space-y-2.5 border-t pt-5">
                <Label className="text-xs font-semibold tracking-wider uppercase">Delivery Time</Label>
                <div className="grid grid-cols-2 gap-2">
                    {DELIVERY_OPTIONS.map((opt) => {
                        const active = filters.delivery === opt.value;
                        return (
                            <button
                                key={opt.label}
                                type="button"
                                onClick={() => applyFilters({ delivery: opt.value })}
                                className={cn(
                                    'rounded-lg border px-2.5 py-2 text-start text-xs font-medium transition-colors',
                                    active ? 'border-brand-600 bg-brand-600/10 text-brand-700 dark:text-brand-300' : 'border-border hover:bg-muted',
                                )}
                            >
                                {opt.label}
                            </button>
                        );
                    })}
                </div>
            </div>

            {/* Seller Level */}
            <div className="space-y-2.5 border-t pt-5">
                <Label className="text-xs font-semibold tracking-wider uppercase">Seller Level</Label>
                <div className="space-y-2">
                    {SELLER_LEVEL_OPTIONS.map((lvl) => (
                        <label key={lvl.value} className="flex cursor-pointer items-center gap-2.5 text-sm">
                            <Checkbox checked={filters.level.includes(lvl.value)} onCheckedChange={() => toggleLevel(lvl.value)} />
                            <span>{lvl.label}</span>
                        </label>
                    ))}
                </div>
            </div>

            {/* Seller Country & Availability */}
            <div className="space-y-3 border-t pt-5">
                <Label className="text-xs font-semibold tracking-wider uppercase">Seller Availability</Label>
                <label className="flex cursor-pointer items-center gap-2.5 text-sm">
                    <Checkbox checked={filters.online} onCheckedChange={(checked) => applyFilters({ online: Boolean(checked) })} />
                    <span className="inline-flex items-center gap-1.5">
                        <span className="size-2 rounded-full bg-emerald-500" /> Online Sellers Only
                    </span>
                </label>

                {countries.length > 0 && (
                    <Select value={filters.country || 'all'} onValueChange={(v) => applyFilters({ country: v === 'all' ? '' : v })}>
                        <SelectTrigger>
                            <SelectValue placeholder="All Countries" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Countries</SelectItem>
                            {countries.map((code) => (
                                <SelectItem key={code} value={code}>
                                    {code}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                )}
            </div>

            {/* Dynamic Subcategory Metadata Filters */}
            {metadataFilters.map((attr) => (
                <div key={attr.id} className="space-y-2.5 border-t pt-5">
                    <Label className="text-xs font-semibold tracking-wider uppercase">{attr.name}</Label>
                    <div className="max-h-44 space-y-2 overflow-y-auto pr-1">
                        {attr.options.map((opt) => (
                            <label key={opt.id} className="flex cursor-pointer items-center gap-2.5 text-sm">
                                <Checkbox checked={filters.options.includes(opt.id)} onCheckedChange={() => toggleMetadataOption(opt.id)} />
                                <span>{opt.label}</span>
                            </label>
                        ))}
                    </div>
                </div>
            ))}

            {activeFilterCount > 0 && (
                <Button type="button" variant="outline" size="sm" onClick={resetAll} className="w-full">
                    <RotateCcw className="size-3.5" /> Reset All Filters
                </Button>
            )}
        </div>
    );

    const pageTitle = activeCategory ? `${activeCategory.name} Services` : 'Explore Freelance Gigs';

    return (
        <PublicLayout>
            <Head title={pageTitle} />

            {/* Top Header & Quick Categories */}
            <section className="border-border/60 bg-muted/20 border-b">
                <div className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                        <div className="space-y-2">
                            <div className="text-brand-600 dark:text-brand-400 inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider uppercase">
                                <Sparkles className="size-3.5" /> Verified Global Talent
                            </div>
                            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">
                                {filters.q ? (
                                    <>Results for &ldquo;{filters.q}&rdquo;</>
                                ) : activeCategory ? (
                                    activeCategory.name
                                ) : (
                                    'Explore Marketplace Gigs'
                                )}
                            </h1>
                            <p className="text-muted-foreground text-sm">
                                {pagination.total.toLocaleString()} {pagination.total === 1 ? 'service' : 'services'} ready to hire with escrow
                                protection
                            </p>
                        </div>

                        <form onSubmit={handleSearchSubmit} className="flex w-full max-w-md items-center gap-2">
                            <div className="relative flex-1">
                                <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                                <Input
                                    value={searchText}
                                    onChange={(e) => setSearchText(e.target.value)}
                                    placeholder="Search gigs, stacks, or skills..."
                                    className="bg-background ps-9"
                                />
                            </div>
                            <Button type="submit" className="bg-brand-600 hover:bg-brand-700 text-white">
                                Search
                            </Button>
                        </form>
                    </Reveal>

                    {/* Quick Category Pills */}
                    <div className="mt-6 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => applyFilters({ category: '', subcategory: '', options: [] })}
                            className={cn(
                                'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors',
                                !filters.category ? 'border-brand-600 bg-brand-600 text-white' : 'border-border bg-background hover:bg-muted',
                            )}
                        >
                            All Categories
                        </button>
                        {taxonomy.map((cat) => (
                            <button
                                key={cat.id}
                                type="button"
                                onClick={() => applyFilters({ category: cat.slug, subcategory: '', options: [] })}
                                className={cn(
                                    'rounded-full border px-3.5 py-1.5 text-xs font-semibold transition-colors',
                                    filters.category === cat.slug
                                        ? 'border-brand-600 bg-brand-600 text-white'
                                        : 'border-border bg-background hover:bg-muted',
                                )}
                            >
                                {cat.name}
                            </button>
                        ))}
                    </div>
                </div>
            </section>

            {/* Main Catalog Layout */}
            <section className="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
                <div className="grid gap-8 lg:grid-cols-12">
                    {/* Desktop Filter Sidebar */}
                    <aside className="hidden lg:col-span-3 lg:block">
                        <Card className="border-border/70 sticky top-24">
                            <CardContent className="p-5">
                                <div className="mb-4 flex items-center justify-between">
                                    <span className="font-display inline-flex items-center gap-2 text-sm font-bold">
                                        <SlidersHorizontal className="text-brand-500 size-4" /> Filters
                                    </span>
                                    {activeFilterCount > 0 && <Badge variant="secondary">{activeFilterCount} active</Badge>}
                                </div>
                                {FilterPanel}
                            </CardContent>
                        </Card>
                    </aside>

                    {/* Results Column */}
                    <div className="space-y-6 lg:col-span-9">
                        {/* Toolbar */}
                        <div className="flex flex-wrap items-center justify-between gap-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                                    <SheetTrigger asChild>
                                        <Button variant="outline" size="sm" className="lg:hidden">
                                            <Filter className="size-3.5" />
                                            Filters
                                            {activeFilterCount > 0 && <Badge variant="secondary">{activeFilterCount}</Badge>}
                                        </Button>
                                    </SheetTrigger>
                                    <SheetContent side="left" className="w-80 overflow-y-auto">
                                        <SheetHeader>
                                            <SheetTitle>Filter Marketplace Gigs</SheetTitle>
                                        </SheetHeader>
                                        <div className="mt-6">{FilterPanel}</div>
                                    </SheetContent>
                                </Sheet>

                                {filters.q && (
                                    <Badge variant="secondary" className="gap-1.5">
                                        Search: {filters.q}
                                        <button type="button" onClick={() => applyFilters({ q: '' })} aria-label="Remove search filter">
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                )}
                                {(filters.min_price || filters.max_price) && (
                                    <Badge variant="secondary" className="gap-1.5">
                                        Budget: ${filters.min_price || '0'}–${filters.max_price || '∞'}
                                        <button
                                            type="button"
                                            onClick={() => applyFilters({ min_price: '', max_price: '' })}
                                            aria-label="Remove budget filter"
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                )}
                                {filters.delivery && (
                                    <Badge variant="secondary" className="gap-1.5">
                                        ≤ {filters.delivery}d delivery
                                        <button type="button" onClick={() => applyFilters({ delivery: '' })} aria-label="Remove delivery filter">
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                )}
                                {filters.online && (
                                    <Badge variant="secondary" className="gap-1.5">
                                        Online Now
                                        <button type="button" onClick={() => applyFilters({ online: false })} aria-label="Remove online filter">
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                )}
                            </div>

                            <div className="flex items-center gap-2">
                                <span className="text-muted-foreground text-xs font-medium">Sort by:</span>
                                <Select value={filters.sort || 'recommended'} onValueChange={(value) => applyFilters({ sort: value })}>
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

                        {/* Grid */}
                        {gigs.length > 0 ? (
                            <Stagger gap={0.05} onView={false} className="grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                                {gigs.map((gig) => (
                                    <StaggerItem key={gig.id}>
                                        <GigCard gig={gig} />
                                    </StaggerItem>
                                ))}
                            </Stagger>
                        ) : (
                            <Card className="border-dashed">
                                <CardContent className="flex flex-col items-center justify-center gap-3 py-16 text-center">
                                    <Search className="text-muted-foreground size-10" />
                                    <div className="space-y-1">
                                        <h2 className="font-display text-lg font-bold">No matching gigs found</h2>
                                        <p className="text-muted-foreground max-w-md text-sm">
                                            Try broadening your budget, removing a filter, or switching categories.
                                        </p>
                                    </div>
                                    <Button type="button" variant="outline" onClick={resetAll} className="mt-2">
                                        <RotateCcw className="size-4" /> Reset All Filters
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        {/* Pagination */}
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
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
