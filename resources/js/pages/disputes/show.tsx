import { WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem, type Panel } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Download, ExternalLink, Gavel, Lock, Paperclip, ShieldCheck, UserCheck, XCircle } from 'lucide-react';
import { useState } from 'react';

interface EvidenceItem {
    id: number;
    author_name: string;
    author_role: string;
    is_internal_note: boolean;
    body: string;
    attachments: { original_name: string; size_bytes: number; download_url: string }[];
    created_at: string | null;
}

interface DisputeDetail {
    id: number;
    dispute_number: string;
    status: string;
    status_label: string;
    is_terminal: boolean;
    reason_category: string;
    summary: string;
    description: string;
    escrow_amount_cents: number;
    buyer_refund_cents: number;
    seller_payout_cents: number;
    platform_fee_cents: number;
    resolution_type: string | null;
    resolution_label: string | null;
    resolution_note: string | null;
    target_url: string | null;
    target_label: string;
    buyer: { id: number; name: string; username: string | null };
    seller: { id: number; name: string; username: string | null };
    opener_name: string;
    assigned_agent_name: string | null;
    resolver_name: string | null;
    resolved_at: string | null;
    created_at: string | null;
    abilities: {
        can_post_evidence: boolean;
        can_mediate: boolean;
        can_resolve: boolean;
        can_withdraw: boolean;
    };
}

const DISPUTE_TONES: Record<string, string> = {
    open: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    under_review: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    escalated: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    resolved: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    closed: 'bg-muted text-muted-foreground border-border',
};

export default function DisputeShow({ panelContext, dispute, evidence }: { panelContext: Panel; dispute: DisputeDetail; evidence: EvidenceItem[] }) {
    const { formatUsd } = useCurrency();
    const [escalateNote, setEscalateNote] = useState('');
    const [showEscalate, setShowEscalate] = useState(false);

    const evidenceForm = useForm<{ body: string; is_internal_note: boolean; files: File[] }>({
        body: '',
        is_internal_note: false,
        files: [],
    });

    const resolveForm = useForm({
        resolution_type: 'partial_split',
        resolution_note: '',
        buyer_refund_dollars: (dispute.escrow_amount_cents / 200).toFixed(2),
    });

    const breadcrumbs: BreadcrumbItem[] =
        panelContext === 'member'
            ? [
                  { title: 'Disputes', href: '/disputes' },
                  { title: dispute.dispute_number, href: `/disputes/${dispute.id}` },
              ]
            : [
                  { title: 'Support Disputes', href: '/support/disputes' },
                  { title: dispute.dispute_number, href: `/disputes/${dispute.id}` },
              ];

    const postEvidence = (e: React.FormEvent) => {
        e.preventDefault();
        evidenceForm.post(route('disputes.evidence.store', dispute.id), {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => evidenceForm.reset(),
        });
    };

    const claimCase = () => {
        router.post(route('support.disputes.claim', dispute.id));
    };

    const escalateCase = (e: React.FormEvent) => {
        e.preventDefault();
        router.post(
            route('support.disputes.escalate', dispute.id),
            { note: escalateNote },
            {
                onSuccess: () => {
                    setShowEscalate(false);
                    setEscalateNote('');
                },
            },
        );
    };

    const settleDispute = (e: React.FormEvent) => {
        e.preventDefault();
        resolveForm.post(route('support.disputes.resolve', dispute.id), { preserveScroll: true });
    };

    const withdrawDispute = () => {
        router.post(route('disputes.withdraw', dispute.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel={panelContext}>
            <Head title={`Dispute ${dispute.dispute_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="space-y-2">
                        <Link
                            href={panelContext === 'member' ? route('disputes.index') : route('support.disputes.index')}
                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
                        >
                            <ArrowLeft className="size-3.5" />
                            Back to Disputes Queue
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-sm font-bold">{dispute.dispute_number}</span>
                            <WorkflowStatusBadge status={dispute.status} label={dispute.status_label} className={DISPUTE_TONES[dispute.status]} />
                            <Badge variant="outline">{dispute.reason_category.replaceAll('_', ' ')}</Badge>
                        </div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">{dispute.summary}</h1>
                        <p className="text-muted-foreground text-xs">
                            Opened by {dispute.opener_name} · {dispute.target_label}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {dispute.target_url && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={dispute.target_url}>
                                    <ExternalLink className="size-3.5" />
                                    Inspect Escrow Record
                                </Link>
                            </Button>
                        )}
                        {dispute.abilities.can_withdraw && (
                            <Button type="button" variant="outline" size="sm" onClick={withdrawDispute}>
                                <XCircle className="size-3.5" />
                                Withdraw Dispute
                            </Button>
                        )}
                    </div>
                </div>

                {/* Settlement Outcome Banner */}
                {dispute.status === 'resolved' && (
                    <Card className="border-emerald-500/35 bg-emerald-500/8">
                        <CardContent className="space-y-2 p-5 text-sm">
                            <div className="flex items-center gap-2 font-semibold text-emerald-700 dark:text-emerald-300">
                                <ShieldCheck className="size-5" />
                                Final Resolution: {dispute.resolution_label}
                            </div>
                            <p className="text-muted-foreground">{dispute.resolution_note}</p>
                            <div className="flex flex-wrap gap-6 pt-1 text-xs font-semibold">
                                <span>Buyer Refund: {formatUsd(dispute.buyer_refund_cents)}</span>
                                <span>Seller Release: {formatUsd(dispute.seller_payout_cents)}</span>
                                <span>Platform Fee: {formatUsd(dispute.platform_fee_cents)}</span>
                            </div>
                        </CardContent>
                    </Card>
                )}

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left: Evidence & Thread */}
                    <div className="space-y-6 lg:col-span-8">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-lg">Case Thread &amp; Evidence Log</CardTitle>
                                <CardDescription>Timestamped statements and private evidence shared during mediation.</CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4">
                                {evidence.map((item) => (
                                    <div
                                        key={item.id}
                                        className={`space-y-2 rounded-xl border p-4 text-sm ${
                                            item.is_internal_note ? 'border-amber-500/40 bg-amber-500/8' : ''
                                        }`}
                                    >
                                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                                            <div className="flex items-center gap-2">
                                                <span className="text-sm font-semibold">{item.author_name}</span>
                                                <Badge variant="outline" className="capitalize">
                                                    {item.author_role}
                                                </Badge>
                                                {item.is_internal_note && <Badge className="bg-amber-600 text-white">Staff Internal Note</Badge>}
                                            </div>
                                            {item.created_at && (
                                                <span className="text-muted-foreground">{new Date(item.created_at).toLocaleString()}</span>
                                            )}
                                        </div>

                                        <p className="leading-relaxed whitespace-pre-line">{item.body}</p>

                                        {item.attachments.length > 0 && (
                                            <div className="flex flex-wrap gap-2 pt-1">
                                                {item.attachments.map((file, idx) => (
                                                    <a
                                                        key={idx}
                                                        href={file.download_url}
                                                        className="bg-background hover:border-brand-500/40 inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs font-medium"
                                                    >
                                                        <Paperclip className="size-3.5" />
                                                        {file.original_name}
                                                        <Download className="size-3" />
                                                    </a>
                                                ))}
                                            </div>
                                        )}
                                    </div>
                                ))}

                                {dispute.abilities.can_post_evidence && (
                                    <form onSubmit={postEvidence} className="space-y-3 border-t pt-4">
                                        <Label htmlFor="evidence-body">Post Evidence or Mediation Response</Label>
                                        <Textarea
                                            id="evidence-body"
                                            rows={3}
                                            value={evidenceForm.data.body}
                                            onChange={(e) => evidenceForm.setData('body', e.target.value)}
                                            placeholder="Provide factual context, timestamps, repository links, or mediation updates..."
                                        />
                                        {evidenceForm.errors.body && <p className="text-xs text-rose-500">{evidenceForm.errors.body}</p>}

                                        <div className="flex flex-wrap items-center justify-between gap-3">
                                            <Input
                                                type="file"
                                                multiple
                                                className="max-w-xs text-xs"
                                                onChange={(e) => evidenceForm.setData('files', Array.from(e.target.files ?? []))}
                                            />

                                            {dispute.abilities.can_mediate && (
                                                <label className="flex items-center gap-2 text-xs font-medium">
                                                    <Checkbox
                                                        checked={evidenceForm.data.is_internal_note}
                                                        onCheckedChange={(v) => evidenceForm.setData('is_internal_note', Boolean(v))}
                                                    />
                                                    Staff-only internal note
                                                </label>
                                            )}
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={evidenceForm.processing}
                                            className="bg-brand-600 hover:bg-brand-700 text-white"
                                        >
                                            Submit Update
                                        </Button>
                                    </form>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right: Case Details & Support/Admin Controls */}
                    <div className="space-y-6 lg:col-span-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Lock className="text-brand-500 size-4" />
                                    Escrow Under Hold
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-3 text-sm">
                                <p className="font-display text-2xl font-extrabold text-amber-600 dark:text-amber-400">
                                    {formatUsd(dispute.escrow_amount_cents)}
                                </p>
                                <div className="text-muted-foreground space-y-1 border-t pt-3 text-xs">
                                    <p>
                                        Buyer: <span className="text-foreground font-medium">{dispute.buyer.name}</span>
                                    </p>
                                    <p>
                                        Seller: <span className="text-foreground font-medium">{dispute.seller.name}</span>
                                    </p>
                                    {dispute.assigned_agent_name && (
                                        <p>
                                            Mediator: <span className="text-foreground font-medium">{dispute.assigned_agent_name}</span>
                                        </p>
                                    )}
                                </div>
                            </CardContent>
                        </Card>

                        {dispute.abilities.can_mediate && (
                            <Card className="border-amber-500/30">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <UserCheck className="size-4 text-amber-500" />
                                        Support Mediation Tools
                                    </CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3 text-xs">
                                    <div className="flex flex-wrap gap-2">
                                        <Button type="button" size="sm" variant="outline" onClick={claimCase}>
                                            Claim Case
                                        </Button>
                                        {dispute.status !== 'escalated' && (
                                            <Button type="button" size="sm" variant="outline" onClick={() => setShowEscalate((v) => !v)}>
                                                <AlertTriangle className="size-3.5 text-amber-500" />
                                                Escalate to Admin
                                            </Button>
                                        )}
                                    </div>

                                    {showEscalate && (
                                        <form onSubmit={escalateCase} className="space-y-2 border-t pt-3">
                                            <Textarea
                                                rows={2}
                                                value={escalateNote}
                                                onChange={(e) => setEscalateNote(e.target.value)}
                                                placeholder="Summary for Senior Admin deciding binding settlement..."
                                            />
                                            <Button type="submit" size="sm" className="w-full">
                                                Confirm Escalation
                                            </Button>
                                        </form>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {dispute.abilities.can_resolve && (
                            <Card className="border-brand-500/35">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Gavel className="text-brand-500 size-4" />
                                        Binding Escrow Settlement
                                    </CardTitle>
                                    <CardDescription>Executes atomic gateway refund and double-entry ledger split.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={settleDispute} className="space-y-3 text-xs">
                                        <div className="space-y-1">
                                            <Label htmlFor="resolution_type" className="text-xs">
                                                Outcome
                                            </Label>
                                            <select
                                                id="resolution_type"
                                                value={resolveForm.data.resolution_type}
                                                onChange={(e) => resolveForm.setData('resolution_type', e.target.value)}
                                                className="border-input bg-background h-9 w-full rounded-md border px-2.5 text-xs"
                                            >
                                                <option value="partial_split">Partial Split Settlement</option>
                                                <option value="release_to_seller">Full Release to Seller</option>
                                                <option value="full_refund">Full Refund to Buyer</option>
                                            </select>
                                        </div>

                                        {resolveForm.data.resolution_type === 'partial_split' && (
                                            <div className="space-y-1">
                                                <Label htmlFor="buyer_refund_dollars" className="text-xs">
                                                    Buyer Refund Amount (USD, max &lt; {formatUsd(dispute.escrow_amount_cents)})
                                                </Label>
                                                <Input
                                                    id="buyer_refund_dollars"
                                                    type="number"
                                                    step="0.01"
                                                    min={1}
                                                    value={resolveForm.data.buyer_refund_dollars}
                                                    onChange={(e) => resolveForm.setData('buyer_refund_dollars', e.target.value)}
                                                />
                                                {resolveForm.errors.buyer_refund_dollars && (
                                                    <p className="text-rose-500">{resolveForm.errors.buyer_refund_dollars}</p>
                                                )}
                                            </div>
                                        )}

                                        <div className="space-y-1">
                                            <Label htmlFor="resolution_note" className="text-xs">
                                                Decision Rationale
                                            </Label>
                                            <Textarea
                                                id="resolution_note"
                                                rows={3}
                                                value={resolveForm.data.resolution_note}
                                                onChange={(e) => resolveForm.setData('resolution_note', e.target.value)}
                                                placeholder="Document evidence review and settlement allocation..."
                                            />
                                            {resolveForm.errors.resolution_note && (
                                                <p className="text-rose-500">{resolveForm.errors.resolution_note}</p>
                                            )}
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={resolveForm.processing}
                                            className="w-full bg-emerald-600 text-white hover:bg-emerald-700"
                                        >
                                            {resolveForm.processing ? 'Settling Ledger...' : 'Execute Final Settlement'}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
