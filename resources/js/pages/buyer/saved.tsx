import { GigCard, type GigCardItem } from '@/components/gigs/gig-card';
import { Stagger, StaggerItem } from '@/components/motion';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { Head, Link } from '@inertiajs/react';
import { Heart, Search } from 'lucide-react';
import { useEffect, useState } from 'react';

export default function BuyerSavedGigs({ gigs }: { gigs: GigCardItem[] }) {
    const [items, setItems] = useState<GigCardItem[]>(gigs);

    useEffect(() => {
        setItems(gigs);
    }, [gigs]);

    const handleUnsave = (gigId: number) => {
        setItems((prev) => prev.filter((item) => item.id !== gigId));
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Saved Gigs', href: '/saved' },
            ]}
        >
            <Head title="Saved Gigs" />

            <div className="space-y-6 p-6">
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Saved Gigs ({items.length})</h1>
                        <p className="text-muted-foreground text-sm">Services you bookmarked to compare or hire later.</p>
                    </div>
                    <Button variant="outline" asChild>
                        <Link href={route('gigs.index')}>
                            <Search className="size-4" /> Explore Marketplace
                        </Link>
                    </Button>
                </div>

                {items.length > 0 ? (
                    <Stagger gap={0.05} onView={false} className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {items.map((gig) => (
                            <StaggerItem key={gig.id}>
                                <GigCard gig={gig} onUnsave={handleUnsave} />
                            </StaggerItem>
                        ))}
                    </Stagger>
                ) : (
                    <Card className="border-dashed">
                        <CardContent className="flex flex-col items-center justify-center gap-3 py-16 text-center">
                            <Heart className="text-muted-foreground size-10" />
                            <div className="space-y-1">
                                <h2 className="font-display text-lg font-bold">No saved gigs yet</h2>
                                <p className="text-muted-foreground max-w-md text-sm">
                                    Tap the heart button on any gig card or detail page to save services here for quick comparison.
                                </p>
                            </div>
                            <Button className="bg-brand-600 hover:bg-brand-700 mt-2 text-white" asChild>
                                <Link href={route('gigs.index')}>Browse Gigs</Link>
                            </Button>
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
