import { Head, Link, useForm } from '@inertiajs/react';
import {
    AlertCircle,
    ArrowLeft,
    ArrowRight,
    Briefcase,
    Check,
    CheckCircle2,
    Eye,
    EyeOff,
    Gift,
    Globe2,
    LoaderCircle,
    ShieldCheck,
    Sparkles,
    XCircle,
} from 'lucide-react';
import { motion } from 'motion/react';
import { FormEventHandler, useEffect, useMemo, useState } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { trackGaEvent } from '@/lib/analytics';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import type { AccountMode } from '@/types';

interface CurrencyOption {
    code: string;
    name: string;
    symbol: string;
}

interface RegisterProps {
    registrationsOpen?: boolean;
    googleOAuthEnabled?: boolean;
    error?: string;
    referralProgramEnabled?: boolean;
    referralBonusConnects?: number;
    requireTermsAcceptance?: boolean;
    defaultCountryCode?: string;
    welcomeConnects?: number;
    initialReferralCode?: string;
    initialIntent?: AccountMode;
    currencies?: CurrencyOption[];
    passwordPolicy?: {
        minLength: number;
        requireMixedCaseAndNumbers: boolean;
    };
}

type RegisterForm = {
    name: string;
    username: string;
    email: string;
    password: string;
    password_confirmation: string;
    intent: AccountMode;
    country_code: string;
    timezone: string;
    currency: string;
    referral_code: string;
    terms_accepted: boolean;
};

interface UsernameCheckResult {
    checking: boolean;
    valid: boolean;
    available: boolean;
    message: string;
    suggestions: string[];
}

interface ReferralCheckResult {
    checking: boolean;
    valid: boolean;
    message: string;
}

const intents: { value: AccountMode; title: string; subtitle: string; badge: string; icon: typeof Briefcase }[] = [
    {
        value: 'buyer',
        title: 'Hire Talent',
        subtitle: 'Buy fixed-price gigs & post jobs',
        badge: 'Client',
        icon: Briefcase,
    },
    {
        value: 'seller',
        title: 'Sell Services',
        subtitle: 'Launch gigs & earn via escrow',
        badge: 'Freelancer',
        icon: Sparkles,
    },
];

const countries = [
    { code: 'BD', name: 'Bangladesh' },
    { code: 'US', name: 'United States' },
    { code: 'GB', name: 'United Kingdom' },
    { code: 'CA', name: 'Canada' },
    { code: 'AU', name: 'Australia' },
    { code: 'DE', name: 'Germany' },
    { code: 'AE', name: 'United Arab Emirates' },
    { code: 'IN', name: 'India' },
    { code: 'PK', name: 'Pakistan' },
    { code: 'SG', name: 'Singapore' },
    { code: 'NL', name: 'Netherlands' },
    { code: 'FR', name: 'France' },
    { code: 'ES', name: 'Spain' },
    { code: 'SA', name: 'Saudi Arabia' },
    { code: 'MY', name: 'Malaysia' },
];

function GoogleGlyph() {
    return (
        <svg className="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
            <path
                fill="#4285F4"
                d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17Z"
            />
            <path
                fill="#34A853"
                d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24Z"
            />
            <path
                fill="#FBBC05"
                d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14Z"
            />
            <path
                fill="#EA4335"
                d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96Z"
            />
        </svg>
    );
}

export default function Register({
    registrationsOpen = true,
    googleOAuthEnabled = false,
    error,
    referralProgramEnabled = true,
    referralBonusConnects = 15,
    requireTermsAcceptance = true,
    defaultCountryCode = 'US',
    welcomeConnects = 60,
    initialReferralCode = '',
    initialIntent = 'buyer',
    currencies = [{ code: 'USD', name: 'US Dollar', symbol: '$' }],
    passwordPolicy = { minLength: 8, requireMixedCaseAndNumbers: false },
}: RegisterProps) {
    const [step, setStep] = useState<1 | 2>(1);
    const [showPassword, setShowPassword] = useState(false);
    const [showConfirmPassword, setShowConfirmPassword] = useState(false);
    const [showReferralInput, setShowReferralInput] = useState(Boolean(initialReferralCode));
    const [googleNotice, setGoogleNotice] = useState(false);
    const [usernameCheck, setUsernameCheck] = useState<UsernameCheckResult>({
        checking: false,
        valid: false,
        available: false,
        message: '',
        suggestions: [],
    });
    const [referralCheck, setReferralCheck] = useState<ReferralCheckResult>({
        checking: false,
        valid: false,
        message: '',
    });

    const detectedTimezone = useMemo(() => {
        try {
            return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
        } catch {
            return 'UTC';
        }
    }, []);

    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        username: '',
        email: '',
        password: '',
        password_confirmation: '',
        intent: initialIntent,
        country_code: defaultCountryCode || 'US',
        timezone: detectedTimezone,
        currency: currencies[0]?.code || 'USD',
        referral_code: initialReferralCode,
        terms_accepted: !requireTermsAcceptance,
    });

    // If backend validation returns errors on Step 1 fields, return automatically to Step 1
    useEffect(() => {
        if (errors.name || errors.username || errors.email || errors.intent) {
            setStep(1);
        }
    }, [errors.name, errors.username, errors.email, errors.intent]);

    // Debounced live username availability & suggestion check
    useEffect(() => {
        if (!registrationsOpen) return;
        const username = data.username.trim();
        const name = data.name.trim();

        if (username.length === 0 && name.length < 2) {
            setUsernameCheck({ checking: false, valid: false, available: false, message: '', suggestions: [] });
            return;
        }

        const timer = setTimeout(async () => {
            setUsernameCheck((prev) => ({ ...prev, checking: true }));
            try {
                const params = new URLSearchParams();
                if (username) params.set('username', username);
                if (name) params.set('name', name);
                const res = await fetch(`${route('register.check-username')}?${params.toString()}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const payload = (await res.json()) as {
                    valid: boolean;
                    available: boolean;
                    message: string;
                    suggestions: string[];
                };
                setUsernameCheck({
                    checking: false,
                    valid: payload.valid,
                    available: payload.available,
                    message: payload.message,
                    suggestions: payload.suggestions || [],
                });
            } catch {
                setUsernameCheck((prev) => ({ ...prev, checking: false }));
            }
        }, 320);

        return () => clearTimeout(timer);
    }, [data.username, data.name, registrationsOpen]);

    // Debounced live referral code check
    useEffect(() => {
        if (!referralProgramEnabled || !data.referral_code.trim()) {
            setReferralCheck({ checking: false, valid: false, message: '' });
            return;
        }
        const code = data.referral_code.trim();
        if (code.length < 4) return;

        const timer = setTimeout(async () => {
            setReferralCheck({ checking: true, valid: false, message: '' });
            try {
                const res = await fetch(`${route('register.check-referral')}?code=${encodeURIComponent(code)}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;
                const payload = (await res.json()) as { valid: boolean; message?: string };
                setReferralCheck({
                    checking: false,
                    valid: payload.valid,
                    message: payload.message || '',
                });
            } catch {
                setReferralCheck({ checking: false, valid: false, message: '' });
            }
        }, 350);

        return () => clearTimeout(timer);
    }, [data.referral_code, referralProgramEnabled]);

    // Real-time password strength analyzer
    const passwordMetrics = useMemo(() => {
        const pwd = data.password;
        const hasLength = pwd.length >= passwordPolicy.minLength;
        const hasLower = /[a-z]/.test(pwd);
        const hasUpper = /[A-Z]/.test(pwd);
        const hasNumber = /\d/.test(pwd);
        const hasSymbol = /[^A-Za-z0-9]/.test(pwd);

        let score = 0;
        if (hasLength) score++;
        if (hasLower && hasUpper) score++;
        if (hasNumber) score++;
        if (hasSymbol || pwd.length >= passwordPolicy.minLength + 4) score++;

        const labels = ['Too weak', 'Fair', 'Good', 'Strong', 'Excellent'];
        const colors = ['bg-rose-500', 'bg-amber-500', 'bg-yellow-500', 'bg-emerald-500', 'bg-emerald-600'];

        return {
            hasLength,
            hasMixedCase: hasLower && hasUpper,
            hasNumber,
            hasSymbol,
            score,
            label: pwd.length === 0 ? '' : labels[score],
            color: colors[score],
            meetsMinimum: hasLength && (!passwordPolicy.requireMixedCaseAndNumbers || (hasLower && hasUpper && hasNumber)),
        };
    }, [data.password, passwordPolicy]);

    const canAdvanceToStep2 =
        data.name.trim().length >= 2 &&
        data.username.trim().length >= 4 &&
        /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(data.email.trim()) &&
        (!usernameCheck.message || usernameCheck.available);

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        if (step === 1) {
            if (canAdvanceToStep2) {
                setStep(2);
            }
            return;
        }

        post(route('register'), {
            onSuccess: () => {
                trackGaEvent('sign_up', {
                    method: 'email',
                    intent: data.intent,
                    country_code: data.country_code,
                });
            },
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    const sanitizeUsername = (raw: string) =>
        raw
            .toLowerCase()
            .replace(/[^a-z0-9_]/g, '')
            .slice(0, 30);

    const profileHost = typeof window !== 'undefined' ? window.location.host : 'mitlance.com';
    const googleUrl = `${route('auth.google.redirect')}?intent=${encodeURIComponent(data.intent)}${
        data.referral_code ? `&ref=${encodeURIComponent(data.referral_code)}` : ''
    }`;

    if (!registrationsOpen) {
        return (
            <AuthLayout title="Registrations Temporarily Paused" description="New member signups are currently disabled by site administrators.">
                <Head title="Registrations Paused — Mitlance" />
                <div className="space-y-4 rounded-2xl border border-amber-500/30 bg-amber-500/10 p-5 text-center">
                    <AlertCircle className="mx-auto size-8 text-amber-600 dark:text-amber-400" />
                    <p className="text-sm font-medium text-amber-900 dark:text-amber-100">
                        Public registrations are temporarily closed while our team performs capacity onboarding. Existing members can still sign in
                        normally.
                    </p>
                    <div className="flex justify-center gap-3 pt-1">
                        <Button asChild size="sm">
                            <Link href={route('login')}>Sign in to existing account</Link>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={route('home')}>Return home</Link>
                        </Button>
                    </div>
                </div>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title="Create your Mitlance account" description="One unified workspace to hire global talent or launch freelance services">
            <Head title="Create Account — Mitlance" />

            {error && (
                <div className="rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-center text-sm font-medium text-rose-700 dark:text-rose-300">
                    {error}
                </div>
            )}

            <form className="flex flex-col gap-5" onSubmit={submit}>
                {/* Step Progress Bar */}
                <div className="space-y-2">
                    <div className="flex items-center justify-between text-xs font-medium">
                        <span className={cn(step === 1 ? 'text-brand-600 dark:text-brand-400 font-semibold' : 'text-muted-foreground')}>
                            1. Role &amp; Identity
                        </span>
                        <span className={cn(step === 2 ? 'text-brand-600 dark:text-brand-400 font-semibold' : 'text-muted-foreground')}>
                            2. Security &amp; Preferences
                        </span>
                    </div>
                    <div className="bg-muted h-1.5 w-full overflow-hidden rounded-full">
                        <div
                            className="bg-brand-600 h-full rounded-full transition-all duration-300"
                            style={{ width: step === 1 ? '50%' : '100%' }}
                        />
                    </div>
                </div>

                {step === 1 && (
                    <div className="space-y-4">
                        {/* Intent selector */}
                        <div className="grid gap-2">
                            <div className="flex items-center justify-between">
                                <Label>I want to</Label>
                                <Badge variant="secondary" className="gap-1 text-[10px] font-semibold">
                                    <Sparkles className="text-brand-500 size-3" />+{welcomeConnects} Free Connects
                                </Badge>
                            </div>
                            <div className="grid grid-cols-2 gap-2.5">
                                {intents.map((item) => {
                                    const active = data.intent === item.value;
                                    const Icon = item.icon;
                                    return (
                                        <button
                                            key={item.value}
                                            type="button"
                                            onClick={() => setData('intent', item.value)}
                                            className={cn(
                                                'relative flex flex-col items-start gap-1 rounded-xl border p-3 text-left transition-colors',
                                                active
                                                    ? 'border-brand-500 text-foreground'
                                                    : 'border-border text-muted-foreground hover:border-brand-500/40 hover:text-foreground',
                                            )}
                                        >
                                            {active && (
                                                <motion.span
                                                    layoutId="register-intent-highlight"
                                                    transition={spring.snappy}
                                                    className="bg-brand-500/8 ring-brand-500/30 pointer-events-none absolute inset-0 rounded-[inherit] ring-1"
                                                />
                                            )}
                                            <div className="flex w-full items-center justify-between gap-1">
                                                <div className="flex items-center gap-1.5">
                                                    <Icon
                                                        className={cn(
                                                            'size-4',
                                                            active ? 'text-brand-600 dark:text-brand-400' : 'text-muted-foreground',
                                                        )}
                                                    />
                                                    <span className="text-sm font-semibold">{item.title}</span>
                                                </div>
                                            </div>
                                            <span className="text-muted-foreground text-[11px] leading-snug">{item.subtitle}</span>
                                        </button>
                                    );
                                })}
                            </div>
                            <InputError message={errors.intent} />
                        </div>

                        {/* Always-visible Google OAuth SSO CTA */}
                        <div className="space-y-2">
                            {googleOAuthEnabled ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    className="border-border/80 bg-background hover:bg-accent/60 h-10 w-full justify-center gap-2.5 font-semibold shadow-xs transition"
                                    asChild
                                >
                                    <a href={googleUrl}>
                                        <GoogleGlyph />
                                        <span>Sign up with Google</span>
                                        <Badge variant="secondary" className="ml-0.5 text-[10px]">
                                            {data.intent === 'seller' ? 'Seller' : 'Buyer'}
                                        </Badge>
                                    </a>
                                </Button>
                            ) : (
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setGoogleNotice(true)}
                                    className="border-border/80 bg-background hover:bg-accent/60 h-10 w-full justify-center gap-2.5 font-semibold shadow-xs transition"
                                >
                                    <GoogleGlyph />
                                    <span>Sign up with Google</span>
                                    <Badge variant="secondary" className="ml-0.5 text-[10px]">
                                        {data.intent === 'seller' ? 'Seller' : 'Buyer'}
                                    </Badge>
                                </Button>
                            )}

                            {googleNotice && !googleOAuthEnabled && (
                                <div className="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-200">
                                    Google OAuth is almost ready! Site admin just needs to paste the Google Client ID &amp; Secret inside{' '}
                                    <strong>Admin → Settings → Registration &amp; Google OAuth</strong>. Meanwhile, register below in seconds with
                                    your email.
                                </div>
                            )}

                            <div className="relative flex items-center py-1">
                                <span className="w-full border-t" />
                                <span className="bg-background text-muted-foreground shrink-0 px-3 text-[11px] uppercase">
                                    or register with email
                                </span>
                                <span className="w-full border-t" />
                            </div>
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="name">Full name</Label>
                            <Input
                                id="name"
                                type="text"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="name"
                                value={data.name}
                                onChange={(e) => setData('name', e.target.value)}
                                disabled={processing}
                                placeholder="Aftekhar Habib"
                            />
                            <InputError message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <div className="flex items-center justify-between">
                                <Label htmlFor="username">Public username</Label>
                                {usernameCheck.checking && (
                                    <span className="text-muted-foreground inline-flex items-center gap-1 text-[11px]">
                                        <LoaderCircle className="size-3 animate-spin" /> Checking...
                                    </span>
                                )}
                                {!usernameCheck.checking && usernameCheck.message && (
                                    <span
                                        className={cn(
                                            'inline-flex items-center gap-1 text-[11px] font-medium',
                                            usernameCheck.available ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400',
                                        )}
                                    >
                                        {usernameCheck.available ? <CheckCircle2 className="size-3" /> : <XCircle className="size-3" />}
                                        {usernameCheck.available ? 'Available' : 'Unavailable'}
                                    </span>
                                )}
                            </div>
                            <div className="relative">
                                <span className="text-muted-foreground pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-sm">@</span>
                                <Input
                                    id="username"
                                    type="text"
                                    required
                                    tabIndex={2}
                                    autoComplete="username"
                                    className="pl-7"
                                    value={data.username}
                                    onChange={(e) => setData('username', sanitizeUsername(e.target.value))}
                                    disabled={processing}
                                    placeholder="aftekhar_studio"
                                />
                            </div>
                            <p className="text-muted-foreground text-xs">
                                Public profile:{' '}
                                <span className="text-foreground font-medium">
                                    {profileHost}/@{data.username || 'username'}
                                </span>
                            </p>
                            {usernameCheck.message && !usernameCheck.available && (
                                <p className="text-xs text-rose-600 dark:text-rose-400">{usernameCheck.message}</p>
                            )}
                            {usernameCheck.suggestions.length > 0 && !usernameCheck.available && (
                                <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                                    <span className="text-muted-foreground text-[11px]">Try:</span>
                                    {usernameCheck.suggestions.map((handle) => (
                                        <button
                                            key={handle}
                                            type="button"
                                            onClick={() => setData('username', handle)}
                                            className="border-border bg-muted/50 hover:border-brand-500 hover:text-brand-600 rounded-md border px-2 py-0.5 font-mono text-[11px] transition-colors"
                                        >
                                            @{handle}
                                        </button>
                                    ))}
                                </div>
                            )}
                            <InputError message={errors.username} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>
                            <Input
                                id="email"
                                type="email"
                                required
                                tabIndex={3}
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                disabled={processing}
                                placeholder="name@example.com"
                            />
                            <InputError message={errors.email} />
                        </div>

                        <Button
                            type="button"
                            onClick={() => setStep(2)}
                            disabled={!canAdvanceToStep2}
                            className="bg-brand-600 hover:bg-brand-700 shadow-glow mt-1 w-full text-white"
                            tabIndex={4}
                        >
                            Continue to Security &amp; Preferences
                            <ArrowRight className="ml-1.5 size-4" />
                        </Button>
                    </div>
                )}

                {step === 2 && (
                    <div className="space-y-4">
                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="country_code" className="flex items-center gap-1.5 text-xs">
                                    <Globe2 className="text-muted-foreground size-3.5" /> Country
                                </Label>
                                <select
                                    id="country_code"
                                    value={data.country_code}
                                    onChange={(e) => setData('country_code', e.target.value)}
                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none"
                                >
                                    {countries.map((c) => (
                                        <option key={c.code} value={c.code}>
                                            {c.name} ({c.code})
                                        </option>
                                    ))}
                                </select>
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="currency" className="text-xs">
                                    Display Currency
                                </Label>
                                <select
                                    id="currency"
                                    value={data.currency}
                                    onChange={(e) => setData('currency', e.target.value)}
                                    className="border-input bg-background ring-offset-background focus-visible:ring-ring flex h-9 w-full rounded-md border px-3 py-1 text-sm shadow-xs transition-colors focus-visible:ring-1 focus-visible:outline-none"
                                >
                                    {currencies.map((cur) => (
                                        <option key={cur.code} value={cur.code}>
                                            {cur.symbol} {cur.code} — {cur.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                        </div>

                        <div className="grid gap-3 sm:grid-cols-2">
                            <div className="grid gap-1.5">
                                <Label htmlFor="password">Password</Label>
                                <div className="relative">
                                    <Input
                                        id="password"
                                        type={showPassword ? 'text' : 'password'}
                                        required
                                        autoFocus
                                        tabIndex={1}
                                        autoComplete="new-password"
                                        className="pr-9"
                                        value={data.password}
                                        onChange={(e) => setData('password', e.target.value)}
                                        disabled={processing}
                                        placeholder={`Min. ${passwordPolicy.minLength} chars`}
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowPassword((v) => !v)}
                                        className="text-muted-foreground hover:text-foreground absolute top-1/2 right-2.5 -translate-y-1/2"
                                        aria-label={showPassword ? 'Hide password' : 'Show password'}
                                    >
                                        {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                    </button>
                                </div>
                                <InputError message={errors.password} />
                            </div>

                            <div className="grid gap-1.5">
                                <Label htmlFor="password_confirmation">Confirm password</Label>
                                <div className="relative">
                                    <Input
                                        id="password_confirmation"
                                        type={showConfirmPassword ? 'text' : 'password'}
                                        required
                                        tabIndex={2}
                                        autoComplete="new-password"
                                        className="pr-9"
                                        value={data.password_confirmation}
                                        onChange={(e) => setData('password_confirmation', e.target.value)}
                                        disabled={processing}
                                        placeholder="Repeat password"
                                    />
                                    <button
                                        type="button"
                                        onClick={() => setShowConfirmPassword((v) => !v)}
                                        className="text-muted-foreground hover:text-foreground absolute top-1/2 right-2.5 -translate-y-1/2"
                                        aria-label={showConfirmPassword ? 'Hide password confirmation' : 'Show password confirmation'}
                                    >
                                        {showConfirmPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                    </button>
                                </div>
                                <InputError message={errors.password_confirmation} />
                            </div>
                        </div>

                        {/* Password Strength Meter */}
                        {data.password.length > 0 && (
                            <div className="bg-muted/40 space-y-2 rounded-xl border p-3">
                                <div className="flex items-center justify-between text-xs">
                                    <span className="text-muted-foreground font-medium">Password strength</span>
                                    <span className="font-semibold">{passwordMetrics.label}</span>
                                </div>
                                <div className="grid grid-cols-4 gap-1.5">
                                    {[1, 2, 3, 4].map((level) => (
                                        <div
                                            key={level}
                                            className={cn(
                                                'h-1.5 rounded-full transition-colors',
                                                passwordMetrics.score >= level ? passwordMetrics.color : 'bg-muted',
                                            )}
                                        />
                                    ))}
                                </div>
                                <div className="grid grid-cols-2 gap-1 text-[11px]">
                                    <span
                                        className={cn(
                                            'flex items-center gap-1',
                                            passwordMetrics.hasLength ? 'text-emerald-600' : 'text-muted-foreground',
                                        )}
                                    >
                                        <Check className="size-3" /> {passwordPolicy.minLength}+ characters
                                    </span>
                                    <span
                                        className={cn(
                                            'flex items-center gap-1',
                                            passwordMetrics.hasMixedCase ? 'text-emerald-600' : 'text-muted-foreground',
                                        )}
                                    >
                                        <Check className="size-3" /> Upper &amp; lowercase
                                    </span>
                                    <span
                                        className={cn(
                                            'flex items-center gap-1',
                                            passwordMetrics.hasNumber ? 'text-emerald-600' : 'text-muted-foreground',
                                        )}
                                    >
                                        <Check className="size-3" /> Contains number
                                    </span>
                                    <span
                                        className={cn(
                                            'flex items-center gap-1',
                                            passwordMetrics.hasSymbol ? 'text-emerald-600' : 'text-muted-foreground',
                                        )}
                                    >
                                        <Check className="size-3" /> Special character
                                    </span>
                                </div>
                            </div>
                        )}

                        {/* Optional Referral Code */}
                        {referralProgramEnabled && (
                            <div className="space-y-1.5">
                                {!showReferralInput ? (
                                    <button
                                        type="button"
                                        onClick={() => setShowReferralInput(true)}
                                        className="text-brand-600 dark:text-brand-400 inline-flex items-center gap-1.5 text-xs font-medium hover:underline"
                                    >
                                        <Gift className="size-3.5" />
                                        Have an invite/referral code? (+{referralBonusConnects} bonus Connects)
                                    </button>
                                ) : (
                                    <div className="space-y-1">
                                        <Label htmlFor="referral_code" className="flex items-center gap-1.5 text-xs">
                                            <Gift className="size-3.5 text-emerald-500" /> Referral Code (optional)
                                        </Label>
                                        <Input
                                            id="referral_code"
                                            value={data.referral_code}
                                            onChange={(e) => setData('referral_code', e.target.value.toUpperCase())}
                                            placeholder="e.g. MIT-AB12CD"
                                            className="font-mono text-xs uppercase"
                                        />
                                        {referralCheck.message && (
                                            <p
                                                className={cn(
                                                    'text-[11px]',
                                                    referralCheck.valid ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600',
                                                )}
                                            >
                                                {referralCheck.message}
                                            </p>
                                        )}
                                        <InputError message={errors.referral_code} />
                                    </div>
                                )}
                            </div>
                        )}

                        {/* Legal Terms Consent */}
                        <div className="space-y-1">
                            <label className="flex cursor-pointer items-start gap-2.5 text-xs leading-relaxed">
                                <Checkbox
                                    id="terms_accepted"
                                    checked={data.terms_accepted}
                                    onCheckedChange={(checked) => setData('terms_accepted', checked === true)}
                                    className="mt-0.5"
                                />
                                <span className="text-muted-foreground">
                                    I agree to Mitlance&apos;s{' '}
                                    <Link href="/p/terms" className="text-foreground font-medium underline" target="_blank">
                                        Terms of Service
                                    </Link>{' '}
                                    and{' '}
                                    <Link href="/p/privacy" className="text-foreground font-medium underline" target="_blank">
                                        Privacy Policy
                                    </Link>
                                    .
                                </span>
                            </label>
                            <InputError message={errors.terms_accepted} />
                        </div>

                        <div className="flex items-center gap-2.5 pt-1">
                            <Button type="button" variant="outline" onClick={() => setStep(1)} disabled={processing}>
                                <ArrowLeft className="mr-1 size-4" />
                                Back
                            </Button>
                            <Button
                                type="submit"
                                className="bg-brand-600 hover:bg-brand-700 shadow-glow flex-1 text-white"
                                tabIndex={3}
                                disabled={
                                    processing ||
                                    (requireTermsAcceptance && !data.terms_accepted) ||
                                    data.password !== data.password_confirmation ||
                                    !passwordMetrics.meetsMinimum
                                }
                            >
                                {processing ? <LoaderCircle className="h-4 w-4 animate-spin" /> : <ShieldCheck className="mr-1.5 size-4" />}
                                Create {data.intent === 'seller' ? 'Seller' : 'Buyer'} Account
                            </Button>
                        </div>
                    </div>
                )}

                <div className="text-muted-foreground text-center text-sm">
                    Already have an account?{' '}
                    <TextLink href={route('login')} tabIndex={7}>
                        Sign in
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}
