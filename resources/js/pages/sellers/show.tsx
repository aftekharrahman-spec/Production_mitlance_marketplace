import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { Reveal, Stagger, StaggerItem } from '@/components/motion';
import { ReviewCard, type ReviewItem } from '@/components/reviews/review-components';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { useInitials } from '@/hooks/use-initials';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    Award,
    BadgeCheck,
    Calendar,
    CheckCircle2,
    Clock,
    ExternalLink,
    Globe2,
    GraduationCap,
    Languages,
    MessagesSquare,
    Sparkles,
    Star,
} from 'lucide-react';

interface PublicSeller {
    name: string;
    username: string | null;
    avatar: string | null;
    country_code: string | null;
    timezone: string;
    member_since: string | null;
    is_online: boolean;
    tagline: string | null;
    bio: string | null;
    level: string;
    is_pro_verified: boolean;
    response_time_minutes: number | null;
    completion_rate: number;
    on_time_rate: number;
    rating_avg: number | null;
    reviews_count: number;
    completed_orders_count: number;
    languages: { language: string; level: string }[];
    education: { school: string; degree: string; title: string; year: string }[];
    certifications: { name: string; issuer: string; year: string }[];
    portfolio_urls: string[];
    skills: string[];
}

export default function SellerProfileShow({ seller, gigs, reviews = [] }: { seller: PublicSeller; gigs: GigCardItem[]; reviews?: ReviewItem[] }) {
    const { auth } = usePage<SharedData>().props;
    const getInitials = useInitials();

    const personSchema = {
        '@context': 'https://schema.org',
        '@type': 'Person',
        name: seller.name,
        alternateName: seller.username ? `@${seller.username}` : undefined,
        description: seller.tagline ?? seller.bio ?? undefined,
        ...(seller.rating_avg
            ? {
                  aggregateRating: {
                      '@type': 'AggregateRating',
                      ratingValue: seller.rating_avg.toFixed(1),
                      reviewCount: seller.reviews_count,
                  },
              }
            : {}),
    };

    return (
        <PublicLayout>
            <Head title={`${seller.name}${seller.username ? ` (@${seller.username})` : ''} — Seller Profile`}>
                <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(personSchema) }} />
            </Head>

            {/* Profile Hero */}
            <section className="border-border/60 bg-muted/20 border-b">
                <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                    <Reveal className="flex flex-col gap-6 lg:flex-row lg:items-center lg:justify-between">
                        <div className="flex flex-col gap-5 sm:flex-row sm:items-center">
                            <div className="relative w-fit">
                                <Avatar className="border-background size-24 border-4 shadow-md">
                                    <AvatarImage src={seller.avatar ?? undefined} alt={seller.name} />
                                    <AvatarFallback className="text-xl font-bold">{getInitials(seller.name)}</AvatarFallback>
                                </Avatar>
                                {seller.is_online && (
                                    <span
                                        title="Online now"
                                        className="border-background absolute right-1 bottom-1 size-4 rounded-full border-2 bg-emerald-500"
                                    />
                                )}
                            </div>

                            <div className="space-y-2">
                                <div className="flex flex-wrap items-center gap-2.5">
                                    <h1 className="font-display text-2xl font-extrabold tracking-tight sm:text-3xl">{seller.name}</h1>
                                    {seller.username && <span className="text-muted-foreground text-sm">@{seller.username}</span>}
                                    <Badge variant="secondary">{seller.level}</Badge>
                                    {seller.is_pro_verified && (
                                        <Badge className="bg-brand-600/15 text-brand-700 dark:text-brand-300 border-brand-500/30 gap-1">
                                            <BadgeCheck className="size-3.5" /> Pro Verified
                                        </Badge>
                                    )}
                                </div>

                                {seller.tagline && <p className="text-foreground/90 max-w-2xl text-base">{seller.tagline}</p>}

                                <div className="text-muted-foreground flex flex-wrap items-center gap-x-5 gap-y-1.5 text-xs">
                                    {seller.rating_avg ? (
                                        <span className="inline-flex items-center gap-1 font-semibold text-amber-500">
                                            <Star className="size-3.5 fill-amber-500" />
                                            {seller.rating_avg.toFixed(1)} ({seller.reviews_count} reviews)
                                        </span>
                                    ) : (
                                        <span>New Seller on Mitlance</span>
                                    )}
                                    {seller.country_code && (
                                        <span className="inline-flex items-center gap-1">
                                            <Globe2 className="size-3.5" /> {seller.country_code} · {seller.timezone}
                                        </span>
                                    )}
                                    {seller.member_since && (
                                        <span className="inline-flex items-center gap-1">
                                            <Calendar className="size-3.5" /> Member since {seller.member_since}
                                        </span>
                                    )}
                                </div>

                                {seller.username && !auth.user?.is_staff && auth.user?.username !== seller.username && (
                                    <div className="pt-2">
                                        <Button
                                            type="button"
                                            size="sm"
                                            className="bg-brand-600 hover:bg-brand-700 text-white"
                                            onClick={() => {
                                                if (!auth.user) {
                                                    router.visit(route('login'));
                                                    return;
                                                }
                                                router.post(route('inbox.start'), { username: seller.username });
                                            }}
                                        >
                                            <MessagesSquare className="size-4" /> Contact {seller.name}
                                        </Button>
                                    </div>
                                )}
                            </div>
                        </div>

                        {/* Stats Card */}
                        <div className="grid grid-cols-3 gap-3 sm:gap-4">
                            <Card className="border-border/70">
                                <CardContent className="p-3.5 text-center">
                                    <p className="font-display text-lg font-bold">{seller.completed_orders_count}</p>
                                    <p className="text-muted-foreground text-[11px]">Orders Done</p>
                                </CardContent>
                            </Card>
                            <Card className="border-border/70">
                                <CardContent className="p-3.5 text-center">
                                    <p className="font-display text-lg font-bold">{seller.on_time_rate}%</p>
                                    <p className="text-muted-foreground text-[11px]">On-Time</p>
                                </CardContent>
                            </Card>
                            <Card className="border-border/70">
                                <CardContent className="p-3.5 text-center">
                                    <p className="font-display text-lg font-bold">
                                        {seller.response_time_minutes ? `${seller.response_time_minutes}m` : 'Fast'}
                                    </p>
                                    <p className="text-muted-foreground text-[11px]">Response</p>
                                </CardContent>
                            </Card>
                        </div>
                    </Reveal>
                </div>
            </section>

            {/* Profile Body */}
            <section className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <div className="grid gap-8 lg:grid-cols-12">
                    {/* Left Info Sidebar */}
                    <div className="space-y-6 lg:col-span-4">
                        {seller.bio && (
                            <Card>
                                <CardContent className="space-y-2 p-5">
                                    <h2 className="font-display text-sm font-bold tracking-wider uppercase">About</h2>
                                    <p className="text-muted-foreground text-sm leading-relaxed whitespace-pre-line">{seller.bio}</p>
                                </CardContent>
                            </Card>
                        )}

                        {seller.skills.length > 0 && (
                            <Card>
                                <CardContent className="space-y-3 p-5">
                                    <h2 className="font-display inline-flex items-center gap-1.5 text-sm font-bold tracking-wider uppercase">
                                        <Sparkles className="text-brand-500 size-4" /> Skills
                                    </h2>
                                    <div className="flex flex-wrap gap-1.5">
                                        {seller.skills.map((skill) => (
                                            <Badge key={skill} variant="secondary">
                                                {skill}
                                            </Badge>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {seller.languages.length > 0 && (
                            <Card>
                                <CardContent className="space-y-3 p-5">
                                    <h2 className="font-display inline-flex items-center gap-1.5 text-sm font-bold tracking-wider uppercase">
                                        <Languages className="text-brand-500 size-4" /> Languages
                                    </h2>
                                    <ul className="space-y-2 text-sm">
                                        {seller.languages.map((lang, idx) => (
                                            <li key={`${lang.language}-${idx}`} className="flex items-center justify-between">
                                                <span className="font-medium">{lang.language}</span>
                                                <span className="text-muted-foreground text-xs">{lang.level}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        {seller.education.length > 0 && (
                            <Card>
                                <CardContent className="space-y-3 p-5">
                                    <h2 className="font-display inline-flex items-center gap-1.5 text-sm font-bold tracking-wider uppercase">
                                        <GraduationCap className="text-brand-500 size-4" /> Education
                                    </h2>
                                    <ul className="space-y-3 text-sm">
                                        {seller.education.map((edu, idx) => (
                                            <li key={idx}>
                                                <p className="font-semibold">
                                                    {edu.degree} — {edu.title}
                                                </p>
                                                <p className="text-muted-foreground text-xs">
                                                    {edu.school} ({edu.year})
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        {seller.certifications.length > 0 && (
                            <Card>
                                <CardContent className="space-y-3 p-5">
                                    <h2 className="font-display inline-flex items-center gap-1.5 text-sm font-bold tracking-wider uppercase">
                                        <Award className="text-brand-500 size-4" /> Certifications
                                    </h2>
                                    <ul className="space-y-2.5 text-sm">
                                        {seller.certifications.map((cert, idx) => (
                                            <li key={idx}>
                                                <p className="font-semibold">{cert.name}</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {cert.issuer} · {cert.year}
                                                </p>
                                            </li>
                                        ))}
                                    </ul>
                                </CardContent>
                            </Card>
                        )}

                        {seller.portfolio_urls.length > 0 && (
                            <Card>
                                <CardContent className="space-y-2.5 p-5">
                                    <h2 className="font-display text-sm font-bold tracking-wider uppercase">External Portfolio</h2>
                                    <div className="space-y-2">
                                        {seller.portfolio_urls.map((url, idx) => (
                                            <a
                                                key={idx}
                                                href={url}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                className="text-brand-600 dark:text-brand-400 flex items-center justify-between rounded-lg border px-3 py-2 text-xs font-medium hover:underline"
                                            >
                                                <span className="truncate">{url}</span>
                                                <ExternalLink className="size-3.5 shrink-0" />
                                            </a>
                                        ))}
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        <div className="text-muted-foreground flex items-center gap-2 text-xs">
                            <CheckCircle2 className="size-4 text-emerald-500" />
                            <span>{seller.completion_rate}% order completion rate</span>
                        </div>
                    </div>

                    {/* Right Active Gigs */}
                    <div className="space-y-5 lg:col-span-8">
                        <div className="flex items-center justify-between">
                            <h2 className="font-display text-xl font-bold">Active Gigs ({gigs.length})</h2>
                            <div className="text-muted-foreground inline-flex items-center gap-1.5 text-xs">
                                <Clock className="size-3.5" /> Escrow protected checkout
                            </div>
                        </div>

                        {gigs.length > 0 ? (
                            <Stagger gap={0.05} onView={false} className="grid gap-5 sm:grid-cols-2">
                                {gigs.map((gig) => (
                                    <StaggerItem key={gig.id}>
                                        <GigCard gig={gig} />
                                    </StaggerItem>
                                ))}
                            </Stagger>
                        ) : (
                            <Card className="border-dashed">
                                <CardContent className="py-14 text-center">
                                    <p className="text-muted-foreground text-sm">This seller does not have any active gigs published yet.</p>
                                    <Button variant="outline" size="sm" className="mt-4" asChild>
                                        <Link href={route('gigs.index')}>Browse Other Gigs</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        {reviews.length > 0 && (
                            <div className="space-y-4 pt-4">
                                <h2 className="font-display text-xl font-bold">Verified Client Reviews ({seller.reviews_count})</h2>
                                <div className="space-y-3">
                                    {reviews.map((review) => (
                                        <ReviewCard key={review.id} review={review} />
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </div>
            </section>
        </PublicLayout>
    );
}
