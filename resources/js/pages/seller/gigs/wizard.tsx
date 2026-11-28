import { Step1Overview } from '@/components/gigs/wizard/step-1-overview';
import { Step2Pricing } from '@/components/gigs/wizard/step-2-pricing';
import { Step3Description } from '@/components/gigs/wizard/step-3-description';
import { Step4Requirements } from '@/components/gigs/wizard/step-4-requirements';
import { Step5Gallery } from '@/components/gigs/wizard/step-5-gallery';
import { Step6Publish } from '@/components/gigs/wizard/step-6-publish';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import AppLayout from '@/layouts/app-layout';
import { ease, spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import type { GigWizardData, TaxonomyCategory, VerificationChecklist } from '@/types/gig';
import { Head, Link, router } from '@inertiajs/react';
import { AlertCircle, Bot, Check, Eye, Sparkles } from 'lucide-react';
import { AnimatePresence, motion } from 'motion/react';
import { useMemo } from 'react';

const steps = [
    { id: 1, title: 'Overview' },
    { id: 2, title: 'Scope & Pricing' },
    { id: 3, title: 'Description & FAQ' },
    { id: 4, title: 'Requirements' },
    { id: 5, title: 'Gallery' },
    { id: 6, title: 'Publish' },
];

export default function GigWizard({
    activeStep,
    gig,
    taxonomy,
    popularTags,
    verifications,
    devOtp,
    aiAgent,
}: {
    activeStep: number;
    gig: GigWizardData | null;
    taxonomy: TaxonomyCategory[];
    popularTags: string[];
    verifications: VerificationChecklist;
    devOtp?: string | null;
    aiAgent?: {
        enabled: boolean;
        is_ready: boolean;
        remaining_today: number;
        daily_limit: number;
        history_count: number;
        primary_model: string;
    };
}) {
    const breadcrumbs: BreadcrumbItem[] = [
        { title: 'My Gigs', href: '/seller/gigs' },
        { title: gig ? 'Edit Gig' : 'Create a Gig', href: gig ? `/seller/gigs/${gig.id}/edit` : '/seller/gigs/create' },
    ];

    const featureTemplates = useMemo(() => {
        if (!gig?.category_id || !gig?.subcategory_id) return [];
        const cat = taxonomy.find((c) => c.id === gig.category_id);
        const sub = cat?.subcategories.find((s) => s.id === gig.subcategory_id);
        return sub?.package_features ?? [];
    }, [taxonomy, gig?.category_id, gig?.subcategory_id]);

    const goToStep = (step: number) => {
        if (!gig) return;
        const highestUnlocked = Math.min(6, Math.max(1, ...gig.completed_steps, 0) + 1);
        if (step > highestUnlocked && !gig.completed_steps.includes(step - 1)) return;
        router.visit(route('seller.gigs.edit', { gig: gig.id, step }), { preserveScroll: true });
    };

    const highestUnlocked = gig ? Math.min(6, Math.max(0, ...gig.completed_steps) + 1) : 1;

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title={gig ? `Edit Gig · Step ${activeStep}` : 'Create a Gig'} />

            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-3.5 sm:gap-6 sm:p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display text-2xl font-bold tracking-tight">{gig ? 'Gig Creation Wizard' : 'Create a New Gig'}</h1>
                            {gig && <Badge variant="secondary">{gig.status_label}</Badge>}
                        </div>
                        <p className="text-muted-foreground text-sm">
                            {gig ? gig.title : 'Complete all 6 steps to launch your service to international buyers.'}
                        </p>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        {aiAgent?.enabled && (
                            <Button variant="outline" size="sm" asChild className="border-indigo-500/40 text-indigo-600 hover:bg-indigo-500/10 dark:text-indigo-300">
                                <Link href={route('seller.ai-gigs.index')}>
                                    <Bot className="size-4" />
                                    AI Gig Architect
                                    {aiAgent.history_count > 0 && (
                                        <Badge variant="secondary" className="ml-1 px-1.5 py-0 text-[10px]">
                                            {aiAgent.history_count}
                                        </Badge>
                                    )}
                                </Link>
                            </Button>
                        )}
                        {gig && (
                            <Button variant="outline" size="sm" asChild>
                                <Link href={route('seller.gigs.preview', gig.id)}>
                                    <Eye className="size-4" /> Preview
                                </Link>
                            </Button>
                        )}
                    </div>
                </div>

                {/* Mitlance AI Gig Architect Fast-Track Banner on New Gig Creation */}
                {!gig && aiAgent?.enabled && (
                    <div className="flex flex-col justify-between gap-4 rounded-2xl border border-indigo-500/30 bg-gradient-to-r from-indigo-500/10 via-brand-500/8 to-emerald-500/8 p-4 sm:flex-row sm:items-center">
                        <div className="flex items-start gap-3">
                            <div className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white shadow-sm">
                                <Sparkles className="size-5" />
                            </div>
                            <div className="space-y-0.5">
                                <div className="flex flex-wrap items-center gap-2">
                                    <p className="font-display text-sm font-bold">
                                        Build faster with Mitlance AI Gig Architect
                                    </p>
                                    <Badge variant="secondary" className="text-[10px]">
                                        {aiAgent.remaining_today}/{aiAgent.daily_limit} runs left today
                                    </Badge>
                                </div>
                                <p className="text-muted-foreground text-xs leading-relaxed">
                                    Answer 5 quick preference questions to generate a complete 3-tier Gig Blueprint + 1280×769 cover image, live
                                    7-pillar Mitlance Score, side-by-side version comparison, and 1-click edit into this wizard — never auto-published.
                                </p>
                            </div>
                        </div>
                        <Button asChild size="sm" className="shrink-0 bg-indigo-600 text-white hover:bg-indigo-700">
                            <Link href={route('seller.ai-gigs.index')}>
                                <Bot className="size-4" />
                                Launch AI Gig Agent
                            </Link>
                        </Button>
                    </div>
                )}

                {gig?.rejection_reason && (
                    <div className="border-destructive/40 bg-destructive/10 text-destructive flex items-start gap-2.5 rounded-xl border p-4 text-sm">
                        <AlertCircle className="mt-0.5 size-4 shrink-0" />
                        <div>
                            <p className="font-semibold">Moderation Feedback</p>
                            <p className="text-xs opacity-90">{gig.rejection_reason}</p>
                        </div>
                    </div>
                )}

                {/* 6-Step Progress Bar */}
                <div className="border-border/70 bg-card grid grid-cols-2 gap-1.5 rounded-2xl border p-1.5 sm:grid-cols-3 sm:p-2 md:grid-cols-6">
                    {steps.map((s) => {
                        const active = activeStep === s.id;
                        const completed = gig?.completed_steps.includes(s.id) ?? false;
                        const reachable = s.id === 1 || (gig !== null && s.id <= highestUnlocked);

                        return (
                            <button
                                key={s.id}
                                type="button"
                                disabled={!reachable}
                                onClick={() => goToStep(s.id)}
                                className={cn(
                                    'relative flex items-center gap-2 rounded-xl px-3 py-2 text-left text-xs font-semibold transition-colors',
                                    active
                                        ? 'text-foreground'
                                        : reachable
                                          ? 'text-muted-foreground hover:text-foreground'
                                          : 'cursor-not-allowed opacity-45',
                                )}
                            >
                                {active && (
                                    <motion.span
                                        layoutId="gig-wizard-step-pill"
                                        transition={spring.snappy}
                                        className="bg-brand-500/12 ring-brand-500/30 absolute inset-0 rounded-xl ring-1"
                                    />
                                )}
                                <span
                                    className={cn(
                                        'relative flex size-5 shrink-0 items-center justify-center rounded-full text-[11px] font-bold',
                                        active
                                            ? 'bg-brand-600 text-white'
                                            : completed
                                              ? 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400'
                                              : 'bg-muted text-muted-foreground',
                                    )}
                                >
                                    {completed && !active ? <Check className="size-3" /> : s.id}
                                </span>
                                <span className="relative truncate">{s.title}</span>
                            </button>
                        );
                    })}
                </div>

                {/* Active Step Content */}
                <AnimatePresence mode="wait">
                    <motion.div
                        key={activeStep}
                        initial={{ opacity: 0, x: 12 }}
                        animate={{ opacity: 1, x: 0 }}
                        exit={{ opacity: 0, x: -12 }}
                        transition={{ duration: 0.22, ease: ease.out }}
                    >
                        {activeStep === 1 && <Step1Overview gig={gig} taxonomy={taxonomy} popularTags={popularTags} />}
                        {activeStep === 2 && gig && <Step2Pricing gig={gig} featureTemplates={featureTemplates} onBack={() => goToStep(1)} />}
                        {activeStep === 3 && gig && <Step3Description gig={gig} onBack={() => goToStep(2)} />}
                        {activeStep === 4 && gig && <Step4Requirements gig={gig} onBack={() => goToStep(3)} />}
                        {activeStep === 5 && gig && <Step5Gallery gig={gig} onBack={() => goToStep(4)} />}
                        {activeStep === 6 && gig && (
                            <Step6Publish gig={gig} verifications={verifications} devOtp={devOtp} onBack={() => goToStep(5)} />
                        )}
                    </motion.div>
                </AnimatePresence>
            </div>
        </AppLayout>
    );
}
