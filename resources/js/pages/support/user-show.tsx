import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Briefcase, ExternalLink, Gavel, MessagesSquare, ShieldAlert, ShoppingBag, Ticket, UserCheck } from 'lucide-react';

interface MemberDetail {
    id: number;
    name: string;
    username: string | null;
    email: string;
    status: string;
    is_staff: boolean;
    roles: string[];
    active_mode: string;
    country_code: string | null;
    connects_balance: number;
    email_verified: boolean;
    phone_verified: boolean;
    kyc_status: string;
    tax_completed: boolean;
    last_seen_at: string | null;
    created_at: string | null;
    seller_profile: {
        display_name: string;
        level: string;
        avg_rating: number | null;
        reviews_count: number;
        orders_completed: number;
        on_time_rate: number;
    } | null;
}

interface Props {
    member: MemberDetail;
    wallet: { pending_clearance_cents: number; available_cents: number; lifetime_net_cents: number };
    orders: {
        id: number;
        order_number: string;
        gig_title: string;
        status: string;
        status_label: string;
        total_cents: number;
        role_in_order: string;
        counterparty_name: string;
        created_at: string | null;
    }[];
    contracts: {
        id: number;
        contract_number: string;
        title: string;
        contract_type_label: string;
        status_label: string;
        agreed_amount_cents: number;
        role_in_contract: string;
        counterparty_name: string;
        created_at: string | null;
    }[];
    conversations: {
        id: number;
        participant_one: string;
        participant_two: string;
        last_message_preview: string;
        last_message_at: string | null;
    }[];
    tickets: {
        id: number;
        ticket_number: string;
        subject: string;
        status_label: string;
        priority_label: string;
        created_at: string | null;
    }[];
    disputes: {
        id: number;
        dispute_number: string;
        status_label: string;
        escrow_amount_cents: number;
        created_at: string | null;
    }[];
    auditLogs: {
        id: number;
        action: string;
        summary: string;
        actor_name: string | null;
        ip_address: string | null;
        created_at: string;
    }[];
    canImpersonate: boolean;
    canInspectContent: boolean;
}

export default function SupportUserShow({
    member,
    wallet,
    orders,
    contracts,
    conversations,
    tickets,
    disputes,
    auditLogs,
    canImpersonate,
    canInspectContent,
}: Props) {
    const { formatUsd } = useCurrency();

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Support Desk', href: '/support' },
        { title: 'User Lookup', href: '/support/users' },
        { title: member.name, href: `/support/users/${member.id}` },
    ];

    const startImpersonation = () => {
        router.post(route('support.users.impersonate', member.id));
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="support">
            <Head title={`${member.name} · Customer 360°`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <Link
                            href={route('support.users.index')}
                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs font-medium"
                        >
                            <ArrowLeft className="size-3.5" /> Back to Lookup
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">{member.name}</h1>
                            {member.username && <span className="text-muted-foreground text-sm">@{member.username}</span>}
                            <Badge variant={member.status === 'active' ? 'secondary' : 'destructive'} className="capitalize">
                                {member.status}
                            </Badge>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            ID #{member.id} · {member.email} · Roles: {member.roles.join(', ')} · Mode: {member.active_mode}
                        </p>
                    </div>

                    {canImpersonate && (
                        <Button
                            type="button"
                            variant="destructive"
                            size="sm"
                            onClick={startImpersonation}
                            className="gap-1.5"
                        >
                            <ShieldAlert className="size-4" /> Impersonate User (Audited)
                        </Button>
                    )}
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm">
                                <UserCheck className="text-brand-500 size-4" /> Verification Gate Status
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Email Verified</span>
                                <Badge variant={member.email_verified ? 'secondary' : 'outline'}>{member.email_verified ? 'Verified' : 'Pending'}</Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Phone OTP</span>
                                <Badge variant={member.phone_verified ? 'secondary' : 'outline'}>{member.phone_verified ? 'Verified' : 'None'}</Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">KYC Verification</span>
                                <Badge variant="outline" className="capitalize">
                                    {member.kyc_status}
                                </Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Tax Profile</span>
                                <Badge variant={member.tax_completed ? 'secondary' : 'outline'}>{member.tax_completed ? 'Submitted' : 'Missing'}</Badge>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">Wallet &amp; Connects Snapshot</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Available Balance</span>
                                <span className="font-bold text-emerald-600 dark:text-emerald-400">{formatUsd(wallet.available_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Pending Clearance</span>
                                <span className="font-semibold">{formatUsd(wallet.pending_clearance_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Lifetime Net</span>
                                <span className="font-semibold">{formatUsd(wallet.lifetime_net_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Connects Balance</span>
                                <span className="font-semibold">{member.connects_balance} connects</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">Seller Reputation Metrics</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            {member.seller_profile ? (
                                <>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Level</span>
                                        <Badge variant="secondary">{member.seller_profile.level}</Badge>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Rating</span>
                                        <span className="font-semibold">
                                            {member.seller_profile.avg_rating !== null ? Number(member.seller_profile.avg_rating).toFixed(2) : 'N/A'} (
                                            {member.seller_profile.reviews_count})
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Completed Orders</span>
                                        <span className="font-semibold">{member.seller_profile.orders_completed}</span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">On-Time Rate</span>
                                        <span className="font-semibold">{member.seller_profile.on_time_rate}%</span>
                                    </div>
                                </>
                            ) : (
                                <p className="text-muted-foreground">Buyer-only account (no seller profile created).</p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <ShoppingBag className="text-brand-500 size-4" /> Orders ({orders.length})
                            </CardTitle>
                            <CardDescription>Read-only order inspection for Support verification.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-xs">
                            {orders.length === 0 ? (
                                <p className="text-muted-foreground">No orders found for this user.</p>
                            ) : (
                                orders.map((o) => (
                                    <div key={o.id} className="border-border/70 flex items-center justify-between gap-2 rounded-lg border p-3">
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono font-semibold">{o.order_number}</span>
                                                <Badge variant="outline" className="text-[10px]">
                                                    {o.role_in_order}
                                                </Badge>
                                                <Badge variant="secondary" className="text-[10px]">
                                                    {o.status_label}
                                                </Badge>
                                            </div>
                                            <p className="mt-0.5 truncate font-medium">{o.gig_title}</p>
                                            <p className="text-muted-foreground">
                                                Counterparty: {o.counterparty_name} · {formatUsd(o.total_cents)}
                                            </p>
                                        </div>
                                        {canInspectContent && (
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={route('support.orders.show', o.id)}>
                                                    Inspect <ExternalLink className="size-3" />
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Briefcase className="size-4 text-indigo-500" /> Contracts ({contracts.length})
                            </CardTitle>
                            <CardDescription>Read-only milestone &amp; hourly contract inspection.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-xs">
                            {contracts.length === 0 ? (
                                <p className="text-muted-foreground">No contracts found for this user.</p>
                            ) : (
                                contracts.map((c) => (
                                    <div key={c.id} className="border-border/70 flex items-center justify-between gap-2 rounded-lg border p-3">
                                        <div className="min-w-0">
                                            <div className="flex items-center gap-2">
                                                <span className="font-mono font-semibold">{c.contract_number}</span>
                                                <Badge variant="outline" className="text-[10px]">
                                                    {c.role_in_contract}
                                                </Badge>
                                                <Badge variant="secondary" className="text-[10px]">
                                                    {c.status_label}
                                                </Badge>
                                            </div>
                                            <p className="mt-0.5 truncate font-medium">{c.title}</p>
                                            <p className="text-muted-foreground">
                                                {c.contract_type_label} · {c.counterparty_name}
                                            </p>
                                        </div>
                                        {canInspectContent && (
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={route('support.contracts.show', c.id)}>
                                                    Inspect <ExternalLink className="size-3" />
                                                </Link>
                                            </Button>
                                        )}
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <MessagesSquare className="size-4 text-emerald-500" /> Member Conversations ({conversations.length})
                            </CardTitle>
                            <CardDescription>Strictly read-only transcript viewer for trust &amp; dispute safety.</CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-2 text-xs">
                            {conversations.length === 0 ? (
                                <p className="text-muted-foreground">No conversations yet.</p>
                            ) : (
                                conversations.map((conv) => (
                                    <div key={conv.id} className="border-border/70 flex items-center justify-between gap-2 rounded-lg border p-3">
                                        <div className="min-w-0">
                                            <p className="font-semibold">
                                                {conv.participant_one} ↔ {conv.participant_two}
                                            </p>
                                            <p className="text-muted-foreground truncate">{conv.last_message_preview || 'No text preview'}</p>
                                        </div>
                                        {canInspectContent && (
                                            <Button size="sm" variant="outline" asChild>
                                                <Link href={route('support.conversations.show', conv.id)}>Read Thread</Link>
                                            </Button>
                                        )}
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <Ticket className="text-brand-500 size-4" /> Tickets &amp; Disputes
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-3 text-xs">
                            <div className="space-y-1.5">
                                <p className="text-muted-foreground font-semibold uppercase">Support Tickets ({tickets.length})</p>
                                {tickets.length === 0 ? (
                                    <p className="text-muted-foreground">No support tickets.</p>
                                ) : (
                                    tickets.map((t) => (
                                        <Link
                                            key={t.id}
                                            href={route('support.tickets.show', t.id)}
                                            className="border-border/70 hover:bg-muted/40 flex items-center justify-between rounded-lg border p-2.5"
                                        >
                                            <span className="truncate font-medium">
                                                {t.ticket_number} · {t.subject}
                                            </span>
                                            <Badge variant="outline" className="text-[10px]">
                                                {t.status_label}
                                            </Badge>
                                        </Link>
                                    ))
                                )}
                            </div>
                            <div className="space-y-1.5 border-t pt-3">
                                <p className="text-muted-foreground flex items-center gap-1 font-semibold uppercase">
                                    <Gavel className="size-3.5" /> Disputes ({disputes.length})
                                </p>
                                {disputes.length === 0 ? (
                                    <p className="text-muted-foreground">No disputes.</p>
                                ) : (
                                    disputes.map((d) => (
                                        <Link
                                            key={d.id}
                                            href={route('disputes.show', d.id)}
                                            className="border-border/70 hover:bg-muted/40 flex items-center justify-between rounded-lg border p-2.5"
                                        >
                                            <span className="font-mono font-semibold">{d.dispute_number}</span>
                                            <Badge variant="outline" className="text-[10px]">
                                                {d.status_label} · {formatUsd(d.escrow_amount_cents)}
                                            </Badge>
                                        </Link>
                                    ))
                                )}
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {auditLogs.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-sm">Security &amp; Impersonation Audit History</CardTitle>
                        </CardHeader>
                        <CardContent className="divide-y text-xs">
                            {auditLogs.map((log) => (
                                <div key={log.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                    <div>
                                        <Badge variant="outline" className="mr-2 font-mono text-[10px]">
                                            {log.action}
                                        </Badge>
                                        <span>{log.summary}</span>
                                    </div>
                                    <span className="text-muted-foreground">
                                        {log.actor_name ?? 'System'} · {log.ip_address ?? 'N/A'} · {new Date(log.created_at).toLocaleString()}
                                    </span>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}
