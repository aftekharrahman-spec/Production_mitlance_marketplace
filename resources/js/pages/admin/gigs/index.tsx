import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, CheckCircle2, Eye, Package, XCircle } from 'lucide-react';
import { useState } from 'react';

interface ModerationGig {
    id: number;
    title: string;
    status: string;
    status_label: string;
    rejection_reason: string | null;
    category: string | null;
    subcategory: string | null;
    min_price_cents: number | null;
    cover_url: string | null;
    seller: { name: string; username: string | null; email: string };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Gig Moderation', href: '/admin/gigs' },
];

const statusTabs = [
    { key: 'pending_review', label: 'Pending Review' },
    { key: 'requires_modification', label: 'Needs Changes' },
    { key: 'active', label: 'Active' },
    { key: 'rejected', label: 'Rejected' },
];

export default function GigModerationIndex({
    gigs,
    activeStatus,
    counts,
}: {
    gigs: ModerationGig[];
    activeStatus: string;
    counts: Record<string, number>;
}) {
    const [feedbackModal, setFeedbackModal] = useState<{ gig: ModerationGig; decision: 'requires_modification' | 'rejected' } | null>(null);
    const [reason, setReason] = useState('');

    const approve = (gig: ModerationGig) => {
        router.post(route('admin.gigs.moderate', gig.id), { status: 'active' }, { preserveScroll: true });
    };

    const submitFeedback = (e: React.FormEvent) => {
        e.preventDefault();
        if (!feedbackModal) return;
        router.post(
            route('admin.gigs.moderate', feedbackModal.gig.id),
            { status: feedbackModal.decision, reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setFeedbackModal(null);
                    setReason('');
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Gig Moderation" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Gig Moderation Queue</h1>
                    <p className="text-muted-foreground text-sm">Approve quality services or return drafts with clear modification feedback.</p>
                </div>

                <div className="flex flex-wrap gap-2 border-b pb-3">
                    {statusTabs.map((tab) => (
                        <Link
                            key={tab.key}
                            href={route('admin.gigs.index', { status: tab.key })}
                            className={cn(
                                'rounded-lg px-3.5 py-1.5 text-xs font-semibold transition',
                                activeStatus === tab.key ? 'bg-brand-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {tab.label} ({counts[tab.key] ?? 0})
                        </Link>
                    ))}
                </div>

                {gigs.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                            <Package className="text-muted-foreground/50 mb-2 size-9" />
                            <p className="font-semibold">Queue is clear</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {gigs.map((gig) => (
                            <Card key={gig.id}>
                                <CardContent className="flex flex-col justify-between gap-4 p-4 sm:flex-row sm:items-center">
                                    <div className="flex items-center gap-4">
                                        {gig.cover_url ? (
                                            <img
                                                src={gig.cover_url}
                                                alt={gig.title}
                                                className="aspect-[1280/769] w-28 shrink-0 rounded-lg object-cover"
                                            />
                                        ) : (
                                            <div className="bg-muted aspect-[1280/769] w-28 shrink-0 rounded-lg" />
                                        )}
                                        <div className="space-y-1">
                                            <p className="font-semibold">{gig.title}</p>
                                            <div className="text-muted-foreground flex flex-wrap items-center gap-2 text-xs">
                                                <span>
                                                    by {gig.seller.name} ({gig.seller.username ? `@${gig.seller.username}` : gig.seller.email})
                                                </span>
                                                {gig.category && (
                                                    <Badge variant="outline" className="text-[11px]">
                                                        {gig.category}
                                                    </Badge>
                                                )}
                                                {gig.min_price_cents && <span>· From ${Math.round(gig.min_price_cents / 100)}</span>}
                                            </div>
                                            {gig.rejection_reason && <p className="text-destructive text-xs">Feedback: {gig.rejection_reason}</p>}
                                        </div>
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button size="sm" variant="outline" asChild>
                                            <Link href={route('admin.gigs.preview', gig.id)}>
                                                <Eye className="size-4" /> Inspect
                                            </Link>
                                        </Button>
                                        {gig.status !== 'active' && (
                                            <Button size="sm" className="bg-emerald-600 text-white hover:bg-emerald-700" onClick={() => approve(gig)}>
                                                <CheckCircle2 className="size-4" /> Approve
                                            </Button>
                                        )}
                                        <Button
                                            size="sm"
                                            variant="secondary"
                                            onClick={() => setFeedbackModal({ gig, decision: 'requires_modification' })}
                                        >
                                            <AlertTriangle className="size-4" /> Request Changes
                                        </Button>
                                        {gig.status !== 'rejected' && (
                                            <Button size="sm" variant="destructive" onClick={() => setFeedbackModal({ gig, decision: 'rejected' })}>
                                                <XCircle className="size-4" /> Reject
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}
            </div>

            <Dialog open={feedbackModal !== null} onOpenChange={(o) => !o && setFeedbackModal(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>{feedbackModal?.decision === 'requires_modification' ? 'Request Gig Modifications' : 'Reject Gig'}</DialogTitle>
                        <DialogDescription>Provide actionable feedback for the seller.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={submitFeedback} className="space-y-4">
                        <Textarea
                            required
                            rows={3}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="Explain what needs to be changed or why this violates marketplace guidelines..."
                        />
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setFeedbackModal(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant={feedbackModal?.decision === 'rejected' ? 'destructive' : 'default'}>
                                Submit Decision
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
