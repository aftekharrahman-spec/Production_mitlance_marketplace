import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Eye, ThumbsDown, ThumbsUp } from 'lucide-react';
import { useState } from 'react';

interface ArticleDetail {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
    body_html: string;
    views_count: number;
    helpful_yes: number;
    helpful_no: number;
    published_at: string | null;
    category: { name: string; slug: string; audience: string };
}

interface RelatedArticle {
    id: number;
    title: string;
    slug: string;
    excerpt: string;
}

export default function HelpArticleShow({ article, related }: { article: ArticleDetail; related: RelatedArticle[] }) {
    const [voted, setVoted] = useState(false);

    const vote = (helpful: boolean) => {
        if (voted) return;
        router.post(
            route('help.articles.feedback', article.id),
            { helpful },
            {
                preserveScroll: true,
                onSuccess: () => setVoted(true),
            },
        );
    };

    return (
        <PublicLayout>
            <Head title={`${article.title} — Help Center`} />

            <div className="mx-auto max-w-5xl px-4 py-10 sm:px-6 lg:px-8">
                <Link
                    href={route('help.index', { category: article.category.slug })}
                    className="text-muted-foreground hover:text-foreground mb-5 inline-flex items-center gap-1.5 text-xs font-medium"
                >
                    <ArrowLeft className="size-3.5" /> Back to {article.category.name}
                </Link>

                <div className="grid gap-8 lg:grid-cols-12">
                    <article className="space-y-6 lg:col-span-8">
                        <header className="space-y-3 border-b pb-5">
                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                <Badge variant="secondary">{article.category.name}</Badge>
                                <span className="text-muted-foreground inline-flex items-center gap-1">
                                    <Eye className="size-3.5" /> {article.views_count} views
                                </span>
                            </div>
                            <h1 className="font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{article.title}</h1>
                            <p className="text-muted-foreground text-sm">{article.excerpt}</p>
                        </header>

                        <div
                            className="prose prose-sm dark:prose-invert prose-headings:font-display max-w-none leading-relaxed"
                            dangerouslySetInnerHTML={{ __html: article.body_html }}
                        />

                        <Card className="border-border/80 bg-muted/20">
                            <CardContent className="flex flex-wrap items-center justify-between gap-4 p-5">
                                <div>
                                    <p className="text-sm font-semibold">Was this article helpful?</p>
                                    <p className="text-muted-foreground text-xs">
                                        {article.helpful_yes} found this helpful · {article.helpful_no} needed more info
                                    </p>
                                </div>
                                <div className="flex items-center gap-2">
                                    <Button type="button" size="sm" variant="outline" disabled={voted} onClick={() => vote(true)}>
                                        <ThumbsUp className="size-3.5 text-emerald-500" /> Yes
                                    </Button>
                                    <Button type="button" size="sm" variant="outline" disabled={voted} onClick={() => vote(false)}>
                                        <ThumbsDown className="size-3.5 text-rose-500" /> No
                                    </Button>
                                </div>
                            </CardContent>
                        </Card>
                    </article>

                    <aside className="space-y-4 lg:col-span-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-sm">Related in {article.category.name}</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-xs">
                                {related.length === 0 ? (
                                    <p className="text-muted-foreground">Explore other topics inside our Help Center.</p>
                                ) : (
                                    related.map((rel) => (
                                        <Link
                                            key={rel.id}
                                            href={route('help.articles.show', rel.slug)}
                                            className="hover:bg-muted block rounded-lg p-2 transition-colors"
                                        >
                                            <p className="font-semibold">{rel.title}</p>
                                            <p className="text-muted-foreground mt-0.5 line-clamp-2">{rel.excerpt}</p>
                                        </Link>
                                    ))
                                )}
                            </CardContent>
                        </Card>
                    </aside>
                </div>
            </div>
        </PublicLayout>
    );
}
