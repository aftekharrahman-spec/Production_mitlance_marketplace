import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type ContestRulesConfig } from '@/types/contest';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Coins, ShieldCheck, Trophy } from 'lucide-react';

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

interface Props {
    categories: CategoryOption[];
    skills: SkillOption[];
    rules: ContestRulesConfig;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Contests', href: '/contests/mine' },
    { title: 'Launch Contest', href: '/contests/create' },
];

export default function BuyerContestCreate({ categories, skills, rules }: Props) {
    const minPrize = Math.max(5, Math.ceil(rules.min_prize_cents / 100));
    const maxPrize = Math.floor(rules.max_prize_cents / 100);

    const form = useForm({
        title: '',
        category_id: categories[0] ? String(categories[0].id) : '',
        subcategory_id: '',
        description: '',
        deliverables_summary: '',
        prize_dollars: String(Math.max(250, minPrize)),
        min_bidcoins: String(rules.default_min_bidcoins),
        duration_days: String(rules.default_duration_days),
        is_guaranteed: true as boolean,
        skill_ids: [] as number[],
    });

    const selectedCategory = categories.find((c) => String(c.id) === form.data.category_id);

    const toggleSkill = (id: number) => {
        if (form.data.skill_ids.includes(id)) {
            form.setData(
                'skill_ids',
                form.data.skill_ids.filter((s) => s !== id),
            );
        } else if (form.data.skill_ids.length < 8) {
            form.setData('skill_ids', [...form.data.skill_ids, id]);
        }
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(route('contests.store'));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Launch a Project Contest" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-6">
                <div className="flex items-center justify-between">
                    <div>
                        <Button asChild variant="ghost" size="sm" className="mb-2 -ml-2">
                            <Link href={route('contests.mine')}>
                                <ArrowLeft className="size-4" />
                                Back to My Contests
                            </Link>
                        </Button>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Launch a Project Contest</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Define your prize pool, minimum Bidcoin threshold, and project brief so top sellers compete to win.
                        </p>
                    </div>
                </div>

                <form onSubmit={submit} className="space-y-6">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">1. Contest Brief &amp; Category</CardTitle>
                            <CardDescription>Give sellers crystal-clear requirements so you get high-precision entries.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="space-y-1.5">
                                <Label htmlFor="title">Contest Title</Label>
                                <Input
                                    id="title"
                                    placeholder="e.g. Modern SaaS Dashboard UI & Component Architecture Contest"
                                    value={form.data.title}
                                    onChange={(e) => form.setData('title', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.title} />
                            </div>

                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1.5">
                                    <Label htmlFor="category_id">Category</Label>
                                    <select
                                        id="category_id"
                                        className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        value={form.data.category_id}
                                        onChange={(e) => {
                                            form.setData('category_id', e.target.value);
                                            form.setData('subcategory_id', '');
                                        }}
                                        required
                                    >
                                        {categories.map((cat) => (
                                            <option key={cat.id} value={cat.id}>
                                                {cat.name}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={form.errors.category_id} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="subcategory_id">Subcategory (Optional)</Label>
                                    <select
                                        id="subcategory_id"
                                        className="border-input bg-background h-9 w-full rounded-md border px-3 text-sm"
                                        value={form.data.subcategory_id}
                                        onChange={(e) => form.setData('subcategory_id', e.target.value)}
                                    >
                                        <option value="">Any Subcategory</option>
                                        {(selectedCategory?.subcategories ?? []).map((sub) => (
                                            <option key={sub.id} value={sub.id}>
                                                {sub.name}
                                            </option>
                                        ))}
                                    </select>
                                </div>
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="description">Detailed Project Brief</Label>
                                <Textarea
                                    id="description"
                                    rows={6}
                                    placeholder="Describe your product goals, target audience, tech stack or visual style, and evaluation criteria..."
                                    value={form.data.description}
                                    onChange={(e) => form.setData('description', e.target.value)}
                                    required
                                />
                                <InputError message={form.errors.description} />
                            </div>

                            <div className="space-y-1.5">
                                <Label htmlFor="deliverables_summary">Expected Deliverables (Optional)</Label>
                                <Textarea
                                    id="deliverables_summary"
                                    rows={3}
                                    placeholder="e.g. Source Figma/SVG files, responsive React components, deployment documentation..."
                                    value={form.data.deliverables_summary}
                                    onChange={(e) => form.setData('deliverables_summary', e.target.value)}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label>Required Skills (Select 1–8)</Label>
                                <div className="flex max-h-40 flex-wrap gap-2 overflow-y-auto rounded-lg border p-3">
                                    {skills.map((skill) => {
                                        const active = form.data.skill_ids.includes(skill.id);
                                        return (
                                            <button
                                                key={skill.id}
                                                type="button"
                                                onClick={() => toggleSkill(skill.id)}
                                                className={`rounded-full border px-3 py-1 text-xs font-medium transition-colors ${
                                                    active
                                                        ? 'border-brand-600 bg-brand-600 text-white'
                                                        : 'border-border bg-background hover:bg-muted'
                                                }`}
                                            >
                                                {skill.name}
                                            </button>
                                        );
                                    })}
                                </div>
                                <InputError message={form.errors.skill_ids} />
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-lg">2. Prize Pool, Bidcoin Floor &amp; Timeline</CardTitle>
                            <CardDescription>
                                Setting a higher prize and Guaranteed badge attracts higher Bidcoin stakes and Top-Rated sellers.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="space-y-1.5">
                                    <Label htmlFor="prize_dollars">Prize Pool (USD)</Label>
                                    <Input
                                        id="prize_dollars"
                                        type="number"
                                        min={minPrize}
                                        max={maxPrize}
                                        value={form.data.prize_dollars}
                                        onChange={(e) => form.setData('prize_dollars', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.prize_dollars} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="min_bidcoins" className="inline-flex items-center gap-1">
                                        <Coins className="size-3.5 text-amber-500" />
                                        Minimum Bidcoins
                                    </Label>
                                    <Input
                                        id="min_bidcoins"
                                        type="number"
                                        min={1}
                                        max={500}
                                        value={form.data.min_bidcoins}
                                        onChange={(e) => form.setData('min_bidcoins', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.min_bidcoins} />
                                </div>

                                <div className="space-y-1.5">
                                    <Label htmlFor="duration_days">Contest Duration (Days)</Label>
                                    <Input
                                        id="duration_days"
                                        type="number"
                                        min={1}
                                        max={rules.max_duration_days}
                                        value={form.data.duration_days}
                                        onChange={(e) => form.setData('duration_days', e.target.value)}
                                        required
                                    />
                                    <InputError message={form.errors.duration_days} />
                                </div>
                            </div>

                            <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-emerald-500/30 bg-emerald-500/5 p-4">
                                <Checkbox
                                    checked={form.data.is_guaranteed}
                                    onCheckedChange={(checked) => form.setData('is_guaranteed', Boolean(checked))}
                                />
                                <div className="space-y-0.5 text-sm">
                                    <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-400">
                                        <ShieldCheck className="size-4" />
                                        Mark as Guaranteed Escrow Prize
                                    </span>
                                    <p className="text-muted-foreground text-xs">
                                        Signals strong commitment to award a winner — guaranteed contests attract significantly more Bidcoin bids.
                                    </p>
                                </div>
                            </label>
                        </CardContent>
                    </Card>

                    <div className="flex items-center justify-end gap-3">
                        <Button asChild variant="outline">
                            <Link href={route('contests.mine')}>Cancel</Link>
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Trophy className="size-4" />
                            Launch Project Contest
                        </Button>
                    </div>
                </form>
            </div>
        </AppLayout>
    );
}
