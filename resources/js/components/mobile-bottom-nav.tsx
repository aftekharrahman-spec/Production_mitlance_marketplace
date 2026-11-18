import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/react';
import {
    BarChart3,
    Briefcase,
    Compass,
    Gavel,
    Grid,
    Heart,
    Home,
    LayoutDashboard,
    LogIn,
    MessageSquare,
    Package,
    Radio,
    Settings,
    ShieldCheck,
    ShoppingBag,
    Ticket,
    Users,
} from 'lucide-react';

export function MobileBottomNav() {
    const page = usePage<SharedData>();
    const { auth, unreadCounts } = page.props;
    const { t } = useI18n();
    const user = auth?.user;
    const roles = auth?.roles ?? [];
    const currentUrl = page.url.split('?')[0] || '/';
    const unreadMessages = unreadCounts?.messages ?? 0;

    const isAdmin = roles.includes('super_admin') || roles.includes('admin');
    const isSupport = !isAdmin && roles.includes('support');
    const isSellerMode = Boolean(user && !user.is_staff && user.active_mode === 'seller');

    const tabs = !user
        ? [
              { label: t('nav.home', 'Home'), href: '/', icon: Home, match: (u: string) => u === '/' },
              {
                  label: t('nav.explore_gigs', 'Gigs'),
                  href: '/gigs',
                  icon: Compass,
                  match: (u: string) => u.startsWith('/gigs') || u.startsWith('/@'),
              },
              { label: t('nav.find_work', 'Jobs'), href: '/jobs', icon: Briefcase, match: (u: string) => u.startsWith('/jobs') },
              { label: t('nav.categories', 'Categories'), href: '/categories', icon: Grid, match: (u: string) => u.startsWith('/categories') },
              {
                  label: t('nav.sign_in', 'Sign in'),
                  href: '/login',
                  icon: LogIn,
                  match: (u: string) => u.startsWith('/login') || u.startsWith('/register'),
              },
          ]
        : isAdmin
          ? [
                { label: 'Console', href: '/admin', icon: ShieldCheck, match: (u: string) => u === '/admin' },
                { label: 'Gigs', href: '/admin/gigs', icon: Package, match: (u: string) => u.startsWith('/admin/gigs') },
                { label: 'Users', href: '/admin/users', icon: Users, match: (u: string) => u.startsWith('/admin/users') },
                { label: 'Comms', href: '/admin/communications', icon: Radio, match: (u: string) => u.startsWith('/admin/communications') },
                { label: 'Settings', href: '/admin/settings', icon: Settings, match: (u: string) => u.startsWith('/admin/settings') },
            ]
          : isSupport
            ? [
                  { label: 'Desk', href: '/support', icon: LayoutDashboard, match: (u: string) => u === '/support' },
                  { label: 'Disputes', href: '/support/disputes', icon: Gavel, match: (u: string) => u.startsWith('/support/disputes') },
                  { label: 'Tickets', href: '/support/tickets', icon: Ticket, match: (u: string) => u.startsWith('/support/tickets') },
                  { label: 'Live Chat', href: '/support/chat', icon: MessageSquare, match: (u: string) => u.startsWith('/support/chat') },
                  { label: 'Users', href: '/support/users', icon: Users, match: (u: string) => u.startsWith('/support/users') },
              ]
            : isSellerMode
              ? [
                    { label: 'Studio', href: '/dashboard', icon: LayoutDashboard, match: (u: string) => u === '/dashboard' },
                    { label: 'My Gigs', href: '/seller/gigs', icon: Package, match: (u: string) => u.startsWith('/seller/gigs') },
                    { label: 'Orders', href: '/seller/orders', icon: ShoppingBag, match: (u: string) => u.startsWith('/seller/orders') },
                    {
                        label: 'Inbox',
                        href: '/inbox',
                        icon: MessageSquare,
                        badge: unreadMessages,
                        match: (u: string) => u.startsWith('/inbox'),
                    },
                    { label: 'Analytics', href: '/seller/analytics', icon: BarChart3, match: (u: string) => u.startsWith('/seller/analytics') },
                ]
              : [
                    { label: 'Home', href: '/dashboard', icon: LayoutDashboard, match: (u: string) => u === '/dashboard' },
                    { label: 'Explore', href: '/gigs', icon: Compass, match: (u: string) => u.startsWith('/gigs') || u.startsWith('/@') },
                    { label: 'Orders', href: '/orders', icon: ShoppingBag, match: (u: string) => u.startsWith('/orders') },
                    {
                        label: 'Inbox',
                        href: '/inbox',
                        icon: MessageSquare,
                        badge: unreadMessages,
                        match: (u: string) => u.startsWith('/inbox'),
                    },
                    { label: 'Saved', href: '/saved', icon: Heart, match: (u: string) => u.startsWith('/saved') },
                ];

    return (
        <nav
            aria-label="Mobile Primary Navigation"
            className="border-border/80 bg-background/95 pb-safe fixed inset-x-0 bottom-0 z-40 border-t backdrop-blur-xl md:hidden"
        >
            <div className="mx-auto grid h-14 max-w-lg grid-cols-5 items-center px-1">
                {tabs.map((tab) => {
                    const Icon = tab.icon;
                    const active = tab.match(currentUrl);
                    const badgeCount = 'badge' in tab && typeof tab.badge === 'number' ? tab.badge : 0;

                    return (
                        <Link
                            key={tab.href}
                            href={tab.href}
                            className={cn(
                                'relative flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-semibold transition-colors',
                                active ? 'text-brand-600 dark:text-brand-400' : 'text-muted-foreground hover:text-foreground',
                            )}
                        >
                            <div className="relative">
                                <Icon className={cn('size-5 transition-transform', active && 'scale-105')} />
                                {badgeCount > 0 && (
                                    <span className="bg-brand-600 ring-background absolute -end-2.5 -top-1.5 flex min-w-4 items-center justify-center rounded-full px-1 text-[9px] font-bold text-white ring-2">
                                        {badgeCount > 99 ? '99+' : badgeCount}
                                    </span>
                                )}
                            </div>
                            <span className="max-w-full truncate px-0.5 leading-tight">{tab.label}</span>
                        </Link>
                    );
                })}
            </div>
        </nav>
    );
}
