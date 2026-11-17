import { WorkflowStatusBadge } from '@/components/jobs/job-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import PublicLayout from '@/layouts/public-layout';
import { type SharedData } from '@/types';
import { formatJobBudget, formatMoneyCents, type JobDetail } from '@/types/job';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    Briefcase,
    CheckCircle2,
    Clock,
    Download,
    Globe2,
    Lock,
    Paperclip,
    Plus,
    ShieldCheck,
    Sparkles,
    Trash2,
    Users,
} from 'lucide-react';
import { useState } from 'react';

interface MilestoneDraft {
    title: string;
    amount_dollars: number;
    due_days: string;
}

export default function JobShow({ job }: { job: JobDetail }) {
    const { auth } = usePage<SharedData>().props;
    const defaultBidDollars = Math.max(5, Math.round(job.budget_max_cents / 100));

    const [milestones, setMilestones] = useState<MilestoneDraft[]>([
        { title: 'Initial Architecture & Core Implementation', amount_dollars: defaultBidDollars, due_days: '7' },
    ]);

    const form = useForm<{
        cover_letter: string;
        bid_dollars: string;
        estimated_days: string;
        milestones: { title: string; amount_dollars: number; due_days: number | null }[];
        attachments: File[];
    }>({
        cover_letter: '',
        bid_dollars: String(defaultBidDollars),
        estimated_days: '14',
        milestones: [],
        attachments: [],
    });

    const addMilestoneRow = () => {
        setMilestones((prev) => [...prev, { title: '', amount_dollars: 100, due_days: '14' }]);
    };

    const removeMilestoneRow = (index: number) => {
        setMilestones((prev) => prev.filter((_, idx) => idx !== index));
    };

    const updateMilestoneRow = (index: number, patch: Partial<MilestoneDraft>) => {
        setMilestones((prev) => prev.map((row, idx) => (idx === index ? { ...row, ...patch } : row)));
    };

    const submitProposal = (e: React.FormEvent) => {
        e.preventDefault();

        const validMilestones =
            job.contract_type === 'fixed'
                ? milestones
                      .filter((m) => m.title.trim().length > 0)
                      .map((m) => ({
                          title: m.title.trim(),
                          amount_dollars: Number(m.amount_dollars) || 5,
                          due_days: m.due_days ? Number(m.due_days) : null,
                      }))
                : [];

        form.transform((data) => ({
            ...data,
            milestones: validMilestones,
        }));

        form.post(route('proposals.store', job.id), {
            forceFormData: true,
        });
    };

    const withdrawProposal = (proposalId: number) => {
        router.post(route('proposals.withdraw', proposalId));
    };

    const hasEnoughConnects = job.viewer_connects_balance >= job.connects_cost;

    return (
        <PublicLayout>
            <Head title={job.title} />

            <div className="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8">
                <div className="mb-6">
                    <Link
                        href={route('jobs.index')}
                        className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-sm font-medium"
                    >
                        <ArrowLeft className="size-4" />
                        Back to Job Board
                    </Link>
                </div>

                <div className="grid gap-8 lg:grid-cols-12">
                    {/* Left: Job Brief */}
                    <div className="space-y-6 lg:col-span-7">
                        <Card>
                            <CardHeader className="space-y-3">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">{job.contract_type_label}</Badge>
                                    <WorkflowStatusBadge status={job.status} label={job.status_label} />
                                    {job.invite_only_badge && (
                                        <Badge variant="outline" className="border-amber-500/40 text-amber-600 dark:text-amber-400">
                                            <Lock className="mr-1 size-3" />
                                            Invite Only
                                        </Badge>
                                    )}
                                    <span className="text-muted-foreground text-xs">
                                        {job.category.name}
                                        {job.subcategory ? ` / ${job.subcategory.name}` : ''}
                                    </span>
                                </div>

                                <CardTitle className="font-display text-2xl leading-snug font-extrabold">{job.title}</CardTitle>

                                <div className="text-muted-foreground flex flex-wrap items-center gap-4 text-xs">
                                    <span className="inline-flex items-center gap-1 font-medium text-emerald-600 dark:text-emerald-400">
                                        <Briefcase className="size-3.5" />
                                        {formatJobBudget(job)}
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Clock className="size-3.5" />
                                        {job.duration_label} · {job.experience_label}
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Users className="size-3.5" />
                                        {job.proposals_count} proposals
                                    </span>
                                    <span className="inline-flex items-center gap-1">
                                        <Globe2 className="size-3.5" />
                                        Client: {job.buyer.name}
                                        {job.buyer.country_code ? ` (${job.buyer.country_code})` : ''}
                                    </span>
                                </div>
                            </CardHeader>

                            <CardContent className="space-y-6">
                                <div className="space-y-2">
                                    <h2 className="text-sm font-semibold">Project Scope &amp; Deliverables</h2>
                                    <div className="text-muted-foreground text-sm leading-relaxed whitespace-pre-line">{job.description}</div>
                                </div>

                                <div className="space-y-2">
                                    <h3 className="text-sm font-semibold">Required Skills</h3>
                                    <div className="flex flex-wrap gap-1.5">
                                        {job.skills.map((skill) => (
                                            <Badge key={skill.id} variant="outline">
                                                {skill.name}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>

                                {job.attachments.length > 0 && (
                                    <div className="space-y-2">
                                        <h3 className="text-sm font-semibold">Attached Brief Files</h3>
                                        <div className="space-y-2">
                                            {job.attachments.map((file, index) => (
                                                <a
                                                    key={`${file.original_name}-${index}`}
                                                    href={file.download_url}
                                                    className="hover:border-brand-500/40 flex items-center justify-between rounded-lg border px-3.5 py-2.5 text-sm transition-colors"
                                                >
                                                    <span className="inline-flex items-center gap-2 truncate">
                                                        <Paperclip className="text-muted-foreground size-4 shrink-0" />
                                                        <span className="truncate font-medium">{file.original_name}</span>
                                                    </span>
                                                    <Download className="text-muted-foreground size-4 shrink-0" />
                                                </a>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right: Owner / Proposal Status / Submit Proposal */}
                    <div className="space-y-6 lg:col-span-5">
                        {job.is_owner ? (
                            <Card className="border-brand-500/30">
                                <CardHeader>
                                    <CardTitle className="text-lg">You Posted This Job</CardTitle>
                                    <CardDescription>Review proposals, shortlist candidates, invite talent, or start a contract.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <Button asChild className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                        <Link href={route('jobs.mine.show', job.id)}>Manage Applicants ({job.proposals_count})</Link>
                                    </Button>
                                </CardContent>
                            </Card>
                        ) : job.viewer_proposal ? (
                            <Card className="border-emerald-500/30">
                                <CardHeader>
                                    <div className="flex items-center justify-between gap-2">
                                        <CardTitle className="flex items-center gap-2 text-lg">
                                            <CheckCircle2 className="size-5 text-emerald-500" />
                                            Proposal Submitted
                                        </CardTitle>
                                        <WorkflowStatusBadge status={job.viewer_proposal.status} label={job.viewer_proposal.status_label} />
                                    </div>
                                    <CardDescription>
                                        Bid: {formatMoneyCents(job.viewer_proposal.bid_amount_cents)}
                                        {job.contract_type === 'hourly' ? '/hr' : ''} · {job.viewer_proposal.connects_spent} Connects spent
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4 text-sm">
                                    <div className="bg-muted/40 rounded-lg p-3 text-xs leading-relaxed whitespace-pre-line">
                                        {job.viewer_proposal.cover_letter}
                                    </div>

                                    {job.viewer_proposal.buyer_note && (
                                        <div className="border-brand-500/30 bg-brand-500/5 rounded-lg border p-3 text-xs">
                                            <p className="font-semibold">Client Note:</p>
                                            <p className="text-muted-foreground mt-1">{job.viewer_proposal.buyer_note}</p>
                                        </div>
                                    )}

                                    {job.viewer_proposal.contract_id && (
                                        <Button asChild className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                            <Link href={route('contracts.show', job.viewer_proposal.contract_id)}>
                                                Open Active Contract Workspace
                                            </Link>
                                        </Button>
                                    )}

                                    {['submitted', 'shortlisted', 'interviewing'].includes(job.viewer_proposal.status) && (
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="w-full"
                                            onClick={() => withdrawProposal(job.viewer_proposal!.id)}
                                        >
                                            Withdraw Proposal
                                        </Button>
                                    )}
                                </CardContent>
                            </Card>
                        ) : job.can_submit_proposal ? (
                            <Card>
                                <CardHeader>
                                    <div className="flex items-center justify-between gap-2">
                                        <CardTitle className="text-lg">Submit a Proposal</CardTitle>
                                        <Badge variant="outline" className="gap-1">
                                            <Sparkles className="text-brand-500 size-3.5" />
                                            {job.connects_cost} Connects
                                        </Badge>
                                    </div>
                                    <CardDescription>
                                        Your balance: <span className="font-semibold">{job.viewer_connects_balance} Connects</span>
                                        {!hasEnoughConnects && (
                                            <span className="text-rose-600 dark:text-rose-400">
                                                {' '}
                                                —{' '}
                                                <Link href={route('seller.connects.index')} className="underline">
                                                    Top up Connects
                                                </Link>
                                            </span>
                                        )}
                                    </CardDescription>
                                </CardHeader>

                                <CardContent>
                                    <form onSubmit={submitProposal} className="space-y-4">
                                        {(form.errors as Record<string, string>).proposal && (
                                            <div className="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 p-3 text-xs text-rose-700 dark:text-rose-300">
                                                <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                                <span>{(form.errors as Record<string, string>).proposal}</span>
                                            </div>
                                        )}

                                        {(form.errors as Record<string, string>).connects && (
                                            <div className="flex items-start gap-2 rounded-lg border border-amber-500/30 bg-amber-500/10 p-3 text-xs text-amber-700 dark:text-amber-300">
                                                <AlertCircle className="mt-0.5 size-4 shrink-0" />
                                                <div>
                                                    <p>{(form.errors as Record<string, string>).connects}</p>
                                                    <Link href={route('seller.connects.index')} className="font-semibold underline">
                                                        Purchase Connects Pack →
                                                    </Link>
                                                </div>
                                            </div>
                                        )}

                                        <div className="grid grid-cols-2 gap-3">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="bid_dollars">
                                                    {job.contract_type === 'hourly' ? 'Hourly Rate (USD)' : 'Total Bid (USD)'}
                                                </Label>
                                                <Input
                                                    id="bid_dollars"
                                                    type="number"
                                                    min={5}
                                                    max={200000}
                                                    value={form.data.bid_dollars}
                                                    onChange={(e) => form.setData('bid_dollars', e.target.value)}
                                                />
                                                {form.errors.bid_dollars && <p className="text-xs text-rose-500">{form.errors.bid_dollars}</p>}
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="estimated_days">Estimated Days</Label>
                                                <Input
                                                    id="estimated_days"
                                                    type="number"
                                                    min={1}
                                                    max={365}
                                                    value={form.data.estimated_days}
                                                    onChange={(e) => form.setData('estimated_days', e.target.value)}
                                                />
                                                {form.errors.estimated_days && <p className="text-xs text-rose-500">{form.errors.estimated_days}</p>}
                                            </div>
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="cover_letter">Cover Letter &amp; Delivery Plan</Label>
                                            <Textarea
                                                id="cover_letter"
                                                rows={5}
                                                value={form.data.cover_letter}
                                                onChange={(e) => form.setData('cover_letter', e.target.value)}
                                                placeholder="Describe relevant projects, milestones, and technical approach. Keep all communication and contact inside Mitlance."
                                            />
                                            {form.errors.cover_letter && <p className="text-xs text-rose-500">{form.errors.cover_letter}</p>}
                                        </div>

                                        {job.contract_type === 'fixed' && (
                                            <div className="space-y-2 rounded-lg border p-3">
                                                <div className="flex items-center justify-between">
                                                    <span className="text-xs font-semibold">Proposed Escrow Milestones</span>
                                                    <Button type="button" size="sm" variant="ghost" onClick={addMilestoneRow}>
                                                        <Plus className="size-3.5" />
                                                        Add Milestone
                                                    </Button>
                                                </div>

                                                <div className="space-y-2">
                                                    {milestones.map((m, idx) => (
                                                        <div key={idx} className="grid grid-cols-12 items-center gap-2">
                                                            <Input
                                                                className="col-span-6 h-8 text-xs"
                                                                placeholder="Milestone title"
                                                                value={m.title}
                                                                onChange={(e) => updateMilestoneRow(idx, { title: e.target.value })}
                                                            />
                                                            <Input
                                                                className="col-span-3 h-8 text-xs"
                                                                type="number"
                                                                min={5}
                                                                placeholder="$"
                                                                value={m.amount_dollars}
                                                                onChange={(e) => updateMilestoneRow(idx, { amount_dollars: Number(e.target.value) })}
                                                            />
                                                            <Input
                                                                className="col-span-2 h-8 text-xs"
                                                                type="number"
                                                                min={1}
                                                                placeholder="Days"
                                                                value={m.due_days}
                                                                onChange={(e) => updateMilestoneRow(idx, { due_days: e.target.value })}
                                                            />
                                                            <Button
                                                                type="button"
                                                                size="icon"
                                                                variant="ghost"
                                                                className="col-span-1 h-8 w-8"
                                                                onClick={() => removeMilestoneRow(idx)}
                                                                disabled={milestones.length === 1}
                                                            >
                                                                <Trash2 className="size-3.5" />
                                                            </Button>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        <div className="space-y-1.5">
                                            <Label htmlFor="attachments">Supporting Files (optional, max 5)</Label>
                                            <Input
                                                id="attachments"
                                                type="file"
                                                multiple
                                                onChange={(e) => form.setData('attachments', Array.from(e.target.files ?? []))}
                                            />
                                        </div>

                                        <Button
                                            type="submit"
                                            disabled={form.processing || !hasEnoughConnects}
                                            className="bg-brand-600 hover:bg-brand-700 w-full text-white"
                                        >
                                            {form.processing ? 'Submitting Proposal...' : `Submit Proposal (${job.connects_cost} Connects)`}
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        ) : (
                            <Card>
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <ShieldCheck className="text-brand-500 size-5" />
                                        Apply for This Project
                                    </CardTitle>
                                    <CardDescription>
                                        {!auth?.user
                                            ? 'Sign in or create a seller account to bid with Connects.'
                                            : !auth.user.is_seller
                                              ? 'Activate Seller Mode on your account to submit proposals.'
                                              : 'This job is not currently accepting new proposals from your account.'}
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    {!auth?.user ? (
                                        <Button asChild className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                            <Link href={route('login')}>Sign In to Apply</Link>
                                        </Button>
                                    ) : !auth.user.is_seller ? (
                                        <Button asChild className="bg-brand-600 hover:bg-brand-700 w-full text-white">
                                            <Link href={route('seller.activate.show')}>Enable Seller Mode</Link>
                                        </Button>
                                    ) : null}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </PublicLayout>
    );
}
