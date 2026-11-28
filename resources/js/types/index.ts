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

export interface UnreadCounts {
    messages: number;
    notifications: number;
}

export interface NotificationItem {
    id: string;
    category: string;
    title: string;
    body: string;
    action_url: string;
    action_label: string;
    read_at: string | null;
    created_at: string | null;
}

export interface CurrencyOption {
    code: string;
    name: string;
    symbol: string;
    rate: number;
    decimals: number;
}

export interface CurrencyState extends CurrencyOption {
    available: CurrencyOption[];
}

export interface ImpersonationState {
    active: boolean;
    impersonator_id: number;
    impersonator_name: string;
    target_name: string;
    target_email: string;
}

export interface LocaleOption {
    code: 'en' | 'bn' | 'es' | 'ar' | string;
    name: string;
    native: string;
    dir: 'ltr' | 'rtl';
}

export interface LocaleState {
    current: string;
    dir: 'ltr' | 'rtl';
    native: string;
    available: LocaleOption[];
}

export interface FeatureFlagsState {
    jobs_marketplace_enabled: boolean;
    custom_offers_enabled: boolean;
    live_chat_enabled: boolean;
    multi_currency_enabled: boolean;
}

export interface AnalyticsSettingsState {
    enabled: boolean;
    measurement_id: string | null;
    gtm_container_id: string | null;
    anonymize_ip: boolean;
    require_cookie_consent: boolean;
    exclude_staff_traffic: boolean;
    track_spa_pageviews: boolean;
    track_ecommerce_events: boolean;
    track_user_role_dimension: boolean;
    debug_mode: boolean;
}

export interface AuthSettingsState {
    google_oauth_enabled: boolean;
    google_oauth_ready: boolean;
    google_client_id: string | null;
    has_google_secret: boolean;
    referral_program_enabled: boolean;
    referral_referrer_bonus_connects: number;
    referral_referee_bonus_connects: number;
    require_terms_acceptance: boolean;
    blocked_email_domains: string;
    default_country_code: string;
}

export interface SeoSettingsState {
    default_meta_title: string;
    default_meta_description: string;
    default_meta_keywords?: string;
    robots_index: boolean;
    og_site_name: string;
    og_default_image?: string;
    twitter_handle?: string | null;
    google_site_verification?: string | null;
    google_html_verification_file?: string | null;
    bing_site_verification?: string | null;
    yandex_site_verification?: string | null;
    enable_structured_data?: boolean;
    sitemap_include_gigs?: boolean;
    sitemap_include_sellers?: boolean;
    sitemap_include_jobs?: boolean;
    sitemap_include_categories?: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    unreadCounts?: UnreadCounts;
    recentNotifications?: NotificationItem[];
    flash: Flash;
    currency?: CurrencyState;
    locale?: LocaleState;
    site?: {
        site_name: string;
        support_email: string;
        footer_tagline: string;
        maintenance_mode: boolean;
        allow_new_registrations: boolean;
    };
    seo?: SeoSettingsState;
    featureFlags?: FeatureFlagsState;
    analytics?: AnalyticsSettingsState;
    push?: {
        enabled: boolean;
        vapid_public_key: string | null;
    };
    impersonating?: ImpersonationState | null;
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
    bidcoin_balance?: number;
    connects_balance?: number;
    locale?: string;
    timezone?: string;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}
