import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { PaginationMeta } from '@/types/job';
import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

const STATUS_TONES: Record<string, string> = {
    open: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    in_review: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    hired: 'bg-brand-500/12 text-brand-700 dark:text-brand-300 border-brand-500/30',
    closed: 'bg-muted text-muted-foreground border-border',
    expired: 'bg-muted text-muted-foreground border-border',

    submitted: 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/30',
    shortlisted: 'bg-brand-500/12 text-brand-700 dark:text-brand-300 border-brand-500/30',
    interviewing: 'bg-violet-500/12 text-violet-700 dark:text-violet-300 border-violet-500/30',
    declined: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    withdrawn: 'bg-muted text-muted-foreground border-border',

    active: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    paused: 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/30',
    completed: 'bg-brand-500/12 text-brand-700 dark:text-brand-300 border-brand-500/30',
    ended: 'bg-muted text-muted-foreground border-border',

    draft: 'bg-muted text-muted-foreground border-border',
    funded: 'bg-brand-500/12 text-brand-700 dark:text-brand-300 border-brand-500/30',
    revision_requested: 'bg-orange-500/12 text-orange-700 dark:text-orange-300 border-orange-500/30',
    approved: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    refunded: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
    paid: 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/30',
    disputed: 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border-rose-500/30',
};

export function WorkflowStatusBadge({ status, label, className }: { status: string; label: string; className?: string }) {
    return (
        <Badge variant="outline" className={cn('font-medium', STATUS_TONES[status] ?? 'border-border text-foreground', className)}>
            {label}
        </Badge>
    );
}

export function PaginationBar({ pagination }: { pagination: PaginationMeta }) {
    if (pagination.last_page <= 1) {
        return null;
    }

    return (
        <div className="flex items-center justify-between gap-4 border-t pt-4">
            <p className="text-muted-foreground text-xs">
                Page {pagination.current_page} of {pagination.last_page} · {pagination.total} total
            </p>
            <div className="flex items-center gap-2">
                {pagination.prev_url ? (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={pagination.prev_url} preserveScroll>
                            <ChevronLeft className="size-4" />
                            Previous
                        </Link>
                    </Button>
                ) : (
                    <Button variant="outline" size="sm" disabled>
                        <ChevronLeft className="size-4" />
                        Previous
                    </Button>
                )}

                {pagination.next_url ? (
                    <Button variant="outline" size="sm" asChild>
                        <Link href={pagination.next_url} preserveScroll>
                            Next
                            <ChevronRight className="size-4" />
                        </Link>
                    </Button>
                ) : (
                    <Button variant="outline" size="sm" disabled>
                        Next
                        <ChevronRight className="size-4" />
                    </Button>
                )}
            </div>
        </div>
    );
}
