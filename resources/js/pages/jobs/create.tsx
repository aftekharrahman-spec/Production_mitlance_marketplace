import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Briefcase, Lock, Sparkles } from 'lucide-react';

interface CategoryOption {
    id: number;
    name: string;
    subcategories: { id: number; name: string }[];
}

interface SkillOption {
    id: number;
    name: string;
    slug: string;
    category_id: number | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Jobs', href: '/jobs/mine' },
    { title: 'Post a Job', href: '/jobs/create' },
];

export default function JobCreate({ categories, skills }: { categories: CategoryOption[]; skills: SkillOption[] }) {
    const form = useForm<{
        title: string;
        category_id: string;
        subcategory_id: string;
        description: string;
        contract_type: 'fixed' | 'hourly';
        budget_min_dollars: string;
        budget_max_dollars: string;
        estimated_duration: 'less_than_week' | '1_to_4_weeks' | '1_to_3_months' | '3_plus_months';
        experience_level: 'entry' | 'intermediate' | 'expert';
        visibility: 'public' | 'invite_only';
        skill_ids: number[];
        attachments: File[];
    }>({
        title: '',
        category_id: categories[0] ? String(categories[0].id) : '',
        subcategory_id: '',
        description: '',
        contract_type: 'fixed',
        budget_min_dollars: '500',
        budget_max_dollars: '1200',
        estimated_duration: '1_to_4_weeks',
        experience_level: 'intermediate',
        visibility: 'public',
        skill_ids: [],
        attachments: [],
    });

    const activeCategory = categories.find((c) => String(c.id) === form.data.category_id);

    const estimatedConnectsCost = (() => {
        const maxDollars = Number(form.data.budget_max_dollars) || 0;
        if (form.data.contract_type === 'hourly') {
            if (maxDollars <= 25) return 2;
            if (maxDollars <= 60) return 4;
            return 6;
        }
        if (maxDollars <= 100) return 2;
        if (maxDollars <= 500) return 4;
        return 6;
    })();

    const toggleSkill = (skillId: number) => {
        const exists = form.data.skill_ids.includes(skillId);
        if (exists) {
            form.setData(
                'skill_ids',
                form.data.skill_ids.filter((id) => id !== skillId),
            );
            return;
        }
        if (form.data.skill_ids.length >= 8) {
            return;
        }
        form.setData('skill_ids', [...form.data.skill_ids, skillId]);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('jobs.store'), { forceFormData: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Post a Project Job Brief" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Post a Project Brief</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Receive vetted proposals with proposed milestones or hourly quotes from Mitlance freelancers.
                        </p>
                    </div>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={route('jobs.mine')}>
                            <ArrowLeft className="size-4" />
                            Back to My Jobs
                        </Link>
                    </Button>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-lg">
                                <Briefcase className="text-brand-500 size-5" />
                                Project Overview
                            </CardTitle>
                            <CardDescription>Clear scopes attract higher-signal proposals faster.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="title">Job Title</Label>
                                <Input
                                    id="title"
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    placeholder="e.g., Senior Laravel & React Engineer for Multi-Tenant SaaS Billing"
                                />
                                {form.errors.title && <p className="text-xs text-rose-500">{form.errors.title}</p>}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="category_id">Category</Label>
                                    <select
                                        id="category_id"
                                        value={form.data.category_id}
                                        onChange={(e) => {
                                            form.setData('category_id', e.target.value);
                                            form.setData('subcategory_id', '');
                                        }}
                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    >
                                        {categories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>
                                                {cat.name}
                                            </option>
                                        ))}
                                    </select>
                                    {form.errors.category_id && <p className="text-xs text-rose-500">{form.errors.category_id}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="subcategory_id">Subcategory (optional)</Label>
                                    <select
                                        id="subcategory_id"
                                        value={form.data.subcategory_id}
                                        onChange={(e) => form.setData('subcategory_id', e.target.value)}
                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    >
                                        <option value="">General</option>
                                        {(activeCategory?.subcategories ?? []).map((sub) => (
                                            <option key={sub.id} value={sub.id}>
                                                {sub.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="description">Detailed Description &amp; Deliverables</Label>
                                <Textarea
                                    id="description"
                                    rows={6}
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    placeholder="Outline goals, expected architecture or deliverables, timeline, and acceptance criteria..."
                                />
                                {form.errors.description && <p className="text-xs text-rose-500">{form.errors.description}</p>}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <div className="flex items-center justify-between gap-2">
                                <div>
                                    <CardTitle className="text-lg">Contract Structure &amp; Budget</CardTitle>
                                    <CardDescription>Choose upfront fixed milestones or weekly hourly billing.</CardDescription>
                                </div>
                                <Badge variant="outline" className="gap-1">
                                    <Sparkles className="text-brand-500 size-3.5" />
                                    {estimatedConnectsCost} Connects to Apply
                                </Badge>
                            </div>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-3 sm:grid-cols-2">
                                {(['fixed', 'hourly'] as const).map((mode) => (
                                    <button
                                        key={mode}
                                        type="button"
                                        onClick={() => form.setData('contract_type', mode)}
                                        className={`rounded-xl border p-4 text-left transition-colors ${
                                            form.data.contract_type === mode
                                                ? 'border-brand-500 bg-brand-500/8'
                                                : 'border-border hover:border-foreground/30'
                                        }`}
                                    >
                                        <p className="font-semibold">{mode === 'fixed' ? 'Fixed-Price Milestones' : 'Hourly Weekly Contract'}</p>
                                        <p className="text-muted-foreground mt-1 text-xs">
                                            {mode === 'fixed'
                                                ? 'Fund escrow per milestone and release funds on deliverable approval.'
                                                : 'Track weekly hours under a weekly limit and approve weekly payouts.'}
                                        </p>
                                    </button>
                                ))}
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="budget_min_dollars">
                                        {form.data.contract_type === 'hourly' ? 'Min Hourly Rate ($/hr)' : 'Min Budget ($)'}
                                    </Label>
                                    <Input
                                        id="budget_min_dollars"
                                        type="number"
                                        min={5}
                                        max={200000}
                                        value={form.data.budget_min_dollars}
                                        onChange={(e) => form.setData('budget_min_dollars', e.target.value)}
                                    />
                                    {form.errors.budget_min_dollars && <p className="text-xs text-rose-500">{form.errors.budget_min_dollars}</p>}
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="budget_max_dollars">
                                        {form.data.contract_type === 'hourly' ? 'Max Hourly Rate ($/hr)' : 'Max Budget ($)'}
                                    </Label>
                                    <Input
                                        id="budget_max_dollars"
                                        type="number"
                                        min={5}
                                        max={200000}
                                        value={form.data.budget_max_dollars}
                                        onChange={(e) => form.setData('budget_max_dollars', e.target.value)}
                                    />
                                    {form.errors.budget_max_dollars && <p className="text-xs text-rose-500">{form.errors.budget_max_dollars}</p>}
                                </div>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="estimated_duration">Estimated Duration</Label>
                                    <select
                                        id="estimated_duration"
                                        value={form.data.estimated_duration}
                                        onChange={(e) => form.setData('estimated_duration', e.target.value as typeof form.data.estimated_duration)}
                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    >
                                        <option value="less_than_week">Less than 1 week</option>
                                        <option value="1_to_4_weeks">1 to 4 weeks</option>
                                        <option value="1_to_3_months">1 to 3 months</option>
                                        <option value="3_plus_months">3+ months</option>
                                    </select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="experience_level">Experience Level</Label>
                                    <select
                                        id="experience_level"
                                        value={form.data.experience_level}
                                        onChange={(e) => form.setData('experience_level', e.target.value as typeof form.data.experience_level)}
                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    >
                                        <option value="entry">Entry Level</option>
                                        <option value="intermediate">Intermediate</option>
                                        <option value="expert">Expert</option>
                                    </select>
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="visibility">Visibility</Label>
                                    <select
                                        id="visibility"
                                        value={form.data.visibility}
                                        onChange={(e) => form.setData('visibility', e.target.value as typeof form.data.visibility)}
                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                    >
                                        <option value="public">Public Job Board</option>
                                        <option value="invite_only">Invite-Only (Private)</option>
                                    </select>
                                </div>
                            </div>

                            {form.data.visibility === 'invite_only' && (
                                <div className="flex items-center gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-300">
                                    <Lock className="size-4 shrink-0" />
                                    Only freelancers you invite by @username will be able to view this brief or submit proposals.
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">Required Skills &amp; Brief Files</CardTitle>
                            <CardDescription>Select 1 to 8 skills and attach optional reference briefs.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="flex flex-wrap gap-2">
                                {skills.map((skill) => {
                                    const selected = form.data.skill_ids.includes(skill.id);
                                    return (
                                        <button
                                            key={skill.id}
                                            type="button"
                                            onClick={() => toggleSkill(skill.id)}
                                            className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                selected
                                                    ? 'bg-brand-600 border-brand-600 text-white'
                                                    : 'bg-muted/40 text-muted-foreground hover:text-foreground'
                                            }`}
                                        >
                                            {skill.name}
                                        </button>
                                    );
                                })}
                            </div>
                            {form.errors.skill_ids && <p className="text-xs text-rose-500">{form.errors.skill_ids}</p>}

                            <div className="space-y-1.5">
                                <Label htmlFor="attachments">Attachments (up to 5 files)</Label>
                                <Input
                                    id="attachments"
                                    type="file"
                                    multiple
                                    onChange={(e) => form.setData('attachments', Array.from(e.target.files ?? []))}
                                />
                            </div>
                        </CardContent>
                    </Card>

                    <div className="flex justify-end gap-3">
                        <Button type="button" variant="outline" asChild>
                            <Link href={route('jobs.mine')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                            {form.processing ? 'Publishing Job...' : 'Publish Job Brief'}
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
