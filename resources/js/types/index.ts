import { LucideIcon } from 'lucide-react';

export type RoleName = 'super_admin' | 'admin' | 'support' | 'seller' | 'buyer';
export type AccountMode = 'buyer' | 'seller';
export type Panel = 'member' | 'support' | 'admin';

export interface Auth {
    user: User;
    roles: RoleName[];
    permissions: string[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
    /** Feature lands in a later phase: rendered disabled with a "Soon" badge. */
    soon?: boolean;
    /** Only shown when the user holds this permission. */
    permission?: string;
}

export interface Flash {
    success: string | null;
    error: string | null;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: Flash;
    ziggy: { location: string; url: string; [key: string]: unknown };
    [key: string]: unknown;
}

export interface User {
    id: number;
    name: string;
    username: string | null;
    email: string;
    avatar?: string | null;
    email_verified_at: string | null;
    is_staff: boolean;
    active_mode: AccountMode;
    is_seller: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}
