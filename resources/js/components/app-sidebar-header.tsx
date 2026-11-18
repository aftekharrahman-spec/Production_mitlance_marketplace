import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { CurrencySwitcher } from '@/components/currency-switcher';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { NotificationsDropdown } from '@/components/notifications-dropdown';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useAuth } from '@/hooks/use-auth';
import { type BreadcrumbItem as BreadcrumbItemType, type Panel } from '@/types';
import { Link } from '@inertiajs/react';
import { Globe, LifeBuoy, ShieldCheck, Sparkles } from 'lucide-react';

const panelBadgeConfig: Record<Panel, { label: string; icon: typeof Sparkles; className: string }> = {
    admin: {
        label: 'Admin Console',
        icon: ShieldCheck,
        className: 'border-brand-500/30 bg-brand-500/10 text-brand-700 dark:text-brand-300',
    },
    support: {
        label: 'Support Desk',
        icon: LifeBuoy,
        className: 'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300',
    },
    member: {
        label: 'Marketplace',
        icon: Sparkles,
        className: 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    },
};

export function AppSidebarHeader({ breadcrumbs = [], panel = 'member' }: { breadcrumbs?: BreadcrumbItemType[]; panel?: Panel }) {
    const { user, hasRole } = useAuth();
    const badge = panelBadgeConfig[panel];
    const BadgeIcon = badge.icon;

    const label =
        panel === 'admin'
            ? hasRole('super_admin')
                ? 'Super Admin'
                : 'Admin'
            : panel === 'support'
              ? 'Support Desk'
              : user.active_mode === 'seller'
                ? 'Seller Mode'
                : 'Buyer Mode';

    return (
        <header className="border-sidebar-border/60 bg-background/80 sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b px-3 backdrop-blur-md transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 sm:h-16 sm:px-4">
            <div className="flex min-w-0 flex-1 items-center gap-1.5 sm:gap-2">
                <SidebarTrigger className="-ms-1 shrink-0" />
                <div className="min-w-0 truncate">
                    <Breadcrumbs breadcrumbs={breadcrumbs} />
                </div>
            </div>

            <div className="flex shrink-0 items-center gap-1.5 sm:gap-2">
                <Badge variant="outline" className={`hidden gap-1.5 font-medium sm:inline-flex ${badge.className}`}>
                    <BadgeIcon className="size-3.5" />
                    {label}
                </Badge>

                <Button variant="ghost" size="sm" asChild className="text-muted-foreground hidden sm:inline-flex">
                    <Link href={route('home')}>
                        <Globe className="size-4" />
                        <span>Explore</span>
                    </Link>
                </Button>

                <div className="hidden sm:flex sm:items-center sm:gap-2">
                    <LocaleSwitcher compact />
                    <CurrencySwitcher compact />
                </div>

                <NotificationsDropdown />

                <AppearanceToggleDropdown />
            </div>
        </header>
    );
}
