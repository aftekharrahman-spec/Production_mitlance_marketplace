import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { type KbCategoryItem } from '@/types/support';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BookOpen, ExternalLink, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface KbArticleRow {
    id: number;
    kb_category_id: number;
    category_name: string;
    title: string;
    slug: string;
    excerpt: string;
    body_html: string;
    status: string;
    status_label: string;
    is_featured: boolean;
    views_count: number;
    helpful_yes: number;
    helpful_no: number;
    published_at: string | null;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Support Desk', href: '/support' },
    { title: 'Knowledge Base', href: '/support/kb' },
];

export default function SupportKbManager({ categories, articles }: { categories: KbCategoryItem[]; articles: KbArticleRow[] }) {
    const [showNewCat, setShowNewCat] = useState(false);

    const catForm = useForm({
        name: '',
        description: '',
        audience: 'all',
        sort_order: 10,
    });

    const articleForm = useForm<{
        kb_category_id: string;
        title: string;
        excerpt: string;
        body_html: string;
        status: string;
        is_featured: boolean;
    }>({
        kb_category_id: categories[0]?.id ? String(categories[0].id) : '',
        title: '',
        excerpt: '',
        body_html: '<p>Write helpful step-by-step instructions here...</p>',
        status: 'published',
        is_featured: false,
    });

    const createCategory = (e: React.FormEvent) => {
        e.preventDefault();
        catForm.post(route('support.kb.categories.store'), {
            onSuccess: () => {
                catForm.reset();
                setShowNewCat(false);
            },
        });
    };

    const createArticle = (e: React.FormEvent) => {
        e.preventDefault();
        articleForm.transform((d) => ({
            ...d,
            kb_category_id: Number(d.kb_category_id),
        }));
        articleForm.post(route('support.kb.articles.store'), {
            onSuccess: () => articleForm.reset('title', 'excerpt', 'body_html'),
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title="Knowledge Base Manager · Support" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Knowledge Base Manager</h1>
                        <p className="text-muted-foreground mt-1 text-sm">Publish sanitized Help Center articles and organize buyer/seller topics.</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('help.index')}>
                                <ExternalLink className="size-3.5" /> View Public Help Center
                            </Link>
                        </Button>
                        <Button size="sm" variant="outline" onClick={() => setShowNewCat((v) => !v)}>
                            <Plus className="size-3.5" /> {showNewCat ? 'Hide Category Form' : 'New Category'}
                        </Button>
                    </div>
                </div>

                {showNewCat && (
                    <Card className="border-brand-500/30">
                        <CardHeader>
                            <CardTitle className="text-base">Create Help Category</CardTitle>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={createCategory} className="grid gap-4 md:grid-cols-4">
                                <div className="space-y-1">
                                    <Label className="text-xs">Name</Label>
                                    <Input required value={catForm.data.name} onChange={(e) => catForm.setData('name', e.target.value)} />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Audience</Label>
                                    <select
                                        value={catForm.data.audience}
                                        onChange={(e) => catForm.setData('audience', e.target.value)}
                                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                    >
                                        <option value="all">All Users</option>
                                        <option value="buyer">Buyers</option>
                                        <option value="seller">Sellers</option>
                                    </select>
                                </div>
                                <div className="space-y-1 md:col-span-2">
                                    <Label className="text-xs">Description</Label>
                                    <Input value={catForm.data.description} onChange={(e) => catForm.setData('description', e.target.value)} />
                                </div>
                                <div className="md:col-span-4">
                                    <Button type="submit" size="sm" disabled={catForm.processing} className="bg-brand-600 text-white">
                                        Create Category
                                    </Button>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-5">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <BookOpen className="text-brand-500 size-4" /> Publish Help Article
                            </CardTitle>
                            <CardDescription>HTML body is purified automatically via HtmlSanitizer.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={createArticle} className="space-y-3 text-sm">
                                <div className="space-y-1">
                                    <Label className="text-xs">Category</Label>
                                    <select
                                        required
                                        value={articleForm.data.kb_category_id}
                                        onChange={(e) => articleForm.setData('kb_category_id', e.target.value)}
                                        className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                    >
                                        {categories.map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.name} ({c.audience})
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Title</Label>
                                    <Input required value={articleForm.data.title} onChange={(e) => articleForm.setData('title', e.target.value)} />
                                    {articleForm.errors.title && <p className="text-xs text-rose-500">{articleForm.errors.title}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Excerpt</Label>
                                    <Textarea
                                        rows={2}
                                        required
                                        value={articleForm.data.excerpt}
                                        onChange={(e) => articleForm.setData('excerpt', e.target.value)}
                                    />
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Article Content (Safe HTML: h3, p, ul, li, strong, em)</Label>
                                    <Textarea
                                        rows={6}
                                        required
                                        value={articleForm.data.body_html}
                                        onChange={(e) => articleForm.setData('body_html', e.target.value)}
                                    />
                                </div>
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <select
                                        value={articleForm.data.status}
                                        onChange={(e) => articleForm.setData('status', e.target.value)}
                                        className="border-input bg-background h-9 rounded-md border px-2 text-xs"
                                    >
                                        <option value="published">Published</option>
                                        <option value="draft">Draft</option>
                                    </select>
                                    <label className="flex items-center gap-2 text-xs">
                                        <Checkbox
                                            checked={articleForm.data.is_featured}
                                            onCheckedChange={(checked) => articleForm.setData('is_featured', Boolean(checked))}
                                        />
                                        Featured Guide
                                    </label>
                                </div>
                                <Button type="submit" disabled={articleForm.processing} className="bg-brand-600 w-full text-white">
                                    Save Article
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-3 lg:col-span-7">
                        {articles.map((art) => (
                            <Card key={art.id}>
                                <CardContent className="flex flex-wrap items-start justify-between gap-3 p-4">
                                    <div className="min-w-0 flex-1 space-y-1">
                                        <div className="flex flex-wrap items-center gap-2 text-xs">
                                            <Badge variant="outline">{art.category_name}</Badge>
                                            <Badge variant={art.status === 'published' ? 'default' : 'secondary'}>{art.status_label}</Badge>
                                            {art.is_featured && <Badge variant="secondary">Featured</Badge>}
                                        </div>
                                        <p className="font-bold">{art.title}</p>
                                        <p className="text-muted-foreground text-xs">{art.excerpt}</p>
                                        <p className="text-muted-foreground text-[11px]">
                                            {art.views_count} views · 👍 {art.helpful_yes} · 👎 {art.helpful_no}
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-1.5">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.patch(route('support.kb.articles.update', art.id), {
                                                    status: art.status === 'published' ? 'draft' : 'published',
                                                })
                                            }
                                        >
                                            {art.status === 'published' ? 'Unpublish' : 'Publish'}
                                        </Button>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => router.delete(route('support.kb.articles.destroy', art.id))}
                                            aria-label="Delete article"
                                        >
                                            <Trash2 className="size-4 text-rose-500" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
