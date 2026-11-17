import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowRight, BookOpen, HelpCircle } from 'lucide-react';

interface PostSummary {
    id: number;
    title: string;
    slug: string;
    category: string;
    excerpt: string;
    is_featured: boolean;
    author_name: string;
    published_at: string | null;
}

interface FaqItem {
    id: number;
    question: string;
    answer: string;
    audience: string;
}

export default function BlogIndex({ categoryFilter, posts, faqs }: { categoryFilter: string; posts: PostSummary[]; faqs: FaqItem[] }) {
    return (
        <PublicLayout>
            <Head title="Blog, Releases & Frequently Asked Questions" />

            <div className="mx-auto max-w-6xl space-y-12 px-4 py-12 sm:px-6 lg:px-8">
                <div className="space-y-3 text-center">
                    <Badge variant="outline" className="border-brand-500/30 bg-brand-500/10 text-brand-700 dark:text-brand-300">
                        <BookOpen className="mr-1.5 size-3.5" /> Mitlance Editorial &amp; FAQ
                    </Badge>
                    <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">Insights, Platform Updates &amp; Answers</h1>
                    <p className="text-muted-foreground mx-auto max-w-2xl text-sm">
                        Marketplace engineering notes, seller growth playbooks, and quick answers for global buyers and talent.
                    </p>
                </div>

                <div className="flex flex-wrap justify-center gap-2">
                    {['all', 'product', 'guides', 'safety', 'community'].map((cat) => (
                        <Button
                            key={cat}
                            size="sm"
                            variant={categoryFilter === cat ? 'default' : 'outline'}
                            className="rounded-full capitalize"
                            onClick={() => router.get(route('blog.index'), { category: cat })}
                        >
                            {cat}
                        </Button>
                    ))}
                </div>

                <div className="grid gap-5 md:grid-cols-2">
                    {posts.map((post) => (
                        <Link key={post.id} href={route('blog.show', post.slug)} className="group block">
                            <Card className="border-border/80 group-hover:border-brand-500/50 h-full transition-colors">
                                <CardHeader>
                                    <div className="flex items-center gap-2 text-xs">
                                        <Badge variant="outline" className="capitalize">
                                            {post.category}
                                        </Badge>
                                        {post.is_featured && <Badge variant="secondary">Featured</Badge>}
                                    </div>
                                    <CardTitle className="font-display group-hover:text-brand-600 mt-2 text-lg">{post.title}</CardTitle>
                                    <CardDescription className="text-xs leading-relaxed">{post.excerpt}</CardDescription>
                                </CardHeader>
                                <CardContent className="text-muted-foreground flex items-center justify-between text-xs">
                                    <span>By {post.author_name}</span>
                                    <span className="text-brand-600 inline-flex items-center gap-1 font-medium">
                                        Read More <ArrowRight className="size-3.5" />
                                    </span>
                                </CardContent>
                            </Card>
                        </Link>
                    ))}
                </div>

                {faqs.length > 0 && (
                    <section className="space-y-4">
                        <div className="flex items-center gap-2">
                            <HelpCircle className="text-brand-500 size-5" />
                            <h2 className="font-display text-2xl font-bold">Frequently Asked Questions</h2>
                        </div>
                        <div className="grid gap-4 md:grid-cols-2">
                            {faqs.map((faq) => (
                                <Card key={faq.id}>
                                    <CardHeader className="pb-2">
                                        <div className="flex items-center justify-between gap-2">
                                            <CardTitle className="text-sm font-bold">{faq.question}</CardTitle>
                                            <Badge variant="outline" className="text-[10px] capitalize">
                                                {faq.audience}
                                            </Badge>
                                        </div>
                                    </CardHeader>
                                    <CardContent className="text-muted-foreground text-xs leading-relaxed">{faq.answer}</CardContent>
                                </Card>
                            ))}
                        </div>
                    </section>
                )}
            </div>
        </PublicLayout>
    );
}
