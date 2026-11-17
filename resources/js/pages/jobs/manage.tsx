import { WorkflowStatusBadge } from '@/components/jobs/job-badges';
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
import { formatJobBudget, formatMoneyCents, type JobDetail, type ProposalSummary } from '@/types/job';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CheckCircle2,
    Download,
    ExternalLink,
    MailPlus,
    MessagesSquare,
    Paperclip,
    ShieldCheck,
    Star,
    UserCheck,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface BuyerProposal extends ProposalSummary {
    seller: {
        id: number;
        name: string;
        username: string | null;
        avatar: string;
        country_code: string | null;
        level: string;
        rating_avg: number | null;
        reviews_count: number;
    };
}

interface InvitationItem {
    id: number;
    seller_name: string;
    seller_username: string | null;
    message: string | null;
    created_at: string | null;
}

export default function BuyerJobManage({
    job,
    proposals,
    invitations,
}: {
    job: JobDetail;
    proposals: BuyerProposal[];
    invitations: InvitationItem[];
}) {
    const getInitials = useInitials();
    const [hiringProposalId, setHiringProposalId] = useState<number | null>(null);
    const [weeklyLimit, setWeeklyLimit] = useState('40');

    const inviteForm = useForm({
        username: '',
        message: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Jobs', href: '/jobs/mine' },
        { title: job.title, href: `/jobs/mine/${job.id}` },
    ];

    const sendInvite = (e: React.FormEvent) => {
        e.preventDefault();
        inviteForm.post(route('jobs.invite', job.id), {
            onSuccess: () => inviteForm.reset(),
        });
    };

    const closeJob = () => {
        router.post(route('jobs.close', job.id));
    };

    const updateProposalStatus = (proposalId: number, status: 'shortlisted' | 'interviewing' | 'declined') => {
        router.post(route('proposals.status', proposalId), { status });
    };

    const hireProposal = (proposalId: number) => {
        router.post(route('proposals.hire', proposalId), {
            weekly_hour_limit: job.contract_type === 'hourly' ? Number(weeklyLimit) || 40 : undefined,
        });
    };

    const openInboxWithSeller = (sellerId: number) => {
        router.post(route('inbox.start'), { recipient_id: sellerId });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={`Manage: ${job.title}`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                {/* Top Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-start">
                    <div className="space-y-2">
                        <Link
                            href={route('jobs.mine')}
                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
                        >
                            <ArrowLeft className="size-3.5" />
                            Back to My Jobs
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">{job.title}</h1>
                            <WorkflowStatusBadge status={job.status} label={job.status_label} />
                            <Badge variant="secondary">{job.contract_type_label}</Badge>
                        </div>
                        <p className="text-muted-foreground text-sm">
                            Budget: <span className="font-semibold text-emerald-600 dark:text-emerald-400">{formatJobBudget(job)}</span> ·{' '}
                            {job.proposals_count} proposals received
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <Button variant="outline" size="sm" asChild>
                            <Link href={route('jobs.show', job.slug)}>
                                <ExternalLink className="size-3.5" />
                                Public View
                            </Link>
                        </Button>
                        {['open', 'in_review'].includes(job.status) && (
                            <Button type="button" variant="outline" size="sm" onClick={closeJob}>
                                <XCircle className="size-3.5" />
                                Close Job &amp; Refund Connects
                            </Button>
                        )}
                    </div>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Proposals List */}
                    <div className="space-y-4 lg:col-span-8">
                        <h2 className="font-display text-lg font-bold">Incoming Proposals ({proposals.length})</h2>

                        {proposals.length > 0 ? (
                            proposals.map((proposal) => (
                                <Card key={proposal.id} className="border-border/80">
                                    <CardHeader className="pb-3">
                                        <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                                            <div className="flex items-center gap-3">
                                                <Avatar className="size-10">
                                                    <AvatarImage src={proposal.seller.avatar} alt={proposal.seller.name} />
                                                    <AvatarFallback>{getInitials(proposal.seller.name)}</AvatarFallback>
                                                </Avatar>
                                                <div>
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <span className="font-semibold">{proposal.seller.name}</span>
                                                        {proposal.seller.username && (
                                                            <Link
                                                                href={route('sellers.show', proposal.seller.username)}
                                                                className="text-muted-foreground hover:text-brand-500 text-xs"
                                                            >
                                                                @{proposal.seller.username}
                                                            </Link>
                                                        )}
                                                        <Badge variant="outline" className="text-[11px]">
                                                            {proposal.seller.level}
                                                        </Badge>
                                                    </div>
                                                    <div className="text-muted-foreground mt-0.5 flex flex-wrap items-center gap-3 text-xs">
                                                        {proposal.seller.rating_avg !== null && (
                                                            <span className="inline-flex items-center gap-1 text-amber-600 dark:text-amber-400">
                                                                <Star className="size-3 fill-current" />
                                                                {proposal.seller.rating_avg.toFixed(1)} ({proposal.seller.reviews_count})
                                                            </span>
                                                        )}
                                                        {proposal.estimated_days && <span>Est. {proposal.estimated_days} days</span>}
                                                        <span>{proposal.connects_spent} Connects</span>
                                                    </div>
                                                </div>
                                            </div>

                                            <div className="flex items-center gap-3 sm:flex-col sm:items-end">
                                                <WorkflowStatusBadge status={proposal.status} label={proposal.status_label} />
                                                <p className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                                    {formatMoneyCents(proposal.bid_amount_cents)}
                                                    {job.contract_type === 'hourly' ? '/hr' : ''}
                                                </p>
                                            </div>
                                        </div>
                                    </CardHeader>

                                    <CardContent className="space-y-4">
                                        <div className="bg-muted/35 rounded-lg p-3.5 text-sm leading-relaxed whitespace-pre-line">
                                            {proposal.cover_letter}
                                        </div>

                                        {proposal.proposed_milestones.length > 0 && (
                                            <div className="space-y-2">
                                                <p className="text-xs font-semibold tracking-wide uppercase">Proposed Milestones</p>
                                                <div className="divide-y rounded-lg border">
                                                    {proposal.proposed_milestones.map((m, idx) => (
                                                        <div key={idx} className="flex items-center justify-between px-3 py-2 text-xs">
                                                            <span className="font-medium">{m.title}</span>
                                                            <span className="text-muted-foreground">
                                                                {formatMoneyCents(m.amount_cents)}
                                                                {m.due_days ? ` · ${m.due_days}d` : ''}
                                                            </span>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}

                                        {proposal.attachments.length > 0 && (
                                            <div className="flex flex-wrap gap-2">
                                                {proposal.attachments.map((file, idx) => (
                                                    <a
                                                        key={idx}
                                                        href={file.download_url}
                                                        className="hover:border-brand-500/40 inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1.5 text-xs"
                                                    >
                                                        <Paperclip className="size-3.5" />
                                                        {file.original_name}
                                                        <Download className="size-3" />
                                                    </a>
                                                ))}
                                            </div>
                                        )}

                                        {/* Hire / Shortlist Controls */}
                                        {proposal.contract_id ? (
                                            <Button asChild size="sm" className="bg-brand-600 hover:bg-brand-700 text-white">
                                                <Link href={route('contracts.show', proposal.contract_id)}>
                                                    <CheckCircle2 className="size-4" />
                                                    Open Active Contract
                                                </Link>
                                            </Button>
                                        ) : (
                                            <div className="space-y-3 border-t pt-3">
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() => openInboxWithSeller(proposal.seller.id)}
                                                    >
                                                        <MessagesSquare className="size-3.5" />
                                                        Message
                                                    </Button>

                                                    {['submitted', 'interviewing'].includes(proposal.status) && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => updateProposalStatus(proposal.id, 'shortlisted')}
                                                        >
                                                            Shortlist
                                                        </Button>
                                                    )}

                                                    {['submitted', 'shortlisted'].includes(proposal.status) && (
                                                        <Button
                                                            type="button"
                                                            size="sm"
                                                            variant="outline"
                                                            onClick={() => updateProposalStatus(proposal.id, 'interviewing')}
                                                        >
                                                            Interview
                                                        </Button>
                                                    )}

                                                    {['submitted', 'shortlisted', 'interviewing'].includes(proposal.status) && (
                                                        <>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                variant="ghost"
                                                                onClick={() => updateProposalStatus(proposal.id, 'declined')}
                                                            >
                                                                Decline
                                                            </Button>
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="ml-auto bg-emerald-600 text-white hover:bg-emerald-700"
                                                                onClick={() =>
                                                                    setHiringProposalId(hiringProposalId === proposal.id ? null : proposal.id)
                                                                }
                                                            >
                                                                <UserCheck className="size-4" />
                                                                Hire Freelancer
                                                            </Button>
                                                        </>
                                                    )}
                                                </div>

                                                {hiringProposalId === proposal.id && (
                                                    <div className="space-y-3 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-4">
                                                        <p className="text-sm font-semibold">Confirm Contract Creation</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {job.contract_type === 'fixed'
                                                                ? 'This will create an active fixed-price contract with the proposed escrow milestones ready to fund.'
                                                                : 'This will create an active hourly contract. Set a weekly hour cap below.'}
                                                        </p>
                                                        {job.contract_type === 'hourly' && (
                                                            <div className="max-w-xs space-y-1">
                                                                <Label htmlFor={`limit-${proposal.id}`} className="text-xs">
                                                                    Weekly Hour Limit
                                                                </Label>
                                                                <Input
                                                                    id={`limit-${proposal.id}`}
                                                                    type="number"
                                                                    min={1}
                                                                    max={80}
                                                                    value={weeklyLimit}
                                                                    onChange={(e) => setWeeklyLimit(e.target.value)}
                                                                />
                                                            </div>
                                                        )}
                                                        <div className="flex items-center gap-2">
                                                            <Button
                                                                type="button"
                                                                size="sm"
                                                                className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                                onClick={() => hireProposal(proposal.id)}
                                                            >
                                                                Confirm &amp; Start Contract
                                                            </Button>
                                                            <Button type="button" size="sm" variant="ghost" onClick={() => setHiringProposalId(null)}>
                                                                Cancel
                                                            </Button>
                                                        </div>
                                                    </div>
                                                )}
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            ))
                        ) : (
                            <Card className="border-dashed p-10 text-center">
                                <p className="font-semibold">No proposals submitted yet</p>
                                <p className="text-muted-foreground mt-1 text-sm">
                                    Invite specific freelancers on the right, or wait for proposals from the public job board.
                                </p>
                            </Card>
                        )}
                    </div>

                    {/* Invite Seller & Summary Sidebar */}
                    <div className="space-y-6 lg:col-span-4">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <MailPlus className="text-brand-500 size-4" />
                                    Invite a Freelancer
                                </CardTitle>
                                <CardDescription>Send a private invitation to any active seller by @username.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={sendInvite} className="space-y-3">
                                    <div className="space-y-1">
                                        <Label htmlFor="invite-username" className="text-xs">
                                            Seller Username
                                        </Label>
                                        <Input
                                            id="invite-username"
                                            value={inviteForm.data.username}
                                            onChange={(e) => inviteForm.setData('username', e.target.value)}
                                            placeholder="e.g., tariq_dev"
                                        />
                                        {inviteForm.errors.username && <p className="text-xs text-rose-500">{inviteForm.errors.username}</p>}
                                    </div>
                                    <div className="space-y-1">
                                        <Label htmlFor="invite-message" className="text-xs">
                                            Personal Note (optional)
                                        </Label>
                                        <Textarea
                                            id="invite-message"
                                            rows={3}
                                            value={inviteForm.data.message}
                                            onChange={(e) => inviteForm.setData('message', e.target.value)}
                                            placeholder="We loved your portfolio and would like your quote..."
                                        />
                                    </div>
                                    <Button type="submit" disabled={inviteForm.processing} size="sm" className="w-full">
                                        Send Invitation
                                    </Button>
                                </form>

                                {invitations.length > 0 && (
                                    <div className="mt-5 space-y-2 border-t pt-4">
                                        <p className="text-xs font-semibold">Sent Invitations ({invitations.length})</p>
                                        <div className="space-y-2">
                                            {invitations.map((inv) => (
                                                <div key={inv.id} className="bg-muted/40 rounded-lg px-3 py-2 text-xs">
                                                    <p className="font-medium">
                                                        {inv.seller_name} {inv.seller_username ? `(@${inv.seller_username})` : ''}
                                                    </p>
                                                    {inv.message && <p className="text-muted-foreground mt-0.5">{inv.message}</p>}
                                                </div>
                                            ))}
                                        </div>
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="border-brand-500/25 bg-brand-500/5">
                            <CardContent className="space-y-2 p-5 text-xs">
                                <div className="flex items-center gap-2 font-semibold">
                                    <ShieldCheck className="text-brand-500 size-4" />
                                    Double-Entry Milestone Escrow
                                </div>
                                <p className="text-muted-foreground leading-relaxed">
                                    Hiring creates the contract with zero upfront fee. You fund milestones individually right before work begins.
                                </p>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
