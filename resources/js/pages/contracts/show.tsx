import { WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { ReviewCard, ReviewFormCard } from '@/components/reviews/review-components';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useInitials } from '@/hooks/use-initials';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { formatMoneyCents, type ContractMilestoneItem, type ContractWorkspace, type TimesheetEntry } from '@/types/job';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Clock,
    Download,
    Gavel,
    Lock,
    MessagesSquare,
    Paperclip,
    Plus,
    RefreshCw,
    ShieldCheck,
    Trash2,
    Upload,
    Wallet,
} from 'lucide-react';
import { useState } from 'react';

function MilestoneCard({ contract, milestone }: { contract: ContractWorkspace; milestone: ContractMilestoneItem }) {
    const [mode, setMode] = useState<'none' | 'submit' | 'revision' | 'refund' | 'dispute'>('none');

    const submitForm = useForm<{ submission_note: string; files: File[] }>({
        submission_note: '',
        files: [],
    });

    const revisionForm = useForm({ revision_note: '' });
    const refundForm = useForm({ reason: '' });
    const disputeForm = useForm<{ reason_category: string; summary: string; description: string; files: File[] }>({
        reason_category: 'scope_mismatch',
        summary: '',
        description: '',
        files: [],
    });

    const fundMilestone = () => {
        router.post(route('contracts.milestones.fund', { contract: contract.id, milestone: milestone.id }));
    };

    const approveMilestone = () => {
        router.post(route('contracts.milestones.approve', { contract: contract.id, milestone: milestone.id }));
    };

    const sendDeliverable = (e: React.FormEvent) => {
        e.preventDefault();
        submitForm.post(route('contracts.milestones.submit', { contract: contract.id, milestone: milestone.id }), {
            forceFormData: true,
            onSuccess: () => {
                submitForm.reset();
                setMode('none');
            },
        });
    };

    const sendRevision = (e: React.FormEvent) => {
        e.preventDefault();
        revisionForm.post(route('contracts.milestones.request-revision', { contract: contract.id, milestone: milestone.id }), {
            onSuccess: () => {
                revisionForm.reset();
                setMode('none');
            },
        });
    };

    const sendRefund = (e: React.FormEvent) => {
        e.preventDefault();
        refundForm.post(route('contracts.milestones.refund', { contract: contract.id, milestone: milestone.id }), {
            onSuccess: () => {
                refundForm.reset();
                setMode('none');
            },
        });
    };

    const sendDispute = (e: React.FormEvent) => {
        e.preventDefault();
        disputeForm.post(route('contracts.milestones.disputes.store', { contract: contract.id, milestone: milestone.id }), {
            forceFormData: true,
        });
    };

    return (
        <Card className="border-border/80">
            <CardHeader className="pb-3">
                <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <CardTitle className="text-base">{milestone.title}</CardTitle>
                            <WorkflowStatusBadge status={milestone.status} label={milestone.status_label} />
                        </div>
                        {milestone.description && <CardDescription>{milestone.description}</CardDescription>}
                    </div>
                    <div className="text-left sm:text-right">
                        <p className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                            {formatMoneyCents(milestone.amount_cents)}
                        </p>
                        {milestone.due_date && <p className="text-muted-foreground text-xs">Due {milestone.due_date}</p>}
                    </div>
                </div>
            </CardHeader>

            <CardContent className="space-y-3 text-sm">
                {milestone.submission_note && (
                    <div className="bg-muted/40 rounded-lg p-3 text-xs">
                        <p className="font-semibold">Seller Deliverable Note</p>
                        <p className="text-muted-foreground mt-1 whitespace-pre-line">{milestone.submission_note}</p>
                        {milestone.submissions.length > 0 && (
                            <div className="mt-2 flex flex-wrap gap-2">
                                {milestone.submissions.map((file, idx) => (
                                    <a
                                        key={idx}
                                        href={file.download_url}
                                        className="bg-background hover:border-brand-500/40 inline-flex items-center gap-1.5 rounded border px-2 py-1 text-xs"
                                    >
                                        <Paperclip className="size-3" />
                                        {file.original_name}
                                        <Download className="size-3" />
                                    </a>
                                ))}
                            </div>
                        )}
                    </div>
                )}

                {milestone.revision_note && (
                    <div className="rounded-lg border border-orange-500/30 bg-orange-500/8 p-3 text-xs text-orange-800 dark:text-orange-200">
                        <p className="font-semibold">Revision Requested</p>
                        <p className="mt-1">{milestone.revision_note}</p>
                    </div>
                )}

                <div className="flex flex-wrap items-center gap-2 pt-1">
                    {milestone.can_fund && (
                        <Button type="button" size="sm" onClick={fundMilestone} className="bg-brand-600 hover:bg-brand-700 text-white">
                            <Lock className="size-3.5" />
                            Fund Escrow ({formatMoneyCents(milestone.amount_cents)} + fee)
                        </Button>
                    )}

                    {milestone.can_submit && (
                        <Button type="button" size="sm" onClick={() => setMode(mode === 'submit' ? 'none' : 'submit')}>
                            <Upload className="size-3.5" />
                            Submit Deliverable
                        </Button>
                    )}

                    {milestone.can_approve && (
                        <Button type="button" size="sm" onClick={approveMilestone} className="bg-emerald-600 text-white hover:bg-emerald-700">
                            <CheckCircle2 className="size-3.5" />
                            Approve &amp; Release Escrow
                        </Button>
                    )}

                    {milestone.can_request_revision && (
                        <Button type="button" size="sm" variant="outline" onClick={() => setMode(mode === 'revision' ? 'none' : 'revision')}>
                            <RefreshCw className="size-3.5" />
                            Request Revision
                        </Button>
                    )}

                    {milestone.can_refund && (
                        <Button type="button" size="sm" variant="ghost" onClick={() => setMode(mode === 'refund' ? 'none' : 'refund')}>
                            Refund Milestone
                        </Button>
                    )}

                    {milestone.can_dispute && (
                        <Button type="button" size="sm" variant="outline" onClick={() => setMode(mode === 'dispute' ? 'none' : 'dispute')}>
                            <Gavel className="size-3.5 text-amber-500" />
                            Dispute Milestone
                        </Button>
                    )}
                </div>

                {mode === 'submit' && (
                    <form onSubmit={sendDeliverable} className="space-y-3 rounded-lg border p-3">
                        <div className="space-y-1">
                            <Label htmlFor={`note-${milestone.id}`} className="text-xs">
                                Submission Summary
                            </Label>
                            <Textarea
                                id={`note-${milestone.id}`}
                                rows={3}
                                value={submitForm.data.submission_note}
                                onChange={(e) => submitForm.setData('submission_note', e.target.value)}
                                placeholder="Summarize completed milestone scope, staging links, and test verification..."
                            />
                            {submitForm.errors.submission_note && <p className="text-xs text-rose-500">{submitForm.errors.submission_note}</p>}
                        </div>
                        <Input type="file" multiple onChange={(e) => submitForm.setData('files', Array.from(e.target.files ?? []))} />
                        <Button type="submit" size="sm" disabled={submitForm.processing}>
                            Send for Buyer Approval
                        </Button>
                    </form>
                )}

                {mode === 'revision' && (
                    <form onSubmit={sendRevision} className="space-y-2 rounded-lg border p-3">
                        <Textarea
                            rows={2}
                            value={revisionForm.data.revision_note}
                            onChange={(e) => revisionForm.setData('revision_note', e.target.value)}
                            placeholder="Explain what needs adjusting before final release..."
                        />
                        {revisionForm.errors.revision_note && <p className="text-xs text-rose-500">{revisionForm.errors.revision_note}</p>}
                        <Button type="submit" size="sm" variant="outline" disabled={revisionForm.processing}>
                            Send Revision Request
                        </Button>
                    </form>
                )}

                {mode === 'refund' && (
                    <form onSubmit={sendRefund} className="space-y-2 rounded-lg border border-rose-500/30 p-3">
                        <Textarea
                            rows={2}
                            value={refundForm.data.reason}
                            onChange={(e) => refundForm.setData('reason', e.target.value)}
                            placeholder="Provide reason for cancelling and refunding this funded milestone..."
                        />
                        {refundForm.errors.reason && <p className="text-xs text-rose-500">{refundForm.errors.reason}</p>}
                        <Button type="submit" size="sm" variant="destructive" disabled={refundForm.processing}>
                            Confirm Escrow Refund
                        </Button>
                    </form>
                )}

                {mode === 'dispute' && (
                    <form onSubmit={sendDispute} className="space-y-2.5 rounded-lg border border-amber-500/35 bg-amber-500/5 p-3 text-xs">
                        <p className="font-semibold">Open Milestone Dispute</p>
                        <select
                            value={disputeForm.data.reason_category}
                            onChange={(e) => disputeForm.setData('reason_category', e.target.value)}
                            className="border-input bg-background h-8 w-full rounded-md border px-2 text-xs"
                        >
                            <option value="scope_mismatch">Scope Mismatch</option>
                            <option value="quality_issue">Deliverable Quality Issue</option>
                            <option value="late_delivery">Missed Deadline</option>
                            <option value="unresponsive">Unresponsive Counterparty</option>
                            <option value="other">Other</option>
                        </select>
                        <Input
                            placeholder="Brief summary headline..."
                            value={disputeForm.data.summary}
                            onChange={(e) => disputeForm.setData('summary', e.target.value)}
                        />
                        <Textarea
                            rows={2}
                            placeholder="Describe evidence and requested milestone split or resolution..."
                            value={disputeForm.data.description}
                            onChange={(e) => disputeForm.setData('description', e.target.value)}
                        />
                        <Button type="submit" size="sm" variant="destructive" disabled={disputeForm.processing}>
                            Submit Dispute &amp; Hold Escrow
                        </Button>
                    </form>
                )}
            </CardContent>
        </Card>
    );
}

export default function ContractShow({ contract }: { contract: ContractWorkspace }) {
    const getInitials = useInitials();
    const todayIso = new Date().toISOString().slice(0, 10);

    const newMilestoneForm = useForm({
        title: '',
        description: '',
        amount_dollars: '250',
        due_date: '',
    });

    const [entries, setEntries] = useState<TimesheetEntry[]>([{ date: todayIso, minutes: 120, memo: 'Architecture & implementation work' }]);
    const timesheetForm = useForm<{ week_start: string; entries: TimesheetEntry[] }>({
        week_start: todayIso,
        entries,
    });

    const breadcrumbs: BreadcrumbItem[] =
        contract.role === 'staff'
            ? [
                  { title: 'Support Desk', href: '/support' },
                  { title: `Inspect ${contract.contract_number}`, href: `/support/contracts/${contract.id}` },
              ]
            : [
                  { title: 'Contracts', href: '/contracts' },
                  { title: contract.contract_number, href: `/contracts/${contract.id}` },
              ];

    const addMilestone = (e: React.FormEvent) => {
        e.preventDefault();
        newMilestoneForm.post(route('contracts.milestones.store', contract.id), {
            onSuccess: () => newMilestoneForm.reset(),
        });
    };

    const submitTimesheet = (e: React.FormEvent) => {
        e.preventDefault();
        timesheetForm.transform((data) => ({
            ...data,
            entries,
        }));
        timesheetForm.post(route('contracts.timesheets.store', contract.id));
    };

    const approveTimesheet = (timesheetId: number) => {
        router.post(route('contracts.timesheets.approve', { contract: contract.id, timesheet: timesheetId }));
    };

    const endContract = () => {
        router.post(route('contracts.end', contract.id));
    };

    const counterparty = contract.role === 'buyer' ? contract.seller : contract.buyer;

    const openInbox = () => {
        router.post(route('inbox.start'), { recipient_id: counterparty.id });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel={contract.role === 'staff' ? 'support' : 'member'}>
            <Head title={`Contract ${contract.contract_number}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {contract.role === 'staff' && (
                    <div className="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/35 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-200">
                        <span className="font-semibold">
                            Read-Only Support Inspection · Contract {contract.contract_number} ({contract.buyer.name} &amp; {contract.seller.name})
                        </span>
                        <div className="flex items-center gap-3">
                            <Link href={route('support.users.show', contract.buyer.id)} className="underline">
                                Client 360°
                            </Link>
                            <Link href={route('support.users.show', contract.seller.id)} className="underline">
                                Freelancer 360°
                            </Link>
                        </div>
                    </div>
                )}
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="space-y-2">
                        <Link
                            href={contract.role === 'staff' ? route('support.users.show', contract.buyer.id) : route('contracts.index')}
                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
                        >
                            <ArrowLeft className="size-3.5" />
                            {contract.role === 'staff' ? 'Back to Customer 360°' : 'Back to Contracts'}
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="text-muted-foreground font-mono text-sm">{contract.contract_number}</span>
                            <WorkflowStatusBadge status={contract.status} label={contract.status_label} />
                            <Badge variant="secondary">{contract.contract_type_label}</Badge>
                        </div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">{contract.title}</h1>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {contract.role !== 'staff' && (
                            <>
                                <Button type="button" variant="outline" size="sm" onClick={openInbox}>
                                    <MessagesSquare className="size-4" />
                                    Message {counterparty.name.split(' ')[0]}
                                </Button>
                                <Button type="button" variant="outline" size="sm" asChild>
                                    <Link href={`${route('tickets.index')}?contract_id=${contract.id}`}>Get Support</Link>
                                </Button>
                            </>
                        )}
                        {contract.abilities.can_end_contract && (
                            <Button type="button" variant="outline" size="sm" onClick={endContract}>
                                End Contract
                            </Button>
                        )}
                    </div>
                </div>

                {/* Top KPIs */}
                <div className="grid gap-4 sm:grid-cols-3">
                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs">
                                {contract.contract_type === 'hourly' ? 'Agreed Hourly Rate' : 'Contract Rate'}
                            </p>
                            <p className="font-display mt-1 text-xl font-extrabold">
                                {formatMoneyCents(contract.agreed_amount_cents)}
                                {contract.contract_type === 'hourly' ? '/hr' : ''}
                            </p>
                            {contract.weekly_hour_limit && (
                                <p className="text-muted-foreground mt-0.5 text-xs">Cap: {contract.weekly_hour_limit} hrs/week</p>
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs">Currently Held in Escrow</p>
                            <p className="font-display text-brand-600 dark:text-brand-400 mt-1 text-xl font-extrabold">
                                {formatMoneyCents(contract.totals.escrow_held_cents)}
                            </p>
                            <p className="text-muted-foreground mt-0.5 text-xs">Double-entry protected</p>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardContent className="p-4">
                            <p className="text-muted-foreground text-xs">Total Paid &amp; Released</p>
                            <p className="font-display mt-1 text-xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {formatMoneyCents(contract.totals.released_cents)}
                            </p>
                            <p className="text-muted-foreground mt-0.5 text-xs">Settled across contract</p>
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    <div className="space-y-6 lg:col-span-8">
                        {contract.contract_type === 'fixed' ? (
                            <>
                                <div className="space-y-4">
                                    <h2 className="font-display text-lg font-bold">Escrow Milestones ({contract.milestones.length})</h2>
                                    {contract.milestones.map((m) => (
                                        <MilestoneCard key={m.id} contract={contract} milestone={m} />
                                    ))}
                                </div>

                                {contract.abilities.can_add_milestone && (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="flex items-center gap-2 text-base">
                                                <Plus className="size-4" />
                                                Add Follow-Up Milestone
                                            </CardTitle>
                                        </CardHeader>
                                        <CardContent>
                                            <form onSubmit={addMilestone} className="grid gap-3 sm:grid-cols-12">
                                                <Input
                                                    className="sm:col-span-5"
                                                    placeholder="Milestone title"
                                                    value={newMilestoneForm.data.title}
                                                    onChange={(e) => newMilestoneForm.setData('title', e.target.value)}
                                                />
                                                <Input
                                                    className="sm:col-span-3"
                                                    type="number"
                                                    min={5}
                                                    placeholder="USD"
                                                    value={newMilestoneForm.data.amount_dollars}
                                                    onChange={(e) => newMilestoneForm.setData('amount_dollars', e.target.value)}
                                                />
                                                <Input
                                                    className="sm:col-span-2"
                                                    type="date"
                                                    value={newMilestoneForm.data.due_date}
                                                    onChange={(e) => newMilestoneForm.setData('due_date', e.target.value)}
                                                />
                                                <Button type="submit" disabled={newMilestoneForm.processing} className="sm:col-span-2">
                                                    Add
                                                </Button>
                                            </form>
                                        </CardContent>
                                    </Card>
                                )}
                            </>
                        ) : (
                            <>
                                {contract.abilities.can_log_timesheet && (
                                    <Card>
                                        <CardHeader>
                                            <CardTitle className="flex items-center gap-2 text-base">
                                                <Clock className="text-brand-500 size-4" />
                                                Log Weekly Hours
                                            </CardTitle>
                                            <CardDescription>
                                                Submit work diary entries up to {contract.weekly_hour_limit ?? 40} hrs/week.
                                            </CardDescription>
                                        </CardHeader>
                                        <CardContent>
                                            <form onSubmit={submitTimesheet} className="space-y-4">
                                                <div className="max-w-xs space-y-1">
                                                    <Label htmlFor="week_start" className="text-xs">
                                                        Week Starting
                                                    </Label>
                                                    <Input
                                                        id="week_start"
                                                        type="date"
                                                        value={timesheetForm.data.week_start}
                                                        onChange={(e) => timesheetForm.setData('week_start', e.target.value)}
                                                    />
                                                    {timesheetForm.errors.week_start && (
                                                        <p className="text-xs text-rose-500">{timesheetForm.errors.week_start}</p>
                                                    )}
                                                </div>

                                                <div className="space-y-2">
                                                    {entries.map((entry, idx) => (
                                                        <div key={idx} className="grid grid-cols-12 items-center gap-2">
                                                            <Input
                                                                className="col-span-3 text-xs"
                                                                type="date"
                                                                value={entry.date}
                                                                onChange={(e) =>
                                                                    setEntries((prev) =>
                                                                        prev.map((row, i) => (i === idx ? { ...row, date: e.target.value } : row)),
                                                                    )
                                                                }
                                                            />
                                                            <Input
                                                                className="col-span-2 text-xs"
                                                                type="number"
                                                                min={15}
                                                                max={1440}
                                                                placeholder="Mins"
                                                                value={entry.minutes}
                                                                onChange={(e) =>
                                                                    setEntries((prev) =>
                                                                        prev.map((row, i) =>
                                                                            i === idx ? { ...row, minutes: Number(e.target.value) } : row,
                                                                        ),
                                                                    )
                                                                }
                                                            />
                                                            <Input
                                                                className="col-span-6 text-xs"
                                                                placeholder="Work diary memo"
                                                                value={entry.memo}
                                                                onChange={(e) =>
                                                                    setEntries((prev) =>
                                                                        prev.map((row, i) => (i === idx ? { ...row, memo: e.target.value } : row)),
                                                                    )
                                                                }
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="col-span-1"
                                                                disabled={entries.length === 1}
                                                                onClick={() => setEntries((prev) => prev.filter((_, i) => i !== idx))}
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        </div>
                                                    ))}
                                                    {timesheetForm.errors.entries && (
                                                        <p className="text-xs text-rose-500">{timesheetForm.errors.entries}</p>
                                                    )}
                                                </div>

                                                <div className="flex items-center justify-between gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            setEntries((prev) => [
                                                                ...prev,
                                                                { date: todayIso, minutes: 60, memo: 'Follow-up sprint session' },
                                                            ])
                                                        }
                                                    >
                                                        <Plus className="size-3.5" />
                                                        Add Day Entry
                                                    </Button>
                                                    <Button type="submit" disabled={timesheetForm.processing} className="bg-brand-600 text-white">
                                                        Submit Weekly Timesheet
                                                    </Button>
                                                </div>
                                            </form>
                                        </CardContent>
                                    </Card>
                                )}

                                <div className="space-y-4">
                                    <h2 className="font-display text-lg font-bold">Weekly Timesheets ({contract.timesheets.length})</h2>
                                    {contract.timesheets.length > 0 ? (
                                        contract.timesheets.map((ts) => (
                                            <Card key={ts.id}>
                                                <CardContent className="space-y-3 p-5">
                                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                                        <div className="flex items-center gap-2">
                                                            <span className="font-semibold">
                                                                {ts.week_start} → {ts.week_end}
                                                            </span>
                                                            <WorkflowStatusBadge status={ts.status} label={ts.status_label} />
                                                        </div>
                                                        <div className="text-right">
                                                            <p className="font-display font-bold text-emerald-600 dark:text-emerald-400">
                                                                {(ts.total_minutes / 60).toFixed(2)} hrs · {formatMoneyCents(ts.subtotal_cents)}
                                                            </p>
                                                            <p className="text-muted-foreground text-xs">
                                                                Buyer total w/ fee: {formatMoneyCents(ts.total_cents)}
                                                            </p>
                                                        </div>
                                                    </div>

                                                    <div className="divide-y rounded-lg border text-xs">
                                                        {ts.entries.map((entry, idx) => (
                                                            <div key={idx} className="flex items-center justify-between px-3 py-2">
                                                                <span>
                                                                    <span className="font-medium">{entry.date}</span> — {entry.memo}
                                                                </span>
                                                                <span className="text-muted-foreground">{(entry.minutes / 60).toFixed(2)} hrs</span>
                                                            </div>
                                                        ))}
                                                    </div>

                                                    {ts.can_approve_pay && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            onClick={() => approveTimesheet(ts.id)}
                                                            className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                        >
                                                            <Wallet className="size-3.5" />
                                                            Approve &amp; Pay ({formatMoneyCents(ts.total_cents)})
                                                        </Button>
                                                    )}
                                                </CardContent>
                                            </Card>
                                        ))
                                    ) : (
                                        <Card className="border-dashed p-8 text-center text-sm">
                                            <p className="text-muted-foreground">No weekly timesheets logged yet.</p>
                                        </Card>
                                    )}
                                </div>
                            </>
                        )}

                        {contract.dispute && (
                            <Card className="border-amber-500/35 bg-amber-500/10">
                                <CardContent className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                                    <div className="flex items-center gap-2 text-amber-800 dark:text-amber-200">
                                        <Gavel className="size-5 shrink-0" />
                                        <div>
                                            <p className="font-semibold">
                                                Contract Dispute Active: {contract.dispute.dispute_number} ({contract.dispute.status_label})
                                            </p>
                                            <p className="text-xs opacity-90">Milestone actions are frozen until Support/Admin settlement.</p>
                                        </div>
                                    </div>
                                    <Button size="sm" asChild className="bg-amber-600 text-white hover:bg-amber-700">
                                        <Link href={route('disputes.show', contract.dispute.id)}>Open Case Room</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        )}

                        {contract.abilities.can_review && <ReviewFormCard postUrl={route('contracts.reviews.store', contract.id)} />}

                        {(contract.reviews?.length ?? 0) > 0 && (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-lg">Contract Reviews</CardTitle>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {contract.reviews!.map((rev) => (
                                        <ReviewCard key={rev.id} review={rev} />
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    {/* Contract Parties & Escrow Protection */}
                    <div className="space-y-6 lg:col-span-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Contract Parties</CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-4 text-sm">
                                {[
                                    { label: 'Client (Buyer)', party: contract.buyer },
                                    { label: 'Freelancer (Seller)', party: contract.seller },
                                ].map(({ label, party }) => (
                                    <div key={label} className="flex items-center gap-3">
                                        <Avatar className="size-9">
                                            <AvatarImage src={party.avatar} alt={party.name} />
                                            <AvatarFallback>{getInitials(party.name)}</AvatarFallback>
                                        </Avatar>
                                        <div>
                                            <p className="text-muted-foreground text-xs">{label}</p>
                                            <p className="font-semibold">{party.name}</p>
                                        </div>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card className="border-emerald-500/25 bg-emerald-500/5">
                            <CardContent className="space-y-2 p-5 text-xs">
                                <div className="flex items-center gap-2 font-semibold text-emerald-700 dark:text-emerald-300">
                                    <ShieldCheck className="size-4" />
                                    Escrow &amp; Ledger Guarantees
                                </div>
                                <p className="text-muted-foreground leading-relaxed">
                                    Every funded milestone and approved timesheet posts balanced double-entry entries to Mitlance&apos;s escrow ledger
                                    and credits seller pending clearance automatically.
                                </p>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
