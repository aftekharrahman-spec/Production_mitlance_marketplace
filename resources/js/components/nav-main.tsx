import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useAuth } from '@/hooks/use-auth';
import { spring } from '@/lib/motion';
import { type NavGroup } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import { motion } from 'motion/react';

function isActive(currentUrl: string, itemUrl: string) {
    const path = currentUrl.split('?')[0];
    if (path === itemUrl) return true;
    if (['/dashboard', '/admin', '/support'].includes(itemUrl)) return false;
    return path.startsWith(`${itemUrl}/`);
}

export function NavMain({ groups = [] }: { groups: NavGroup[] }) {
    const page = usePage();
    const { can } = useAuth();

    return (
        <>
            {groups.map((group) => {
                const items = group.items.filter((item) => !item.permission || can(item.permission));
                if (items.length === 0) return null;

                return (
                    <SidebarGroup key={group.title} className="px-2 py-1">
                        <SidebarGroupLabel className="text-[11px] font-semibold tracking-wider uppercase opacity-70">{group.title}</SidebarGroupLabel>
                        <SidebarMenu>
                            {items.map((item) => {
                                const active = isActive(page.url, item.url);

                                if (item.soon) {
                                    return (
                                        <SidebarMenuItem key={item.title}>
                                            <SidebarMenuButton
                                                tooltip={`${item.title} — coming soon`}
                                                className="cursor-not-allowed opacity-50"
                                                aria-disabled
                                            >
                                                {item.icon && <item.icon />}
                                                <span>{item.title}</span>
                                                <span className="bg-muted text-muted-foreground ms-auto rounded-full px-1.5 py-px text-[10px] font-semibold group-data-[collapsible=icon]:hidden">
                                                    Soon
                                                </span>
                                            </SidebarMenuButton>
                                        </SidebarMenuItem>
                                    );
                                }

                                return (
                                    <SidebarMenuItem key={item.title} className="relative">
                                        {active && (
                                            <motion.span
                                                layoutId="sidebar-active-pill"
                                                transition={spring.snappy}
                                                className="bg-sidebar-accent ring-sidebar-border absolute inset-0 rounded-md ring-1"
                                            />
                                        )}
                                        <SidebarMenuButton
                                            asChild
                                            isActive={active}
                                            tooltip={item.title}
                                            className="relative data-[active=true]:bg-transparent"
                                        >
                                            <Link href={item.url} prefetch>
                                                {item.icon && <item.icon className={active ? 'text-primary' : undefined} />}
                                                <span className={active ? 'font-semibold' : undefined}>{item.title}</span>
                                            </Link>
                                        </SidebarMenuButton>
                                    </SidebarMenuItem>
                                );
                            })}
                        </SidebarMenu>
                    </SidebarGroup>
                );
            })}
        </>
    );
}
