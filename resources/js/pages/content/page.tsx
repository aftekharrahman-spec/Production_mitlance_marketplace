import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';

interface PageData {
    title: string;
    slug: string;
    excerpt: string | null;
    body_html: string;
    meta_title: string;
    meta_description: string | null;
    updated_at: string | null;
}

export default function CmsPublicPage({ page }: { page: PageData }) {
    return (
        <PublicLayout>
            <Head title={page.meta_title} />

            <div className="mx-auto max-w-4xl px-4 py-12 sm:px-6 lg:px-8">
                <Link
                    href={route('home')}
                    className="text-muted-foreground hover:text-foreground mb-5 inline-flex items-center gap-1.5 text-xs font-medium"
                >
                    <ArrowLeft className="size-3.5" /> Back to Marketplace
                </Link>

                <Card>
                    <CardContent className="space-y-6 p-6 sm:p-10">
                        <header className="space-y-2 border-b pb-5">
                            <h1 className="font-display text-3xl font-extrabold tracking-tight">{page.title}</h1>
                            {page.excerpt && <p className="text-muted-foreground text-sm">{page.excerpt}</p>}
                        </header>

                        <div
                            className="prose prose-sm dark:prose-invert prose-headings:font-display max-w-none leading-relaxed"
                            dangerouslySetInnerHTML={{ __html: page.body_html }}
                        />
                    </CardContent>
                </Card>
            </div>
        </PublicLayout>
    );
}
