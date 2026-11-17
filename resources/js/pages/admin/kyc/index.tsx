import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Eye, Globe2, ShieldCheck, XCircle } from 'lucide-react';
import { useState } from 'react';

interface KycSubmission {
    id: number;
    document_type: string;
    document_number_last4: string;
    country_code: string;
    status: 'pending' | 'approved' | 'rejected';
    status_label: string;
    rejection_reason: string | null;
    has_back: boolean;
    created_at: string;
    user: {
        id: number;
        name: string;
        username: string | null;
        email: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'KYC Verifications', href: '/admin/kyc' },
];

export default function KycModerationIndex({
    submissions,
    activeStatus,
    counts,
}: {
    submissions: KycSubmission[];
    activeStatus: string;
    counts: Record<string, number>;
}) {
    const [inspectItem, setInspectItem] = useState<KycSubmission | null>(null);
    const [rejectItem, setRejectItem] = useState<KycSubmission | null>(null);
    const [reason, setReason] = useState('');

    const approve = (item: KycSubmission) => {
        router.post(route('admin.kyc.review', item.id), { status: 'approved' }, { preserveScroll: true });
    };

    const reject = (e: React.FormEvent) => {
        e.preventDefault();
        if (!rejectItem) return;
        router.post(
            route('admin.kyc.review', rejectItem.id),
            { status: 'rejected', rejection_reason: reason },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setRejectItem(null);
                    setReason('');
                },
            },
        );
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="KYC Moderation" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Identity (KYC) Queue</h1>
                    <p className="text-muted-foreground text-sm">
                        Review seller government IDs stored privately before granting marketplace publishing rights.
                    </p>
                </div>

                <div className="flex gap-2 border-b pb-3">
                    {(['pending', 'approved', 'rejected'] as const).map((status) => (
                        <Link
                            key={status}
                            href={route('admin.kyc.index', { status })}
                            className={cn(
                                'rounded-lg px-3.5 py-1.5 text-xs font-semibold capitalize transition',
                                activeStatus === status ? 'bg-brand-600 text-white' : 'bg-muted text-muted-foreground hover:text-foreground',
                            )}
                        >
                            {status} ({counts[status] ?? 0})
                        </Link>
                    ))}
                </div>

                {submissions.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center justify-center py-12 text-center">
                            <ShieldCheck className="text-muted-foreground/50 mb-2 size-9" />
                            <p className="font-semibold">No {activeStatus} KYC submissions</p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {submissions.map((item) => (
                            <Card key={item.id}>
                                <CardContent className="flex flex-col justify-between gap-4 p-4 sm:flex-row sm:items-center">
                                    <div className="space-y-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-semibold">{item.user.name}</span>
                                            {item.user.username && <span className="text-muted-foreground text-xs">@{item.user.username}</span>}
                                            <Badge variant="outline" className="gap-1 text-xs">
                                                <Globe2 className="size-3" /> {item.country_code}
                                            </Badge>
                                        </div>
                                        <p className="text-muted-foreground text-xs">
                                            {item.document_type} · ending in ****{item.document_number_last4} · {item.user.email}
                                        </p>
                                        {item.rejection_reason && <p className="text-destructive text-xs">Rejected: {item.rejection_reason}</p>}
                                    </div>

                                    <div className="flex flex-wrap items-center gap-2">
                                        <Button size="sm" variant="outline" onClick={() => setInspectItem(item)}>
                                            <Eye className="size-4" /> View Docs
                                        </Button>
                                        {item.status !== 'approved' && (
                                            <Button
                                                size="sm"
                                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                onClick={() => approve(item)}
                                            >
                                                <CheckCircle2 className="size-4" /> Approve
                                            </Button>
                                        )}
                                        {item.status !== 'rejected' && (
                                            <Button size="sm" variant="destructive" onClick={() => setRejectItem(item)}>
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

            {/* Secure Document Inspector */}
            <Dialog open={inspectItem !== null} onOpenChange={(o) => !o && setInspectItem(null)}>
                <DialogContent className="sm:max-w-3xl">
                    <DialogHeader>
                        <DialogTitle>KYC Documents — {inspectItem?.user.name}</DialogTitle>
                        <DialogDescription>Streamed from private local disk with `kyc.review` authorization.</DialogDescription>
                    </DialogHeader>
                    {inspectItem && (
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="space-y-1.5">
                                <Label className="text-xs">Document Front</Label>
                                <img
                                    src={route('admin.kyc.document', { kyc: inspectItem.id, side: 'front' })}
                                    alt="Document Front"
                                    className="max-h-64 w-full rounded-lg border object-contain"
                                />
                            </div>
                            {inspectItem.has_back && (
                                <div className="space-y-1.5">
                                    <Label className="text-xs">Document Back</Label>
                                    <img
                                        src={route('admin.kyc.document', { kyc: inspectItem.id, side: 'back' })}
                                        alt="Document Back"
                                        className="max-h-64 w-full rounded-lg border object-contain"
                                    />
                                </div>
                            )}
                            <div className="space-y-1.5">
                                <Label className="text-xs">Selfie</Label>
                                <img
                                    src={route('admin.kyc.document', { kyc: inspectItem.id, side: 'selfie' })}
                                    alt="Selfie"
                                    className="max-h-64 w-full rounded-lg border object-contain"
                                />
                            </div>
                        </div>
                    )}
                </DialogContent>
            </Dialog>

            {/* Rejection Feedback Modal */}
            <Dialog open={rejectItem !== null} onOpenChange={(o) => !o && setRejectItem(null)}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Reject KYC Submission</DialogTitle>
                        <DialogDescription>Explain clearly what the seller needs to re-submit.</DialogDescription>
                    </DialogHeader>
                    <form onSubmit={reject} className="space-y-4">
                        <Textarea
                            required
                            rows={3}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            placeholder="e.g. Front ID photo is blurry or document number does not match."
                        />
                        <DialogFooter>
                            <Button type="button" variant="outline" onClick={() => setRejectItem(null)}>
                                Cancel
                            </Button>
                            <Button type="submit" variant="destructive">
                                Confirm Rejection
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}
