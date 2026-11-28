import { type AccountMode, type NavGroup, type Panel } from '@/types';
import {
    BadgeDollarSign,
    BarChart3,
    BellRing,
    BookOpen,
    Bot,
    Briefcase,
    Coins,
    CreditCard,
    FileSearch,
    FolderTree,
    Gavel,
    Heart,
    Inbox,
    LayoutGrid,
    LifeBuoy,
    Megaphone,
    MessagesSquare,
    Package,
    Rocket,
    ScrollText,
    Settings2,
    ShieldCheck,
    ShoppingBag,
    Sparkles,
    Star,
    Ticket,
    Trophy,
    UserCog,
    Users,
    Wallet,
} from 'lucide-react';

/**
 * Sidebar navigation per panel. Items flagged `soon` belong to later roadmap phases
 * and render disabled until their routes exist. `permission` hides items the user can't use.
 */
export const buyerNav: NavGroup[] = [
    {
        title: 'Overview',
        items: [
            { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
            { title: 'Messages', url: '/inbox', icon: MessagesSquare },
        ],
    },
    {
        title: 'Buying',
        items: [
            { title: 'Browse Gigs', url: '/gigs', icon: FileSearch },
            { title: 'Saved Gigs', url: '/saved', icon: Heart },
            { title: 'Orders', url: '/orders', icon: ShoppingBag },
            { title: 'My Jobs', url: '/jobs/mine', icon: Briefcase },
            { title: 'My Contests', url: '/contests/mine', icon: Trophy },
            { title: 'Contracts', url: '/contracts', icon: ScrollText },
            { title: 'Disputes', url: '/disputes', icon: Gavel },
            { title: 'Billing', url: '/billing', icon: Wallet },
        ],
    },
    {
        title: 'Help',
        items: [
            { title: 'Help Center', url: '/help', icon: LifeBuoy },
            { title: 'My Tickets', url: '/tickets', icon: Ticket },
        ],
    },
];

export const sellerNav: NavGroup[] = [
    {
        title: 'Overview',
        items: [
            { title: 'Dashboard', url: '/dashboard', icon: LayoutGrid },
            { title: 'Messages', url: '/inbox', icon: MessagesSquare },
        ],
    },
    {
        title: 'Selling',
        items: [
            { title: 'My Gigs', url: '/seller/gigs', icon: Package },
            { title: 'AI Gig Architect', url: '/seller/gigs/ai-studio', icon: Bot },
            { title: 'Onboarding & KYC', url: '/seller/onboarding', icon: ShieldCheck },
            { title: 'Orders', url: '/seller/orders', icon: ShoppingBag },
            { title: 'Find Work', url: '/jobs', icon: FileSearch },
            { title: 'Contests', url: '/contests', icon: Trophy },
            { title: 'My Contest Bids', url: '/seller/contests', icon: Gavel },
            { title: 'Proposals', url: '/seller/proposals', icon: ScrollText },
            { title: 'Contracts', url: '/contracts', icon: Briefcase },
            { title: 'Bidcoins', url: '/seller/bidcoins', icon: Coins },
            { title: 'Connects', url: '/seller/connects', icon: Sparkles },
        ],
    },
    {
        title: 'Business',
        items: [
            { title: 'Earnings', url: '/seller/earnings', icon: BadgeDollarSign },
            { title: 'Analytics', url: '/seller/analytics', icon: BarChart3 },
            { title: 'Reviews', url: '/seller/reviews', icon: Star },
            { title: 'Disputes', url: '/disputes', icon: Gavel },
        ],
    },
    {
        title: 'Help',
        items: [
            { title: 'Help Center', url: '/help', icon: LifeBuoy },
            { title: 'Support Tickets', url: '/tickets', icon: Ticket },
        ],
    },
];

export const supportNav: NavGroup[] = [
    {
        title: 'Desk',
        items: [
            { title: 'Overview', url: '/support', icon: LayoutGrid },
            { title: 'Tickets', url: '/support/tickets', icon: Ticket },
            { title: 'Live Chat', url: '/support/chat', icon: Inbox },
            { title: 'Disputes', url: '/support/disputes', icon: Gavel },
            { title: 'Knowledge Base', url: '/support/kb', icon: BookOpen },
        ],
    },
    {
        title: 'Lookup',
        items: [
            { title: 'Users', url: '/support/users', icon: Users },
            { title: 'Contests', url: '/support/contests', icon: Trophy, permission: 'contests.view' },
        ],
    },
];

export const adminNav: NavGroup[] = [
    {
        title: 'Overview',
        items: [
            { title: 'Dashboard', url: '/admin', icon: LayoutGrid },
            { title: 'Support Desk', url: '/support', icon: LifeBuoy, permission: 'support.access' },
        ],
    },
    {
        title: 'Marketplace',
        items: [
            { title: 'Users', url: '/admin/users', icon: Users, permission: 'users.view' },
            { title: 'Verifications', url: '/admin/kyc', icon: ShieldCheck, permission: 'kyc.review' },
            { title: 'Gigs', url: '/admin/gigs', icon: Package, permission: 'gigs.moderate' },
            { title: 'Flagged Messages', url: '/admin/messages/flagged', icon: MessagesSquare, permission: 'gigs.moderate' },
            { title: 'Disputes', url: '/support/disputes', icon: Gavel, permission: 'disputes.resolve' },
            { title: 'Jobs', url: '/admin/jobs', icon: Briefcase, permission: 'jobs.moderate' },
            { title: 'Contests', url: '/admin/contests', icon: Trophy, permission: 'contests.view' },
            { title: 'Categories', url: '/admin/categories', icon: FolderTree, permission: 'categories.manage' },
        ],
    },
    {
        title: 'Finance',
        items: [
            { title: 'Stripe & Payments', url: '/admin/payments', icon: CreditCard, permission: 'settings.manage' },
            { title: 'Transactions', url: '/admin/transactions', icon: BadgeDollarSign, permission: 'finance.view' },
            { title: 'Bidcoin Economy', url: '/admin/bidcoins', icon: Coins, permission: 'contests.view' },
            { title: 'Withdrawals', url: '/admin/withdrawals', icon: Wallet, permission: 'withdrawals.approve' },
        ],
    },
    {
        title: 'Platform',
        items: [
            { title: 'Content', url: '/admin/content', icon: Megaphone, permission: 'content.manage' },
            { title: 'SMTP & Push', url: '/admin/communications', icon: BellRing, permission: 'communications.manage' },
            { title: 'Staff & Roles', url: '/admin/staff', icon: UserCog, permission: 'staff.manage' },
            { title: 'Audit Log', url: '/admin/audit', icon: ScrollText, permission: 'audit.view' },
            { title: 'AI Agent (OpenRouter)', url: '/admin/ai-agent', icon: Bot, permission: 'settings.manage' },
            { title: 'CI/CD & Deploy', url: '/admin/deployments', icon: Rocket, permission: 'settings.manage' },
            { title: 'Settings', url: '/admin/settings', icon: Settings2, permission: 'settings.manage' },
        ],
    },
];

export function navFor(panel: Panel, mode: AccountMode): NavGroup[] {
    if (panel === 'admin') return adminNav;
    if (panel === 'support') return supportNav;
    return mode === 'seller' ? sellerNav : buyerNav;
}

export const panelMeta: Record<Panel, { home: string; label: string; icon: typeof Sparkles }> = {
    member: { home: '/dashboard', label: 'Marketplace', icon: Sparkles },
    support: { home: '/support', label: 'Support Desk', icon: LifeBuoy },
    admin: { home: '/admin', label: 'Admin Console', icon: ShieldCheck },
};
