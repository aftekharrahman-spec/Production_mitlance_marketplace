import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import { ScrollText, Search } from 'lucide-react';
import { useState } from 'react';

interface AuditRow {
    id: number;
    action: string;
    summary: string;
    actor_name: string;
    actor_email: string | null;
    impersonated_name: string | null;
    auditable_type: string | null;
    auditable_id: number | null;
    metadata: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
}

interface Props {
    filters: { q: string; action: string; actor_id: string };
    staffActors: { id: number; name: string }[];
    logs: AuditRow[];
    pagination: { current_page: number; last_page: number; total: number; prev_url: string | null; next_url: string | null };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Audit Log', href: '/admin/audit' },
];

export default function AdminAuditLogIndex({ filters, staffActors, logs, pagination }: Props) {
    const [q, setQ] = useState(filters.q);

    const applyFilter = (patch: Partial<typeof filters>) => {
        router.get(route('admin.audit.index'), { ...filters, q: q.trim(), ...patch }, { preserveState: true });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Audit Log Explorer · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div>
                    <h1 className="font-display text-2xl font-bold tracking-tight">Immutable Staff &amp; Security Audit Log</h1>
                    <p className="text-muted-foreground mt-1 text-sm">
                        Tamper-evident chronological trail covering impersonation sessions, moderation actions, settings updates, and staff RBAC
                        edits.
                    </p>
                </div>

                <form
                    onSubmit={(e) => {
                        e.preventDefault();
                        applyFilter({});
                    }}
                    className="flex flex-wrap items-center gap-2"
                >
                    <div className="relative min-w-[240px] flex-1">
                        <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                        <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Search summary, action, IP..." className="ps-9" />
                    </div>
                    <select
                        value={filters.action}
                        onChange={(e) => applyFilter({ action: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Event Domains</option>
                        <option value="user.impersonation.">Impersonation</option>
                        <option value="user.">User Moderation &amp; Levels</option>
                        <option value="staff.">Staff &amp; RBAC</option>
                        <option value="settings.">Settings &amp; Fees</option>
                        <option value="currency.">Currencies &amp; FX</option>
                        <option value="cms.">CMS Content</option>
                        <option value="taxonomy.">Categories &amp; Skills</option>
                        <option value="job.">Job Moderation</option>
                        <option value="support.">Support Desk</option>
                        <option value="kb.">Knowledge Base</option>
                    </select>
                    <select
                        value={filters.actor_id}
                        onChange={(e) => applyFilter({ actor_id: e.target.value })}
                        className="border-input bg-background h-9 rounded-md border px-3 text-xs"
                    >
                        <option value="all">All Staff Actors</option>
                        {staffActors.map((a) => (
                            <option key={a.id} value={a.id}>
                                {a.name}
                            </option>
                        ))}
                    </select>
                    <Button type="submit" size="sm" className="bg-brand-600 hover:bg-brand-700 text-white">
                        Filter
                    </Button>
                </form>

                {logs.length === 0 ? (
                    <Card className="border-dashed p-10 text-center text-sm">
                        <ScrollText className="text-muted-foreground/60 mx-auto mb-2 size-8" />
                        <p className="font-semibold">No audit events match your filter.</p>
                    </Card>
                ) : (
                    <div className="space-y-2.5">
                        {logs.map((log) => (
                            <Card key={log.id}>
                                <CardContent className="space-y-1.5 p-4 text-xs">
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <Badge variant="outline" className="font-mono text-[10px]">
                                                {log.action}
                                            </Badge>
                                            <span className="text-sm font-semibold">{log.summary}</span>
                                        </div>
                                        <span className="text-muted-foreground">{new Date(log.created_at).toLocaleString()}</span>
                                    </div>
                                    <div className="text-muted-foreground flex flex-wrap items-center gap-4">
                                        <span>
                                            Actor: <strong>{log.actor_name}</strong>
                                            {log.actor_email ? ` (${log.actor_email})` : ''}
                                        </span>
                                        {log.impersonated_name && <span>Impersonated: {log.impersonated_name}</span>}
                                        {log.auditable_type && (
                                            <span>
                                                Target: {log.auditable_type} #{log.auditable_id}
                                            </span>
                                        )}
                                        <span>IP: {log.ip_address ?? 'N/A'}</span>
                                    </div>
                                    {log.metadata && (
                                        <pre className="bg-muted/50 mt-2 overflow-x-auto rounded-lg p-2.5 font-mono text-[11px]">
                                            {JSON.stringify(log.metadata, null, 2)}
                                        </pre>
                                    )}
                                </CardContent>
                            </Card>
                        ))}
                    </div>
                )}

                {pagination.last_page > 1 && (
                    <div className="flex items-center justify-between text-xs">
                        <span className="text-muted-foreground">
                            Page {pagination.current_page} of {pagination.last_page} ({pagination.total} events)
                        </span>
                        <div className="flex gap-2">
                            {pagination.prev_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.prev_url}>Previous</Link>
                                </Button>
                            )}
                            {pagination.next_url && (
                                <Button size="sm" variant="outline" asChild>
                                    <Link href={pagination.next_url}>Next</Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
