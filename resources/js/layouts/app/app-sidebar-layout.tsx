import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { PageTransition } from '@/components/motion';
import { useAuth } from '@/hooks/use-auth';
import { type BreadcrumbItem, type Panel } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
    panel,
}: {
    children: React.ReactNode;
    breadcrumbs?: BreadcrumbItem[];
    panel?: Panel;
}) {
    const { user, hasRole } = useAuth();

    const resolvedPanel: Panel = panel ?? (user?.is_staff ? (hasRole('super_admin', 'admin') ? 'admin' : 'support') : 'member');

    return (
        <AppShell variant="sidebar">
            <AppSidebar panel={resolvedPanel} />
            <AppContent variant="sidebar" className="overflow-x-hidden">
                <AppSidebarHeader breadcrumbs={breadcrumbs} panel={resolvedPanel} />
                <PageTransition className="flex flex-1 flex-col">{children}</PageTransition>
            </AppContent>
        </AppShell>
    );
}
