import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { Clock, Heart, Star } from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';
import { toast } from 'sonner';

export type GigCardItem = {
    id: number;
    title: string;
    slug: string;
    category: { id: number; name: string; slug: string } | null;
    subcategory: { id: number; name: string; slug: string } | null;
    cover_url: string | null;
    min_price_cents: number;
    delivery_days: number;
    orders_count: number;
    is_saved: boolean;
    seller: {
        name: string;
        username: string | null;
        avatar: string | null;
        country_code: string | null;
        level: string;
        level_key: string;
        rating_avg: number | null;
        reviews_count: number;
        is_online: boolean;
    };
};

function readCsrfHeaders(): Record<string, string> {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const xsrf = document.cookie
        .split('; ')
        .find((r) => r.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];
    return {
        Accept: 'application/json',
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
    };
}

export async function requestToggleGigSave(gigId: number): Promise<boolean> {
    const res = await fetch(route('gigs.save', gigId), {
        method: 'POST',
        headers: readCsrfHeaders(),
    });
    if (!res.ok) {
        throw new Error('Failed to toggle saved status');
    }
    const json = await res.json();
    return Boolean(json.saved);
}

export function GigCard({ gig, onUnsave }: { gig: GigCardItem; onUnsave?: (gigId: number) => void }) {
    const { auth } = usePage<SharedData>().props;
    const getInitials = useInitials();
    const [saved, setSaved] = useState(gig.is_saved);
    const [toggling, setToggling] = useState(false);

    const gigUrl = gig.seller.username ? route('gigs.show', { username: gig.seller.username, slug: gig.slug }) : '#';
    const sellerUrl = gig.seller.username ? route('sellers.show', { username: gig.seller.username }) : '#';

    const toggleSave = async (e: React.MouseEvent) => {
        e.preventDefault();
        e.stopPropagation();

        if (!auth.user) {
            router.visit(route('login'));
            return;
        }

        if (auth.user.is_staff || toggling) return;
        setToggling(true);

        try {
            const nextSaved = await requestToggleGigSave(gig.id);
            setSaved(nextSaved);
            if (!nextSaved && onUnsave) {
                onUnsave(gig.id);
            }
        } catch {
            toast.error('Could not update saved gigs.');
        } finally {
            setToggling(false);
        }
    };

    return (
        <motion.div whileHover={{ y: -4 }} transition={spring.snappy} className="h-full">
            <Card className="group border-border/70 hover:border-brand-500/40 hover:shadow-lifted flex h-full flex-col overflow-hidden transition-colors">
                <div className="bg-muted relative aspect-[1280/769] overflow-hidden">
                    <Link href={gigUrl} className="block size-full">
                        {gig.cover_url ? (
                            <img
                                src={gig.cover_url}
                                alt={gig.title}
                                className="size-full object-cover transition-transform duration-500 group-hover:scale-105"
                            />
                        ) : (
                            <div className="from-brand-600/80 flex size-full items-center justify-center bg-gradient-to-br to-violet-600/80 text-xs font-medium text-white">
                                Hirely Service
                            </div>
                        )}
                    </Link>

                    {gig.category && (
                        <Link
                            href={route('categories.show', { category: gig.category.slug })}
                            className="absolute top-3 left-3 rounded-full bg-black/55 px-2.5 py-0.5 text-[11px] font-medium text-white backdrop-blur-md transition hover:bg-black/75"
                        >
                            {gig.category.name}
                        </Link>
                    )}

                    {(!auth.user || !auth.user.is_staff) && (
                        <button
                            type="button"
                            onClick={toggleSave}
                            aria-label={saved ? 'Remove from saved' : 'Save gig'}
                            className="absolute top-2.5 right-2.5 flex size-8 items-center justify-center rounded-full bg-black/45 text-white backdrop-blur-md transition hover:scale-105 hover:bg-black/65"
                        >
                            <Heart className={cn('size-4 transition-colors', saved && 'fill-rose-500 text-rose-500')} />
                        </button>
                    )}
                </div>

                <CardContent className="flex flex-1 flex-col justify-between gap-3 p-4">
                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between gap-2">
                            <Link href={sellerUrl} className="group/seller flex min-w-0 items-center gap-2">
                                <div className="relative shrink-0">
                                    <Avatar className="size-7">
                                        <AvatarImage src={gig.seller.avatar ?? undefined} alt={gig.seller.name} />
                                        <AvatarFallback className="bg-brand-500/15 text-brand-700 dark:text-brand-300 text-[10px] font-semibold">
                                            {getInitials(gig.seller.name)}
                                        </AvatarFallback>
                                    </Avatar>
                                    {gig.seller.is_online && (
                                        <span
                                            title="Online now"
                                            className="ring-background absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full bg-emerald-500 ring-2"
                                        />
                                    )}
                                </div>
                                <span className="truncate text-xs font-semibold group-hover/seller:underline">{gig.seller.name}</span>
                            </Link>
                            <Badge variant="secondary" className="shrink-0 px-1.5 py-0 text-[10px]">
                                {gig.seller.level}
                            </Badge>
                        </div>

                        <Link href={gigUrl} className="block">
                            <h3 className="hover:text-brand-600 dark:hover:text-brand-400 line-clamp-2 text-sm leading-snug font-semibold transition-colors">
                                {gig.title}
                            </h3>
                        </Link>
                    </div>

                    <div className="border-border/60 flex items-center justify-between border-t pt-3">
                        <div className="flex items-center gap-2.5 text-xs">
                            {gig.seller.rating_avg ? (
                                <span className="inline-flex items-center gap-1 font-semibold text-amber-500">
                                    <Star className="size-3.5 fill-amber-500" />
                                    {gig.seller.rating_avg.toFixed(2)}
                                    <span className="text-muted-foreground font-normal">({gig.seller.reviews_count})</span>
                                </span>
                            ) : (
                                <span className="text-muted-foreground inline-flex items-center gap-1">
                                    <Clock className="size-3.5" /> {gig.delivery_days}d delivery
                                </span>
                            )}
                        </div>

                        <Link href={gigUrl} className="text-right">
                            <span className="text-muted-foreground block text-[10px] leading-none uppercase">Starting at</span>
                            <span className="font-display text-base font-bold">${Math.round(gig.min_price_cents / 100)}</span>
                        </Link>
                    </div>
                </CardContent>
            </Card>
        </motion.div>
    );
}
