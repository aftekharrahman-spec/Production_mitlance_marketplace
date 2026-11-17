import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface PostDetail {
    id: number;
    title: string;
    slug: string;
    category: string;
    excerpt: string;
    body_html: string;
    author_name: string;
    published_at: string | null;
}

export default function BlogShow({ post }: { post: PostDetail }) {
    const articleSchema = {
        '@context': 'https://schema.org',
        '@type': 'Article',
        headline: post.title,
        description: post.excerpt,
        author: { '@type': 'Person', name: post.author_name },
        datePublished: post.published_at ?? undefined,
    };

    return (
        <PublicLayout>
            <Head title={`${post.title} — Mitlance Blog`}>
                <meta name="description" content={post.excerpt} />
                <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(articleSchema) }} />
            </Head>

            <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <Link
                    href={route('blog.index')}
                    className="text-muted-foreground hover:text-foreground mb-5 inline-flex items-center gap-1.5 text-xs font-medium"
                >
                    <ArrowLeft className="size-3.5" /> Back to Blog &amp; FAQs
                </Link>

                <Card>
                    <CardContent className="space-y-6 p-6 sm:p-10">
                        <header className="space-y-3 border-b pb-5">
                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                <Badge variant="secondary" className="capitalize">
                                    {post.category}
                                </Badge>
                                <span className="text-muted-foreground">
                                    By {post.author_name} · {post.published_at ? new Date(post.published_at).toLocaleDateString() : ''}
                                </span>
                            </div>
                            <h1 className="font-display text-3xl font-extrabold tracking-tight">{post.title}</h1>
                            <p className="text-muted-foreground text-sm">{post.excerpt}</p>
                        </header>

                        <div
                            className="prose prose-sm dark:prose-invert prose-headings:font-display max-w-none leading-relaxed"
                            dangerouslySetInnerHTML={{ __html: post.body_html }}
                        />
                    </CardContent>
                </Card>
            </div>
        </PublicLayout>
    );
}
