import InputError from '@/components/input-error';
import { KycBadge, KycSubmissionDialog, PhoneVerificationDialog, TaxProfileDialog } from '@/components/seller/verification-modals';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Textarea } from '@/components/ui/textarea';
import { useAuth } from '@/hooks/use-auth';
import AppLayout from '@/layouts/app-layout';
import { ease, spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { VerificationChecklist } from '@/types/gig';
import { Head, Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    ArrowRight,
    Award,
    BadgeDollarSign,
    Check,
    CheckCircle2,
    FileText,
    LoaderCircle,
    Mail,
    Phone,
    Plus,
    ShieldCheck,
    Trash2,
    User as UserIcon,
    X,
} from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useState } from 'react';

interface SkillOption {
    id: number;
    name: string;
    category_id: number | null;
}

interface OnboardingProfile {
    display_name: string;
    tagline: string;
    bio: string;
    country_code: string;
    timezone: string;
    languages: { language: string; level: string }[];
    education: { school: string; degree: string; title: string; year: string }[];
    certifications: { name: string; issuer: string; year: string }[];
    portfolio_urls: string[];
    onboarding_step: number;
    onboarding_completed_at: string | null;
    skills: { skill_id: number; name: string; experience_level: string }[];
}

interface PayoutItem {
    id: number;
    type: 'stripe_connect' | 'paypal' | 'bank_transfer';
    label: string;
    currency: string;
    masked_account: string;
    is_default: boolean;
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Seller Studio', href: '/dashboard' },
    { title: 'Onboarding & Verifications', href: '/seller/onboarding' },
];

const steps = [
    { id: 1, title: 'Personal Profile', icon: UserIcon },
    { id: 2, title: 'Skills & Portfolio', icon: Award },
    { id: 3, title: 'Verifications', icon: ShieldCheck },
    { id: 4, title: 'Payout Method', icon: BadgeDollarSign },
];

export default function SellerOnboarding({
    profile,
    skillsCatalog,
    verifications,
    payoutMethods,
    devOtp,
}: {
    profile: OnboardingProfile;
    skillsCatalog: SkillOption[];
    verifications: VerificationChecklist;
    payoutMethods: PayoutItem[];
    devOtp?: string | null;
}) {
    const { user } = useAuth();
    const [activeStep, setActiveStep] = useState(Math.min(4, Math.max(1, profile.onboarding_step)));
    const [phoneModal, setPhoneModal] = useState(false);
    const [kycModal, setKycModal] = useState(false);
    const [taxModal, setTaxModal] = useState(false);

    // Step 1 form
    const profileForm = useForm({
        display_name: profile.display_name,
        tagline: profile.tagline,
        bio: profile.bio,
        country_code: profile.country_code,
        timezone: profile.timezone,
        languages: profile.languages.length ? profile.languages : [{ language: 'English', level: 'Fluent' }],
    });

    // Step 2 form
    const skillsForm = useForm({
        skills: profile.skills.map((s) => ({ skill_id: s.skill_id, experience_level: s.experience_level })),
        education: profile.education,
        certifications: profile.certifications,
        portfolio_urls: profile.portfolio_urls,
    });
    const [newPortfolioUrl, setNewPortfolioUrl] = useState('');

    // Step 4 form
    const payoutForm = useForm({
        type: 'stripe_connect' as 'stripe_connect' | 'paypal' | 'bank_transfer',
        label: '',
        account_identifier: '',
        complete_onboarding: true,
    });

    const saveStep1 = (e: React.FormEvent) => {
        e.preventDefault();
        profileForm.post(route('seller.onboarding.profile'), {
            preserveScroll: true,
            onSuccess: () => setActiveStep(2),
        });
    };

    const saveStep2 = (e: React.FormEvent) => {
        e.preventDefault();
        skillsForm.post(route('seller.onboarding.skills'), {
            preserveScroll: true,
            onSuccess: () => setActiveStep(3),
        });
    };

    const saveStep4 = (e: React.FormEvent) => {
        e.preventDefault();
        payoutForm.post(route('seller.onboarding.payout'));
    };

    const toggleSkill = (skill: SkillOption) => {
        const exists = skillsForm.data.skills.some((s) => s.skill_id === skill.id);
        if (exists) {
            skillsForm.setData(
                'skills',
                skillsForm.data.skills.filter((s) => s.skill_id !== skill.id),
            );
        } else if (skillsForm.data.skills.length < 15) {
            skillsForm.setData('skills', [...skillsForm.data.skills, { skill_id: skill.id, experience_level: 'expert' }]);
        }
    };

    const bioLength = profileForm.data.bio.trim().length;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Seller Onboarding" />

            <div className="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 p-6">
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <h1 className="font-display text-2xl font-bold tracking-tight">Seller Onboarding</h1>
                        <p className="text-muted-foreground text-sm">Build trust with international buyers and unlock gig publishing.</p>
                    </div>
                    {profile.onboarding_completed_at && (
                        <Button variant="outline" asChild>
                            <Link href={route('seller.gigs.create')}>Go to Gig Wizard</Link>
                        </Button>
                    )}
                </div>

                {/* Stepper */}
                <div className="border-border/70 bg-card grid grid-cols-2 gap-2 rounded-2xl border p-2 sm:grid-cols-4">
                    {steps.map((s) => {
                        const active = activeStep === s.id;
                        const done = profile.onboarding_step > s.id || profile.onboarding_completed_at !== null;
                        const Icon = s.icon;
                        return (
                            <button
                                key={s.id}
                                type="button"
                                onClick={() => setActiveStep(s.id)}
                                className={cn(
                                    'relative flex items-center gap-2.5 rounded-xl px-3 py-2.5 text-left text-xs font-semibold transition-colors',
                                    active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground',
                                )}
                            >
                                {active && (
                                    <motion.span
                                        layoutId="onboarding-step-pill"
                                        transition={spring.snappy}
                                        className="bg-brand-500/12 ring-brand-500/30 absolute inset-0 rounded-xl ring-1"
                                    />
                                )}
                                <span
                                    className={cn(
                                        'relative flex size-6 shrink-0 items-center justify-center rounded-full text-[11px]',
                                        active
                                            ? 'bg-brand-600 text-white'
                                            : done
                                              ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                              : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {done && !active ? <Check className="size-3.5" /> : <Icon className="size-3.5" />}
                                </span>
                                <span className="relative truncate">{s.title}</span>
                            </button>
                        );
                    })}
                </div>

                <AnimatePresence mode="wait">
                    {activeStep === 1 && (
                        <motion.form
                            key="step1"
                            initial={{ opacity: 0, x: 14 }}
                            animate={{ opacity: 1, x: 0 }}
                            exit={{ opacity: 0, x: -14 }}
                            transition={{ duration: 0.25, ease: ease.out }}
                            onSubmit={saveStep1}
                        >
                            <Card>
                                <CardHeader>
                                    <CardTitle>Personal &amp; Public Profile</CardTitle>
                                    <CardDescription>Displayed on your public seller card and every Gig detail page.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="display_name">Display Name</Label>
                                            <Input
                                                id="display_name"
                                                value={profileForm.data.display_name}
                                                onChange={(e) => profileForm.setData('display_name', e.target.value)}
                                            />
                                            <InputError message={profileForm.errors.display_name} />
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label htmlFor="tagline">Professional Tagline (10–80 chars)</Label>
                                            <Input
                                                id="tagline"
                                                maxLength={80}
                                                value={profileForm.data.tagline}
                                                onChange={(e) => profileForm.setData('tagline', e.target.value)}
                                                placeholder="Full-Stack Laravel & React Architect"
                                            />
                                            <InputError message={profileForm.errors.tagline} />
                                        </div>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <div className="flex items-center justify-between">
                                            <Label htmlFor="bio">Bio (150–600 characters)</Label>
                                            <span
                                                className={cn(
                                                    'font-mono text-xs',
                                                    bioLength >= 150 && bioLength <= 600
                                                        ? 'text-emerald-600 dark:text-emerald-400'
                                                        : 'text-muted-foreground',
                                                )}
                                            >
                                                {bioLength} / 600
                                            </span>
                                        </div>
                                        <Textarea
                                            id="bio"
                                            rows={4}
                                            maxLength={600}
                                            value={profileForm.data.bio}
                                            onChange={(e) => profileForm.setData('bio', e.target.value)}
                                            placeholder="Share your background, key outcomes you've delivered, and how you work with clients..."
                                        />
                                        <InputError message={profileForm.errors.bio} />
                                    </div>

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label htmlFor="country_code">Country (ISO-2)</Label>
                                            <Input
                                                id="country_code"
                                                maxLength={2}
                                                value={profileForm.data.country_code}
                                                onChange={(e) => profileForm.setData('country_code', e.target.value.toUpperCase())}
                                            />
                                            <InputError message={profileForm.errors.country_code} />
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label htmlFor="timezone">Timezone</Label>
                                            <Input
                                                id="timezone"
                                                value={profileForm.data.timezone}
                                                onChange={(e) => profileForm.setData('timezone', e.target.value)}
                                                placeholder="UTC"
                                            />
                                            <InputError message={profileForm.errors.timezone} />
                                        </div>
                                    </div>

                                    {/* Languages */}
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <Label>Languages</Label>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                onClick={() =>
                                                    profileForm.setData('languages', [
                                                        ...profileForm.data.languages,
                                                        { language: '', level: 'Conversational' },
                                                    ])
                                                }
                                            >
                                                <Plus className="size-3.5" /> Add Language
                                            </Button>
                                        </div>
                                        {profileForm.data.languages.map((lang, idx) => (
                                            <div key={idx} className="grid grid-cols-12 gap-2">
                                                <Input
                                                    className="col-span-6"
                                                    placeholder="e.g. English"
                                                    value={lang.language}
                                                    onChange={(e) => {
                                                        const copy = [...profileForm.data.languages];
                                                        copy[idx] = { ...copy[idx], language: e.target.value };
                                                        profileForm.setData('languages', copy);
                                                    }}
                                                />
                                                <div className="col-span-5">
                                                    <Select
                                                        value={lang.level}
                                                        onValueChange={(v) => {
                                                            const copy = [...profileForm.data.languages];
                                                            copy[idx] = { ...copy[idx], level: v };
                                                            profileForm.setData('languages', copy);
                                                        }}
                                                    >
                                                        <SelectTrigger>
                                                            <SelectValue />
                                                        </SelectTrigger>
                                                        <SelectContent>
                                                            <SelectItem value="Basic">Basic</SelectItem>
                                                            <SelectItem value="Conversational">Conversational</SelectItem>
                                                            <SelectItem value="Fluent">Fluent</SelectItem>
                                                            <SelectItem value="Native">Native</SelectItem>
                                                        </SelectContent>
                                                    </Select>
                                                </div>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    disabled={profileForm.data.languages.length <= 1}
                                                    onClick={() =>
                                                        profileForm.setData(
                                                            'languages',
                                                            profileForm.data.languages.filter((_, i) => i !== idx),
                                                        )
                                                    }
                                                >
                                                    <Trash2 className="size-4" />
                                                </Button>
                                            </div>
                                        ))}
                                        <InputError message={profileForm.errors.languages} />
                                    </div>

                                    <div className="flex justify-end pt-2">
                                        <Button
                                            type="submit"
                                            disabled={profileForm.processing}
                                            className="bg-brand-600 hover:bg-brand-700 text-white"
                                        >
                                            {profileForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                            Save &amp; Continue
                                            <ArrowRight className="size-4" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </motion.form>
                    )}

                    {activeStep === 2 && (
                        <motion.form
                            key="step2"
                            initial={{ opacity: 0, x: 14 }}
                            animate={{ opacity: 1, x: 0 }}
                            exit={{ opacity: 0, x: -14 }}
                            transition={{ duration: 0.25, ease: ease.out }}
                            onSubmit={saveStep2}
                        >
                            <Card>
                                <CardHeader>
                                    <CardTitle>Skills &amp; Portfolio</CardTitle>
                                    <CardDescription>Select up to 15 core skills (minimum 1) and share portfolio links.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-5">
                                    <div className="space-y-2">
                                        <div className="flex items-center justify-between">
                                            <Label>Core Skills ({skillsForm.data.skills.length} / 15)</Label>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {skillsCatalog.map((skill) => {
                                                const active = skillsForm.data.skills.some((s) => s.skill_id === skill.id);
                                                return (
                                                    <button
                                                        key={skill.id}
                                                        type="button"
                                                        onClick={() => toggleSkill(skill)}
                                                        className={cn(
                                                            'rounded-full border px-3 py-1.5 text-xs font-medium transition',
                                                            active
                                                                ? 'border-brand-500 bg-brand-600 text-white'
                                                                : 'border-border bg-background hover:border-brand-500/40 text-muted-foreground hover:text-foreground',
                                                        )}
                                                    >
                                                        {active ? '✓ ' : '+ '}
                                                        {skill.name}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                        <InputError message={skillsForm.errors.skills} />
                                    </div>

                                    <div className="space-y-2">
                                        <Label>Portfolio / Website URLs (optional)</Label>
                                        <div className="flex gap-2">
                                            <Input
                                                value={newPortfolioUrl}
                                                onChange={(e) => setNewPortfolioUrl(e.target.value)}
                                                placeholder="https://dribbble.com/username or https://github.com/username"
                                            />
                                            <Button
                                                type="button"
                                                variant="outline"
                                                onClick={() => {
                                                    if (!newPortfolioUrl.trim() || skillsForm.data.portfolio_urls.length >= 5) return;
                                                    skillsForm.setData('portfolio_urls', [...skillsForm.data.portfolio_urls, newPortfolioUrl.trim()]);
                                                    setNewPortfolioUrl('');
                                                }}
                                            >
                                                Add
                                            </Button>
                                        </div>
                                        <div className="flex flex-wrap gap-2">
                                            {skillsForm.data.portfolio_urls.map((url, idx) => (
                                                <Badge key={idx} variant="secondary" className="gap-1.5 py-1">
                                                    {url}
                                                    <button
                                                        type="button"
                                                        onClick={() =>
                                                            skillsForm.setData(
                                                                'portfolio_urls',
                                                                skillsForm.data.portfolio_urls.filter((_, i) => i !== idx),
                                                            )
                                                        }
                                                    >
                                                        <X className="size-3" />
                                                    </button>
                                                </Badge>
                                            ))}
                                        </div>
                                        <InputError message={skillsForm.errors.portfolio_urls} />
                                    </div>

                                    <div className="flex justify-between pt-2">
                                        <Button type="button" variant="outline" onClick={() => setActiveStep(1)}>
                                            <ArrowLeft className="size-4" /> Back
                                        </Button>
                                        <Button type="submit" disabled={skillsForm.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            {skillsForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                            Save &amp; Continue
                                            <ArrowRight className="size-4" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </motion.form>
                    )}

                    {activeStep === 3 && (
                        <motion.div
                            key="step3"
                            initial={{ opacity: 0, x: 14 }}
                            animate={{ opacity: 1, x: 0 }}
                            exit={{ opacity: 0, x: -14 }}
                            transition={{ duration: 0.25, ease: ease.out }}
                        >
                            <Card>
                                <CardHeader>
                                    <CardTitle>Identity, Phone &amp; Tax Verifications</CardTitle>
                                    <CardDescription>Required by international compliance before your gigs go live.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-3">
                                    <div className="border-border/70 flex items-center justify-between rounded-xl border p-4">
                                        <div className="flex items-center gap-3">
                                            <Mail className="text-brand-500 size-5" />
                                            <div>
                                                <p className="text-sm font-semibold">Email Verification</p>
                                                <p className="text-muted-foreground text-xs">{user.email}</p>
                                            </div>
                                        </div>
                                        <Badge className="bg-emerald-600 text-white">Verified</Badge>
                                    </div>

                                    <div className="border-border/70 flex items-center justify-between rounded-xl border p-4">
                                        <div className="flex items-center gap-3">
                                            <Phone className="text-brand-500 size-5" />
                                            <div>
                                                <p className="text-sm font-semibold">Phone SMS OTP</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {verifications.phone_verified ? verifications.phone_number : 'Verify via 6-digit SMS code'}
                                                </p>
                                            </div>
                                        </div>
                                        {verifications.phone_verified ? (
                                            <Badge className="bg-emerald-600 text-white">Verified</Badge>
                                        ) : (
                                            <Button size="sm" variant="outline" onClick={() => setPhoneModal(true)}>
                                                Verify Phone
                                            </Button>
                                        )}
                                    </div>

                                    <div className="border-border/70 flex items-center justify-between rounded-xl border p-4">
                                        <div className="flex items-center gap-3">
                                            <ShieldCheck className="text-brand-500 size-5" />
                                            <div>
                                                <p className="text-sm font-semibold">Government ID (KYC)</p>
                                                <p className="text-muted-foreground text-xs">
                                                    {verifications.kyc_rejection_reason ?? 'Passport, National ID, or Driver License'}
                                                </p>
                                            </div>
                                        </div>
                                        <div className="flex items-center gap-2">
                                            <KycBadge status={verifications.kyc_status} />
                                            {(verifications.kyc_status === 'none' || verifications.kyc_status === 'rejected') && (
                                                <Button size="sm" variant="outline" onClick={() => setKycModal(true)}>
                                                    Submit ID
                                                </Button>
                                            )}
                                        </div>
                                    </div>

                                    <div className="border-border/70 flex items-center justify-between rounded-xl border p-4">
                                        <div className="flex items-center gap-3">
                                            <FileText className="text-brand-500 size-5" />
                                            <div>
                                                <p className="text-sm font-semibold">Tax Declaration (W-8BEN / W-9)</p>
                                                <p className="text-muted-foreground text-xs">Encrypted compliance record</p>
                                            </div>
                                        </div>
                                        {verifications.tax_completed ? (
                                            <Badge className="bg-emerald-600 text-white">Completed</Badge>
                                        ) : (
                                            <Button size="sm" variant="outline" onClick={() => setTaxModal(true)}>
                                                Complete Form
                                            </Button>
                                        )}
                                    </div>

                                    <div className="flex justify-between pt-3">
                                        <Button type="button" variant="outline" onClick={() => setActiveStep(2)}>
                                            <ArrowLeft className="size-4" /> Back
                                        </Button>
                                        <Button type="button" onClick={() => setActiveStep(4)} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            Continue to Payout
                                            <ArrowRight className="size-4" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </motion.div>
                    )}

                    {activeStep === 4 && (
                        <motion.form
                            key="step4"
                            initial={{ opacity: 0, x: 14 }}
                            animate={{ opacity: 1, x: 0 }}
                            exit={{ opacity: 0, x: -14 }}
                            transition={{ duration: 0.25, ease: ease.out }}
                            onSubmit={saveStep4}
                        >
                            <Card>
                                <CardHeader>
                                    <CardTitle>Payout Method</CardTitle>
                                    <CardDescription>Choose where Mitlance sends your cleared earnings.</CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-4">
                                    {payoutMethods.length > 0 && (
                                        <div className="space-y-2">
                                            <Label>Saved Payout Accounts</Label>
                                            {payoutMethods.map((pm) => (
                                                <div
                                                    key={pm.id}
                                                    className="border-border/70 bg-muted/25 flex items-center justify-between rounded-xl border px-4 py-3 text-sm"
                                                >
                                                    <div>
                                                        <p className="font-semibold">{pm.label}</p>
                                                        <p className="text-muted-foreground text-xs">
                                                            {pm.type} · {pm.masked_account} ({pm.currency})
                                                        </p>
                                                    </div>
                                                    {pm.is_default && (
                                                        <Badge className="bg-emerald-600 text-white">
                                                            <CheckCircle2 className="mr-1 size-3" /> Default
                                                        </Badge>
                                                    )}
                                                </div>
                                            ))}
                                        </div>
                                    )}

                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-1.5">
                                            <Label>Method</Label>
                                            <Select
                                                value={payoutForm.data.type}
                                                onValueChange={(v) => payoutForm.setData('type', v as 'stripe_connect' | 'paypal' | 'bank_transfer')}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    <SelectItem value="stripe_connect">Stripe Connect</SelectItem>
                                                    <SelectItem value="paypal">PayPal</SelectItem>
                                                    <SelectItem value="bank_transfer">Bank Transfer (SWIFT / Local)</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>

                                        <div className="grid gap-1.5">
                                            <Label htmlFor="payout_label">Account Nickname</Label>
                                            <Input
                                                id="payout_label"
                                                value={payoutForm.data.label}
                                                onChange={(e) => payoutForm.setData('label', e.target.value)}
                                                placeholder="Primary Business Bank"
                                            />
                                            <InputError message={payoutForm.errors.label} />
                                        </div>
                                    </div>

                                    <div className="grid gap-1.5">
                                        <Label htmlFor="payout_id">Account Email / IBAN / Stripe ID</Label>
                                        <Input
                                            id="payout_id"
                                            value={payoutForm.data.account_identifier}
                                            onChange={(e) => payoutForm.setData('account_identifier', e.target.value)}
                                            placeholder="acct_... or payouts@studio.com"
                                        />
                                        <InputError message={payoutForm.errors.account_identifier} />
                                    </div>

                                    <div className="flex justify-between pt-2">
                                        <Button type="button" variant="outline" onClick={() => setActiveStep(3)}>
                                            <ArrowLeft className="size-4" /> Back
                                        </Button>
                                        <Button
                                            type="submit"
                                            disabled={payoutForm.processing}
                                            className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white"
                                        >
                                            {payoutForm.processing && <LoaderCircle className="size-4 animate-spin" />}
                                            Finish Onboarding &amp; Create Gig
                                            <ArrowRight className="size-4" />
                                        </Button>
                                    </div>
                                </CardContent>
                            </Card>
                        </motion.form>
                    )}
                </AnimatePresence>
            </div>

            <PhoneVerificationDialog open={phoneModal} onOpenChange={setPhoneModal} devOtp={devOtp} />
            <KycSubmissionDialog open={kycModal} onOpenChange={setKycModal} defaultCountry={profile.country_code} />
            <TaxProfileDialog open={taxModal} onOpenChange={setTaxModal} defaultName={profile.display_name} defaultCountry={profile.country_code} />
        </AppLayout>
    );
}
