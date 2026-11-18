import { BrandWordmark, LogoMark } from '@/components/app-logo';
import AppearanceToggleDropdown from '@/components/appearance-dropdown';
import { CookieConsentBanner } from '@/components/cookie-consent';
import { CurrencySwitcher } from '@/components/currency-switcher';
import { LocaleSwitcher } from '@/components/locale-switcher';
import { MobileBottomNav } from '@/components/mobile-bottom-nav';
import { NotificationsDropdown } from '@/components/notifications-dropdown';
import { ImpersonationBanner } from '@/components/support/impersonation-banner';
import { LiveChatWidget } from '@/components/support/live-chat-widget';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Sheet, SheetContent, SheetHeader, SheetTitle, SheetTrigger } from '@/components/ui/sheet';
import { UserMenuContent } from '@/components/user-menu-content';
import { useInitials } from '@/hooks/use-initials';
import { useI18n } from '@/lib/i18n';
import { ease, spring } from '@/lib/motion';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Menu, Search, ShieldCheck } from 'lucide-react';
import { motion } from 'motion/react';
import { useState } from 'react';

interface PublicLayoutProps {
    children: React.ReactNode;
    hideHeaderSearch?: boolean;
}

export default function PublicLayout({ children, hideHeaderSearch = false }: PublicLayoutProps) {
    const { auth, site } = usePage<SharedData>().props;
    const { t, isRtl } = useI18n();
    const user = auth?.user;
    const userRoles = auth?.roles ?? [];
    const getInitials = useInitials();
    const [mobileOpen, setMobileOpen] = useState(false);
    const [headerQuery, setHeaderQuery] = useState('');

    const navLinks = [
        { label: t('nav.explore_gigs', 'Explore Gigs'), href: route('gigs.index') },
        { label: t('nav.find_work', 'Find Work'), href: route('jobs.index') },
        { label: t('nav.categories', 'Categories'), href: route('categories.index') },
        { label: t('nav.help', 'Help'), href: route('help.index') },
        {
            label: user
                ? user.is_seller
                    ? t('nav.seller_studio', 'Seller Studio')
                    : t('nav.become_seller', 'Become a Seller')
                : t('nav.become_seller', 'Become a Seller'),
            href: user ? route('seller.activate.show') : `${route('register')}?intent=seller`,
        },
    ];

    const dashboardHref =
        userRoles.includes('super_admin') || userRoles.includes('admin')
            ? route('admin.dashboard')
            : userRoles.includes('support')
              ? route('support.dashboard')
              : route('dashboard');

    const handleSearch = (e: React.FormEvent) => {
        e.preventDefault();
        setMobileOpen(false);
        router.get(route('gigs.index'), headerQuery.trim() ? { q: headerQuery.trim() } : {});
    };

    return (
        <div className="bg-background text-foreground selection:bg-brand-500/20 relative flex min-h-screen flex-col">
            {site?.maintenance_mode && (
                <div className="bg-amber-500 px-4 py-1.5 text-center text-xs font-semibold text-amber-950">
                    Scheduled platform maintenance notice is active. Transactions remain escrow-protected.
                </div>
            )}
            <ImpersonationBanner />
            {/* Sticky Glass Header */}
            <motion.header
                initial={{ y: -16, opacity: 0 }}
                animate={{ y: 0, opacity: 1 }}
                transition={{ duration: 0.45, ease: ease.out }}
                className="border-border/60 bg-background/80 sticky top-0 z-40 border-b backdrop-blur-xl"
            >
                <div className="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6 lg:px-8">
                    <div className="flex items-center gap-6">
                        <Link href={route('home')} className="group flex items-center gap-2.5">
                            <motion.div whileHover={{ scale: 1.05, rotate: -3 }} transition={spring.snappy}>
                                <LogoMark className="size-9" />
                            </motion.div>
                            <div className="leading-tight">
                                <div className="flex items-center gap-2">
                                    <BrandWordmark className="text-lg" />
                                    <Badge variant="secondary" className="hidden text-[10px] font-semibold uppercase sm:inline-flex">
                                        Global
                                    </Badge>
                                </div>
                                <span className="text-muted-foreground hidden text-[9px] font-semibold tracking-[0.16em] uppercase sm:block">
                                    Connect · Collaborate · Create
                                </span>
                            </div>
                        </Link>

                        <nav className="hidden items-center gap-5 text-sm font-medium lg:flex">
                            {navLinks.map((item) => (
                                <Link key={item.label} href={item.href} className="text-muted-foreground hover:text-foreground transition-colors">
                                    {item.label}
                                </Link>
                            ))}
                        </nav>
                    </div>

                    {!hideHeaderSearch && (
                        <form onSubmit={handleSearch} className="hidden max-w-sm flex-1 md:flex">
                            <div className="relative w-full">
                                <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                                <Input
                                    value={headerQuery}
                                    onChange={(e) => setHeaderQuery(e.target.value)}
                                    placeholder={t('search.placeholder', 'Search services...')}
                                    className="bg-muted/40 h-9 rounded-full ps-9 pe-4 text-xs"
                                />
                            </div>
                        </form>
                    )}

                    <div className="flex items-center gap-2 sm:gap-3">
                        <div className="hidden sm:flex sm:items-center sm:gap-2">
                            <LocaleSwitcher compact />
                            <CurrencySwitcher compact />
                        </div>

                        <AppearanceToggleDropdown />

                        {user ? (
                            <div className="flex items-center gap-2">
                                <NotificationsDropdown />
                                <Button size="sm" variant="outline" asChild className="hidden sm:inline-flex">
                                    <Link href={dashboardHref}>
                                        {t('nav.dashboard', 'Dashboard')}
                                        <ArrowRight className="size-3.5 rtl:rotate-180" />
                                    </Link>
                                </Button>
                                <DropdownMenu>
                                    <DropdownMenuTrigger asChild>
                                        <button
                                            type="button"
                                            className="ring-border hover:ring-brand-500/60 flex items-center gap-2 rounded-full p-0.5 ring-1 transition"
                                        >
                                            <Avatar className="size-8">
                                                <AvatarImage src={user.avatar ?? undefined} alt={user.name} />
                                                <AvatarFallback className="bg-brand-500/15 text-brand-600 dark:text-brand-300 text-xs font-semibold">
                                                    {getInitials(user.name)}
                                                </AvatarFallback>
                                            </Avatar>
                                        </button>
                                    </DropdownMenuTrigger>
                                    <DropdownMenuContent className="w-56" align="end">
                                        <UserMenuContent user={user} />
                                    </DropdownMenuContent>
                                </DropdownMenu>
                            </div>
                        ) : (
                            <div className="hidden items-center gap-2 sm:flex">
                                <Button variant="ghost" size="sm" asChild>
                                    <Link href={route('login')}>{t('nav.sign_in', 'Sign in')}</Link>
                                </Button>
                                <Button size="sm" asChild className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                                    <Link href={route('register')}>
                                        {t('nav.join', 'Join Mitlance')}
                                        <ArrowRight className="size-3.5 rtl:rotate-180" />
                                    </Link>
                                </Button>
                            </div>
                        )}

                        <Sheet open={mobileOpen} onOpenChange={setMobileOpen}>
                            <SheetTrigger asChild>
                                <Button variant="ghost" size="icon" className="lg:hidden">
                                    <Menu className="size-5" />
                                    <span className="sr-only">Open menu</span>
                                </Button>
                            </SheetTrigger>
                            <SheetContent side={isRtl ? 'left' : 'right'} className="w-[min(20rem,88vw)] overflow-y-auto">
                                <SheetHeader>
                                    <SheetTitle className="flex items-center gap-2 text-start">
                                        <LogoMark className="size-7" />
                                        <BrandWordmark className="text-base" />
                                    </SheetTitle>
                                </SheetHeader>
                                <div className="mt-6 flex flex-col gap-3">
                                    {!hideHeaderSearch && (
                                        <form onSubmit={handleSearch} className="relative md:hidden">
                                            <Search className="text-muted-foreground pointer-events-none absolute start-3 top-1/2 size-4 -translate-y-1/2" />
                                            <Input
                                                value={headerQuery}
                                                onChange={(e) => setHeaderQuery(e.target.value)}
                                                placeholder={t('search.placeholder', 'Search services...')}
                                                className="bg-muted/40 h-9 rounded-full ps-9 pe-4 text-xs"
                                            />
                                        </form>
                                    )}
                                    {navLinks.map((item) => (
                                        <Link
                                            key={item.label}
                                            href={item.href}
                                            onClick={() => setMobileOpen(false)}
                                            className="hover:bg-accent rounded-lg px-3 py-2 text-sm font-medium"
                                        >
                                            {item.label}
                                        </Link>
                                    ))}
                                    <div className="flex flex-wrap items-center gap-2 border-t pt-3 sm:hidden">
                                        <LocaleSwitcher compact />
                                        <CurrencySwitcher compact />
                                    </div>
                                    <div className="my-1 border-t" />
                                    {user ? (
                                        <Button asChild onClick={() => setMobileOpen(false)}>
                                            <Link href={dashboardHref}>{t('nav.dashboard', 'Dashboard')}</Link>
                                        </Button>
                                    ) : (
                                        <>
                                            <Button variant="outline" asChild>
                                                <Link href={route('login')}>{t('nav.sign_in', 'Sign in')}</Link>
                                            </Button>
                                            <Button asChild className="bg-brand-600 hover:bg-brand-700 text-white">
                                                <Link href={route('register')}>{t('nav.join', 'Join Mitlance')}</Link>
                                            </Button>
                                        </>
                                    )}
                                </div>
                            </SheetContent>
                        </Sheet>
                    </div>
                </div>
            </motion.header>

            <main className="flex-1">{children}</main>

            {/* Footer */}
            <footer className="border-border/70 bg-muted/30 border-t pb-16 md:pb-0">
                <div className="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
                    <div className="grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
                        <div className="space-y-3">
                            <div className="flex items-center gap-2.5">
                                <LogoMark className="size-8" />
                                <div className="leading-tight">
                                    <BrandWordmark className="block text-base" />
                                    <span className="text-muted-foreground block text-[9px] font-semibold tracking-[0.16em] uppercase">
                                        Connect · Collaborate · Create
                                    </span>
                                </div>
                            </div>
                            <p className="text-muted-foreground text-sm leading-relaxed">
                                The international dual-model freelance marketplace combining instant service Gigs with milestone &amp; hourly
                                contracts.
                            </p>
                            <div className="text-muted-foreground flex items-center gap-1.5 text-xs">
                                <ShieldCheck className="size-4 text-emerald-500" />
                                <span>Escrow protected worldwide</span>
                            </div>
                        </div>

                        <div>
                            <h3 className="mb-3 text-xs font-semibold tracking-wider uppercase">Categories</h3>
                            <ul className="text-muted-foreground space-y-2 text-sm">
                                <li>
                                    <Link href="/categories/graphics-design" className="hover:text-foreground">
                                        Graphics &amp; Design
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/categories/programming-tech" className="hover:text-foreground">
                                        Programming &amp; Tech
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/categories/ai-automation" className="hover:text-foreground">
                                        AI &amp; Automation
                                    </Link>
                                </li>
                                <li>
                                    <Link href="/categories/digital-marketing" className="hover:text-foreground">
                                        Digital Marketing
                                    </Link>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h3 className="mb-3 text-xs font-semibold tracking-wider uppercase">Marketplace</h3>
                            <ul className="text-muted-foreground space-y-2 text-sm">
                                <li>
                                    <Link href={route('gigs.index')} className="hover:text-foreground">
                                        Browse All Gigs
                                    </Link>
                                </li>
                                <li>
                                    <Link href={route('categories.index')} className="hover:text-foreground">
                                        All Categories
                                    </Link>
                                </li>
                                <li>
                                    <Link href={route('register')} className="hover:text-foreground">
                                        Become a Seller
                                    </Link>
                                </li>
                                <li>
                                    <Link href={route('login')} className="hover:text-foreground">
                                        Sign In
                                    </Link>
                                </li>
                            </ul>
                        </div>

                        <div>
                            <h3 className="mb-3 text-xs font-semibold tracking-wider uppercase">Platform</h3>
                            <ul className="text-muted-foreground space-y-2 text-sm">
                                <li>
                                    <Link href={route('help.index')} className="hover:text-foreground">
                                        Help Center &amp; KB
                                    </Link>
                                </li>
                                <li>
                                    <Link href={route('blog.index')} className="hover:text-foreground">
                                        Blog &amp; FAQs
                                    </Link>
                                </li>
                                <li>
                                    <a href="/sitemap.xml" className="hover:text-foreground">
                                        Sitemap XML
                                    </a>
                                </li>
                                <li>Escrow Protected Payments</li>
                            </ul>
                        </div>
                    </div>

                    <div className="border-border/60 text-muted-foreground mt-10 flex flex-col items-center justify-between gap-4 border-t pt-6 text-xs sm:flex-row">
                        <p>&copy; {new Date().getFullYear()} Mitlance Marketplace. All rights reserved.</p>
                        <div className="flex items-center gap-4">
                            <Link href={route('pages.show', 'terms')} className="hover:text-foreground">
                                Terms
                            </Link>
                            <Link href={route('pages.show', 'privacy')} className="hover:text-foreground">
                                Privacy
                            </Link>
                            <Link href={route('pages.show', 'trust-and-safety')} className="hover:text-foreground">
                                Trust &amp; Safety
                            </Link>
                        </div>
                    </div>
                </div>
            </footer>
            <MobileBottomNav />
            <LiveChatWidget />
            <CookieConsentBanner />
        </div>
    );
}
