import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import AppLayout from '@/layouts/app-layout';
import { trackGaEvent } from '@/lib/analytics';
import { type AnalyticsSettingsState, type AuthSettingsState, type BreadcrumbItem, type SeoSettingsState } from '@/types';
import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    Activity,
    BarChart3,
    BellRing,
    CheckCircle2,
    Coins,
    Copy,
    CreditCard,
    ExternalLink,
    Flag,
    Globe,
    KeyRound,
    Save,
    Search,
    ShieldCheck,
    Sparkles,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

interface CurrencyRow {
    code: string;
    name: string;
    symbol: string;
    rate_from_usd: number;
    decimal_places: number;
    is_base: boolean;
    is_active: boolean;
}

interface Props {
    settings: {
        site_settings: {
            site_name: string;
            support_email: string;
            footer_tagline: string;
            maintenance_mode: boolean;
            allow_new_registrations: boolean;
            require_email_verification?: boolean;
        };
        seo_settings: SeoSettingsState;
        fee_schedule: {
            buyer_fee_percent: number;
            buyer_small_order_fee_cents: number;
            buyer_small_order_threshold_cents: number;
            seller_commission_percent: number;
            clearance_days: number;
            auto_complete_days: number;
        };
        gig_publish_rules: {
            require_email: boolean;
            require_phone: boolean;
            require_kyc: boolean;
            require_tax: boolean;
            auto_approve_trusted_sellers: boolean;
        };
        connects_rules: {
            welcome_grant: number;
            small_job_connects: number;
            medium_job_connects: number;
            large_job_connects: number;
            refund_on_closed_job: boolean;
        };
        withdrawal_rules: {
            min_withdrawal_cents: number;
            max_withdrawal_cents: number;
            payout_fee_cents: number;
            require_kyc_approved: boolean;
        };
        payment_gateways: { stripe_enabled: boolean; sandbox_enabled: boolean; paypal_enabled: boolean; auto_issue_invoices: boolean };
        feature_flags: {
            jobs_marketplace_enabled: boolean;
            custom_offers_enabled: boolean;
            live_chat_enabled: boolean;
            multi_currency_enabled: boolean;
        };
        analytics_settings?: AnalyticsSettingsState;
        auth_settings?: AuthSettingsState;
    };
    googleRedirectUri?: string;
    registrationStats?: {
        total_completed: number;
        google_signups: number;
        referral_signups: number;
        blocked_attempts: number;
        recent_events: Array<{
            id: number;
            email: string;
            username: string | null;
            intent: string;
            provider: string;
            country_code: string | null;
            status: string;
            created_at: string | null;
        }>;
    };
    currencies: CurrencyRow[];
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'Settings & Currencies', href: '/admin/settings' },
];

export default function AdminSettingsIndex({ settings, currencies, googleRedirectUri, registrationStats }: Props) {
    const [tab, setTab] = useState<'general' | 'registration' | 'seo' | 'analytics' | 'finance' | 'marketplace' | 'currencies'>('general');
    const [fxEdits, setFxEdits] = useState<Record<string, { rate: number; active: boolean }>>(() =>
        Object.fromEntries(currencies.map((c) => [c.code, { rate: c.rate_from_usd, active: c.is_active }])),
    );

    const siteForm = useForm(settings.site_settings);
    const seoForm = useForm({
        default_meta_title: settings.seo_settings.default_meta_title ?? 'Mitlance — Connect. Collaborate. Create.',
        default_meta_description: settings.seo_settings.default_meta_description ?? '',
        default_meta_keywords: (settings.seo_settings.default_meta_keywords ??
            'freelance marketplace, hire freelancers, productized gigs, milestone contracts, escrow marketplace, Mitlance') as string,
        robots_index: (settings.seo_settings.robots_index ?? true) as boolean,
        og_site_name: settings.seo_settings.og_site_name ?? 'Mitlance',
        og_default_image: (settings.seo_settings.og_default_image ?? '/brand/mitlance-logo.jpg') as string,
        twitter_handle: (settings.seo_settings.twitter_handle ?? '@mitlance') as string,
        google_site_verification: (settings.seo_settings.google_site_verification ?? '') as string,
        google_html_verification_file: (settings.seo_settings.google_html_verification_file ?? '') as string,
        bing_site_verification: (settings.seo_settings.bing_site_verification ?? '') as string,
        yandex_site_verification: (settings.seo_settings.yandex_site_verification ?? '') as string,
        enable_structured_data: (settings.seo_settings.enable_structured_data ?? true) as boolean,
        sitemap_include_gigs: (settings.seo_settings.sitemap_include_gigs ?? true) as boolean,
        sitemap_include_sellers: (settings.seo_settings.sitemap_include_sellers ?? true) as boolean,
        sitemap_include_jobs: (settings.seo_settings.sitemap_include_jobs ?? true) as boolean,
        sitemap_include_categories: (settings.seo_settings.sitemap_include_categories ?? true) as boolean,
    });
    const feeForm = useForm(settings.fee_schedule);
    const withdrawalForm = useForm(settings.withdrawal_rules);
    const connectsForm = useForm(settings.connects_rules);
    const publishForm = useForm(settings.gig_publish_rules);
    const gatewayForm = useForm(settings.payment_gateways);
    const flagsForm = useForm(settings.feature_flags);
    const analyticsForm = useForm({
        enabled: (settings.analytics_settings?.enabled ?? false) as boolean,
        measurement_id: (settings.analytics_settings?.measurement_id ?? '') as string,
        gtm_container_id: (settings.analytics_settings?.gtm_container_id ?? '') as string,
        anonymize_ip: (settings.analytics_settings?.anonymize_ip ?? true) as boolean,
        require_cookie_consent: (settings.analytics_settings?.require_cookie_consent ?? false) as boolean,
        exclude_staff_traffic: (settings.analytics_settings?.exclude_staff_traffic ?? true) as boolean,
        track_spa_pageviews: (settings.analytics_settings?.track_spa_pageviews ?? true) as boolean,
        track_ecommerce_events: (settings.analytics_settings?.track_ecommerce_events ?? true) as boolean,
        track_user_role_dimension: (settings.analytics_settings?.track_user_role_dimension ?? true) as boolean,
        debug_mode: (settings.analytics_settings?.debug_mode ?? false) as boolean,
    });
    const authForm = useForm({
        google_oauth_enabled: (settings.auth_settings?.google_oauth_enabled ?? false) as boolean,
        google_client_id: (settings.auth_settings?.google_client_id ?? '') as string,
        google_client_secret: '',
        clear_google_secret: false,
        referral_program_enabled: (settings.auth_settings?.referral_program_enabled ?? true) as boolean,
        referral_referrer_bonus_connects: (settings.auth_settings?.referral_referrer_bonus_connects ?? 10) as number,
        referral_referee_bonus_connects: (settings.auth_settings?.referral_referee_bonus_connects ?? 15) as number,
        require_terms_acceptance: (settings.auth_settings?.require_terms_acceptance ?? true) as boolean,
        blocked_email_domains: (settings.auth_settings?.blocked_email_domains ??
            'mailinator.com,tempmail.com,10minutemail.com,guerrillamail.com,yopmail.com,trashmail.com') as string,
        default_country_code: (settings.auth_settings?.default_country_code ?? 'US') as string,
    });

    const newCurrForm = useForm({ code: '', name: '', symbol: '$', rate_from_usd: 1.0, decimal_places: 2 });

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Platform Settings · Admin" />

            <div className="flex flex-1 flex-col gap-6 p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Platform Settings &amp; Multi-Currency FX</h1>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Configure marketplace commission rates, clearance periods, verification gates, feature flags, and live currency exchange
                            rates.
                        </p>
                    </div>
                    <Button asChild size="sm" variant="outline">
                        <Link href={route('admin.communications.index')}>
                            <BellRing className="size-3.5" /> SMTP &amp; Push System
                        </Link>
                    </Button>
                </div>

                <div className="flex flex-wrap gap-2">
                    {[
                        { key: 'general', label: 'Site & Gateways', icon: Globe },
                        { key: 'registration', label: 'Registration & Google OAuth', icon: UserPlus },
                        { key: 'seo', label: 'Search Console & SEO', icon: Search },
                        { key: 'analytics', label: 'Google Analytics & GTM', icon: BarChart3 },
                        { key: 'finance', label: 'Fees & Withdrawals', icon: CreditCard },
                        { key: 'marketplace', label: 'Verification & Feature Flags', icon: Flag },
                        { key: 'currencies', label: `Currencies (${currencies.length})`, icon: Coins },
                    ].map((t) => {
                        const Icon = t.icon;
                        return (
                            <Button key={t.key} size="sm" variant={tab === t.key ? 'default' : 'outline'} onClick={() => setTab(t.key as typeof tab)}>
                                <Icon className="size-3.5" /> {t.label}
                            </Button>
                        );
                    })}
                </div>

                {tab === 'general' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Site Identity &amp; Operations</CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        siteForm.put(route('admin.settings.update', 'site_settings'));
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Site Name</Label>
                                        <Input value={siteForm.data.site_name} onChange={(e) => siteForm.setData('site_name', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Support Email</Label>
                                        <Input
                                            value={siteForm.data.support_email}
                                            onChange={(e) => siteForm.setData('support_email', e.target.value)}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Footer Tagline</Label>
                                        <Input
                                            value={siteForm.data.footer_tagline}
                                            onChange={(e) => siteForm.setData('footer_tagline', e.target.value)}
                                        />
                                    </div>
                                    <div className="flex flex-col gap-2 pt-1 text-xs">
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={siteForm.data.allow_new_registrations}
                                                onCheckedChange={(v) => siteForm.setData('allow_new_registrations', Boolean(v))}
                                            />
                                            Allow new public user registrations
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={siteForm.data.require_email_verification ?? true}
                                                onCheckedChange={(v) => siteForm.setData('require_email_verification', Boolean(v))}
                                            />
                                            Require email verification on signup (auto-bypasses when SMTP is disabled)
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={siteForm.data.maintenance_mode}
                                                onCheckedChange={(v) => siteForm.setData('maintenance_mode', Boolean(v))}
                                            />
                                            Maintenance Banner Flag
                                        </label>
                                    </div>
                                    <Button type="submit" size="sm" disabled={siteForm.processing} className="bg-brand-600 text-white">
                                        <Save className="size-3.5" /> Save Site Settings
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">SEO Defaults</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            seoForm.put(route('admin.settings.update', 'seo_settings'));
                                        }}
                                        className="space-y-3 text-sm"
                                    >
                                        <div className="space-y-1">
                                            <Label className="text-xs">Default Meta Title</Label>
                                            <Input
                                                value={seoForm.data.default_meta_title}
                                                onChange={(e) => seoForm.setData('default_meta_title', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Default Meta Description</Label>
                                            <Input
                                                value={seoForm.data.default_meta_description}
                                                onChange={(e) => seoForm.setData('default_meta_description', e.target.value)}
                                            />
                                        </div>
                                        <label className="flex items-center gap-2 text-xs">
                                            <Checkbox
                                                checked={seoForm.data.robots_index}
                                                onCheckedChange={(v) => seoForm.setData('robots_index', Boolean(v))}
                                            />
                                            Allow search engine indexing
                                        </label>
                                        <Button type="submit" size="sm" disabled={seoForm.processing} className="bg-brand-600 text-white">
                                            Save SEO Defaults
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Payment Gateways</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            gatewayForm.put(route('admin.settings.update', 'payment_gateways'));
                                        }}
                                        className="space-y-2.5 text-xs"
                                    >
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={gatewayForm.data.stripe_enabled}
                                                onCheckedChange={(v) => gatewayForm.setData('stripe_enabled', Boolean(v))}
                                            />
                                            Stripe Cards &amp; Wallets Enabled
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={gatewayForm.data.sandbox_enabled}
                                                onCheckedChange={(v) => gatewayForm.setData('sandbox_enabled', Boolean(v))}
                                            />
                                            Sandbox Test Gateway Enabled
                                        </label>
                                        <label className="flex items-center gap-2">
                                            <Checkbox
                                                checked={gatewayForm.data.auto_issue_invoices}
                                                onCheckedChange={(v) => gatewayForm.setData('auto_issue_invoices', Boolean(v))}
                                            />
                                            Auto-generate PDF Invoices on Capture
                                        </label>
                                        <Button type="submit" size="sm" disabled={gatewayForm.processing} className="bg-brand-600 text-white">
                                            Save Gateways
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {tab === 'finance' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="text-base">Marketplace Fees &amp; Clearance Schedule</CardTitle>
                                <CardDescription>Applied immediately to new checkouts and clearance scheduling.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        feeForm.put(route('admin.settings.update', 'fee_schedule'));
                                    }}
                                    className="grid gap-3 text-sm sm:grid-cols-2"
                                >
                                    <div className="space-y-1">
                                        <Label className="text-xs">Buyer Service Fee (%)</Label>
                                        <Input
                                            type="number"
                                            step="0.1"
                                            value={feeForm.data.buyer_fee_percent}
                                            onChange={(e) => feeForm.setData('buyer_fee_percent', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Seller Commission (%)</Label>
                                        <Input
                                            type="number"
                                            step="0.1"
                                            value={feeForm.data.seller_commission_percent}
                                            onChange={(e) => feeForm.setData('seller_commission_percent', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Small Order Flat Fee (cents)</Label>
                                        <Input
                                            type="number"
                                            value={feeForm.data.buyer_small_order_fee_cents}
                                            onChange={(e) => feeForm.setData('buyer_small_order_fee_cents', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Clearance Hold (days)</Label>
                                        <Input
                                            type="number"
                                            value={feeForm.data.clearance_days}
                                            onChange={(e) => feeForm.setData('clearance_days', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Order Auto-Complete (days)</Label>
                                        <Input
                                            type="number"
                                            value={feeForm.data.auto_complete_days}
                                            onChange={(e) => feeForm.setData('auto_complete_days', Number(e.target.value))}
                                        />
                                    </div>
                                    <div className="sm:col-span-2">
                                        <Button type="submit" size="sm" disabled={feeForm.processing} className="bg-brand-600 text-white">
                                            Save Fee Schedule
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <div className="space-y-6">
                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Withdrawal Thresholds</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            withdrawalForm.put(route('admin.settings.update', 'withdrawal_rules'));
                                        }}
                                        className="grid gap-3 text-sm sm:grid-cols-2"
                                    >
                                        <div className="space-y-1">
                                            <Label className="text-xs">Min Withdrawal (cents)</Label>
                                            <Input
                                                type="number"
                                                value={withdrawalForm.data.min_withdrawal_cents}
                                                onChange={(e) => withdrawalForm.setData('min_withdrawal_cents', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Max Withdrawal (cents)</Label>
                                            <Input
                                                type="number"
                                                value={withdrawalForm.data.max_withdrawal_cents}
                                                onChange={(e) => withdrawalForm.setData('max_withdrawal_cents', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="sm:col-span-2">
                                            <label className="flex items-center gap-2 text-xs">
                                                <Checkbox
                                                    checked={withdrawalForm.data.require_kyc_approved}
                                                    onCheckedChange={(v) => withdrawalForm.setData('require_kyc_approved', Boolean(v))}
                                                />
                                                Require Approved KYC before Seller Withdrawals
                                            </label>
                                        </div>
                                        <Button type="submit" size="sm" disabled={withdrawalForm.processing} className="bg-brand-600 text-white">
                                            Save Withdrawal Rules
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card>
                                <CardHeader>
                                    <CardTitle className="text-base">Connects Rules</CardTitle>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            connectsForm.put(route('admin.settings.update', 'connects_rules'));
                                        }}
                                        className="grid gap-3 text-sm sm:grid-cols-2"
                                    >
                                        <div className="space-y-1">
                                            <Label className="text-xs">Seller Welcome Grant</Label>
                                            <Input
                                                type="number"
                                                value={connectsForm.data.welcome_grant}
                                                onChange={(e) => connectsForm.setData('welcome_grant', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Standard Job Proposal Cost</Label>
                                            <Input
                                                type="number"
                                                value={connectsForm.data.medium_job_connects}
                                                onChange={(e) => connectsForm.setData('medium_job_connects', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="sm:col-span-2">
                                            <label className="flex items-center gap-2 text-xs">
                                                <Checkbox
                                                    checked={connectsForm.data.refund_on_closed_job}
                                                    onCheckedChange={(v) => connectsForm.setData('refund_on_closed_job', Boolean(v))}
                                                />
                                                Automatically refund Connects when an open job closes without hiring
                                            </label>
                                        </div>
                                        <Button type="submit" size="sm" disabled={connectsForm.processing} className="bg-brand-600 text-white">
                                            Save Connects Rules
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}

                {tab === 'marketplace' && (
                    <div className="grid gap-6 lg:grid-cols-2">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ShieldCheck className="text-brand-500 size-4" /> Gig Publishing Verification Gate
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        publishForm.put(route('admin.settings.update', 'gig_publish_rules'));
                                    }}
                                    className="space-y-2.5 text-xs"
                                >
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={publishForm.data.require_email}
                                            onCheckedChange={(v) => publishForm.setData('require_email', Boolean(v))}
                                        />
                                        Require Verified Email
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={publishForm.data.require_phone}
                                            onCheckedChange={(v) => publishForm.setData('require_phone', Boolean(v))}
                                        />
                                        Require Phone SMS Verification
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={publishForm.data.require_kyc}
                                            onCheckedChange={(v) => publishForm.setData('require_kyc', Boolean(v))}
                                        />
                                        Require Approved KYC ID
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={publishForm.data.require_tax}
                                            onCheckedChange={(v) => publishForm.setData('require_tax', Boolean(v))}
                                        />
                                        Require Tax Profile (W-8BEN/W-9)
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={publishForm.data.auto_approve_trusted_sellers}
                                            onCheckedChange={(v) => publishForm.setData('auto_approve_trusted_sellers', Boolean(v))}
                                        />
                                        Auto-publish gigs from Level 2 / Top Rated sellers
                                    </label>
                                    <Button type="submit" size="sm" disabled={publishForm.processing} className="bg-brand-600 mt-2 text-white">
                                        Save Verification Rules
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Flag className="size-4 text-emerald-500" /> Runtime Feature Flags
                                </CardTitle>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        flagsForm.put(route('admin.settings.update', 'feature_flags'));
                                    }}
                                    className="space-y-2.5 text-xs"
                                >
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={flagsForm.data.jobs_marketplace_enabled}
                                            onCheckedChange={(v) => flagsForm.setData('jobs_marketplace_enabled', Boolean(v))}
                                        />
                                        Jobs &amp; Contracts Marketplace Enabled
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={flagsForm.data.custom_offers_enabled}
                                            onCheckedChange={(v) => flagsForm.setData('custom_offers_enabled', Boolean(v))}
                                        />
                                        Chat Custom Offers Enabled
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={flagsForm.data.live_chat_enabled}
                                            onCheckedChange={(v) => flagsForm.setData('live_chat_enabled', Boolean(v))}
                                        />
                                        Member Live Support Widget Enabled
                                    </label>
                                    <label className="flex items-center gap-2">
                                        <Checkbox
                                            checked={flagsForm.data.multi_currency_enabled}
                                            onCheckedChange={(v) => flagsForm.setData('multi_currency_enabled', Boolean(v))}
                                        />
                                        Multi-Currency Display Switcher Enabled
                                    </label>
                                    <Button type="submit" size="sm" disabled={flagsForm.processing} className="bg-brand-600 mt-2 text-white">
                                        Save Feature Flags
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'currencies' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-4">
                            <CardHeader>
                                <CardTitle className="text-base">Add Display Currency</CardTitle>
                                <CardDescription>USD remains canonical escrow settlement base.</CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        newCurrForm.post(route('admin.currencies.store'), {
                                            onSuccess: () => newCurrForm.reset(),
                                        });
                                    }}
                                    className="space-y-3 text-sm"
                                >
                                    <div className="grid grid-cols-2 gap-2">
                                        <div className="space-y-1">
                                            <Label className="text-xs">ISO Code</Label>
                                            <Input
                                                required
                                                maxLength={3}
                                                placeholder="CHF"
                                                value={newCurrForm.data.code}
                                                onChange={(e) => newCurrForm.setData('code', e.target.value.toUpperCase())}
                                            />
                                        </div>
                                        <div className="space-y-1">
                                            <Label className="text-xs">Symbol</Label>
                                            <Input
                                                required
                                                value={newCurrForm.data.symbol}
                                                onChange={(e) => newCurrForm.setData('symbol', e.target.value)}
                                            />
                                        </div>
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Currency Name</Label>
                                        <Input required value={newCurrForm.data.name} onChange={(e) => newCurrForm.setData('name', e.target.value)} />
                                    </div>
                                    <div className="space-y-1">
                                        <Label className="text-xs">Rate from 1 USD</Label>
                                        <Input
                                            type="number"
                                            step="0.0001"
                                            required
                                            value={newCurrForm.data.rate_from_usd}
                                            onChange={(e) => newCurrForm.setData('rate_from_usd', Number(e.target.value))}
                                        />
                                    </div>
                                    <Button type="submit" disabled={newCurrForm.processing} className="bg-brand-600 w-full text-white">
                                        Add Currency
                                    </Button>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-8">
                            <CardHeader>
                                <CardTitle className="text-base">Configured Currencies &amp; FX Rates</CardTitle>
                            </CardHeader>
                            <CardContent className="divide-y text-xs">
                                {currencies.map((c) => {
                                    const edit = fxEdits[c.code] ?? { rate: c.rate_from_usd, active: c.is_active };
                                    return (
                                        <div key={c.code} className="flex flex-wrap items-center justify-between gap-3 py-3">
                                            <div className="min-w-[140px]">
                                                <span className="font-mono font-bold">{c.code}</span> ({c.symbol}) · {c.name}
                                                {c.is_base && (
                                                    <Badge variant="secondary" className="ml-2 text-[10px]">
                                                        Base Settlement
                                                    </Badge>
                                                )}
                                            </div>
                                            <div className="flex flex-wrap items-center gap-3">
                                                <Input
                                                    type="number"
                                                    step="0.0001"
                                                    disabled={c.is_base}
                                                    value={edit.rate}
                                                    onChange={(e) =>
                                                        setFxEdits((prev) => ({ ...prev, [c.code]: { ...edit, rate: Number(e.target.value) } }))
                                                    }
                                                    className="h-8 w-28 text-xs"
                                                />
                                                <label className="flex items-center gap-1.5">
                                                    <Checkbox
                                                        disabled={c.is_base}
                                                        checked={edit.active}
                                                        onCheckedChange={(v) =>
                                                            setFxEdits((prev) => ({ ...prev, [c.code]: { ...edit, active: Boolean(v) } }))
                                                        }
                                                    />
                                                    Active
                                                </label>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() =>
                                                        router.patch(route('admin.currencies.update', c.code), {
                                                            rate_from_usd: edit.rate,
                                                            is_active: edit.active,
                                                        })
                                                    }
                                                >
                                                    Save FX
                                                </Button>
                                            </div>
                                        </div>
                                    );
                                })}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'seo' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-8">
                            <CardHeader className="border-b pb-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <Search className="text-brand-600 size-5" />
                                            Google Search Console, Webmaster Verification &amp; Rich SEO Indexing
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Verify ownership in Google Search Console (Meta Tag or HTML File), manage Schema.org JSON-LD rich
                                            snippets, and control priority XML Sitemap indexing.
                                        </CardDescription>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {seoForm.data.google_site_verification || seoForm.data.google_html_verification_file ? (
                                            <Badge className="bg-emerald-600 text-white">
                                                <CheckCircle2 className="mr-1 size-3" /> Search Console Verified
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">Verification Token Unset</Badge>
                                        )}
                                    </div>
                                </div>
                            </CardHeader>

                            <CardContent className="pt-5">
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        seoForm.put(route('admin.settings.update', 'seo_settings'), {
                                            preserveScroll: true,
                                        });
                                    }}
                                    className="space-y-5 text-sm"
                                >
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Google Search Console Verification (Meta Tag or Token)</Label>
                                            <Input
                                                placeholder='Paste token or <meta name="google-site-verification" content="..." />'
                                                value={seoForm.data.google_site_verification}
                                                onChange={(e) => seoForm.setData('google_site_verification', e.target.value)}
                                                className="font-mono text-xs"
                                            />
                                            <p className="text-muted-foreground text-[11px]">
                                                Paste either your raw token or the entire HTML meta tag from Google Search Console; we extract the
                                                token automatically.
                                            </p>
                                            <InputError message={seoForm.errors.google_site_verification} />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Google HTML Verification Filename (Optional Alternative)</Label>
                                            <Input
                                                placeholder="google1234567890abcdef.html"
                                                value={seoForm.data.google_html_verification_file}
                                                onChange={(e) => seoForm.setData('google_html_verification_file', e.target.value)}
                                                className="font-mono text-xs"
                                            />
                                            <p className="text-muted-foreground text-[11px]">
                                                Serves <code className="font-mono">/google&#123;token&#125;.html</code> dynamically for HTML file
                                                verification.
                                            </p>
                                            <InputError message={seoForm.errors.google_html_verification_file} />
                                        </div>
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Bing Webmaster Verification (msvalidate.01)</Label>
                                            <Input
                                                placeholder="Bing verification token"
                                                value={seoForm.data.bing_site_verification}
                                                onChange={(e) => seoForm.setData('bing_site_verification', e.target.value)}
                                                className="font-mono text-xs"
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Yandex Webmaster Verification</Label>
                                            <Input
                                                placeholder="Yandex verification token"
                                                value={seoForm.data.yandex_site_verification}
                                                onChange={(e) => seoForm.setData('yandex_site_verification', e.target.value)}
                                                className="font-mono text-xs"
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-4 border-t pt-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Default Meta Title</Label>
                                            <Input
                                                value={seoForm.data.default_meta_title}
                                                onChange={(e) => seoForm.setData('default_meta_title', e.target.value)}
                                            />
                                            <InputError message={seoForm.errors.default_meta_title} />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">OpenGraph Site Name</Label>
                                            <Input
                                                value={seoForm.data.og_site_name}
                                                onChange={(e) => seoForm.setData('og_site_name', e.target.value)}
                                            />
                                        </div>
                                    </div>

                                    <div className="space-y-1.5">
                                        <Label className="text-xs font-semibold">Default Meta Description (150–160 chars recommended)</Label>
                                        <Input
                                            value={seoForm.data.default_meta_description}
                                            onChange={(e) => seoForm.setData('default_meta_description', e.target.value)}
                                        />
                                        <InputError message={seoForm.errors.default_meta_description} />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <div className="space-y-1.5 sm:col-span-2">
                                            <Label className="text-xs font-semibold">Default Meta Keywords</Label>
                                            <Input
                                                value={seoForm.data.default_meta_keywords}
                                                onChange={(e) => seoForm.setData('default_meta_keywords', e.target.value)}
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">X / Twitter Handle</Label>
                                            <Input
                                                placeholder="@mitlance"
                                                value={seoForm.data.twitter_handle}
                                                onChange={(e) => seoForm.setData('twitter_handle', e.target.value)}
                                            />
                                        </div>
                                    </div>

                                    <div className="grid gap-3 border-t pt-4 sm:grid-cols-2">
                                        {[
                                            {
                                                field: 'robots_index' as const,
                                                title: 'Allow Search Engine Indexing (index, follow)',
                                                desc: 'Enable Googlebot max-image-preview:large & rich snippet indexing.',
                                            },
                                            {
                                                field: 'enable_structured_data' as const,
                                                title: 'Inject Schema.org JSON-LD Rich Snippets',
                                                desc: 'Sitelinks Searchbox, Service AggregateRating (★ stars), AggregateOffer & FAQPage.',
                                            },
                                            {
                                                field: 'sitemap_include_gigs' as const,
                                                title: 'Include Ranked Active Gigs in /sitemap.xml',
                                                desc: 'Prioritizes Mitlance Choice & high 6-pillar ranking gigs (priority 0.9).',
                                            },
                                            {
                                                field: 'sitemap_include_categories' as const,
                                                title: 'Include Categories & Subcategories in Sitemap',
                                                desc: 'Indexes all active Level 1 & Level 2 specialty landing pages.',
                                            },
                                            {
                                                field: 'sitemap_include_sellers' as const,
                                                title: 'Include Verified Seller Profiles in Sitemap',
                                                desc: 'Indexes public /@username freelancer portfolio pages.',
                                            },
                                            {
                                                field: 'sitemap_include_jobs' as const,
                                                title: 'Include Public Client Jobs in Sitemap',
                                                desc: 'Indexes open fixed-price & hourly project briefs.',
                                            },
                                        ].map((item) => (
                                            <label
                                                key={item.field}
                                                className="hover:bg-muted/30 flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-xs transition-colors"
                                            >
                                                <Checkbox
                                                    checked={seoForm.data[item.field]}
                                                    onCheckedChange={(v) => seoForm.setData(item.field, Boolean(v))}
                                                    className="mt-0.5"
                                                />
                                                <div className="space-y-0.5">
                                                    <span className="block font-semibold">{item.title}</span>
                                                    <span className="text-muted-foreground block text-[11px]">{item.desc}</span>
                                                </div>
                                            </label>
                                        ))}
                                    </div>

                                    <div className="flex justify-end border-t pt-4">
                                        <Button type="submit" size="sm" disabled={seoForm.processing} className="bg-brand-600 text-white">
                                            <Save className="size-3.5" /> Save Search Console &amp; SEO Settings
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-4">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Sparkles className="text-brand-600 size-4" />
                                    Search Console Sitemap &amp; Rich Results
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    Submit your priority XML Sitemap to Google Search Console for rapid crawling and rich SERP cards.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-4 text-xs">
                                <div className="bg-muted/40 space-y-2 rounded-xl border p-3">
                                    <p className="font-semibold">Canonical XML Sitemap URL</p>
                                    <div className="flex items-center gap-1.5">
                                        <Input
                                            readOnly
                                            value={typeof window !== 'undefined' ? `${window.location.origin}/sitemap.xml` : '/sitemap.xml'}
                                            className="h-8 font-mono text-[11px]"
                                        />
                                        <Button
                                            type="button"
                                            size="icon"
                                            variant="outline"
                                            className="size-8 shrink-0"
                                            onClick={() => {
                                                const url = `${window.location.origin}/sitemap.xml`;
                                                void navigator.clipboard?.writeText(url);
                                                toast.success('Copied Sitemap URL to clipboard!');
                                            }}
                                            title="Copy Sitemap URL"
                                        >
                                            <Copy className="size-3.5" />
                                        </Button>
                                    </div>
                                    <div className="flex flex-wrap gap-2 pt-1">
                                        <Button size="sm" variant="outline" className="h-7 text-[11px]" asChild>
                                            <a href="/sitemap.xml" target="_blank" rel="noreferrer">
                                                <ExternalLink className="size-3" /> Open /sitemap.xml
                                            </a>
                                        </Button>
                                        <Button size="sm" variant="outline" className="h-7 text-[11px]" asChild>
                                            <a href="/robots.txt" target="_blank" rel="noreferrer">
                                                <ExternalLink className="size-3" /> Open /robots.txt
                                            </a>
                                        </Button>
                                    </div>
                                </div>

                                <div className="space-y-2">
                                    <p className="font-semibold">Active Fiverr-Grade Google Rich Snippets</p>
                                    {[
                                        { schema: 'WebSite + SearchAction', benefit: 'Google Sitelinks Searchbox in SERPs' },
                                        { schema: 'Service + AggregateRating', benefit: '★ Star ratings & review count under Gig links' },
                                        { schema: 'AggregateOffer', benefit: 'Displays Starting Price ($XX - $XXX) in Google' },
                                        { schema: 'FAQPage + BreadcrumbList', benefit: 'Expandable FAQ accordions & category path' },
                                    ].map((r) => (
                                        <div key={r.schema} className="rounded-xl border p-2.5">
                                            <span className="text-brand-600 dark:text-brand-400 font-mono text-[11px] font-bold">{r.schema}</span>
                                            <p className="text-muted-foreground mt-0.5 text-[11px]">{r.benefit}</p>
                                        </div>
                                    ))}
                                </div>
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'analytics' && (
                    <div className="grid gap-6 lg:grid-cols-12">
                        <Card className="lg:col-span-8">
                            <CardHeader className="border-b pb-4">
                                <div className="flex flex-wrap items-center justify-between gap-3">
                                    <div>
                                        <CardTitle className="flex items-center gap-2 text-base">
                                            <BarChart3 className="text-brand-600 size-5" />
                                            Google Analytics 4 (GA4) &amp; Google Tag Manager
                                        </CardTitle>
                                        <CardDescription className="text-xs">
                                            Manage GA4 Measurement IDs, GTM containers, Consent Mode v2, and automated E-Commerce funnel tracking
                                            without redeploying code.
                                        </CardDescription>
                                    </div>
                                    <div className="flex items-center gap-2">
                                        {analyticsForm.data.enabled && (analyticsForm.data.measurement_id || analyticsForm.data.gtm_container_id) ? (
                                            <Badge className="bg-emerald-600 text-white">
                                                <CheckCircle2 className="mr-1 size-3" /> Tracking Active
                                            </Badge>
                                        ) : (
                                            <Badge variant="secondary">Tracking Disabled</Badge>
                                        )}
                                    </div>
                                </div>
                            </CardHeader>
                            <CardContent className="pt-5">
                                <form
                                    onSubmit={(e) => {
                                        e.preventDefault();
                                        analyticsForm.put(route('admin.settings.update', 'analytics_settings'), {
                                            preserveScroll: true,
                                        });
                                    }}
                                    className="space-y-5 text-sm"
                                >
                                    <div className="bg-muted/40 flex items-center justify-between rounded-xl border p-3.5">
                                        <div className="space-y-0.5">
                                            <Label className="text-sm font-semibold">Enable Google Analytics &amp; Tag Manager</Label>
                                            <p className="text-muted-foreground text-xs">
                                                Injects async gtag.js / GTM scripts into the application HTML shell and activates SPA telemetry.
                                            </p>
                                        </div>
                                        <Switch checked={analyticsForm.data.enabled} onCheckedChange={(v) => analyticsForm.setData('enabled', v)} />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">GA4 Measurement ID</Label>
                                            <Input
                                                placeholder="G-XXXXXXXXXX"
                                                value={analyticsForm.data.measurement_id}
                                                onChange={(e) => analyticsForm.setData('measurement_id', e.target.value.toUpperCase())}
                                                className="font-mono"
                                            />
                                            <p className="text-muted-foreground text-[11px]">
                                                Example: <code className="font-mono">G-MITLANCE01</code> (Google Analytics 4 Data Stream)
                                            </p>
                                            <InputError message={analyticsForm.errors.measurement_id} />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label className="text-xs font-semibold">Google Tag Manager Container ID (Optional)</Label>
                                            <Input
                                                placeholder="GTM-XXXXXXX"
                                                value={analyticsForm.data.gtm_container_id}
                                                onChange={(e) => analyticsForm.setData('gtm_container_id', e.target.value.toUpperCase())}
                                                className="font-mono"
                                            />
                                            <p className="text-muted-foreground text-[11px]">
                                                Example: <code className="font-mono">GTM-ABC1234</code> (Workspace Container)
                                            </p>
                                            <InputError message={analyticsForm.errors.gtm_container_id} />
                                        </div>
                                    </div>

                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {[
                                            {
                                                field: 'track_spa_pageviews' as const,
                                                title: 'Track Inertia SPA Pageviews',
                                                desc: 'Automatically fire GA4 page_view on client-side route transitions.',
                                            },
                                            {
                                                field: 'track_ecommerce_events' as const,
                                                title: 'Track GA4 E-Commerce Funnel Events',
                                                desc: 'Dispatch view_item, begin_checkout, purchase, search & add_to_wishlist.',
                                            },
                                            {
                                                field: 'track_user_role_dimension' as const,
                                                title: 'Attach User Role & Currency Dimensions',
                                                desc: 'Include non-PII user_role (guest/buyer/seller) and active currency.',
                                            },
                                            {
                                                field: 'exclude_staff_traffic' as const,
                                                title: 'Exclude Admin & Support Staff Traffic',
                                                desc: 'Prevent internal moderation & support visits from skewing buyer metrics.',
                                            },
                                            {
                                                field: 'anonymize_ip' as const,
                                                title: 'Anonymize Visitor IP Addresses',
                                                desc: 'Enforce GDPR/privacy-compliant IP masking on all hits.',
                                            },
                                            {
                                                field: 'require_cookie_consent' as const,
                                                title: 'Require Cookie Banner Opt-In (Consent Mode v2)',
                                                desc: 'Default analytics_storage to denied until visitor clicks Accept All.',
                                            },
                                            {
                                                field: 'debug_mode' as const,
                                                title: 'Enable GA4 DebugView Mode',
                                                desc: 'Attach debug_mode: true to events for real-time inspection in GA4 DebugView.',
                                            },
                                        ].map((item) => (
                                            <label
                                                key={item.field}
                                                className="hover:bg-muted/30 flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-xs transition-colors"
                                            >
                                                <Checkbox
                                                    checked={analyticsForm.data[item.field]}
                                                    onCheckedChange={(v) => analyticsForm.setData(item.field, Boolean(v))}
                                                    className="mt-0.5"
                                                />
                                                <div className="space-y-0.5">
                                                    <span className="block font-semibold">{item.title}</span>
                                                    <span className="text-muted-foreground block text-[11px]">{item.desc}</span>
                                                </div>
                                            </label>
                                        ))}
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-3 border-t pt-4">
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => {
                                                trackGaEvent(
                                                    'mitlance_admin_test_ping',
                                                    {
                                                        measurement_id: analyticsForm.data.measurement_id || 'UNSET',
                                                        timestamp: new Date().toISOString(),
                                                    },
                                                    true,
                                                );
                                                toast.success('Dispatched test event "mitlance_admin_test_ping" to window.dataLayer / gtag!');
                                            }}
                                        >
                                            <Activity className="size-3.5" /> Fire Test GA4 Event
                                        </Button>

                                        <Button type="submit" size="sm" disabled={analyticsForm.processing} className="bg-brand-600 text-white">
                                            <Save className="size-3.5" /> Save Google Analytics Settings
                                        </Button>
                                    </div>
                                </form>
                            </CardContent>
                        </Card>

                        <Card className="lg:col-span-4">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Sparkles className="text-brand-600 size-4" />
                                    Automated GA4 Event Schema
                                </CardTitle>
                                <CardDescription className="text-xs">
                                    Events automatically pushed to Google Analytics 4 and <code className="font-mono">window.dataLayer</code>.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-3 text-xs">
                                {[
                                    { event: 'page_view', trigger: 'Every initial load & Inertia SPA route transition' },
                                    { event: 'view_item', trigger: 'Buyer views a public Gig detail page (/@seller/slug)' },
                                    { event: 'begin_checkout', trigger: 'Buyer opens the package & extras Checkout page' },
                                    { event: 'purchase', trigger: 'Escrow payment captured (includes transaction_id & USD value)' },
                                    { event: 'search', trigger: 'Buyer searches keywords in the Gig Catalog (/gigs?q=...)' },
                                    { event: 'add_to_wishlist', trigger: 'Buyer bookmarks/saves a Gig card' },
                                ].map((ev) => (
                                    <div key={ev.event} className="rounded-xl border p-2.5">
                                        <span className="bg-brand-500/10 text-brand-700 dark:text-brand-300 inline-block rounded px-1.5 py-0.5 font-mono text-[11px] font-bold">
                                            {ev.event}
                                        </span>
                                        <p className="text-muted-foreground mt-1 text-[11px]">{ev.trigger}</p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                )}

                {tab === 'registration' && (
                    <div className="space-y-6">
                        {registrationStats && (
                            <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                                <Card>
                                    <CardContent className="p-4">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Completed Signups</p>
                                        <p className="mt-1 text-2xl font-bold">{registrationStats.total_completed}</p>
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardContent className="p-4">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Google OAuth Signups</p>
                                        <p className="mt-1 text-2xl font-bold text-sky-600 dark:text-sky-400">{registrationStats.google_signups}</p>
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardContent className="p-4">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Referral Signups</p>
                                        <p className="mt-1 text-2xl font-bold text-emerald-600 dark:text-emerald-400">
                                            {registrationStats.referral_signups}
                                        </p>
                                    </CardContent>
                                </Card>
                                <Card>
                                    <CardContent className="p-4">
                                        <p className="text-muted-foreground text-xs font-medium uppercase">Blocked Abuse Attempts</p>
                                        <p className="mt-1 text-2xl font-bold text-rose-600 dark:text-rose-400">
                                            {registrationStats.blocked_attempts}
                                        </p>
                                    </CardContent>
                                </Card>
                            </div>
                        )}

                        <div className="grid gap-6 lg:grid-cols-12">
                            <Card className="lg:col-span-7">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <KeyRound className="text-brand-600 size-4" />
                                        Google OAuth 2.0 SSO, Anti-Abuse &amp; Referral Governance
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Configure "Continue with Google" authentication, disposable email blocking, and member referral Connects
                                        bonuses.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent>
                                    <form
                                        onSubmit={(e) => {
                                            e.preventDefault();
                                            authForm.put(route('admin.settings.update', 'auth_settings'), {
                                                preserveScroll: true,
                                                onSuccess: () => authForm.setData('google_client_secret', ''),
                                            });
                                        }}
                                        className="space-y-4 text-sm"
                                    >
                                        <div className="flex items-center justify-between rounded-xl border p-3.5">
                                            <div className="space-y-0.5">
                                                <Label className="text-sm font-semibold">Enable Google OAuth 2.0 ("Continue with Google")</Label>
                                                <p className="text-muted-foreground text-xs">
                                                    Allow visitors to sign up and log in instantly with verified Google accounts.
                                                </p>
                                            </div>
                                            <Switch
                                                checked={authForm.data.google_oauth_enabled}
                                                onCheckedChange={(v) => authForm.setData('google_oauth_enabled', v)}
                                            />
                                        </div>

                                        {googleRedirectUri && (
                                            <div className="space-y-1.5 rounded-xl border border-sky-500/30 bg-sky-500/5 p-3">
                                                <Label className="text-xs font-semibold text-sky-700 dark:text-sky-300">
                                                    Google Cloud Authorized Redirect URI (Paste in Google Cloud Console → Credentials)
                                                </Label>
                                                <div className="flex gap-2">
                                                    <Input readOnly value={googleRedirectUri} className="font-mono text-xs" />
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        onClick={() => {
                                                            navigator.clipboard?.writeText(googleRedirectUri);
                                                            toast.success('Redirect URI copied!');
                                                        }}
                                                    >
                                                        <Copy className="size-3.5" />
                                                    </Button>
                                                </div>
                                            </div>
                                        )}

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Google OAuth Client ID</Label>
                                                <Input
                                                    value={authForm.data.google_client_id}
                                                    onChange={(e) => authForm.setData('google_client_id', e.target.value)}
                                                    placeholder="1234567890-abc.apps.googleusercontent.com"
                                                />
                                                <InputError message={authForm.errors.google_client_id} />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">
                                                    Google OAuth Client Secret{' '}
                                                    {settings.auth_settings?.has_google_secret && (
                                                        <Badge variant="outline" className="ml-1 text-[10px] text-emerald-600">
                                                            Encrypted &amp; Saved
                                                        </Badge>
                                                    )}
                                                </Label>
                                                <Input
                                                    type="password"
                                                    value={authForm.data.google_client_secret}
                                                    onChange={(e) => authForm.setData('google_client_secret', e.target.value)}
                                                    placeholder={
                                                        settings.auth_settings?.has_google_secret
                                                            ? 'Leave blank to keep existing secret'
                                                            : 'GOCSPX-...'
                                                    }
                                                />
                                                <InputError message={authForm.errors.google_client_secret} />
                                            </div>
                                        </div>

                                        <div className="grid gap-4 sm:grid-cols-3">
                                            <div className="space-y-1">
                                                <Label className="text-xs">Referrer Bonus Connects</Label>
                                                <Input
                                                    type="number"
                                                    value={authForm.data.referral_referrer_bonus_connects}
                                                    onChange={(e) => authForm.setData('referral_referrer_bonus_connects', Number(e.target.value))}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">New Member Bonus Connects</Label>
                                                <Input
                                                    type="number"
                                                    value={authForm.data.referral_referee_bonus_connects}
                                                    onChange={(e) => authForm.setData('referral_referee_bonus_connects', Number(e.target.value))}
                                                />
                                            </div>
                                            <div className="space-y-1">
                                                <Label className="text-xs">Default Country ISO (2-letter)</Label>
                                                <Input
                                                    maxLength={2}
                                                    value={authForm.data.default_country_code}
                                                    onChange={(e) => authForm.setData('default_country_code', e.target.value.toUpperCase())}
                                                />
                                            </div>
                                        </div>

                                        <div className="space-y-1">
                                            <Label className="text-xs">Blocked / Disposable Email Domains (comma-separated)</Label>
                                            <Input
                                                value={authForm.data.blocked_email_domains}
                                                onChange={(e) => authForm.setData('blocked_email_domains', e.target.value)}
                                                placeholder="mailinator.com,tempmail.com,10minutemail.com"
                                            />
                                            <p className="text-muted-foreground text-[11px]">
                                                Signups using any domain listed above are automatically blocked and logged.
                                            </p>
                                        </div>

                                        <div className="flex flex-col gap-2 pt-1 text-xs">
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={authForm.data.referral_program_enabled}
                                                    onCheckedChange={(v) => authForm.setData('referral_program_enabled', Boolean(v))}
                                                />
                                                Enable member referral codes &amp; Connects signup rewards
                                            </label>
                                            <label className="flex items-center gap-2">
                                                <Checkbox
                                                    checked={authForm.data.require_terms_acceptance}
                                                    onCheckedChange={(v) => authForm.setData('require_terms_acceptance', Boolean(v))}
                                                />
                                                Require explicit Terms of Service &amp; Privacy consent during registration
                                            </label>
                                        </div>

                                        <Button type="submit" size="sm" disabled={authForm.processing} className="bg-brand-600 text-white">
                                            <Save className="size-3.5" /> Save Registration &amp; OAuth Settings
                                        </Button>
                                    </form>
                                </CardContent>
                            </Card>

                            <Card className="lg:col-span-5">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-base">
                                        <ShieldCheck className="size-4 text-emerald-500" />
                                        Recent Registration Audit Trail
                                    </CardTitle>
                                    <CardDescription className="text-xs">Latest completed registrations and blocked abuse attempts.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-2.5 text-xs">
                                    {!registrationStats || registrationStats.recent_events.length === 0 ? (
                                        <p className="text-muted-foreground py-6 text-center">No registration telemetry recorded yet.</p>
                                    ) : (
                                        registrationStats.recent_events.map((ev) => (
                                            <div key={ev.id} className="flex items-center justify-between rounded-xl border p-2.5">
                                                <div className="min-w-0">
                                                    <p className="truncate font-semibold">{ev.email}</p>
                                                    <p className="text-muted-foreground truncate text-[11px]">
                                                        @{ev.username || 'unknown'} · {ev.intent} · {ev.provider}
                                                        {ev.country_code ? ` · ${ev.country_code}` : ''}
                                                    </p>
                                                </div>
                                                <Badge
                                                    variant={ev.status === 'completed' ? 'default' : 'destructive'}
                                                    className="ml-2 shrink-0 text-[10px]"
                                                >
                                                    {ev.status}
                                                </Badge>
                                            </div>
                                        ))
                                    )}
                                </CardContent>
                            </Card>
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
