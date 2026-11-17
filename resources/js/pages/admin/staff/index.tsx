import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, router, useForm } from '@inertiajs/react';
import { KeyRound, ShieldCheck, UserCog, UserPlus } from 'lucide-react';

interface StaffRow {
    id: number;
    name: string;
    username: string | null;
    email: string;
    status: string;
    roles: string[];
    permissions: string[];
    last_seen_at: string | null;
}

interface RoleDef {
    value: string;
    label: string;
    permissions: string[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Staff & Roles', href: '/admin/staff' },
];

export default function AdminStaffIndex({
    staffMembers,
    staffRoles,
    allPermissions,
    isSuperAdminActor,
}: {
    staffMembers: StaffRow[];
    staffRoles: RoleDef[];
    allPermissions: string[];
    isSuperAdminActor: boolean;
}) {
    const form = useForm({
        name: '',
        username: '',
        email: '',
        password: '',
        role: 'support',
    });

    const assignableRoles = isSuperAdminActor ? staffRoles : staffRoles.filter((r) => r.value !== 'super_admin');

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Staff & Roles · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Staff Accounts &amp; RBAC Matrix</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Create Support and Admin staff accounts, reassign RBAC roles, and inspect exact Spatie permissions ({allPermissions.length}{' '}
                        scopes).
                    </p>
                </div>

                <div className="grid gap-6 lg:grid-cols-12">
                    <Card className="lg:col-span-4">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 text-base">
                                <UserPlus className="text-brand-500 size-4" /> Create Staff Member
                            </CardTitle>
                            <CardDescription>Verified immediately with assigned role permissions.</CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post(route('admin.staff.store'), {
                                        onSuccess: () => form.reset(),
                                    });
                                }}
                                className="space-y-3 text-sm"
                            >
                                <div className="space-y-1">
                                    <Label className="text-xs">Full Name</Label>
                                    <Input required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                                    {form.errors.name && <p className="text-xs text-rose-500">{form.errors.name}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Username</Label>
                                    <Input
                                        required
                                        value={form.data.username}
                                        onChange={(e) => form.setData('username', e.target.value.toLowerCase())}
                                    />
                                    {form.errors.username && <p className="text-xs text-rose-500">{form.errors.username}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Work Email</Label>
                                    <Input type="email" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                                    {form.errors.email && <p className="text-xs text-rose-500">{form.errors.email}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Initial Password (min 8 chars)</Label>
                                    <Input
                                        type="password"
                                        required
                                        value={form.data.password}
                                        onChange={(e) => form.setData('password', e.target.value)}
                                    />
                                    {form.errors.password && <p className="text-xs text-rose-500">{form.errors.password}</p>}
                                </div>
                                <div className="space-y-1">
                                    <Label className="text-xs">Staff Role</Label>
                                    <select
                                        value={form.data.role}
                                        onChange={(e) => form.setData('role', e.target.value)}
                                        className="border-input bg-background h-9 w-full rounded-md border px-2 text-xs"
                                    >
                                        {assignableRoles.map((r) => (
                                            <option key={r.value} value={r.value}>
                                                {r.label} ({r.permissions.length} permissions)
                                            </option>
                                        ))}
                                    </select>
                                </div>
                                <Button type="submit" disabled={form.processing} className="bg-brand-600 w-full text-white">
                                    Create Staff Account
                                </Button>
                            </form>
                        </CardContent>
                    </Card>

                    <div className="space-y-3 lg:col-span-8">
                        {staffMembers.map((member) => {
                            const currentRole = member.roles[0] ?? 'support';
                            const canEditTarget = isSuperAdminActor || currentRole !== 'super_admin';
                            return (
                                <Card key={member.id}>
                                    <CardContent className="flex flex-wrap items-center justify-between gap-4 p-4">
                                        <div className="min-w-0 space-y-1">
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <UserCog className="text-brand-500 size-4" />
                                                <span className="text-sm font-bold">{member.name}</span>
                                                <Badge variant={member.status === 'active' ? 'secondary' : 'destructive'} className="capitalize">
                                                    {member.status}
                                                </Badge>
                                                <Badge variant="outline">{currentRole}</Badge>
                                            </div>
                                            <p className="text-muted-foreground text-xs">
                                                {member.email} · {member.permissions.length} effective permissions
                                            </p>
                                        </div>

                                        {canEditTarget && (
                                            <div className="flex flex-wrap items-center gap-2 text-xs">
                                                <select
                                                    value={currentRole}
                                                    onChange={(e) =>
                                                        router.patch(route('admin.staff.update', member.id), {
                                                            role: e.target.value,
                                                            status: member.status,
                                                        })
                                                    }
                                                    className="border-input bg-background h-8 rounded-md border px-2 text-xs"
                                                >
                                                    {assignableRoles.map((r) => (
                                                        <option key={r.value} value={r.value}>
                                                            {r.label}
                                                        </option>
                                                    ))}
                                                </select>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.patch(route('admin.staff.update', member.id), {
                                                            role: currentRole,
                                                            status: member.status === 'active' ? 'suspended' : 'active',
                                                        })
                                                    }
                                                >
                                                    {member.status === 'active' ? 'Suspend' : 'Reactivate'}
                                                </Button>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>
                            );
                        })}
                    </div>
                </div>

                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-base">
                            <KeyRound className="size-4 text-amber-500" /> Role Permission Matrix
                        </CardTitle>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-3">
                        {staffRoles.map((r) => (
                            <div key={r.value} className="border-border/80 space-y-2 rounded-xl border p-4 text-xs">
                                <div className="flex items-center gap-2 font-bold">
                                    <ShieldCheck className="text-brand-500 size-4" />
                                    {r.label}
                                </div>
                                <div className="flex flex-wrap gap-1">
                                    {r.permissions.map((perm) => (
                                        <Badge key={perm} variant="outline" className="font-mono text-[10px]">
                                            {perm}
                                        </Badge>
                                    ))}
                                </div>
                            </div>
                        ))}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
