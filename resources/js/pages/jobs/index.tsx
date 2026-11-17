import { PaginationBar, WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Reveal } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { formatJobBudget, type JobCardItem, type JobCategoryRef, type JobSkillRef, type PaginationMeta } from '@/types/job';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Briefcase, Clock, Compass, Globe2, Search, ShieldCheck, Sparkles, Users } from 'lucide-react';
import { useState } from 'react';

interface Props {
    jobs: JobCardItem[];
    pagination: PaginationMeta;
    categories: JobCategoryRef[];
    popularSkills: JobSkillRef[];
    filters: {
        q: string;
        category: string;
        type: string;
        level: string;
        skill: string;
        sort: string;
    };
    viewerConnects: number | null;
}

export default function JobsIndex({ jobs, pagination, categories, popularSkills, filters, viewerConnects }: Props) {
    const { auth } = usePage<SharedData>().props;
    const [searchText, setSearchText] = useState(filters.q ?? '');

    const applyFilter = (patch: Partial<Props['filters']>) => {
        const merged = { ...filters, q: searchText.trim(), ...patch };
        const clean: Record<string, string> = {};
        if (merged.q) clean.q = merged.q;
        if (merged.category) clean.category = merged.category;
        if (merged.type) clean.type = merged.type;
        if (merged.level) clean.level = merged.level;
        if (merged.skill) clean.skill = merged.skill;
        if (merged.sort && merged.sort !== 'newest') clean.sort = merged.sort;

        router.get(route('jobs.index'), clean, { preserveState: true, replace: true });
    };

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        applyFilter({ q: searchText.trim() });
    };

    const hasActiveFilters = Boolean(filters.q || filters.category || filters.type || filters.level || filters.skill);

    return (
        <PublicLayout>
            <Head title="Find Freelance Jobs & Client Briefs" />

            <section className="border-border/60 bg-muted/20 border-b py-12">
                <div className="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                    <Reveal onView={false} className="flex flex-col justify-between gap-6 lg:flex-row lg:items-end">
                        <div className="max-w-2xl space-y-3">
                            <Badge variant="outline" className="gap-1.5">
                                <Briefcase className="text-brand-500 size-3.5" />
                                Open Client Briefs · Escrow &amp; Hourly Contracts
                            </Badge>
                            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">
                                Find vetted freelance projects on <span className="text-gradient">Mitlance</span>
                            </h1>
                            <p className="text-muted-foreground text-sm sm:text-base">
                                Apply directly to fixed-milestone scopes and weekly hourly contracts using Connects. Every milestone is backed by
                                double-entry escrow.
                            </p>
                        </div>

                        <div className="flex flex-wrap items-center gap-3">
                            {viewerConnects !== null && (
                                <Link
                                    href={route('seller.connects.index')}
                                    className="border-brand-500/30 bg-brand-500/8 hover:bg-brand-500/12 flex items-center gap-2 rounded-xl border px-3.5 py-2 text-sm font-semibold transition-colors"
                                >
                                    <Sparkles className="text-brand-500 size-4" />
                                    <span>{viewerConnects} Connects</span>
                                </Link>
                            )}
                            <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                <Link href={auth?.user ? route('jobs.create') : route('register')}>
                                    Post a Job Brief
                                    <ArrowRight className="size-4" />
                                </Link>
                            </Button>
                        </div>
                    </Reveal>

                    {/* Search + Quick Filters */}
                    <form onSubmit={handleSearch} className="mt-8 grid gap-3 md:grid-cols-12">
                        <div className="relative md:col-span-5">
                            <Search className="text-muted-foreground pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2" />
                            <Input
                                value={searchText}
                                onChange={(e) => setSearchText(e.target.value)}
                                placeholder="Search by role, deliverable, or stack..."
                                className="bg-background ps-10"
                            />
                        </div>

                        <div className="md:col-span-2">
                            <select
                                aria-label="Contract type"
                                value={filters.type}
                                onChange={(e) => applyFilter({ type: e.target.value })}
                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                            >
                                <option value="">All Contract Types</option>
                                <option value="fixed">Fixed Price</option>
                                <option value="hourly">Hourly</option>
                            </select>
                        </div>

                        <div className="md:col-span-2">
                            <select
                                aria-label="Experience level"
                                value={filters.level}
                                onChange={(e) => applyFilter({ level: e.target.value })}
                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                            >
                                <option value="">Any Level</option>
                                <option value="entry">Entry Level</option>
                                <option value="intermediate">Intermediate</option>
                                <option value="expert">Expert</option>
                            </select>
                        </div>

                        <div className="md:col-span-2">
                            <select
                                aria-label="Sort jobs"
                                value={filters.sort}
                                onChange={(e) => applyFilter({ sort: e.target.value })}
                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                            >
                                <option value="newest">Newest First</option>
                                <option value="budget_desc">Highest Budget</option>
                                <option value="budget_asc">Lowest Budget</option>
                                <option value="fewest_proposals">Fewest Proposals</option>
                            </select>
                        </div>

                        <Button type="submit" variant="secondary" className="md:col-span-1">
                            Filter
                        </Button>
                    </form>

                    {/* Category & Skill Chips */}
                    <div className="mt-4 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            onClick={() => applyFilter({ category: '' })}
                            className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                filters.category === ''
                                    ? 'bg-foreground text-background border-foreground'
                                    : 'bg-background text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            All Categories
                        </button>
                        {categories.map((cat) => (
                            <button
                                key={cat.id}
                                type="button"
                                onClick={() => applyFilter({ category: filters.category === cat.slug ? '' : cat.slug })}
                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                    filters.category === cat.slug
                                        ? 'bg-brand-600 border-brand-600 text-white'
                                        : 'bg-background text-muted-foreground hover:text-foreground'
                                }`}
                            >
                                {cat.name}
                            </button>
                        ))}
                        {hasActiveFilters && (
                            <button
                                type="button"
                                onClick={() => {
                                    setSearchText('');
                                    router.get(route('jobs.index'));
                                }}
                                className="text-brand-600 dark:text-brand-400 ml-2 text-xs font-semibold hover:underline"
                            >
                                Clear all
                            </button>
                        )}
                    </div>
                </div>
            </section>

            <section className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <div className="grid gap-8 lg:grid-cols-12">
                    {/* Sidebar Skill Filters */}
                    <aside className="space-y-6 lg:col-span-3">
                        <Card>
                            <CardContent className="space-y-3 p-5">
                                <p className="text-sm font-semibold">Filter by Skill</p>
                                <div className="flex flex-wrap gap-1.5">
                                    {popularSkills.map((skill) => {
                                        const active = filters.skill === skill.slug;
                                        return (
                                            <button
                                                key={skill.id}
                                                type="button"
                                                onClick={() => applyFilter({ skill: active ? '' : skill.slug })}
                                                className={`rounded-md border px-2.5 py-1 text-xs font-medium transition-colors ${
                                                    active
                                                        ? 'bg-brand-600 border-brand-600 text-white'
                                                        : 'bg-muted/50 text-muted-foreground hover:text-foreground border-transparent'
                                                }`}
                                            >
                                                {skill.name}
                                            </button>
                                        );
                                    })}
                                </div>
                            </CardContent>
                        </Card>

                        <Card className="border-emerald-500/25 bg-emerald-500/5">
                            <CardContent className="space-y-2 p-5 text-sm">
                                <div className="flex items-center gap-2 font-semibold text-emerald-700 dark:text-emerald-300">
                                    <ShieldCheck className="size-4" />
                                    Escrow Protected Bidding
                                </div>
                                <p className="text-muted-foreground text-xs leading-relaxed">
                                    If a client closes an open job before hiring anyone, spent Connects are automatically refunded to applicants.
                                </p>
                            </CardContent>
                        </Card>
                    </aside>

                    {/* Job List */}
                    <div className="space-y-4 lg:col-span-9">
                        {jobs.length > 0 ? (
                            jobs.map((job) => (
                                <Card key={job.id} className="border-border/75 hover:border-brand-500/40 transition-colors">
                                    <CardContent className="p-6">
                                        <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                                            <div className="space-y-2">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Badge variant="secondary">{job.contract_type_label}</Badge>
                                                    <WorkflowStatusBadge status={job.status} label={job.status_label} />
                                                    <span className="text-muted-foreground text-xs">{job.category.name}</span>
                                                </div>

                                                <Link href={route('jobs.show', job.slug)} className="block">
                                                    <h2 className="font-display hover:text-brand-600 dark:hover:text-brand-400 text-lg font-bold transition-colors">
                                                        {job.title}
                                                    </h2>
                                                </Link>
                                            </div>

                                            <div className="shrink-0 text-left sm:text-right">
                                                <p className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                                    {formatJobBudget(job)}
                                                </p>
                                                <p className="text-muted-foreground text-xs">{job.connects_cost} Connects required</p>
                                            </div>
                                        </div>

                                        <p className="text-muted-foreground mt-3 text-sm leading-relaxed">{job.excerpt}</p>

                                        <div className="mt-4 flex flex-wrap gap-1.5">
                                            {job.skills.map((skill) => (
                                                <Badge key={skill.id} variant="outline" className="font-normal">
                                                    {skill.name}
                                                </Badge>
                                            ))}
                                        </div>

                                        <div className="border-border/60 mt-5 flex flex-wrap items-center justify-between gap-3 border-t pt-4 text-xs">
                                            <div className="text-muted-foreground flex flex-wrap items-center gap-4">
                                                <span className="inline-flex items-center gap-1">
                                                    <Clock className="size-3.5" />
                                                    {job.duration_label} · {job.experience_label}
                                                </span>
                                                <span className="inline-flex items-center gap-1">
                                                    <Users className="size-3.5" />
                                                    {job.proposals_count} proposals
                                                </span>
                                                <span className="inline-flex items-center gap-1">
                                                    <Globe2 className="size-3.5" />
                                                    {job.buyer.name}
                                                    {job.buyer.country_code ? ` (${job.buyer.country_code})` : ''}
                                                </span>
                                            </div>

                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={route('jobs.show', job.slug)}>
                                                    View Brief &amp; Apply
                                                    <ArrowRight className="size-3.5" />
                                                </Link>
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            ))
                        ) : (
                            <Card className="border-dashed p-12 text-center">
                                <Compass className="text-muted-foreground/60 mx-auto mb-3 size-10" />
                                <p className="font-semibold">No matching jobs found</p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Try broadening your search terms or clearing skill/category filters.
                                </p>
                            </Card>
                        )}

                        <PaginationBar pagination={pagination} />
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
