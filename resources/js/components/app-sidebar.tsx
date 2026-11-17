import { CurrencySwitcher } from '@/components/currency-switcher';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { ModeSwitcher } from '@/components/mode-switcher';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { navFor, panelMeta } from '@/config/navigation';
import { useAuth } from '@/hooks/use-auth';
import { useI18n } from '@/lib/i18n';
import { type Panel } from '@/types';
import { Link } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';
import AppLogo from './app-logo';

export function AppSidebar({ panel }: { panel: Panel }) {
    const { user } = useAuth();
    const { isRtl } = useI18n();
    const meta = panelMeta[panel];

    return (
        <Sidebar collapsible="icon" variant="inset" side={isRtl ? 'right' : 'left'}>
            <SidebarHeader className="gap-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={meta.home} prefetch>
                                <AppLogo subtitle={meta.label} />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                {panel === 'member' && <ModeSwitcher />}
            </SidebarHeader>

            <SidebarContent>
                <NavMain groups={navFor(panel, user.active_mode)} />
            </SidebarContent>

            <SidebarFooter>
                <div className="flex flex-wrap items-center gap-1.5 px-1 pb-1 group-data-[collapsible=icon]:hidden sm:hidden">
                    <LocaleSwitcher compact />
                    <CurrencySwitcher compact />
                </div>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton asChild tooltip="View marketplace" className="text-muted-foreground">
                            <Link href={route('home')}>
                                <ExternalLink />
                                <span>View marketplace</span>
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
