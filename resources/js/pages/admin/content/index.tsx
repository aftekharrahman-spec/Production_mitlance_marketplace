import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { BookOpen, ExternalLink, FileText, HelpCircle, Megaphone, Trash2 } from 'lucide-react';
import { useState } from 'react';

interface PageRow {
    id: number;
    title: string;
    slug: string;
    excerpt: string | null;
    body_html: string;
    is_published: boolean;
    show_in_footer: boolean;
}

interface PostRow {
    id: number;
    title: string;
    slug: string;
    category: string;
    excerpt: string;
    is_published: boolean;
    is_featured: boolean;
}

interface BannerRow {
    id: number;
    title: string;
    subtitle: string | null;
    cta_label: string | null;
    cta_url: string | null;
    placement: string;
    tone: string;
    is_active: boolean;
}

interface FaqRow {
    id: number;
    question: string;
    answer: string;
    audience: string;
    is_active: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'CMS Content', href: '/admin/content' },
];

export default function AdminContentIndex({
    pages,
    posts,
    banners,
    faqs,
    kbCount,
}: {
    pages: PageRow[];
    posts: PostRow[];
    banners: BannerRow[];
    faqs: FaqRow[];
    kbCount: number;
}) {
    const [tab, setTab] = useState<'pages' | 'posts' | 'banners' | 'faqs'>('pages');

    const pageForm = useForm<{
        title: string;
        slug: string;
        excerpt: string;
        body_html: string;
        is_published: boolean;
        show_in_footer: boolean;
    }>({
        title: '',
        slug: '',
        excerpt: '',
        body_html: '<h3>Overview</h3><p>Write clean policy or marketing page content here.</p>',
        is_published: true,
        show_in_footer: true,
    });

    const postForm = useForm<{
        title: string;
        category: string;
        excerpt: string;
        body_html: string;
        is_published: boolean;
        is_featured: boolean;
    }>({
        title: '',
        category: 'product',
        excerpt: '',
        body_html: '<h3>Announcement</h3><p>Share updates, marketplace insights, and best practices.</p>',
        is_published: true,
        is_featured: false,
    });

    const bannerForm = useForm({
        title: '',
        subtitle: '',
        cta_label: 'Explore Now',
        cta_url: '/gigs',
        placement: 'marketplace_top',
        tone: 'brand',
    });

    const faqForm = useForm({
        question: '',
        answer: '',
        audience: 'all',
    });

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Content & CMS · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Content Management System (CMS)</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Manage legal/static Pages, Blog posts, promotional Banners, and Help FAQs.
                        </p>
                    </div>
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('support.kb.index')}>
                            <BookOpen className="size-3.5" /> Knowledge Base ({kbCount} articles)
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-2">
                    {[
                        { key: 'pages', label: `Pages (${pages.length})`, icon: FileText },
                        { key: 'posts', label: `Blog Posts (${posts.length})`, icon: BookOpen },
                        { key: 'banners', label: `Banners (${banners.length})`, icon: Megaphone },
                        { key: 'faqs', label: `FAQs (${faqs.length})`, icon: HelpCircle },
                    ].map((t) => {
                        const Icon = t.icon;
                        return (
                            <Button
                                key={t.key}
                                type="button"
                                size="sm"
                                variant={tab === t.key ? 'default' : 'outline'}
                                onClick={() => setTab(t.key as typeof tab)}
                            >
                                <Icon className="size-3.5" /> {t.label}
                            </Button>
                        );
                    })}
                </div>

                {tab === 'pages' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-5">
                            <CardHeader>
                                <CardTitle className="text-base">Create Static Page</CardTitle>
                                <CardDescription>Accessible at /pages/&lt;slug&gt; (HTMLPurifier protected).</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        pageForm.post(route('admin.content.pages.store'), {
                                            onSuccess: () => pageForm.reset('title', 'slug', 'excerpt'),
                                        });
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Title</Label>
                                        <Input required value={pageForm.data.title} onChange={(e) => pageForm.setData('title', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Slug (optional)</Label>
                                        <Input
                                            value={pageForm.data.slug}
                                            onChange={(e) => pageForm.setData('slug', e.target.value)}
                                            placeholder="cookie-policy"
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Excerpt</Label>
                                        <Input value={pageForm.data.excerpt} onChange={(e) => pageForm.setData('excerpt', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">HTML Body</Label>
                                        <Textarea
                                            rows={5}
                                            required
                                            value={pageForm.data.body_html}
                                            onChange={(e) => pageForm.setData('body_html', e.target.value)}
                                        />
                                    </div>
                                    <div className="flex gap-4 text-xs">
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={pageForm.data.is_published}
                                                onCheckedChange={(v) => pageForm.setData('is_published', Boolean(v))}
                                            />
                                            Published
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={pageForm.data.show_in_footer}
                                                onCheckedChange={(v) => pageForm.setData('show_in_footer', Boolean(v))}
                                            />
                                            Show in Footer
                                        </label>
                                    </div>
                                    <Button type="submit" disabled={pageForm.processing} className="bg-brand-600 w-full text-white">
                                        Create Page
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-3 lg:col-span-7">
                            {pages.map((p) => (
                                <Card key={p.id}>
                                    <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2 text-xs">
                                                <span className="text-muted-foreground font-mono">/pages/{p.slug}</span>
                                                <Badge variant={p.is_published ? 'secondary' : 'outline'}>
                                                    {p.is_published ? 'Published' : 'Draft'}
                                                </Badge>
                                            </div>
                                            <p className="font-bold">{p.title}</p>
                                            {p.excerpt && <p className="text-muted-foreground text-xs">{p.excerpt}</p>}
                                        </div>
                                        <div className="flex items-center gap-2">
                                            {p.is_published && (
                                                <Button size="sm" variant="outline" asChild>
                                                    <a href={route('pages.show', p.slug)} target="_blank" rel="noreferrer">
                                                        Open <ExternalLink className="size-3" />
                                                    </a>
                                                </Button>
                                            )}
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.patch(route('admin.content.pages.update', p.id), { is_published: !p.is_published })
                                                }
                                            >
                                                {p.is_published ? 'Unpublish' : 'Publish'}
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'posts' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-5">
                            <CardHeader>
                                <CardTitle className="text-base">Publish Blog Post</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        postForm.post(route('admin.content.posts.store'), {
                                            onSuccess: () => postForm.reset('title', 'excerpt'),
                                        });
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Title</Label>
                                        <Input required value={postForm.data.title} onChange={(e) => postForm.setData('title', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Category</Label>
                                        <select
                                            value={postForm.data.category}
                                            onChange={(e) => postForm.setData('category', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                        >
                                            <option value="product">Product</option>
                                            <option value="guides">Guides</option>
                                            <option value="safety">Safety</option>
                                            <option value="community">Community</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Excerpt</Label>
                                        <Textarea
                                            rows={2}
                                            required
                                            value={postForm.data.excerpt}
                                            onChange={(e) => postForm.setData('excerpt', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Article HTML</Label>
                                        <Textarea
                                            rows={5}
                                            required
                                            value={postForm.data.body_html}
                                            onChange={(e) => postForm.setData('body_html', e.target.value)}
                                        />
                                    </div>
                                    <div className="flex gap-4 text-xs">
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={postForm.data.is_published}
                                                onCheckedChange={(v) => postForm.setData('is_published', Boolean(v))}
                                            />
                                            Published
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={postForm.data.is_featured}
                                                onCheckedChange={(v) => postForm.setData('is_featured', Boolean(v))}
                                            />
                                            Featured
                                        </label>
                                    </div>
                                    <Button type="submit" disabled={postForm.processing} className="bg-brand-600 w-full text-white">
                                        Save Post
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-3 lg:col-span-7">
                            {posts.map((post) => (
                                <Card key={post.id}>
                                    <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2 text-xs">
                                                <Badge variant="outline" className="capitalize">
                                                    {post.category}
                                                </Badge>
                                                <Badge variant={post.is_published ? 'secondary' : 'outline'}>
                                                    {post.is_published ? 'Published' : 'Draft'}
                                                </Badge>
                                            </div>
                                            <p className="font-bold">{post.title}</p>
                                            <p className="text-muted-foreground text-xs">{post.excerpt}</p>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <Button
                                                size="sm"
                                                variant="ghost"
                                                onClick={() =>
                                                    router.patch(route('admin.content.posts.update', post.id), { is_published: !post.is_published })
                                                }
                                            >
                                                {post.is_published ? 'Hide' : 'Publish'}
                                            </Button>
                                            <Button
                                                size="icon"
                                                variant="ghost"
                                                onClick={() => router.delete(route('admin.content.posts.destroy', post.id))}
                                                aria-label="Delete post"
                                            >
                                                <Trash2 className="size-3.5 text-rose-500" />
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'banners' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-5">
                            <CardHeader>
                                <CardTitle className="text-base">Add Promotional Banner</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        bannerForm.post(route('admin.content.banners.store'), {
                                            onSuccess: () => bannerForm.reset('title', 'subtitle'),
                                        });
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Title</Label>
                                        <Input required value={bannerForm.data.title} onChange={(e) => bannerForm.setData('title', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Subtitle</Label>
                                        <Input value={bannerForm.data.subtitle} onChange={(e) => bannerForm.setData('subtitle', e.target.value)} />
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <div className="space-y-1">
                                            <Label className="text-xs">CTA Label</Label>
                                            <Input
                                                value={bannerForm.data.cta_label}
                                                onChange={(e) => bannerForm.setData('cta_label', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">CTA URL</Label>
                                            <Input value={bannerForm.data.cta_url} onChange={(e) => bannerForm.setData('cta_url', e.target.value)} />
                                        </div>
                                    </div>
                                    <div className="grid grid-cols-2 gap-3">
                                        <select
                                            value={bannerForm.data.placement}
                                            onChange={(e) => bannerForm.setData('placement', e.target.value)}
                                            className="border-input bg-background h-9 rounded-md border px-2 text-xs"
                                        >
                                            <option value="marketplace_top">Marketplace Top</option>
                                            <option value="home_hero">Home Hero</option>
                                            <option value="dashboard_notice">Dashboard Notice</option>
                                        </select>
                                        <select
                                            value={bannerForm.data.tone}
                                            onChange={(e) => bannerForm.setData('tone', e.target.value)}
                                            className="border-input bg-background h-9 rounded-md border px-2 text-xs"
                                        >
                                            <option value="brand">Brand Indigo</option>
                                            <option value="emerald">Emerald</option>
                                            <option value="amber">Amber</option>
                                        </select>
                                    </div>
                                    <Button type="submit" disabled={bannerForm.processing} className="bg-brand-600 w-full text-white">
                                        Save Banner
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-3 lg:col-span-7">
                            {banners.map((b) => (
                                <Card key={b.id}>
                                    <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex items-center gap-2 text-xs">
                                                <Badge variant="outline">{b.placement}</Badge>
                                                <Badge variant={b.is_active ? 'secondary' : 'destructive'}>
                                                    {b.is_active ? 'Active' : 'Inactive'}
                                                </Badge>
                                            </div>
                                            <p className="font-bold">{b.title}</p>
                                            {b.subtitle && <p className="text-muted-foreground text-xs">{b.subtitle}</p>}
                                        </div>
                                        <Button size="sm" variant="outline" onClick={() => router.patch(route('admin.content.banners.toggle', b.id))}>
                                            {b.is_active ? 'Disable' : 'Activate'}
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </div>
                )}

                {tab === 'faqs' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-5">
                            <CardHeader>
                                <CardTitle className="text-base">Add Public FAQ</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        faqForm.post(route('admin.content.faqs.store'), {
                                            onSuccess: () => faqForm.reset('question', 'answer'),
                                        });
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Question</Label>
                                        <Input required value={faqForm.data.question} onChange={(e) => faqForm.setData('question', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Audience</Label>
                                        <select
                                            value={faqForm.data.audience}
                                            onChange={(e) => faqForm.setData('audience', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                        >
                                            <option value="all">All Users</option>
                                            <option value="buyer">Buyers</option>
                                            <option value="seller">Sellers</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Answer</Label>
                                        <Textarea
                                            rows={4}
                                            required
                                            value={faqForm.data.answer}
                                            onChange={(e) => faqForm.setData('answer', e.target.value)}
                                        />
                                    </div>
                                    <Button type="submit" disabled={faqForm.processing} className="bg-brand-600 w-full text-white">
                                        Add FAQ
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-3 lg:col-span-7">
                            {faqs.map((f) => (
                                <Card key={f.id}>
                                    <CardContent className="flex items-start justify-between gap-3 p-4">
                                        <div className="space-y-1">
                                            <Badge variant="outline" className="text-[10px] capitalize">
                                                {f.audience}
                                            </Badge>
                                            <p className="font-bold">{f.question}</p>
                                            <p className="text-muted-foreground text-xs">{f.answer}</p>
                                        </div>
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => router.delete(route('admin.content.faqs.destroy', f.id))}
                                            aria-label="Delete FAQ"
                                        >
                                            <Trash2 className="size-3.5 text-rose-500" />
                                        </Button>
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
