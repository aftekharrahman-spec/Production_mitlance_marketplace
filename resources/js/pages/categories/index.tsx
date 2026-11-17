import { Reveal, Stagger, StaggerItem } from '@/components/motion';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import PublicLayout from '@/layouts/public-layout';
import { spring } from '@/lib/motion';
import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Bot, Code2, Layers, Megaphone, Palette, Video } from 'lucide-react';
import { motion } from 'motion/react';

interface CategoryDirectoryItem {
    id: number;
    name: string;
    slug: string;
    icon: string | null;
    description: string | null;
    gigs_count: number;
    subcategories: {
        id: number;
        name: string;
        slug: string;
        gigs_count: number;
        service_types: { id: number; name: string; slug: string }[];
    }[];
}

const iconMap: Record<string, typeof Code2> = {
    palette: Palette,
    'code-2': Code2,
    bot: Bot,
    megaphone: Megaphone,
    video: Video,
};

const accentMap: Record<string, string> = {
    'graphics-design': 'from-fuchsia-500/15 to-pink-500/5 text-fuchsia-600 dark:text-fuchsia-300',
    'programming-tech': 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300',
    'ai-automation': 'from-emerald-500/15 to-teal-500/5 text-emerald-600 dark:text-emerald-300',
    'digital-marketing': 'from-amber-500/15 to-orange-500/5 text-amber-600 dark:text-amber-300',
    'video-animation': 'from-sky-500/15 to-cyan-500/5 text-sky-600 dark:text-sky-300',
};

export default function CategoriesIndex({ categories }: { categories: CategoryDirectoryItem[] }) {
    return (
        <PublicLayout>
            <Head title="All Marketplace Categories" />

            <section className="border-border/60 bg-muted/20 border-b">
                <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                        <div className="space-y-2">
                            <div className="text-brand-600 dark:text-brand-400 inline-flex items-center gap-1.5 text-xs font-semibold tracking-wider uppercase">
                                <Layers className="size-3.5" /> Full Service Taxonomy
                            </div>
                            <h1 className="font-display text-3xl font-extrabold tracking-tight sm:text-4xl">Explore Categories</h1>
                            <p className="text-muted-foreground max-w-2xl text-sm">
                                Browse all categories, specializations, and verified services tailored to your project scope.
                            </p>
                        </div>
                        <Button asChild variant="outline">
                            <Link href={route('gigs.index')}>
                                Open Full Search <ArrowRight className="size-4" />
                            </Link>
                        </Button>
                    </Reveal>
                </div>
            </section>

            <section className="mx-auto max-w-7xl space-y-10 px-4 py-10 sm:px-6 lg:px-8">
                {categories.map((cat) => {
                    const Icon = (cat.icon && iconMap[cat.icon]) || Layers;
                    const accent = accentMap[cat.slug] ?? 'from-brand-500/15 to-indigo-500/5 text-brand-600 dark:text-brand-300';

                    return (
                        <Reveal key={cat.id} className="space-y-4">
                            <div className="flex flex-wrap items-center justify-between gap-4 border-b pb-4">
                                <div className="flex items-center gap-3.5">
                                    <div className={`flex size-12 items-center justify-center rounded-2xl bg-gradient-to-br ${accent}`}>
                                        <Icon className="size-6" />
                                    </div>
                                    <div>
                                        <Link
                                            href={route('categories.show', { category: cat.slug })}
                                            className="font-display hover:text-brand-600 text-xl font-bold transition-colors"
                                        >
                                            {cat.name}
                                        </Link>
                                        {cat.description && <p className="text-muted-foreground text-sm">{cat.description}</p>}
                                    </div>
                                </div>

                                <div className="flex items-center gap-3">
                                    <Badge variant="secondary">{cat.gigs_count} active gigs</Badge>
                                    <Button size="sm" variant="ghost" asChild>
                                        <Link href={route('categories.show', { category: cat.slug })}>
                                            View Category <ArrowRight className="size-3.5" />
                                        </Link>
                                    </Button>
                                </div>
                            </div>

                            <Stagger gap={0.04} onView={false} className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                {cat.subcategories.map((sub) => (
                                    <StaggerItem key={sub.id}>
                                        <motion.div whileHover={{ y: -3 }} transition={spring.snappy} className="h-full">
                                            <Link
                                                href={route('categories.show', { category: cat.slug, subcategory: sub.slug })}
                                                className="block h-full"
                                            >
                                                <Card className="border-border/70 hover:border-brand-500/40 h-full transition-colors">
                                                    <CardContent className="space-y-3 p-5">
                                                        <div className="flex items-center justify-between gap-2">
                                                            <h2 className="font-display text-base font-bold">{sub.name}</h2>
                                                            <Badge variant="outline" className="text-[11px]">
                                                                {sub.gigs_count} gigs
                                                            </Badge>
                                                        </div>
                                                        {sub.service_types.length > 0 && (
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {sub.service_types.slice(0, 4).map((st) => (
                                                                    <span
                                                                        key={st.id}
                                                                        className="bg-muted text-muted-foreground rounded-md px-2 py-0.5 text-[11px]"
                                                                    >
                                                                        {st.name}
                                                                    </span>
                                                                ))}
                                                            </div>
                                                        )}
                                                    </CardContent>
                                                </Card>
                                            </Link>
                                        </motion.div>
                                    </StaggerItem>
                                ))}
                            </Stagger>
                        </Reveal>
                    );
                })}
            </section>
        </PublicLayout>
    );
}
