import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useCurrency } from '@/hooks/use-currency';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, Award, ShieldAlert, Wallet } from 'lucide-react';

interface MemberData {
    id: number;
    name: string;
    username: string | null;
    email: string;
    status: string;
    is_staff: boolean;
    roles: string[];
    country_code: string | null;
    connects_balance: number;
    email_verified: boolean;
    phone_verified: boolean;
    kyc_status: string;
    tax_completed: boolean;
    created_at: string | null;
    seller_profile: {
        display_name: string;
        level: string;
        level_label: string;
        is_pro_verified: boolean;
        rating_avg: number | null;
        reviews_count: number;
        completed_orders_count: number;
        on_time_rate: number;
        completion_rate: number;
    } | null;
}

interface Props {
    member: MemberData;
    wallet: { pending_clearance_cents: number; available_cents: number; lifetime_net_cents: number };
    orders: { id: number; order_number: string; title: string; status_label: string; total_cents: number; created_at: string | null }[];
    contracts: { id: number; contract_number: string; title: string; status_label: string; agreed_amount_cents: number; created_at: string | null }[];
    auditLogs: { id: number; action: string; summary: string; actor_name: string; created_at: string }[];
    canManageUsers: boolean;
    sellerLevels: { value: string; label: string }[];
}

export default function AdminUserShow({ member, wallet, orders, contracts, auditLogs, canManageUsers, sellerLevels }: Props) {
    const { formatUsd } = useCurrency();

    const statusForm = useForm<{ status: string; reason: string }>({
        status: member.status,
        reason: '',
    });

    const levelForm = useForm<{ level: string; is_pro_verified: boolean; reason: string }>({
        level: member.seller_profile?.level ?? 'new',
        is_pro_verified: member.seller_profile?.is_pro_verified ?? false,
        reason: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'Admin Console', href: '/admin' },
        { title: 'Users', href: '/admin/users' },
        { title: member.name, href: `/admin/users/${member.id}` },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title={`${member.name} · Admin`} />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-center justify-between gap-4">
                    <div className="space-y-1">
                        <Link
                            href={route('admin.users.index')}
                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1.5 text-xs"
                        >
                            <ArrowLeft className="size-3.5" /> Back to Users
                        </Link>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold">{member.name}</h1>
                            {member.username && <span className="text-muted-foreground text-sm">@{member.username}</span>}
                            <Badge variant={member.status === 'active' ? 'secondary' : 'destructive'} className="capitalize">
                                {member.status}
                            </Badge>
                        </div>
                        <p className="text-muted-foreground text-xs">
                            ID #{member.id} · {member.email} · Roles: {member.roles.join(', ')}
                        </p>
                    </div>
                    <Button size="sm" variant="outline" asChild>
                        <Link href={route('support.users.show', member.id)}>Open Support 360°</Link>
                    </Button>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="text-sm">Verification Compliance</CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Email</span>
                                <Badge variant={member.email_verified ? 'secondary' : 'outline'}>
                                    {member.email_verified ? 'Verified' : 'Pending'}
                                </Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Phone OTP</span>
                                <Badge variant={member.phone_verified ? 'secondary' : 'outline'}>{member.phone_verified ? 'Verified' : 'None'}</Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">KYC ID</span>
                                <Badge variant="outline" className="capitalize">
                                    {member.kyc_status}
                                </Badge>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Tax Profile</span>
                                <Badge variant={member.tax_completed ? 'secondary' : 'outline'}>
                                    {member.tax_completed ? 'Submitted' : 'Missing'}
                                </Badge>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm">
                                <Wallet className="size-4 text-emerald-500" /> Wallet Summary
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Available</span>
                                <span className="font-bold text-emerald-600">{formatUsd(wallet.available_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Pending Clearance</span>
                                <span>{formatUsd(wallet.pending_clearance_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Lifetime Net</span>
                                <span>{formatUsd(wallet.lifetime_net_cents)}</span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-muted-foreground">Connects</span>
                                <span>{member.connects_balance}</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader className="pb-2">
                            <CardTitle className="flex items-center gap-2 text-sm">
                                <Award className="size-4 text-amber-500" /> Reputation Snapshot
                            </CardTitle>
                        </CardHeader>
                        <CardContent className="space-y-1.5 text-xs">
                            {member.seller_profile ? (
                                <>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Current Level</span>
                                        <Badge variant="secondary">{member.seller_profile.level_label}</Badge>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Pro Verified</span>
                                        <Badge variant={member.seller_profile.is_pro_verified ? 'default' : 'outline'}>
                                            {member.seller_profile.is_pro_verified ? 'Yes' : 'No'}
                                        </Badge>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Rating</span>
                                        <span>
                                            {member.seller_profile.rating_avg !== null ? Number(member.seller_profile.rating_avg).toFixed(2) : 'N/A'}{' '}
                                            ({member.seller_profile.reviews_count})
                                        </span>
                                    </div>
                                    <div className="flex justify-between">
                                        <span className="text-muted-foreground">Completed Orders</span>
                                        <span>{member.seller_profile.completed_orders_count}</span>
                                    </div>
                                </>
                            ) : (
                                <p className="text-muted-foreground">No seller profile activated.</p>
                            )}
                        </CardContent>
                    </Card>
                </div>

                {canManageUsers && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card className="border-rose-500/25">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ShieldAlert className="size-4 text-rose-500" /> Account Status Control
                                </CardTitle>
                                <CardDescription>Suspended or banned accounts are signed out immediately across active sessions.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        statusForm.patch(route('admin.users.status', member.id));
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Account Status</Label>
                                        <select
                                            value={statusForm.data.status}
                                            onChange={(e) => statusForm.setData('status', e.target.value)}
                                            className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                        >
                                            <option value="active">Active</option>
                                            <option value="suspended">Suspended</option>
                                            <option value="banned">Banned</option>
                                        </select>
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Moderation Note (audited)</Label>
                                        <Textarea
                                            rows={2}
                                            value={statusForm.data.reason}
                                            onChange={(e) => statusForm.setData('reason', e.target.value)}
                                            placeholder="Reason for enforcement change..."
                                        />
                                    </div>
                                    <Button type="submit" size="sm" variant="destructive" disabled={statusForm.processing}>
                                        Apply Account Status
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        {member.seller_profile && (
                            <Card className="border-amber-500/25">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <Award className="size-4 text-amber-500" /> Manual Seller Level &amp; Pro Override
                                    </CardTitle>
                                    <CardDescription>Promote trusted sellers or toggle the curated Pro Verified badge.</CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            levelForm.patch(route('admin.users.seller-level', member.id));
                                        }}
                                        className="space-y-3 text-sm"
                                    >
                                        <div className="space-y-1">
                                            <Label className="text-xs">Seller Level</Label>
                                            <select
                                                value={levelForm.data.level}
                                                onChange={(e) => levelForm.setData('level', e.target.value)}
                                                className="border-input bg-background h-9 w-full rounded-md border px-3 text-xs"
                                            >
                                                {sellerLevels.map((lvl) => (
                                                    <option key={lvl.value} value={lvl.value}>
                                                        {lvl.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <label className="flex items-center gap-2 text-xs font-medium">
                                            <Checkbox
                                                checked={levelForm.data.is_pro_verified}
                                                onCheckedChange={(checked) => levelForm.setData('is_pro_verified', Boolean(checked))}
                                            />
                                            Grant Pro Verified Badge
                                        </label>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Override Note (audited)</Label>
                                            <Textarea
                                                rows={2}
                                                value={levelForm.data.reason}
                                                onChange={(e) => levelForm.setData('reason', e.target.value)}
                                                placeholder="Optional rationale for manual override..."
                                            />
                                        </div>
                                        <Button type="submit" size="sm" disabled={levelForm.processing} className="bg-brand-600 text-white">
                                            Save Level &amp; Badge
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        )}
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-2">
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Recent Orders ({orders.length})</CardTitle>
                        </CardHeader>
                        <CardContent className="divide-y text-xs">
                            {orders.length === 0 ? (
                                <p className="text-muted-foreground">No orders.</p>
                            ) : (
                                orders.map((o) => (
                                    <div key={o.id} className="flex items-center justify-between py-2.5">
                                        <div className="min-w-0">
                                            <span className="font-mono font-semibold">{o.order_number}</span>
                                            <p className="text-muted-foreground truncate">{o.title}</p>
                                        </div>
                                        <Badge variant="outline">{o.status_label}</Badge>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>

                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Recent Contracts ({contracts.length})</CardTitle>
                        </CardHeader>
                        <CardContent className="divide-y text-xs">
                            {contracts.length === 0 ? (
                                <p className="text-muted-foreground">No contracts.</p>
                            ) : (
                                contracts.map((c) => (
                                    <div key={c.id} className="flex items-center justify-between py-2.5">
                                        <div className="min-w-0">
                                            <span className="font-mono font-semibold">{c.contract_number}</span>
                                            <p className="text-muted-foreground truncate">{c.title}</p>
                                        </div>
                                        <Badge variant="outline">{c.status_label}</Badge>
                                    </div>
                                ))
                            )}
                        </CardContent>
                    </Card>
                </div>

                {auditLogs.length > 0 && (
                    <Card>
                        <CardHeader>
                            <CardTitle className="text-base">Account Audit History</CardTitle>
                        </CardHeader>
                        <CardContent className="divide-y text-xs">
                            {auditLogs.map((l) => (
                                <div key={l.id} className="flex flex-wrap items-center justify-between gap-2 py-2.5">
                                    <div>
                                        <Badge variant="outline" className="mr-2 font-mono text-[10px]">
                                            {l.action}
                                        </Badge>
                                        <span>{l.summary}</span>
                                    </div>
                                    <span className="text-muted-foreground">
                                        {l.actor_name} · {new Date(l.created_at).toLocaleString()}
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
