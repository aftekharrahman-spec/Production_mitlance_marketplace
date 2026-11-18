import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { CookieConsentBanner } from '@/components/cookie-consent';
import { MobileBottomNav } from '@/components/mobile-bottom-nav';
import { PageTransition } from '@/components/motion';
import { ImpersonationBanner } from '@/components/support/impersonation-banner';
import { LiveChatWidget } from '@/components/support/live-chat-widget';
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
            <AppContent variant="sidebar" className="overflow-x-hidden pb-16 md:pb-0">
                <ImpersonationBanner />
                <AppSidebarHeader breadcrumbs={breadcrumbs} panel={resolvedPanel} />
                <PageTransition className="flex flex-1 flex-col">{children}</PageTransition>
            </AppContent>
            <MobileBottomNav />
            <LiveChatWidget />
            <CookieConsentBanner />
        </AppShell>
    );
}
