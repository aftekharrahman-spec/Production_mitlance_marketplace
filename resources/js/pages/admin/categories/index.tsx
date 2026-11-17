import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { FolderTree, Plus, Sparkles, Tag, Trash2 } from 'lucide-react';

interface CategoryRow {
    id: number;
    parent_id: number | null;
    parent_name: string | null;
    level: number;
    name: string;
    slug: string;
    description: string | null;
    service_type_required: boolean;
    is_active: boolean;
    sort_order: number;
}

interface SkillRow {
    id: number;
    category_id: number | null;
    category_name: string;
    name: string;
    slug: string;
    is_active: boolean;
}

interface TagRow {
    slug: string;
    tag: string;
    uses_count: number;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Categories & Skills', href: '/admin/categories' },
];

export default function AdminCategoriesIndex({
    categories,
    skills,
    topTags,
}: {
    categories: CategoryRow[];
    skills: SkillRow[];
    topTags: TagRow[];
}) {
    const catForm = useForm<{
        name: string;
        level: number;
        parent_id: string;
        description: string;
        sort_order: number;
    }>({
        name: '',
        level: 1,
        parent_id: '',
        description: '',
        sort_order: 10,
    });

    const skillForm = useForm<{ name: string; category_id: string }>({
        name: '',
        category_id: '',
    });

    const rootCategories = categories.filter((c) => c.level === 1);
    const parentCandidates = categories.filter((c) => c.level === Number(catForm.data.level) - 1);

    const submitCategory = (e: React.FormEvent) => {
        e.preventDefault();
        catForm.transform((d) => ({
            ...d,
            level: Number(d.level),
            parent_id: d.parent_id ? Number(d.parent_id) : null,
        }));
        catForm.post(route('admin.categories.store'), {
            onSuccess: () => catForm.reset('name', 'description', 'parent_id'),
        });
    };

    const submitSkill = (e: React.FormEvent) => {
        e.preventDefault();
        skillForm.transform((d) => ({
            ...d,
            category_id: d.category_id ? Number(d.category_id) : null,
        }));
        skillForm.post(route('admin.skills.store'), {
            onSuccess: () => skillForm.reset('name'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Taxonomy, Skills & Tags · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Taxonomy, Skills &amp; Tag Moderation</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Manage the 3-level Category hierarchy, normalized Skills directory, and marketplace Search Tags.
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-5">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <FolderTree className="text-brand-500 size-4" /> Create Category / Service Type
                            </CardTitle>
                            <CardDescription>Level 1 (Root), Level 2 (Subcategory), Level 3 (Service Type).</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={submitCategory} className="space-y-3 text-sm">
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="space-y-1">
                                        <Label className="text-xs">Hierarchy Level</Label>
                                        <select
                                            value={catForm.data.level}
                                            onChange={(e) => catForm.setData({ ...catForm.data, level: Number(e.target.value), parent_id: '' })}
                                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                        >
                                            <option value={1}>Level 1 — Root Category</option>
                                            <option value={2}>Level 2 — Subcategory</option>
                                            <option value={3}>Level 3 — Service Type</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Sort Order</Label>
                                        <Input
                                            type="number"
                                            value={catForm.data.sort_order}
                                            onChange={(e) => catForm.setData('sort_order', Number(e.target.value))}
                                        />
                                    </div>
                                </div>

                                {Number(catForm.data.level) > 1 && (
                                    <div className="space-y-1">
                                        <Label className="text-xs">Parent Category (Level {Number(catForm.data.level) - 1})</Label>
                                        <select
                                            required
                                            value={catForm.data.parent_id}
                                            onChange={(e) => catForm.setData('parent_id', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                        >
                                            <option value="">Select Parent...</option>
                                            {parentCandidates.map((p) => (
                                                <option key={p.id} value={p.id}>
                                                    {p.name}
                                                </option>
                                            ))}
                                        </select>
                                    </div>
                                )}

                                <div className="space-y-1">
                                    <Label className="text-xs">Name</Label>
                                    <Input required value={catForm.data.name} onChange={(e) => catForm.setData('name', e.target.value)} />
                                </div>

                                <div className="space-y-1">
                                    <Label className="text-xs">Description (optional)</Label>
                                    <Input value={catForm.data.description} onChange={(e) => catForm.setData('description', e.target.value)} />
                                </div>

                                <Button type="submit" disabled={catForm.processing} className="bg-brand-600 w-full text-white">
                                    <Plus className="size-4" /> Add Category
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <Card className="lg:col-span-7">
                        <CardHeader>
                            <CardTitle className="text-base">Category Tree ({categories.length})</CardTitle>
                        </CardHeader>
                        <CardContent className="max-h-96 divide-y overflow-y-auto text-xs">
                            {categories.map((c) => (
                                <div key={c.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                    <div className="min-w-0">
                                        <div className="flex items-center gap-2">
                                            <Badge variant="outline" className="text-[10px]">
                                                L{c.level}
                                            </Badge>
                                            <span className="font-semibold">{c.name}</span>
                                            {c.parent_name && <span className="text-muted-foreground">under {c.parent_name}</span>}
                                            <Badge variant={c.is_active ? 'secondary' : 'destructive'} className="text-[10px]">
                                                {c.is_active ? 'Active' : 'Disabled'}
                                            </Badge>
                                        </div>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            onClick={() => router.patch(route('admin.categories.update', c.id), { is_active: !c.is_active })}
                                        >
                                            {c.is_active ? 'Disable' : 'Enable'}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => router.delete(route('admin.categories.destroy', c.id))}
                                            aria-label="Delete category"
                                        >
                                            <Trash2 className="size-3.5 text-rose-500" />
                                        </Button>
                                    </div>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Sparkles className="size-4 text-emerald-500" /> Marketplace Skills ({skills.length})
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-4 text-xs">
                            <form onSubmit={submitSkill} className="flex flex-wrap gap-2">
                                <Input
                                    required
                                    className="h-9 flex-1"
                                    placeholder="New skill (e.g. Next.js, Kubernetes)"
                                    value={skillForm.data.name}
                                    onChange={(e) => skillForm.setData('name', e.target.value)}
                                />
                                <select
                                    value={skillForm.data.category_id}
                                    onChange={(e) => skillForm.setData('category_id', e.target.value)}
                                    className="border-input bg-background h-9 rounded-md border px-2"
                                >
                                    <option value="">Global</option>
                                    {rootCategories.map((rc) => (
                                        <option key={rc.id} value={rc.id}>
                                            {rc.name}
                                        </option>
                                    ))}
                                </select>
                                <Button type="submit" size="sm" disabled={skillForm.processing}>
                                    Add
                                </Button>
                            </form>

                            <div className="flex max-h-60 flex-wrap gap-2 overflow-y-auto pt-1">
                                {skills.map((s) => (
                                    <button
                                        key={s.id}
                                        type="button"
                                        onClick={() => router.patch(route('admin.skills.update', s.id), { is_active: !s.is_active })}
                                        className={`rounded-full border px-3 py-1 transition-colors ${
                                            s.is_active ? 'border-border bg-secondary/50' : 'border-rose-500/30 bg-rose-500/10 line-through'
                                        }`}
                                    >
                                        {s.name} ({s.category_name})
                                    </button>
                                ))}
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Tag className="size-4 text-amber-500" /> Top Search Tags ({topTags.length})
                            </CardTitle>
                            <CardDescription>Click remove to prune spam or prohibited tags across active gigs.</CardDescription>
                        </CardHeader>
                        <CardContent className="divide-y text-xs">
                            {topTags.length === 0 ? (
                                <p className="text-muted-foreground">No gig tags indexed yet.</p>
                            ) : (
                                topTags.map((t) => (
                                    <div key={t.slug} className="flex items-center justify-between py-2">
                                        <span>
                                            <strong>#{t.tag}</strong> · {t.uses_count} gigs
                                        </span>
                                        <Button size="sm" variant="ghost" onClick={() => router.delete(route('admin.tags.destroy', t.slug))}>
                                            Prune
                                        </Button>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}
