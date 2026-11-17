import { Reveal } from '@/components/motion';
import { ReviewCard, ReviewFormCard, type ReviewItem } from '@/components/reviews/review-components';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    CalendarPlus,
    CheckCircle2,
    Clock,
    Download,
    FileText,
    Gavel,
    Lock,
    MessagesSquare,
    PackageCheck,
    RefreshCw,
    RotateCcw,
    Send,
    ShieldCheck,
    Upload,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface RequirementSpec {
    id: number;
    question: string;
    type: 'free_text' | 'multiple_choice' | 'file' | 'url';
    options: string[] | null;
    allow_multiple: boolean;
    is_required: boolean;
}

interface OrderWorkspaceProps {
    order: {
        id: number;
        order_number: string;
        status: string;
        status_label: string;
        is_active: boolean;
        is_terminal: boolean;
        role: 'buyer' | 'seller' | 'staff';
        gig: {
            id: number;
            title: string;
            slug: string | null;
            seller_username: string | null;
            cover_url: string | null;
        };
        buyer: { id: number; name: string; username: string | null; avatar: string | null; country_code: string | null };
        seller: { id: number; name: string; username: string | null; avatar: string | null; country_code: string | null };
        package: {
            tier: string;
            name: string;
            description: string;
            delivery_days: number;
            extra_days: number;
            revisions_allowed: number | null;
            revisions_used: number;
            has_remaining_revisions: boolean;
        };
        financials: {
            unit_price_cents: number;
            extras_cents: number;
            subtotal_cents: number;
            buyer_fee_cents: number;
            seller_commission_cents: number;
            seller_net_cents: number;
            total_cents: number;
            currency: string;
            payment_status: string | null;
            payment_status_label: string | null;
            gateway: string | null;
            invoice_id?: number | null;
            invoice_number?: string | null;
        };
        extras_snapshot: { id: number; title: string; price_cents: number; extra_days: number }[];
        requirements_snapshot: RequirementSpec[];
        requirement_answers: {
            id: number;
            question: string;
            type: string;
            answer_text: string | null;
            answer_json: string[] | null;
            file_name: string | null;
            file_size_bytes: number | null;
            download_url: string | null;
        }[];
        deliveries: {
            id: number;
            version: number;
            message: string;
            is_final: boolean;
            created_at: string | null;
            files: { original_name: string; size_bytes: number; mime_type: string; download_url: string }[];
        }[];
        revisions: { id: number; reason: string; created_at: string | null }[];
        extension_requests: {
            id: number;
            extra_days: number;
            reason: string;
            status: string;
            is_pending: boolean;
            created_at: string | null;
        }[];
        cancellation_requests: {
            id: number;
            requested_by: number;
            requester_name: string;
            reason: string;
            status: string;
            is_pending: boolean;
            can_respond: boolean;
            created_at: string | null;
        }[];
        events: { id: number; type: string; summary: string; actor_name: string | null; created_at: string | null }[];
        dates: {
            paid_at: string | null;
            requirements_submitted_at: string | null;
            started_at: string | null;
            due_at: string | null;
            delivered_at: string | null;
            auto_complete_at: string | null;
            completed_at: string | null;
            cancelled_at: string | null;
            created_at: string | null;
        };
        cancellation_reason: string | null;
        dispute?: { id: number; dispute_number: string; status: string; status_label: string } | null;
        reviews?: ReviewItem[];
        abilities: {
            can_pay: boolean;
            can_cancel_unpaid: boolean;
            can_submit_requirements: boolean;
            can_deliver: boolean;
            can_accept: boolean;
            can_request_revision: boolean;
            can_request_extension: boolean;
            can_request_cancellation: boolean;
            can_review?: boolean;
            can_open_dispute?: boolean;
        };
    };
}

const PROGRESS_STEPS = [
    { key: 'pending_payment', label: 'Payment' },
    { key: 'requirements_pending', label: 'Requirements' },
    { key: 'in_progress', label: 'In Progress' },
    { key: 'delivered', label: 'Delivered' },
    { key: 'completed', label: 'Completed' },
];

function money(cents: number): string {
    return `$${(cents / 100).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
}

function stepIndexFor(status: string): number {
    if (status === 'revision_requested') return 2;
    return PROGRESS_STEPS.findIndex((s) => s.key === status);
}

export default function OrderWorkspace({ order }: OrderWorkspaceProps) {
    const getInitials = useInitials();
    const [busy, setBusy] = useState(false);

    // Requirements form state
    const [reqTexts, setReqTexts] = useState<Record<number, string>>({});
    const [reqOptions, setReqOptions] = useState<Record<number, string[]>>({});
    const [reqFiles, setReqFiles] = useState<Record<number, File | null>>({});

    // Dispute form state
    const [showDisputeForm, setShowDisputeForm] = useState(false);
    const [disputeCategory, setDisputeCategory] = useState('quality_issue');
    const [disputeSummary, setDisputeSummary] = useState('');
    const [disputeDesc, setDisputeDesc] = useState('');
    const [disputeFiles, setDisputeFiles] = useState<File[]>([]);

    // Delivery form state
    const [deliveryMessage, setDeliveryMessage] = useState('');
    const [deliveryFiles, setDeliveryFiles] = useState<File[]>([]);

    // Revision / Extension / Cancellation panels
    const [showRevisionForm, setShowRevisionForm] = useState(false);
    const [revisionReason, setRevisionReason] = useState('');
    const [showExtensionForm, setShowExtensionForm] = useState(false);
    const [extDays, setExtDays] = useState('2');
    const [extReason, setExtReason] = useState('');
    const [showCancelForm, setShowCancelForm] = useState(false);
    const [cancelReason, setCancelReason] = useState('');

    const currentStepIdx = stepIndexFor(order.status);
    const backHref =
        order.role === 'staff'
            ? route('support.users.show', order.buyer.id)
            : order.role === 'seller'
              ? route('seller.orders.index')
              : route('orders.index');
    const counterparty = order.role === 'seller' ? order.buyer : order.seller;

    const toggleChoice = (reqId: number, opt: string, allowMultiple: boolean) => {
        setReqOptions((prev) => {
            const existing = prev[reqId] ?? [];
            if (!allowMultiple) {
                return { ...prev, [reqId]: [opt] };
            }
            return {
                ...prev,
                [reqId]: existing.includes(opt) ? existing.filter((x) => x !== opt) : [...existing, opt],
            };
        });
    };

    const submitRequirements = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);

        const payload = new FormData();
        for (const req of order.requirements_snapshot) {
            const text = reqTexts[req.id];
            if (text) payload.append(`answers[${req.id}][text]`, text);
            const opts = reqOptions[req.id] ?? [];
            opts.forEach((o, i) => payload.append(`answers[${req.id}][options][${i}]`, o));
            const file = reqFiles[req.id];
            if (file) payload.append(`answers[${req.id}][file]`, file);
        }

        router.post(route('orders.requirements.store', order.id), payload, {
            forceFormData: true,
            onFinish: () => setBusy(false),
        });
    };

    const submitDelivery = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);

        const payload = new FormData();
        payload.append('message', deliveryMessage);
        deliveryFiles.forEach((file, idx) => payload.append(`files[${idx}]`, file));

        router.post(route('orders.deliver', order.id), payload, {
            forceFormData: true,
            onSuccess: () => {
                setDeliveryMessage('');
                setDeliveryFiles([]);
            },
            onFinish: () => setBusy(false),
        });
    };

    const acceptDelivery = () => {
        if (busy) return;
        setBusy(true);
        router.post(route('orders.accept', order.id), {}, { onFinish: () => setBusy(false) });
    };

    const submitRevision = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        router.post(
            route('orders.revisions.store', order.id),
            { reason: revisionReason },
            {
                onSuccess: () => {
                    setShowRevisionForm(false);
                    setRevisionReason('');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const submitExtension = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        router.post(
            route('orders.extensions.store', order.id),
            { extra_days: Number(extDays), reason: extReason },
            {
                onSuccess: () => {
                    setShowExtensionForm(false);
                    setExtReason('');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const submitCancellation = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        router.post(
            route('orders.cancellations.store', order.id),
            { reason: cancelReason },
            {
                onSuccess: () => {
                    setShowCancelForm(false);
                    setCancelReason('');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    const submitDispute = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        router.post(
            route('orders.disputes.store', order.id),
            {
                reason_category: disputeCategory,
                summary: disputeSummary,
                description: disputeDesc,
                files: disputeFiles,
            },
            {
                forceFormData: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    const pendingExtension = order.extension_requests.find((r) => r.is_pending);
    const pendingCancellation = order.cancellation_requests.find((r) => r.is_pending);

    return (
        <AppLayout
            breadcrumbs={
                order.role === 'staff'
                    ? [
                          { title: 'Support Desk', href: '/support' },
                          { title: `Inspect ${order.order_number}`, href: `/support/orders/${order.id}` },
                      ]
                    : [
                          { title: order.role === 'seller' ? 'Seller Orders' : 'My Orders', href: backHref },
                          { title: order.order_number, href: route('orders.show', order.id) },
                      ]
            }
            panel={order.role === 'staff' ? 'support' : 'member'}
        >
            <Head title={`Order ${order.order_number}`} />

            <div className="space-y-6 p-6">
                {order.role === 'staff' && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/35 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-200">
                        <span className="font-semibold">
                            Read-Only Support Inspection · Order {order.order_number} ({order.buyer.name} &amp; {order.seller.name})
                        </span>
                        <div className="flex items-center gap-3">
                            <Link href={route('support.users.show', order.buyer.id)} className="underline">
                                Buyer 360°
                            </Link>
                            <Link href={route('support.users.show', order.seller.id)} className="underline">
                                Seller 360°
                            </Link>
                        </div>
                    </div>
                )}
                {/* Header & Stepper */}
                <Reveal>
                    <Card className="border-border/80">
                        <CardContent className="space-y-5 p-6">
                            <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                                <div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <span className="text-muted-foreground font-mono text-xs font-semibold">{order.order_number}</span>
                                        <Badge variant="secondary">{order.status_label}</Badge>
                                        {order.financials.payment_status_label && (
                                            <Badge variant="outline" className="gap-1 border-emerald-500/40 text-emerald-600 dark:text-emerald-400">
                                                <Lock className="size-3" /> Escrow: {order.financials.payment_status_label}
                                            </Badge>
                                        )}
                                        {order.financials.invoice_id && (
                                            <a
                                                href={route('invoices.download', order.financials.invoice_id)}
                                                className="border-border hover:border-brand-500/50 inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-xs font-medium transition-colors"
                                            >
                                                <Download className="size-3" />
                                                {order.financials.invoice_number ?? 'Invoice PDF'}
                                            </a>
                                        )}
                                    </div>
                                    <h1 className="font-display mt-1.5 text-xl font-bold sm:text-2xl">{order.gig.title}</h1>
                                </div>

                                <div className="text-left sm:text-right">
                                    <p className="font-display text-2xl font-extrabold">
                                        {money(order.role === 'seller' ? order.financials.seller_net_cents : order.financials.total_cents)}
                                    </p>
                                    <p className="text-muted-foreground text-xs">
                                        {order.role === 'seller' ? 'Your net escrow payout' : 'Total held in escrow'}
                                    </p>
                                </div>
                            </div>

                            {order.dispute && (
                                <div className="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/35 bg-amber-500/10 p-4 text-sm">
                                    <div className="flex items-center gap-2.5 text-amber-800 dark:text-amber-200">
                                        <Gavel className="size-5 shrink-0" />
                                        <div>
                                            <p className="font-semibold">
                                                Dispute Active: {order.dispute.dispute_number} ({order.dispute.status_label})
                                            </p>
                                            <p className="text-xs opacity-90">Escrow is frozen safely while Support/Admin review the evidence.</p>
                                        </div>
                                    </div>
                                    <Button size="sm" asChild className="bg-amber-600 text-white hover:bg-amber-700">
                                        <Link href={route('disputes.show', order.dispute.id)}>Open Case Room</Link>
                                    </Button>
                                </div>
                            )}

                            {order.status === 'cancelled' ? (
                                <div className="flex items-start gap-3 rounded-xl border border-rose-500/30 bg-rose-500/10 p-4 text-sm text-rose-700 dark:text-rose-300">
                                    <XCircle className="mt-0.5 size-5 shrink-0" />
                                    <div>
                                        <p className="font-semibold">This order was cancelled.</p>
                                        {order.cancellation_reason && <p className="mt-0.5 text-xs opacity-90">{order.cancellation_reason}</p>}
                                    </div>
                                </div>
                            ) : (
                                <div className="grid grid-cols-5 gap-2 border-t pt-4">
                                    {PROGRESS_STEPS.map((step, idx) => {
                                        const done = currentStepIdx > idx || order.status === 'completed';
                                        const active = currentStepIdx === idx && order.status !== 'completed';
                                        return (
                                            <div key={step.key} className="space-y-1.5 text-center">
                                                <div
                                                    className={cn(
                                                        'mx-auto h-1.5 rounded-full transition-colors',
                                                        done ? 'bg-emerald-500' : active ? 'bg-brand-600' : 'bg-muted',
                                                    )}
                                                />
                                                <p
                                                    className={cn(
                                                        'text-[11px] font-semibold',
                                                        done
                                                            ? 'text-emerald-600 dark:text-emerald-400'
                                                            : active
                                                              ? 'text-brand-600 dark:text-brand-400'
                                                              : 'text-muted-foreground',
                                                    )}
                                                >
                                                    {step.label}
                                                </p>
                                            </div>
                                        );
                                    })}
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </Reveal>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left Workspace Actions & Feed */}
                    <div className="space-y-6 lg:col-span-8">
                        {/* Pending Payment Action */}
                        {order.abilities.can_pay && (
                            <Card className="border-amber-500/40 bg-amber-500/5">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div>
                                        <h2 className="font-display text-base font-bold">Payment Required to Start Escrow</h2>
                                        <p className="text-muted-foreground text-xs">
                                            Complete checkout payment so the seller can receive your brief and begin working.
                                        </p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {order.abilities.can_cancel_unpaid && (
                                            <Button
                                                variant="outline"
                                                size="sm"
                                                disabled={busy}
                                                onClick={() => router.post(route('orders.cancel-unpaid', order.id))}
                                            >
                                                Cancel
                                            </Button>
                                        )}
                                        <Button size="sm" className="bg-brand-600 text-white" asChild>
                                            <Link href={route('orders.pay', order.id)}>Complete Payment ({money(order.financials.total_cents)})</Link>
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {/* Pending Extension Banner (Buyer Action) */}
                        {pendingExtension && order.role === 'buyer' && (
                            <Card className="border-amber-500/40 bg-amber-500/5">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="space-y-1">
                                        <p className="font-display text-sm font-bold">
                                            Seller requested +{pendingExtension.extra_days} extra delivery day(s)
                                        </p>
                                        <p className="text-muted-foreground text-xs">{pendingExtension.reason}</p>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            disabled={busy}
                                            onClick={() =>
                                                router.post(
                                                    route('orders.extensions.respond', {
                                                        order: order.id,
                                                        extensionRequest: pendingExtension.id,
                                                    }),
                                                    { decision: 'decline' },
                                                )
                                            }
                                        >
                                            Decline
                                        </Button>
                                        <Button
                                            size="sm"
                                            className="bg-brand-600 text-white"
                                            disabled={busy}
                                            onClick={() =>
                                                router.post(
                                                    route('orders.extensions.respond', {
                                                        order: order.id,
                                                        extensionRequest: pendingExtension.id,
                                                    }),
                                                    { decision: 'accept' },
                                                )
                                            }
                                        >
                                            Approve +{pendingExtension.extra_days}d
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {/* Pending Mutual Cancellation Banner */}
                        {pendingCancellation && (
                            <Card className="border-rose-500/40 bg-rose-500/5">
                                <CardContent className="flex flex-col justify-between gap-4 p-5 sm:flex-row sm:items-center">
                                    <div className="space-y-1">
                                        <p className="font-display inline-flex items-center gap-1.5 text-sm font-bold">
                                            <AlertTriangle className="size-4 text-rose-500" />
                                            {pendingCancellation.requester_name} requested mutual cancellation
                                        </p>
                                        <p className="text-muted-foreground text-xs">{pendingCancellation.reason}</p>
                                    </div>
                                    {pendingCancellation.can_respond ? (
                                        <div className="flex items-center gap-2">
                                            <Button
                                                size="sm"
                                                variant="outline"
                                                disabled={busy}
                                                onClick={() =>
                                                    router.post(
                                                        route('orders.cancellations.respond', {
                                                            order: order.id,
                                                            cancellationRequest: pendingCancellation.id,
                                                        }),
                                                        { decision: 'decline' },
                                                    )
                                                }
                                            >
                                                Decline
                                            </Button>
                                            <Button
                                                size="sm"
                                                variant="destructive"
                                                disabled={busy}
                                                onClick={() =>
                                                    router.post(
                                                        route('orders.cancellations.respond', {
                                                            order: order.id,
                                                            cancellationRequest: pendingCancellation.id,
                                                        }),
                                                        { decision: 'accept' },
                                                    )
                                                }
                                            >
                                                Accept &amp; Refund Escrow
                                            </Button>
                                        </div>
                                    ) : (
                                        <Badge variant="outline">Awaiting counterparty response</Badge>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* Buyer Requirements Intake Form */}
                        {order.abilities.can_submit_requirements && (
                            <Card className="border-brand-500/40">
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">Submit Project Requirements</CardTitle>
                                    <CardDescription>Answer the seller&apos;s intake questions so the delivery timer can start.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitRequirements} className="space-y-5">
                                        {order.requirements_snapshot.map((req, idx) => (
                                            <div key={req.id} className="space-y-2 rounded-xl border p-4">
                                                <Label className="text-sm font-semibold">
                                                    {idx + 1}. {req.question} {req.is_required && <span className="text-rose-500">*</span>}
                                                </Label>

                                                {req.type === 'free_text' && (
                                                    <Textarea
                                                        rows={3}
                                                        required={req.is_required}
                                                        value={reqTexts[req.id] ?? ''}
                                                        onChange={(e) => setReqTexts({ ...reqTexts, [req.id]: e.target.value })}
                                                        placeholder="Write your response..."
                                                    />
                                                )}

                                                {req.type === 'url' && (
                                                    <Input
                                                        type="url"
                                                        required={req.is_required}
                                                        value={reqTexts[req.id] ?? ''}
                                                        onChange={(e) => setReqTexts({ ...reqTexts, [req.id]: e.target.value })}
                                                        placeholder="https://..."
                                                    />
                                                )}

                                                {req.type === 'multiple_choice' && (
                                                    <div className="space-y-2 pt-1">
                                                        {(req.options ?? []).map((opt) => {
                                                            const checked = (reqOptions[req.id] ?? []).includes(opt);
                                                            return (
                                                                <label key={opt} className="flex cursor-pointer items-center gap-2 text-sm">
                                                                    <Checkbox
                                                                        checked={checked}
                                                                        onCheckedChange={() => toggleChoice(req.id, opt, req.allow_multiple)}
                                                                    />
                                                                    <span>{opt}</span>
                                                                </label>
                                                            );
                                                        })}
                                                    </div>
                                                )}

                                                {req.type === 'file' && (
                                                    <Input
                                                        type="file"
                                                        required={req.is_required}
                                                        onChange={(e) =>
                                                            setReqFiles({
                                                                ...reqFiles,
                                                                [req.id]: e.target.files?.[0] ?? null,
                                                            })
                                                        }
                                                    />
                                                )}
                                            </div>
                                        ))}

                                        <Button type="submit" disabled={busy} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Send className="size-4" /> Submit Requirements &amp; Start Timer
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}

                        {/* Buyer Accept / Request Revision Panel */}
                        {(order.abilities.can_accept || order.abilities.can_request_revision) && (
                            <Card className="border-emerald-500/40 bg-emerald-500/5">
                                <CardContent className="space-y-4 p-5">
                                    <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                                        <div>
                                            <h2 className="font-display inline-flex items-center gap-2 text-base font-bold">
                                                <PackageCheck className="size-5 text-emerald-500" /> Delivery Ready for Your Review
                                            </h2>
                                            <p className="text-muted-foreground text-xs">
                                                Inspect the deliverables below. Accept to release escrow to the seller, or request a revision.
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {order.abilities.can_request_revision && (
                                                <Button
                                                    type="button"
                                                    variant="outline"
                                                    size="sm"
                                                    disabled={busy}
                                                    onClick={() => setShowRevisionForm((v) => !v)}
                                                >
                                                    <RotateCcw className="size-3.5" /> Request Revision
                                                </Button>
                                            )}
                                            {order.abilities.can_accept && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={busy}
                                                    onClick={acceptDelivery}
                                                    className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                >
                                                    <CheckCircle2 className="size-4" /> Approve &amp; Complete Order
                                                </Button>
                                            )}
                                        </div>
                                    </div>

                                    {showRevisionForm && (
                                        <form onSubmit={submitRevision} className="space-y-3 border-t pt-4">
                                            <Label>What needs to be revised? (min 15 chars)</Label>
                                            <Textarea
                                                rows={3}
                                                required
                                                minLength={15}
                                                value={revisionReason}
                                                onChange={(e) => setRevisionReason(e.target.value)}
                                                placeholder="Describe specific changes clearly..."
                                            />
                                            <div className="flex justify-end gap-2">
                                                <Button type="button" variant="ghost" size="sm" onClick={() => setShowRevisionForm(false)}>
                                                    Cancel
                                                </Button>
                                                <Button type="submit" size="sm" disabled={busy}>
                                                    Submit Revision Request
                                                </Button>
                                            </div>
                                        </form>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {/* Seller Delivery Submission Card */}
                        {order.abilities.can_deliver && (
                            <Card className="border-brand-500/40">
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">
                                        {order.status === 'revision_requested' ? 'Submit Revised Delivery' : 'Deliver Completed Work'}
                                    </CardTitle>
                                    <CardDescription>
                                        Attach deliverables privately (up to 5 files, max 25MB each) and explain what was completed.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form onSubmit={submitDelivery} className="space-y-4">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="delivery_msg">Delivery Summary Note *</Label>
                                            <Textarea
                                                id="delivery_msg"
                                                rows={4}
                                                required
                                                minLength={20}
                                                value={deliveryMessage}
                                                onChange={(e) => setDeliveryMessage(e.target.value)}
                                                placeholder="Summarize everything delivered, access instructions, or next steps..."
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="delivery_files">Deliverable Files (optional)</Label>
                                            <Input
                                                id="delivery_files"
                                                type="file"
                                                multiple
                                                onChange={(e) => setDeliveryFiles(Array.from(e.target.files ?? []).slice(0, 5))}
                                            />
                                        </div>
                                        <Button type="submit" disabled={busy} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <Upload className="size-4" /> Submit Delivery
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}

                        {/* Deliveries History */}
                        {order.deliveries.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">Deliveries ({order.deliveries.length})</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {order.deliveries.map((del) => (
                                        <div key={del.id} className="space-y-3 rounded-xl border p-4">
                                            <div className="flex items-center justify-between">
                                                <div className="flex items-center gap-2">
                                                    <Badge variant="secondary">Delivery v{del.version}</Badge>
                                                    {del.is_final && <Badge className="bg-emerald-600 text-white">Latest</Badge>}
                                                </div>
                                                {del.created_at && (
                                                    <span className="text-muted-foreground text-xs">{new Date(del.created_at).toLocaleString()}</span>
                                                )}
                                            </div>
                                            <p className="text-sm leading-relaxed whitespace-pre-line">{del.message}</p>
                                            {del.files.length > 0 && (
                                                <div className="flex flex-wrap gap-2 pt-1">
                                                    {del.files.map((file, idx) => (
                                                        <a
                                                            key={idx}
                                                            href={file.download_url}
                                                            className="border-border hover:border-brand-500/50 inline-flex items-center gap-2 rounded-lg border px-3 py-1.5 text-xs font-medium transition-colors"
                                                        >
                                                            <Download className="text-brand-500 size-3.5" />
                                                            {file.original_name}
                                                        </a>
                                                    ))}
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Submitted Brief Answers */}
                        {order.requirement_answers.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">Project Brief &amp; Requirements</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {order.requirement_answers.map((ans, idx) => (
                                        <div key={ans.id} className="space-y-1 border-b pb-3 last:border-none last:pb-0">
                                            <p className="text-muted-foreground text-xs font-semibold">
                                                Q{idx + 1}. {ans.question}
                                            </p>
                                            {ans.answer_text && <p className="text-sm">{ans.answer_text}</p>}
                                            {ans.answer_json && ans.answer_json.length > 0 && (
                                                <div className="flex flex-wrap gap-1.5 pt-1">
                                                    {ans.answer_json.map((o) => (
                                                        <Badge key={o} variant="secondary">
                                                            {o}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            )}
                                            {ans.download_url && (
                                                <a
                                                    href={ans.download_url}
                                                    className="text-brand-600 dark:text-brand-400 inline-flex items-center gap-1.5 text-xs font-medium hover:underline"
                                                >
                                                    <FileText className="size-3.5" /> {ans.file_name}
                                                </a>
                                            )}
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Revision History */}
                        {order.revisions.length > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">Revision Log ({order.revisions.length})</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {order.revisions.map((rev) => (
                                        <div key={rev.id} className="rounded-xl border border-orange-500/30 bg-orange-500/5 p-3.5 text-sm">
                                            <p>{rev.reason}</p>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {/* Secondary Actions (Extension & Mutual Cancellation) */}
                        {(order.abilities.can_request_extension || order.abilities.can_request_cancellation) && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-sm font-bold tracking-wider uppercase">Order Controls</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="flex flex-wrap gap-2">
                                        {order.abilities.can_request_extension && !pendingExtension && (
                                            <Button type="button" variant="outline" size="sm" onClick={() => setShowExtensionForm((v) => !v)}>
                                                <CalendarPlus className="size-4" /> Request Deadline Extension
                                            </Button>
                                        )}
                                        {order.abilities.can_request_cancellation && !pendingCancellation && (
                                            <Button type="button" variant="outline" size="sm" onClick={() => setShowCancelForm((v) => !v)}>
                                                <XCircle className="size-4" /> Request Mutual Cancellation
                                            </Button>
                                        )}
                                    </div>

                                    {showExtensionForm && (
                                        <form onSubmit={submitExtension} className="space-y-3 rounded-xl border p-4">
                                            <div className="grid gap-3 sm:grid-cols-3">
                                                <div>
                                                    <Label>Extra Days</Label>
                                                    <Input
                                                        type="number"
                                                        min={1}
                                                        max={30}
                                                        value={extDays}
                                                        onChange={(e) => setExtDays(e.target.value)}
                                                    />
                                                </div>
                                                <div className="sm:col-span-2">
                                                    <Label>Reason</Label>
                                                    <Input
                                                        required
                                                        minLength={10}
                                                        value={extReason}
                                                        onChange={(e) => setExtReason(e.target.value)}
                                                        placeholder="Explain why additional delivery time is needed..."
                                                    />
                                                </div>
                                            </div>
                                            <Button type="submit" size="sm" disabled={busy}>
                                                Send Extension Request
                                            </Button>
                                        </form>
                                    )}

                                    {showCancelForm && (
                                        <form onSubmit={submitCancellation} className="space-y-3 rounded-xl border p-4">
                                            <Label>Cancellation Reason (min 15 chars)</Label>
                                            <Textarea
                                                rows={2}
                                                required
                                                minLength={15}
                                                value={cancelReason}
                                                onChange={(e) => setCancelReason(e.target.value)}
                                                placeholder="State why both parties should cancel & refund this order..."
                                            />
                                            <Button type="submit" size="sm" variant="destructive" disabled={busy}>
                                                Send Cancellation Request
                                            </Button>
                                        </form>
                                    )}
                                </CardContent>
                            </Card>
                        )}

                        {order.abilities.can_review && <ReviewFormCard postUrl={route('orders.reviews.store', order.id)} />}

                        {(order.reviews?.length ?? 0) > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="font-display text-lg">Order Feedback &amp; Reviews</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {order.reviews!.map((rev) => (
                                        <ReviewCard key={rev.id} review={rev} />
                                    ))}
                                </CardContent>
                            </Card>
                        )}

                        {order.abilities.can_open_dispute && (
                            <Card className="border-amber-500/25">
                                <CardHeader className="flex flex-row items-center justify-between gap-2">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <Gavel className="size-4 text-amber-500" />
                                            Need Resolution Center?
                                        </CardTitle>
                                        <CardDescription>Open a formal dispute to freeze escrow and request Support mediation.</CardDescription>
                                    </div>
                                    <Button type="button" size="sm" variant="outline" onClick={() => setShowDisputeForm((v) => !v)}>
                                        {showDisputeForm ? 'Close Form' : 'Open Dispute'}
                                    </Button>
                                </CardHeader>
                                {showDisputeForm && (
                                    <CardContent>
                                        <form onSubmit={submitDispute} className="space-y-3 text-sm">
                                            <div className="space-y-1">
                                                <Label htmlFor="order-dispute-cat" className="text-xs">
                                                    Dispute Category
                                                </Label>
                                                <select
                                                    id="order-dispute-cat"
                                                    value={disputeCategory}
                                                    onChange={(e) => setDisputeCategory(e.target.value)}
                                                    className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                                >
                                                    <option value="quality_issue">Deliverable Quality Issue</option>
                                                    <option value="late_delivery">Missed Deadline / Late Delivery</option>
                                                    <option value="scope_mismatch">Scope Mismatch</option>
                                                    <option value="unresponsive">Unresponsive Counterparty</option>
                                                    <option value="other">Other</option>
                                                </select>
                                            </div>
                                            <div className="space-y-1">
                                                <Label htmlFor="order-dispute-summary" className="text-xs">
                                                    Case Headline
                                                </Label>
                                                <Input
                                                    id="order-dispute-summary"
                                                    value={disputeSummary}
                                                    onChange={(e) => setDisputeSummary(e.target.value)}
                                                    placeholder="Brief summary of the dispute..."
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label htmlFor="order-dispute-desc" className="text-xs">
                                                    Detailed Statement &amp; Requested Outcome
                                                </Label>
                                                <Textarea
                                                    id="order-dispute-desc"
                                                    rows={3}
                                                    value={disputeDesc}
                                                    onChange={(e) => setDisputeDesc(e.target.value)}
                                                    placeholder="Include dates, missed deliverables, and requested settlement..."
                                                />
                                            </div>
                                            <Input
                                                type="file"
                                                multiple
                                                className="text-xs"
                                                onChange={(e) => setDisputeFiles(Array.from(e.target.files ?? []))}
                                            />
                                            <Button type="submit" size="sm" variant="destructive" disabled={busy}>
                                                Submit Dispute &amp; Hold Escrow
                                            </Button>
                                        </form>
                                    </CardContent>
                                )}
                            </Card>
                        )}

                        {/* Activity Timeline */}
                        <Card>
                            <CardHeader>
                                <CardTitle className="font-display text-lg">Activity Timeline</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <ol className="space-y-3">
                                    {order.events.map((ev) => (
                                        <li
                                            key={ev.id}
                                            className="flex items-start justify-between gap-4 border-b pb-3 text-xs last:border-none last:pb-0"
                                        >
                                            <div>
                                                <p className="text-foreground font-medium">{ev.summary}</p>
                                                {ev.actor_name && <p className="text-muted-foreground">By {ev.actor_name}</p>}
                                            </div>
                                            {ev.created_at && (
                                                <span className="text-muted-foreground shrink-0">{new Date(ev.created_at).toLocaleString()}</span>
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right Sidebar Summary */}
                    <div className="space-y-6 lg:col-span-4">
                        <Card className="sticky top-24">
                            <CardContent className="space-y-5 p-5">
                                {order.gig.cover_url && (
                                    <img
                                        src={order.gig.cover_url}
                                        alt={order.gig.title}
                                        className="aspect-[1280/769] w-full rounded-xl object-cover"
                                    />
                                )}

                                {/* Counterparty */}
                                <div className="flex items-center justify-between gap-3 border-b pb-4">
                                    <div className="flex min-w-0 items-center gap-3">
                                        <Avatar className="size-10">
                                            <AvatarImage src={counterparty.avatar ?? undefined} />
                                            <AvatarFallback>{getInitials(counterparty.name)}</AvatarFallback>
                                        </Avatar>
                                        <div className="min-w-0">
                                            <p className="text-muted-foreground text-[11px] tracking-wider uppercase">
                                                {order.role === 'seller' ? 'Buyer' : 'Seller'}
                                            </p>
                                            <p className="truncate text-sm font-bold">{counterparty.name}</p>
                                        </div>
                                    </div>
                                    {order.role !== 'staff' && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.post(route('inbox.start'), {
                                                    recipient_id: counterparty.id,
                                                    gig_id: order.gig.id,
                                                })
                                            }
                                        >
                                            <MessagesSquare className="size-3.5" /> Message
                                        </Button>
                                    )}
                                </div>

                                {/* Timing */}
                                <div className="space-y-2 text-xs">
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground inline-flex items-center gap-1.5">
                                            <Clock className="size-3.5" /> Delivery Window
                                        </span>
                                        <span className="font-semibold">{order.package.delivery_days + order.package.extra_days} day(s)</span>
                                    </div>
                                    <div className="flex items-center justify-between">
                                        <span className="text-muted-foreground inline-flex items-center gap-1.5">
                                            <RefreshCw className="size-3.5" /> Revisions Used
                                        </span>
                                        <span className="font-semibold">
                                            {order.package.revisions_used} /{' '}
                                            {order.package.revisions_allowed === null ? '∞' : order.package.revisions_allowed}
                                        </span>
                                    </div>
                                    {order.dates.due_at && (
                                        <div className="flex items-center justify-between">
                                            <span className="text-muted-foreground">Target Due Date</span>
                                            <span className="font-semibold">{new Date(order.dates.due_at).toLocaleDateString()}</span>
                                        </div>
                                    )}
                                    {order.dates.auto_complete_at && order.status === 'delivered' && (
                                        <div className="flex items-center justify-between text-emerald-600 dark:text-emerald-400">
                                            <span>Auto-Completes On</span>
                                            <span className="font-semibold">{new Date(order.dates.auto_complete_at).toLocaleDateString()}</span>
                                        </div>
                                    )}
                                </div>

                                {/* Financials Snapshot */}
                                <div className="space-y-2 border-t pt-4 text-xs">
                                    <p className="font-display text-muted-foreground font-bold tracking-wider uppercase">Escrow Breakdown</p>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Package ({order.package.name})</span>
                                        <span>{money(order.financials.unit_price_cents)}</span>
                                    </div>
                                    {order.financials.extras_cents > 0 && (
                                        <div className="flex justify-between">
                                            <span className="text-muted-foreground">Selected Extras</span>
                                            <span>{money(order.financials.extras_cents)}</span>
                                        </div>
                                    )}
                                    {order.role === 'seller' ? (
                                        <>
                                            <div className="flex justify-between text-rose-600 dark:text-rose-400">
                                                <span>Marketplace Commission</span>
                                                <span>-{money(order.financials.seller_commission_cents)}</span>
                                            </div>
                                            <div className="flex justify-between border-t pt-2 text-sm font-extrabold">
                                                <span>Seller Net</span>
                                                <span>{money(order.financials.seller_net_cents)}</span>
                                            </div>
                                        </>
                                    ) : (
                                        <>
                                            <div className="flex justify-between">
                                                <span className="text-muted-foreground">Buyer Service Fee</span>
                                                <span>{money(order.financials.buyer_fee_cents)}</span>
                                            </div>
                                            <div className="flex justify-between border-t pt-2 text-sm font-extrabold">
                                                <span>Total Escrow</span>
                                                <span>{money(order.financials.total_cents)}</span>
                                            </div>
                                        </>
                                    )}
                                </div>

                                <div className="text-muted-foreground bg-muted/50 flex items-center gap-2 rounded-lg p-2.5 text-[11px]">
                                    <ShieldCheck className="size-4 shrink-0 text-emerald-500" />
                                    <span>Protected by immutable double-entry escrow ledger.</span>
                                </div>

                                {order.role !== 'staff' && (
                                    <Button variant="outline" size="sm" asChild className="w-full">
                                        <Link href={`${route('tickets.index')}?order_id=${order.id}`}>Need Help? Open Support Ticket</Link>
                                    </Button>
                                )}
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
