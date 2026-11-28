import VoiceThumbnailStudio, { type VoiceThumbnailPayload } from '@/components/gigs/voice-thumbnail-studio';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/react';
import axios from 'axios';
import {
    AlertTriangle,
    ArrowLeftRight,
    ArrowRight,
    Award,
    Bot,
    CheckCircle2,
    Clock,
    Edit3,
    FileCheck2,
    GitBranch,
    History,
    Image as ImageIcon,
    Layers,
    Mic,
    Plus,
    RefreshCw,
    Save,
    ShieldCheck,
    Sparkles,
    Trash2,
    TrendingUp,
    Wand2,
} from 'lucide-react';
import { useEffect, useMemo, useState } from 'react';

interface TaxonomySub {
    id: number;
    name: string;
}

interface TaxonomyCat {
    id: number;
    name: string;
    subcategories: TaxonomySub[];
}

interface MarketSnapshot {
    category_name: string;
    subcategory_name: string | null;
    active_gigs_count: number;
    median_basic_price_cents: number;
    q1_price_cents: number;
    q3_price_cents: number;
    iqr_price_cents: number;
    avg_delivery_days: number;
    avg_ranking_score: number;
    recent_orders_90d: number;
    competition_level: string;
    top_keywords: string[];
}

interface BlueprintPackage {
    name: string;
    description: string;
    delivery_days: number;
    revisions: number | null;
    price_dollars: number;
}

interface BlueprintExtra {
    type: string;
    title: string;
    description: string;
    price_dollars: number;
    extra_days: number;
}

interface BlueprintFaq {
    question: string;
    answer: string;
}

interface BlueprintRequirement {
    question: string;
    type: string;
    options: string[];
    allow_multiple: boolean;
    is_required: boolean;
}

interface GigBlueprint {
    title: string;
    category_id: number;
    subcategory_id: number;
    category_name?: string;
    subcategory_name?: string;
    tags: string[];
    packages: Record<'basic' | 'standard' | 'premium', BlueprintPackage>;
    extras: BlueprintExtra[];
    description_html: string;
    faqs: BlueprintFaq[];
    requirements: BlueprintRequirement[];
    cover_prompt?: string;
    cover_headline?: string;
    cover_subheadline?: string;
    visual_theme?: string;
}

interface PillarBreakdown {
    key: string;
    label: string;
    weight: number;
    score: number;
    weighted_points: number;
    metrics: Record<string, unknown>;
}

interface ScoreBreakdown {
    total: number;
    grade: string;
    readiness_label: string;
    pillars: Record<string, PillarBreakdown>;
    market_benchmark?: MarketSnapshot;
    predicted_ranking_score: number;
    improvements: { pillar: string; impact_points: number; title: string; action: string }[];
}

interface ArtDirectionMeta {
    image_prompt?: string;
    visual_concept?: string;
    focal_subject?: string;
    lighting_mood?: string;
    color_palette?: string;
    composition_style?: string;
    suggested_gig_title?: string | null;
    director_model?: string;
}

interface CoverHistoryVariant {
    path: string;
    url: string;
    width: number;
    height: number;
    model_used: string;
    image_provider: string;
    prompt: string | null;
    voice_transcript: string | null;
    art_direction: ArtDirectionMeta | null;
    created_at: string | null;
    is_active: boolean;
}

interface AiGenerationItem {
    id: number;
    parent_generation_id: number | null;
    source_gig_id: number | null;
    converted_gig_id: number | null;
    converted_gig: { id: number; title: string; status: string; edit_url: string } | null;
    version_number: number;
    status: string;
    mode: string;
    provider: string;
    model_used: string;
    image_model_used: string | null;
    image_provider: string;
    preferences: Record<string, unknown>;
    voice_transcript: string | null;
    voice_locale: string | null;
    blueprint: GigBlueprint;
    cover_image_url: string | null;
    cover_image_width: number | null;
    cover_image_height: number | null;
    cover_prompt: string | null;
    art_direction: ArtDirectionMeta | null;
    cover_history: CoverHistoryVariant[];
    image_error: string | null;
    score_total: number;
    score_grade: string;
    score_breakdown: ScoreBreakdown;
    prompt_tokens: number;
    completion_tokens: number;
    latency_ms: number;
    created_at: string | null;
}

interface ExistingGigSummary {
    id: number;
    title: string;
    status: string;
    status_label: string;
    category_id: number | null;
    subcategory_id: number | null;
    category_name: string | null;
    subcategory_name: string | null;
    min_price_cents: number | null;
    cover_url: string | null;
    score_total: number;
    score_grade: string;
}

interface QuotaSummary {
    used_today: number;
    daily_limit: number;
    remaining_today: number;
    image_used_today: number;
    daily_image_limit: number;
    image_remaining_today: number;
    enabled: boolean;
    is_ready: boolean;
    is_openrouter_configured: boolean;
    is_ai_image_active: boolean;
    primary_model: string;
    image_model: string;
    fallback_image_model: string;
}

interface ComparisonPayload {
    left: {
        ref: string;
        kind: string;
        id: number;
        label: string;
        model_used: string;
        cover_image_url: string | null;
        blueprint: GigBlueprint;
        score_total: number;
        score_grade: string;
        score_breakdown: ScoreBreakdown;
    };
    right: {
        ref: string;
        kind: string;
        id: number;
        label: string;
        model_used: string;
        cover_image_url: string | null;
        blueprint: GigBlueprint;
        score_total: number;
        score_grade: string;
        score_breakdown: ScoreBreakdown;
    };
    comparison: {
        winner: 'A' | 'B' | 'tie';
        score_delta: number;
        ranking_forecast_delta: number;
        pillar_deltas: {
            key: string;
            label: string;
            weight: number;
            score_a: number;
            score_b: number;
            delta: number;
            winner: 'A' | 'B' | 'tie';
        }[];
        verdict_summary: string;
        reasons: string[];
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'My Gigs', href: '/seller/gigs' },
    { title: 'AI Gig Architect Studio', href: '/seller/gigs/ai-studio' },
];

function gradeTone(grade: string): string {
    if (grade.startsWith('A')) return 'bg-emerald-600 text-white';
    if (grade.startsWith('B')) return 'bg-indigo-600 text-white';
    if (grade === 'C') return 'bg-amber-500 text-white';
    return 'bg-rose-600 text-white';
}

export default function SellerAiGigStudio({
    quota: initialQuota,
    taxonomy,
    initialMarket,
    generations: initialGenerations,
    existingGigs,
    selectedGenerationId,
}: {
    quota: QuotaSummary;
    taxonomy: TaxonomyCat[];
    initialMarket: MarketSnapshot;
    generations: AiGenerationItem[];
    existingGigs: ExistingGigSummary[];
    selectedGenerationId: number | null;
}) {
    const [quota, setQuota] = useState<QuotaSummary>(initialQuota);
    const [generations, setGenerations] = useState<AiGenerationItem[]>(initialGenerations);
    const [activeView, setActiveView] = useState<'interview' | 'overview' | 'compare'>(
        initialGenerations.length > 0 && selectedGenerationId ? 'overview' : 'interview',
    );
    const [activeGenId, setActiveGenId] = useState<number | null>(selectedGenerationId ?? initialGenerations[0]?.id ?? null);
    const [bannerMsg, setBannerMsg] = useState<{ type: 'success' | 'error'; text: string } | null>(null);

    // 5-Question Interactive Interview State
    const [qaStep, setQaStep] = useState<number>(1);
    const [parentGenId, setParentGenId] = useState<number | null>(null);
    const [sourceGigId, setSourceGigId] = useState<number | null>(null);
    const [categoryId, setCategoryId] = useState<number>(taxonomy[0]?.id ?? 0);
    const [subcategoryId, setSubcategoryId] = useState<number>(taxonomy[0]?.subcategories[0]?.id ?? 0);
    const [serviceSummary, setServiceSummary] = useState('');
    const [targetAudience, setTargetAudience] = useState('SaaS founders, startups, and international e-commerce brands');
    const [keyDeliverables, setKeyDeliverables] = useState('Production-ready architecture, clean source files, QA checklist, and launch handoff');
    const [pricingStrategy, setPricingStrategy] = useState<'competitive' | 'balanced' | 'premium'>('balanced');
    const [turnaroundSpeed, setTurnaroundSpeed] = useState<'express' | 'standard' | 'thorough'>('standard');
    const [brandTone, setBrandTone] = useState<'executive' | 'friendly' | 'technical'>('executive');
    const [voiceTranscript, setVoiceTranscript] = useState('');
    const [voiceLocale, setVoiceLocale] = useState('bn-BD');
    const [differentiator, setDifferentiator] = useState('Senior execution, transparent milestones, zero guesswork, and clean commercial rights');
    const [refinementInstruction, setRefinementInstruction] = useState('');
    const [market, setMarket] = useState<MarketSnapshot>(initialMarket);
    const [generating, setGenerating] = useState(false);

    // One-Click Inline Edit & Voice Thumbnail State
    const [editingSection, setEditingSection] = useState<string | null>(null);
    const [editDraft, setEditDraft] = useState<GigBlueprint | null>(null);
    const [savingEdit, setSavingEdit] = useState(false);
    const [converting, setConverting] = useState(false);
    const [refining, setRefining] = useState(false);
    const [customRefinePrompt, setCustomRefinePrompt] = useState('');
    const [voiceThumbLoading, setVoiceThumbLoading] = useState(false);
    const [overviewVoiceTranscript, setOverviewVoiceTranscript] = useState('');
    const [overviewVoiceLocale, setOverviewVoiceLocale] = useState('bn-BD');
    const [selectingCoverPath, setSelectingCoverPath] = useState<string | null>(null);

    // Comparison State
    const [compareLeft, setCompareLeft] = useState<string>(
        initialGenerations.length >= 2 ? `gen:${initialGenerations[1].id}` : existingGigs[0] ? `gig:${existingGigs[0].id}` : '',
    );
    const [compareRight, setCompareRight] = useState<string>(initialGenerations[0] ? `gen:${initialGenerations[0].id}` : '');
    const [compareData, setCompareData] = useState<ComparisonPayload | null>(null);
    const [loadingCompare, setLoadingCompare] = useState(false);

    const activeGen = useMemo(() => generations.find((g) => g.id === activeGenId) ?? null, [generations, activeGenId]);
    const activeCatObj = useMemo(() => taxonomy.find((c) => c.id === categoryId) ?? taxonomy[0], [taxonomy, categoryId]);

    // Sync inline edit state whenever active generation switches
    useEffect(() => {
        if (activeGen) {
            setEditDraft(structuredClone(activeGen.blueprint));
            setOverviewVoiceTranscript(activeGen.voice_transcript ?? '');
            setOverviewVoiceLocale(activeGen.voice_locale ?? 'bn-BD');
            setEditingSection(null);
        }
    }, [activeGen]);

    // Fetch live Mitlance category market snapshot when category/subcategory changes
    useEffect(() => {
        if (!categoryId) return;
        let cancelled = false;
        axios
            .get<{ market: MarketSnapshot }>(route('seller.ai-gigs.market-intel'), {
                params: { category_id: categoryId, subcategory_id: subcategoryId || undefined },
            })
            .then((res) => {
                if (!cancelled && res.data.market) {
                    setMarket(res.data.market);
                }
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [categoryId, subcategoryId]);

    const handleCategoryChange = (nextCatId: number) => {
        setCategoryId(nextCatId);
        const found = taxonomy.find((c) => c.id === nextCatId);
        setSubcategoryId(found?.subcategories[0]?.id ?? 0);
    };

    const startNewInterview = () => {
        setParentGenId(null);
        setSourceGigId(null);
        setRefinementInstruction('');
        setQaStep(1);
        setBannerMsg(null);
        setActiveView('interview');
    };

    const startRecreateFrom = (gen: AiGenerationItem) => {
        setParentGenId(gen.id);
        setSourceGigId(gen.source_gig_id);
        if (gen.blueprint.category_id) setCategoryId(gen.blueprint.category_id);
        if (gen.blueprint.subcategory_id) setSubcategoryId(gen.blueprint.subcategory_id);
        setServiceSummary((gen.preferences?.service_summary as string) || gen.blueprint.title.replace(/^I will\s+/i, ''));
        setTargetAudience((gen.preferences?.target_audience as string) || targetAudience);
        setKeyDeliverables((gen.preferences?.key_deliverables as string) || keyDeliverables);
        setVoiceTranscript(gen.voice_transcript ?? '');
        setVoiceLocale(gen.voice_locale ?? 'bn-BD');
        setRefinementInstruction('');
        setQaStep(5);
        setBannerMsg(null);
        setActiveView('interview');
    };

    const startUpgradeExistingGig = (gig: ExistingGigSummary) => {
        setParentGenId(null);
        setSourceGigId(gig.id);
        if (gig.category_id) setCategoryId(gig.category_id);
        if (gig.subcategory_id) setSubcategoryId(gig.subcategory_id);
        setServiceSummary(gig.title.replace(/^I will\s+/i, ''));
        setRefinementInstruction('Upgrade title SEO, sharpen 3-tier value differentiation, and expand FAQs to beat my existing gig score.');
        setQaStep(5);
        setBannerMsg(null);
        setActiveView('interview');
    };

    const submitGenerate = async () => {
        if (generating) return;
        if (serviceSummary.trim().length < 8) {
            setQaStep(1);
            setBannerMsg({ type: 'error', text: 'Please describe your service in at least 8 characters (Question 1).' });
            return;
        }
        setGenerating(true);
        setBannerMsg(null);
        try {
            const resp = await axios.post<{ generation: AiGenerationItem; quota: QuotaSummary }>(route('seller.ai-gigs.generate'), {
                category_id: categoryId || null,
                subcategory_id: subcategoryId || null,
                service_summary: serviceSummary.trim(),
                target_audience: targetAudience.trim(),
                key_deliverables: keyDeliverables.trim(),
                pricing_strategy: pricingStrategy,
                turnaround_speed: turnaroundSpeed,
                brand_tone: brandTone,
                voice_transcript: voiceTranscript.trim() || null,
                voice_locale: voiceLocale,
                differentiator: differentiator.trim(),
                refinement_instruction: refinementInstruction.trim() || null,
                parent_generation_id: parentGenId,
                source_gig_id: sourceGigId,
            });
            const created = resp.data.generation;
            setGenerations((prev) => [created, ...prev]);
            setQuota(resp.data.quota);
            setActiveGenId(created.id);
            setActiveView('overview');
            setParentGenId(null);
            setSourceGigId(null);
            setBannerMsg({
                type: 'success',
                text: `Generated v${created.version_number} blueprint + 1280×769 cover image (Mitlance Score: ${created.score_total.toFixed(1)}/100 · Grade ${created.score_grade}). Review or edit any section before creating a Draft Gig.`,
            });
        } catch (err) {
            const msg = axios.isAxiosError(err)
                ? ((err.response?.data?.message as string) ||
                      (Object.values((err.response?.data?.errors as Record<string, string[]>) ?? {}).flat()[0] as string) ||
                      'Generation failed.')
                : 'Generation failed.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setGenerating(false);
        }
    };

    const saveInlineEdits = async () => {
        if (!activeGen || !editDraft || savingEdit) return;
        setSavingEdit(true);
        setBannerMsg(null);
        try {
            const resp = await axios.put<{ generation: AiGenerationItem }>(route('seller.ai-gigs.update', activeGen.id), {
                title: editDraft.title,
                category_id: editDraft.category_id,
                subcategory_id: editDraft.subcategory_id,
                tags: editDraft.tags,
                description_html: editDraft.description_html,
                packages: editDraft.packages,
                extras: editDraft.extras,
                faqs: editDraft.faqs,
                requirements: editDraft.requirements,
                cover_headline: editDraft.cover_headline,
                cover_subheadline: editDraft.cover_subheadline,
                visual_theme: editDraft.visual_theme,
            });
            const updated = resp.data.generation;
            setGenerations((prev) => prev.map((g) => (g.id === updated.id ? updated : g)));
            setEditingSection(null);
            setBannerMsg({
                type: 'success',
                text: `Saved edits & recalculated mathematical Mitlance Score: ${updated.score_total.toFixed(1)}/100 (Grade ${updated.score_grade}).`,
            });
        } catch (err) {
            const msg = axios.isAxiosError(err) ? (err.response?.data?.message as string) || 'Failed to save edits.' : 'Failed to save edits.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setSavingEdit(false);
        }
    };

    const runQuickRefine = async (focus: string, instruction: string) => {
        if (!activeGen || refining || instruction.trim().length < 5) return;
        setRefining(true);
        setBannerMsg(null);
        try {
            const resp = await axios.post<{ generation: AiGenerationItem; quota: QuotaSummary }>(
                route('seller.ai-gigs.refine', activeGen.id),
                { focus, instruction: instruction.trim() },
            );
            const child = resp.data.generation;
            setGenerations((prev) => [child, ...prev]);
            setQuota(resp.data.quota);
            setCompareLeft(`gen:${activeGen.id}`);
            setCompareRight(`gen:${child.id}`);
            setActiveGenId(child.id);
            setCustomRefinePrompt('');
            setBannerMsg({
                type: 'success',
                text: `Created refined v${child.version_number} (Score ${child.score_total.toFixed(1)} vs previous ${activeGen.score_total.toFixed(1)}). Click "Compare Side-by-Side" to inspect exact pillar deltas!`,
            });
        } catch (err) {
            const msg = axios.isAxiosError(err) ? (err.response?.data?.message as string) || 'Refinement failed.' : 'Refinement failed.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setRefining(false);
        }
    };

    const generateVoiceThumbnail = async (payload: VoiceThumbnailPayload) => {
        if (!activeGen || voiceThumbLoading) return;
        setVoiceThumbLoading(true);
        setBannerMsg(null);
        try {
            const resp = await axios.post<{ generation: AiGenerationItem; quota: QuotaSummary }>(
                route('seller.ai-gigs.voice-thumbnail', activeGen.id),
                {
                    voice_transcript: payload.voice_transcript,
                    voice_locale: payload.voice_locale,
                    preferred_title: payload.preferred_title || null,
                    category_hint: activeGen.blueprint.subcategory_name || activeGen.blueprint.category_name || null,
                    apply_suggested_title: payload.apply_suggested_title,
                },
            );
            const updated = resp.data.generation;
            setGenerations((prev) => prev.map((g) => (g.id === updated.id ? updated : g)));
            setQuota(resp.data.quota);
            setBannerMsg({
                type: 'success',
                text:
                    updated.image_provider === 'openrouter_ai'
                        ? `Generated professional AI thumbnail via ${updated.image_model_used} (${updated.cover_image_width}×${updated.cover_image_height}px)!`
                        : `Rendered fallback studio thumbnail (${updated.image_error ?? 'OpenRouter AI image model not configured'}).`,
            });
        } catch (err) {
            const msg = axios.isAxiosError(err)
                ? ((err.response?.data?.message as string) ||
                      (Object.values((err.response?.data?.errors as Record<string, string[]>) ?? {}).flat()[0] as string) ||
                      'AI thumbnail generation failed.')
                : 'AI thumbnail generation failed.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setVoiceThumbLoading(false);
        }
    };

    const selectCoverFromHistory = async (coverPath: string) => {
        if (!activeGen || selectingCoverPath !== null) return;
        setSelectingCoverPath(coverPath);
        setBannerMsg(null);
        try {
            const resp = await axios.post<{ generation: AiGenerationItem }>(
                route('seller.ai-gigs.cover.select', activeGen.id),
                { cover_path: coverPath },
            );
            const updated = resp.data.generation;
            setGenerations((prev) => prev.map((g) => (g.id === updated.id ? updated : g)));
            setBannerMsg({ type: 'success', text: 'Switched active Gig thumbnail cleanly.' });
        } catch (err) {
            const msg = axios.isAxiosError(err) ? (err.response?.data?.message as string) || 'Unable to switch thumbnail.' : 'Unable to switch thumbnail.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setSelectingCoverPath(null);
        }
    };

    const convertToDraftWizard = async (genId: number) => {
        if (converting) return;
        setConverting(true);
        setBannerMsg(null);
        try {
            const resp = await axios.post<{ gig_id: number; edit_url: string; generation: AiGenerationItem }>(
                route('seller.ai-gigs.convert', genId),
            );
            router.visit(resp.data.edit_url);
        } catch (err) {
            const msg = axios.isAxiosError(err)
                ? ((err.response?.data?.message as string) ||
                      (Object.values((err.response?.data?.errors as Record<string, string[]>) ?? {}).flat()[0] as string) ||
                      'Conversion failed.')
                : 'Conversion failed.';
            setBannerMsg({ type: 'error', text: msg });
            setConverting(false);
        }
    };

    const deleteGeneration = async (genId: number) => {
        try {
            await axios.delete(route('seller.ai-gigs.destroy', genId));
            const remaining = generations.filter((g) => g.id !== genId);
            setGenerations(remaining);
            if (activeGenId === genId) {
                setActiveGenId(remaining[0]?.id ?? null);
                if (remaining.length === 0) setActiveView('interview');
            }
        } catch {
            // Ignored
        }
    };

    const runCompare = async (leftRef: string, rightRef: string) => {
        if (!leftRef || !rightRef || leftRef === rightRef) return;
        setLoadingCompare(true);
        setBannerMsg(null);
        try {
            const resp = await axios.get<ComparisonPayload>(route('seller.ai-gigs.compare'), {
                params: { left: leftRef, right: rightRef },
            });
            setCompareData(resp.data);
        } catch (err) {
            const msg = axios.isAxiosError(err) ? (err.response?.data?.message as string) || 'Comparison failed.' : 'Comparison failed.';
            setBannerMsg({ type: 'error', text: msg });
        } finally {
            setLoadingCompare(false);
        }
    };

    const openCompareView = (presetRight?: string, presetLeft?: string) => {
        const rightChoice = presetRight ?? (activeGen ? `gen:${activeGen.id}` : generations[0] ? `gen:${generations[0].id}` : '');
        const fallbackLeft =
            presetLeft ??
            (activeGen?.parent_generation_id
                ? `gen:${activeGen.parent_generation_id}`
                : activeGen?.source_gig_id
                  ? `gig:${activeGen.source_gig_id}`
                  : generations.find((g) => `gen:${g.id}` !== rightChoice)
                    ? `gen:${generations.find((g) => `gen:${g.id}` !== rightChoice)!.id}`
                    : existingGigs[0]
                      ? `gig:${existingGigs[0].id}`
                      : '');

        setCompareLeft(fallbackLeft);
        setCompareRight(rightChoice);
        setActiveView('compare');
        if (fallbackLeft && rightChoice && fallbackLeft !== rightChoice) {
            void runCompare(fallbackLeft, rightChoice);
        }
    };

    const compareOptions = useMemo(() => {
        const genOpts = generations.map((g) => ({
            value: `gen:${g.id}`,
            label: `AI v${g.version_number} (#${g.id}) · ${g.score_total.toFixed(1)} (${g.score_grade}) — ${g.blueprint.title.slice(0, 44)}`,
        }));
        const gigOpts = existingGigs.map((g) => ({
            value: `gig:${g.id}`,
            label: `Existing Gig #${g.id} (${g.status_label}) · ${g.score_total.toFixed(1)} (${g.score_grade}) — ${g.title.slice(0, 40)}`,
        }));
        return [...genOpts, ...gigOpts];
    }, [generations, existingGigs]);

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="member">
            <Head title="Mitlance AI Gig Architect Studio" />

            <div className="flex flex-1 flex-col gap-5 p-4 sm:p-6">
                {/* Top Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2">
                            <h1 className="font-display flex items-center gap-2 text-2xl font-bold tracking-tight">
                                <Bot className="size-6 text-indigo-500" />
                                Mitlance AI Gig Architect
                            </h1>
                            <Badge className="bg-indigo-600 text-white">
                                {quota.is_openrouter_configured ? `OpenRouter · ${quota.primary_model}` : 'Mitlance Studio AI'}
                            </Badge>
                            <Badge variant="outline">
                                {quota.remaining_today} / {quota.daily_limit} daily runs left
                            </Badge>
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Answer 5 guided questions to build a complete 3-tier Gig + 1280×769 cover image, scored by our 7-pillar Mitlance
                            algorithm. Always reviewable &amp; editable — never auto-published.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" size="sm" asChild>
                            <Link href={route('seller.gigs.create')}>6-Step Manual Wizard</Link>
                        </Button>
                        <Button
                            type="button"
                            variant={activeView === 'compare' ? 'default' : 'outline'}
                            size="sm"
                            disabled={compareOptions.length < 2}
                            onClick={() => openCompareView()}
                        >
                            <ArrowLeftRight className="size-4" />
                            Compare A vs B
                        </Button>
                        <Button type="button" size="sm" onClick={startNewInterview} className="bg-indigo-600 text-white hover:bg-indigo-700">
                            <Plus className="size-4" />
                            New AI Gig
                        </Button>
                    </div>
                </div>

                {bannerMsg && (
                    <div
                        className={`flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-xs ${
                            bannerMsg.type === 'success'
                                ? 'border-emerald-500/35 bg-emerald-500/10 text-emerald-800 dark:text-emerald-200'
                                : 'border-rose-500/35 bg-rose-500/10 text-rose-800 dark:text-rose-200'
                        }`}
                    >
                        <span className="font-medium">{bannerMsg.text}</span>
                        <button type="button" onClick={() => setBannerMsg(null)} className="opacity-70 hover:opacity-100">
                            ✕
                        </button>
                    </div>
                )}

                <div className="grid gap-6 lg:grid-cols-12">
                    {/* LEFT SIDEBAR: Past History & Existing Gigs Audit */}
                    <div className="space-y-4 lg:col-span-4 xl:col-span-3">
                        <Card>
                            <CardHeader className="pb-3">
                                <CardTitle className="flex items-center justify-between text-sm">
                                    <span className="inline-flex items-center gap-1.5">
                                        <History className="size-4 text-indigo-500" />
                                        AI Generation History
                                    </span>
                                    <Badge variant="secondary">{generations.length}</Badge>
                                </CardTitle>
                                <CardDescription className="text-xs">Click any version to inspect, recreate, edit, or compare.</CardDescription>
                            </CardHeader>
                            <CardContent className="max-h-[420px] space-y-2.5 overflow-y-auto pr-2">
                                {generations.length > 0 ? (
                                    generations.map((gen) => {
                                        const isSelected = activeView === 'overview' && activeGenId === gen.id;
                                        return (
                                            <div
                                                key={gen.id}
                                                onClick={() => {
                                                    setActiveGenId(gen.id);
                                                    setActiveView('overview');
                                                }}
                                                className={`cursor-pointer rounded-xl border p-2.5 transition-all ${
                                                    isSelected
                                                        ? 'border-indigo-500 bg-indigo-500/8 ring-1 ring-indigo-500/30'
                                                        : 'hover:bg-muted/50'
                                                }`}
                                            >
                                                <div className="flex items-start gap-2.5">
                                                    {gen.cover_image_url && (
                                                        <img
                                                            src={gen.cover_image_url}
                                                            alt="Cover"
                                                            className="h-11 w-16 shrink-0 rounded-md border object-cover"
                                                        />
                                                    )}
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex items-center justify-between gap-1">
                                                            <span className="text-muted-foreground font-mono text-[10px] font-semibold uppercase">
                                                                v{gen.version_number} · {gen.mode}
                                                            </span>
                                                            <Badge className={`px-1.5 py-0 text-[10px] ${gradeTone(gen.score_grade)}`}>
                                                                {gen.score_total.toFixed(0)} · {gen.score_grade}
                                                            </Badge>
                                                        </div>
                                                        <p className="mt-0.5 line-clamp-2 text-xs leading-snug font-semibold">
                                                            {gen.blueprint.title}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="mt-2 flex items-center justify-between gap-1 border-t pt-1.5">
                                                    <div className="flex gap-1">
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                startRecreateFrom(gen);
                                                            }}
                                                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-medium"
                                                        >
                                                            <GitBranch className="size-3" /> Recreate
                                                        </button>
                                                        <button
                                                            type="button"
                                                            onClick={(e) => {
                                                                e.stopPropagation();
                                                                openCompareView(`gen:${gen.id}`);
                                                            }}
                                                            className="text-muted-foreground hover:text-foreground inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[10px] font-medium"
                                                        >
                                                            <ArrowLeftRight className="size-3" /> Compare
                                                        </button>
                                                    </div>
                                                    <button
                                                        type="button"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            void deleteGeneration(gen.id);
                                                        }}
                                                        className="text-muted-foreground hover:text-rose-500 p-0.5"
                                                        title="Delete draft"
                                                    >
                                                        <Trash2 className="size-3" />
                                                    </button>
                                                </div>
                                            </div>
                                        );
                                    })
                                ) : (
                                    <p className="text-muted-foreground py-6 text-center text-xs">
                                        No AI blueprints yet. Complete the 5 quick questions on the right to generate your first scored Gig!
                                    </p>
                                )}
                            </CardContent>
                        </Card>

                        {/* Upgrade Existing Seller Gigs */}
                        {existingGigs.length > 0 && (
                            <Card>
                                <CardHeader className="pb-3">
                                    <CardTitle className="flex items-center gap-1.5 text-sm">
                                        <TrendingUp className="size-4 text-emerald-500" />
                                        Audit &amp; Upgrade My Gigs
                                    </CardTitle>
                                    <CardDescription className="text-xs">
                                        Score an existing gig &amp; let the AI Architect build a stronger challenger to compare side by side.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="max-h-[260px] space-y-2 overflow-y-auto pr-2">
                                    {existingGigs.map((g) => (
                                        <div key={g.id} className="rounded-lg border p-2.5 text-xs">
                                            <div className="flex items-center justify-between gap-2">
                                                <Badge variant="outline" className="text-[10px]">
                                                    {g.status_label}
                                                </Badge>
                                                <Badge className={`px-1.5 py-0 text-[10px] ${gradeTone(g.score_grade)}`}>
                                                    {g.score_total.toFixed(0)} · {g.score_grade}
                                                </Badge>
                                            </div>
                                            <p className="mt-1 line-clamp-1 font-medium">{g.title}</p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => startUpgradeExistingGig(g)}
                                                className="mt-1.5 h-7 w-full justify-center text-[11px] text-indigo-600 dark:text-indigo-400"
                                            >
                                                <Wand2 className="size-3" /> AI Upgrade &amp; Compare
                                            </Button>
                                        </div>
                                    ))}
                                </CardContent>
                            </Card>
                        )}
                    </div>

                    {/* RIGHT MAIN WORKSPACE */}
                    <div className="space-y-6 lg:col-span-8 xl:col-span-9">
                        {/* VIEW 1: GUIDED 5-QUESTION AI PREFERENCE INTERVIEW */}
                        {activeView === 'interview' && (
                            <Card className="border-indigo-500/30">
                                <CardHeader>
                                    <div className="flex flex-wrap items-center justify-between gap-2">
                                        <div>
                                            <CardTitle className="flex items-center gap-2 text-lg">
                                                <Sparkles className="size-5 text-indigo-500" />
                                                {parentGenId
                                                    ? `Recreating New Version from AI Draft #${parentGenId}`
                                                    : sourceGigId
                                                      ? `Upgrading Existing Gig #${sourceGigId}`
                                                      : 'Guided 5-Question AI Gig Interview'}
                                            </CardTitle>
                                            <CardDescription>
                                                Answer a few quick preferences — the AI Agent benchmarks live Mitlance marketplace prices &amp;
                                                keywords to craft your complete editable Gig blueprint + cover image.
                                            </CardDescription>
                                        </div>
                                        <Badge variant="secondary">Question {qaStep} of 5</Badge>
                                    </div>

                                    {/* Step Selector Pills */}
                                    <div className="mt-3 grid grid-cols-5 gap-1.5">
                                        {[
                                            { n: 1, label: '1. Niche' },
                                            { n: 2, label: '2. Deliverables' },
                                            { n: 3, label: '3. Pricing' },
                                            { n: 4, label: '4. Voice & Thumbnail' },
                                            { n: 5, label: '5. Generate' },
                                        ].map((s) => (
                                            <button
                                                key={s.n}
                                                type="button"
                                                onClick={() => setQaStep(s.n)}
                                                className={`rounded-lg border px-2 py-1.5 text-center text-xs font-semibold transition-colors ${
                                                    qaStep === s.n
                                                        ? 'border-indigo-600 bg-indigo-600 text-white'
                                                        : 'border-border bg-muted/30 text-muted-foreground hover:text-foreground'
                                                }`}
                                            >
                                                {s.label}
                                            </button>
                                        ))}
                                    </div>
                                </CardHeader>

                                <CardContent className="space-y-6">
                                    {/* Live Mitlance Category Market Intel Strip */}
                                    <div className="bg-muted/35 grid gap-3 rounded-xl border p-3.5 text-xs sm:grid-cols-4">
                                        <div>
                                            <p className="text-muted-foreground text-[10px] font-semibold uppercase">Live Mitlance Benchmark</p>
                                            <p className="mt-0.5 font-bold">{market.subcategory_name || market.category_name}</p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px] font-semibold uppercase">Market Median Basic</p>
                                            <p className="font-display mt-0.5 font-extrabold text-emerald-600 dark:text-emerald-400">
                                                ${Math.round(market.median_basic_price_cents / 100)} USD{' '}
                                                <span className="text-muted-foreground font-normal">
                                                    (IQR ${Math.round(market.q1_price_cents / 100)}–${Math.round(market.q3_price_cents / 100)})
                                                </span>
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px] font-semibold uppercase">Avg Delivery SLA</p>
                                            <p className="mt-0.5 font-bold">{market.avg_delivery_days} days</p>
                                        </div>
                                        <div>
                                            <p className="text-muted-foreground text-[10px] font-semibold uppercase">Competition</p>
                                            <p className="mt-0.5 font-bold">
                                                {market.competition_level} ({market.active_gigs_count} active gigs)
                                            </p>
                                        </div>
                                    </div>

                                    {qaStep === 1 && (
                                        <div className="space-y-4">
                                            <div className="grid gap-4 sm:grid-cols-2">
                                                <div className="space-y-1.5">
                                                    <Label htmlFor="ai-cat">Primary Category</Label>
                                                    <select
                                                        id="ai-cat"
                                                        value={categoryId}
                                                        onChange={(e) => handleCategoryChange(Number(e.target.value))}
                                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                                    >
                                                        {taxonomy.map((cat) => (
                                                            <option key={cat.id} value={cat.id}>
                                                                {cat.name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                                <div className="space-y-1.5">
                                                    <Label htmlFor="ai-sub">Subcategory</Label>
                                                    <select
                                                        id="ai-sub"
                                                        value={subcategoryId}
                                                        onChange={(e) => setSubcategoryId(Number(e.target.value))}
                                                        className="border-input bg-background h-10 w-full rounded-md border px-3 text-sm"
                                                    >
                                                        {(activeCatObj?.subcategories ?? []).map((sub) => (
                                                            <option key={sub.id} value={sub.id}>
                                                                {sub.name}
                                                            </option>
                                                        ))}
                                                    </select>
                                                </div>
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="ai-service">What exact service do you want to offer?</Label>
                                                <Textarea
                                                    id="ai-service"
                                                    rows={3}
                                                    value={serviceSummary}
                                                    onChange={(e) => setServiceSummary(e.target.value)}
                                                    placeholder="e.g., build a scalable Laravel + React SaaS web application with Stripe subscriptions and admin dashboard"
                                                />
                                                {market.top_keywords.length > 0 && (
                                                    <div className="flex flex-wrap items-center gap-1.5 pt-1">
                                                        <span className="text-muted-foreground text-[11px]">Top category keywords:</span>
                                                        {market.top_keywords.slice(0, 8).map((kw) => (
                                                            <Badge key={kw} variant="secondary" className="text-[10px]">
                                                                {kw}
                                                            </Badge>
                                                        ))}
                                                    </div>
                                                )}
                                            </div>
                                        </div>
                                    )}

                                    {qaStep === 2 && (
                                        <div className="space-y-4">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="ai-audience">Who is your ideal international buyer?</Label>
                                                <Input
                                                    id="ai-audience"
                                                    value={targetAudience}
                                                    onChange={(e) => setTargetAudience(e.target.value)}
                                                    placeholder="e.g., B2B SaaS startups, Shopify store owners, enterprise fintech teams"
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="ai-deliverables">What core deliverables will buyers receive?</Label>
                                                <Textarea
                                                    id="ai-deliverables"
                                                    rows={3}
                                                    value={keyDeliverables}
                                                    onChange={(e) => setKeyDeliverables(e.target.value)}
                                                    placeholder="e.g., Figma interactive prototype, production TypeScript code, deployment checklist, source files"
                                                />
                                            </div>
                                        </div>
                                    )}

                                    {qaStep === 3 && (
                                        <div className="space-y-5">
                                            <div className="space-y-2">
                                                <Label>Pricing Positioning (benchmarked to ${Math.round(market.median_basic_price_cents / 100)} median)</Label>
                                                <div className="grid gap-3 sm:grid-cols-3">
                                                    {[
                                                        { id: 'competitive' as const, title: 'Competitive Entry', desc: 'Below market median to win fast initial orders & reviews.' },
                                                        { id: 'balanced' as const, title: 'Balanced Market Fit', desc: 'Aligned cleanly to Mitlance category median & IQR sweet spot.' },
                                                        { id: 'premium' as const, title: 'Premium Enterprise', desc: 'Higher anchor pricing positioned for high-budget global buyers.' },
                                                    ].map((opt) => (
                                                        <button
                                                            key={opt.id}
                                                            type="button"
                                                            onClick={() => setPricingStrategy(opt.id)}
                                                            className={`rounded-xl border p-3.5 text-left transition-all ${
                                                                pricingStrategy === opt.id
                                                                    ? 'border-indigo-600 bg-indigo-500/10 ring-1 ring-indigo-500/40'
                                                                    : 'hover:bg-muted/40'
                                                            }`}
                                                        >
                                                            <p className="text-xs font-bold">{opt.title}</p>
                                                            <p className="text-muted-foreground mt-1 text-[11px]">{opt.desc}</p>
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>

                                            <div className="space-y-2">
                                                <Label>Delivery Turnaround Pace</Label>
                                                <div className="grid gap-3 sm:grid-cols-3">
                                                    {[
                                                        { id: 'express' as const, title: 'Express (2–6 days)', desc: 'Fast turnaround maximizing urgency & CTR.' },
                                                        { id: 'standard' as const, title: 'Standard (3–10 days)', desc: 'Balanced schedule with room for structured QA.' },
                                                        { id: 'thorough' as const, title: 'Thorough (4–12 days)', desc: 'Deep architecture & multi-round review cycles.' },
                                                    ].map((opt) => (
                                                        <button
                                                            key={opt.id}
                                                            type="button"
                                                            onClick={() => setTurnaroundSpeed(opt.id)}
                                                            className={`rounded-xl border p-3.5 text-left transition-all ${
                                                                turnaroundSpeed === opt.id
                                                                    ? 'border-indigo-600 bg-indigo-500/10 ring-1 ring-indigo-500/40'
                                                                    : 'hover:bg-muted/40'
                                                            }`}
                                                        >
                                                            <p className="text-xs font-bold">{opt.title}</p>
                                                            <p className="text-muted-foreground mt-1 text-[11px]">{opt.desc}</p>
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>
                                        </div>
                                    )}

                                    {qaStep === 4 && (
                                        <div className="space-y-5">
                                            <div className="space-y-2">
                                                <Label>Copywriting Voice &amp; Tone</Label>
                                                <div className="grid gap-3 sm:grid-cols-3">
                                                    {[
                                                        { id: 'executive' as const, title: 'Executive & Minimal', desc: 'Polished, high-trust institutional positioning.' },
                                                        { id: 'technical' as const, title: 'Engineering Precision', desc: 'Spec-driven, measurable metrics & tech stack focus.' },
                                                        { id: 'friendly' as const, title: 'Warm & Approachable', desc: 'Collaborative tone ideal for first-time buyers.' },
                                                    ].map((opt) => (
                                                        <button
                                                            key={opt.id}
                                                            type="button"
                                                            onClick={() => setBrandTone(opt.id)}
                                                            className={`rounded-xl border p-3.5 text-left transition-all ${
                                                                brandTone === opt.id
                                                                    ? 'border-indigo-600 bg-indigo-500/10 ring-1 ring-indigo-500/40'
                                                                    : 'hover:bg-muted/40'
                                                            }`}
                                                        >
                                                            <p className="text-xs font-bold">{opt.title}</p>
                                                            <p className="text-muted-foreground mt-1 text-[11px]">{opt.desc}</p>
                                                        </button>
                                                    ))}
                                                </div>
                                            </div>

                                            <VoiceThumbnailStudio
                                                mode="capture"
                                                transcript={voiceTranscript}
                                                locale={voiceLocale}
                                                onTranscriptChange={setVoiceTranscript}
                                                onLocaleChange={setVoiceLocale}
                                                categoryLabel={market.subcategory_name || market.category_name}
                                                aiImageModel={quota.image_model}
                                                isAiImageActive={quota.is_ai_image_active}
                                                imageRemainingToday={quota.image_remaining_today}
                                                dailyImageLimit={quota.daily_image_limit}
                                            />
                                        </div>
                                    )}

                                    {qaStep === 5 && (
                                        <div className="space-y-4">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="ai-diff">Your Competitive Advantage / Unique Edge</Label>
                                                <Input
                                                    id="ai-diff"
                                                    value={differentiator}
                                                    onChange={(e) => setDifferentiator(e.target.value)}
                                                    placeholder="e.g., 7+ years SaaS engineering, automated tests included, clear daily loom updates"
                                                />
                                            </div>
                                            <div className="space-y-1.5">
                                                <Label htmlFor="ai-refine-note">Special Instructions (optional — great for Recreate / Upgrade)</Label>
                                                <Textarea
                                                    id="ai-refine-note"
                                                    rows={2}
                                                    value={refinementInstruction}
                                                    onChange={(e) => setRefinementInstruction(e.target.value)}
                                                    placeholder="e.g., Emphasize security & scalability, include rush delivery extra, keep Basic under $60"
                                                />
                                            </div>

                                            <div className="flex items-start gap-2.5 rounded-xl border border-emerald-500/30 bg-emerald-500/8 p-3.5 text-xs text-emerald-900 dark:text-emerald-200">
                                                <ShieldCheck className="mt-0.5 size-4 shrink-0 text-emerald-500" />
                                                <span>
                                                    <strong>Safe Overview First:</strong> Clicking generate builds a complete, mathematically scored
                                                    overview with a 1280×769 cover image. Nothing is published automatically — you can edit every
                                                    section in 1 click or open it as a Draft in the 6-step wizard.
                                                </span>
                                            </div>
                                        </div>
                                    )}

                                    {/* Navigation Footer */}
                                    <div className="flex items-center justify-between border-t pt-4">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={qaStep <= 1}
                                            onClick={() => setQaStep((s) => Math.max(1, s - 1))}
                                        >
                                            Previous
                                        </Button>

                                        {qaStep < 5 ? (
                                            <Button
                                                type="button"
                                                onClick={() => setQaStep((s) => Math.min(5, s + 1))}
                                                className="bg-brand-600 hover:bg-brand-700 text-white"
                                            >
                                                Next Question <ArrowRight className="size-4" />
                                            </Button>
                                        ) : (
                                            <Button
                                                type="button"
                                                disabled={generating || !quota.is_ready || quota.remaining_today <= 0}
                                                onClick={submitGenerate}
                                                className="bg-indigo-600 text-white hover:bg-indigo-700"
                                            >
                                                {generating ? (
                                                    <>
                                                        <RefreshCw className="size-4 animate-spin" />
                                                        Architecting Gig + Cover + Score...
                                                    </>
                                                ) : (
                                                    <>
                                                        <Sparkles className="size-4" />
                                                        Generate Complete Gig Blueprint
                                                    </>
                                                )}
                                            </Button>
                                        )}
                                    </div>
                                </CardContent>
                            </Card>
                        )}

                        {/* VIEW 2: INTERACTIVE BLUEPRINT OVERVIEW + 7-PILLAR SCORE + ONE-CLICK EDIT */}
                        {activeView === 'overview' && activeGen && editDraft && (
                            <div className="space-y-6">
                                {/* Top Mathematical Scoreboard & Primary Actions */}
                                <Card className="border-indigo-500/35 bg-gradient-to-br from-indigo-500/6 via-background to-emerald-500/6">
                                    <CardContent className="space-y-5 p-5">
                                        <div className="flex flex-col justify-between gap-4 md:flex-row md:items-center">
                                            <div className="flex items-center gap-4">
                                                <div className="flex size-20 shrink-0 flex-col items-center justify-center rounded-2xl border-2 border-indigo-500/40 bg-background shadow-sm">
                                                    <span className="font-display text-2xl font-extrabold text-indigo-600 dark:text-indigo-400">
                                                        {activeGen.score_total.toFixed(1)}
                                                    </span>
                                                    <Badge className={`mt-0.5 px-1.5 py-0 text-[10px] ${gradeTone(activeGen.score_grade)}`}>
                                                        Grade {activeGen.score_grade}
                                                    </Badge>
                                                </div>
                                                <div className="space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2">
                                                        <Badge variant="outline" className="font-mono text-[11px]">
                                                            v{activeGen.version_number} · {activeGen.mode}
                                                        </Badge>
                                                        <Badge variant="secondary" className="text-[11px]">
                                                            Predicted Launch Rank: {activeGen.score_breakdown?.predicted_ranking_score ?? '—'}/100
                                                        </Badge>
                                                        {activeGen.converted_gig && (
                                                            <Badge className="bg-emerald-600 text-white">
                                                                Draft Gig #{activeGen.converted_gig.id}
                                                            </Badge>
                                                        )}
                                                    </div>
                                                    <p className="font-display text-base font-bold">
                                                        {activeGen.score_breakdown?.readiness_label ?? 'Mitlance Blueprint Overview'}
                                                    </p>
                                                    <p className="text-muted-foreground text-xs">
                                                        Model: <span className="font-mono">{activeGen.model_used}</span> · Cover:{' '}
                                                        <span className="font-mono">{activeGen.image_model_used ?? 'studio'}</span> ·{' '}
                                                        {activeGen.latency_ms}ms
                                                    </p>
                                                </div>
                                            </div>

                                            <div className="flex flex-wrap gap-2">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => startRecreateFrom(activeGen)}
                                                >
                                                    <GitBranch className="size-4" />
                                                    Recreate
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    disabled={compareOptions.length < 2}
                                                    onClick={() => openCompareView(`gen:${activeGen.id}`)}
                                                >
                                                    <ArrowLeftRight className="size-4" />
                                                    Compare
                                                </Button>
                                                {activeGen.converted_gig ? (
                                                    <Button asChild size="sm" className="bg-emerald-600 text-white hover:bg-emerald-700">
                                                        <Link href={activeGen.converted_gig.edit_url}>
                                                            <FileCheck2 className="size-4" />
                                                            Open Draft in Wizard
                                                        </Link>
                                                    </Button>
                                                ) : (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        disabled={converting}
                                                        onClick={() => convertToDraftWizard(activeGen.id)}
                                                        className="bg-emerald-600 text-white hover:bg-emerald-700"
                                                    >
                                                        <FileCheck2 className="size-4" />
                                                        {converting ? 'Creating Draft Gig...' : 'Save as Draft & Open 6-Step Wizard'}
                                                    </Button>
                                                )}
                                            </div>
                                        </div>

                                        {/* 7-Pillar Mathematical Breakdown Bars */}
                                        {activeGen.score_breakdown?.pillars && (
                                            <div className="grid gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                                                {Object.values(activeGen.score_breakdown.pillars).map((p) => (
                                                    <div key={p.key} className="bg-background/80 rounded-xl border p-3 text-xs">
                                                        <div className="flex items-center justify-between gap-1">
                                                            <span className="truncate font-semibold">{p.label}</span>
                                                            <span className="font-mono font-bold text-indigo-600 dark:text-indigo-400">
                                                                {p.score.toFixed(0)}
                                                            </span>
                                                        </div>
                                                        <div className="bg-muted mt-1.5 h-1.5 w-full overflow-hidden rounded-full">
                                                            <div
                                                                className={`h-full rounded-full ${
                                                                    p.score >= 85
                                                                        ? 'bg-emerald-500'
                                                                        : p.score >= 70
                                                                          ? 'bg-indigo-500'
                                                                          : 'bg-amber-500'
                                                                }`}
                                                                style={{ width: `${Math.min(100, Math.max(4, p.score))}%` }}
                                                            />
                                                        </div>
                                                        <p className="text-muted-foreground mt-1 text-[10px]">
                                                            Weight {Math.round(p.weight * 100)}% → +{p.weighted_points.toFixed(1)} pts
                                                        </p>
                                                    </div>
                                                ))}
                                            </div>
                                        )}

                                        {/* Actionable Uplift Improvements */}
                                        {activeGen.score_breakdown?.improvements && activeGen.score_breakdown.improvements.length > 0 && (
                                            <div className="bg-background/70 rounded-xl border p-3.5 text-xs">
                                                <p className="mb-2 font-semibold">Mathematical Score Uplift Opportunities</p>
                                                <div className="grid gap-2 sm:grid-cols-2">
                                                    {activeGen.score_breakdown.improvements.map((imp, idx) => (
                                                        <div key={idx} className="flex items-start justify-between gap-2 rounded-lg border p-2">
                                                            <div>
                                                                <p className="font-semibold">{imp.title}</p>
                                                                <p className="text-muted-foreground text-[11px]">{imp.action}</p>
                                                            </div>
                                                            <Badge className="shrink-0 bg-emerald-600/15 text-emerald-700 dark:text-emerald-300">
                                                                +{imp.impact_points} pts
                                                            </Badge>
                                                        </div>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                {/* AI One-Click Targeted Refinement Bar */}
                                <Card>
                                    <CardContent className="space-y-3 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <span className="inline-flex items-center gap-1.5 text-xs font-bold">
                                                <Wand2 className="size-4 text-indigo-500" />
                                                One-Click AI Refinement (Creates New Comparable Version v{activeGen.version_number + 1})
                                            </span>
                                            <div className="flex flex-wrap gap-1.5">
                                                {[
                                                    { focus: 'seo', label: 'Sharpen SEO Title & Tags', prompt: 'Optimize title to 55-68 chars with stronger buyer search keywords and 5 high-intent tags.' },
                                                    { focus: 'pricing', label: 'More Competitive Pricing', prompt: 'Make the 3-tier pricing slightly more competitive around the Mitlance category median with sharper value jumps.' },
                                                    { focus: 'copy', label: 'Enterprise Copy Upgrade', prompt: 'Rewrite the gig description with stronger enterprise ROI framing, concise bullets, and zero fluff.' },
                                                    { focus: 'trust', label: 'Strengthen FAQs & Intake', prompt: 'Expand FAQs to 5 deep buyer-reassurance answers and add structured onboarding questions.' },
                                                ].map((chip) => (
                                                    <Button
                                                        key={chip.focus}
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        disabled={refining || quota.remaining_today <= 0}
                                                        onClick={() => runQuickRefine(chip.focus, chip.prompt)}
                                                        className="h-7 text-[11px]"
                                                    >
                                                        {chip.label}
                                                    </Button>
                                                ))}
                                            </div>
                                        </div>
                                        <div className="flex gap-2">
                                            <Input
                                                value={customRefinePrompt}
                                                onChange={(e) => setCustomRefinePrompt(e.target.value)}
                                                placeholder="Or type any custom AI rewrite instruction (e.g., Add rush 24h delivery and focus on Shopify Plus buyers)..."
                                                className="h-9 text-xs"
                                            />
                                            <Button
                                                type="button"
                                                size="sm"
                                                disabled={refining || customRefinePrompt.trim().length < 5 || quota.remaining_today <= 0}
                                                onClick={() => runQuickRefine('overall', customRefinePrompt)}
                                                className="bg-indigo-600 text-white hover:bg-indigo-700"
                                            >
                                                {refining ? <RefreshCw className="size-3.5 animate-spin" /> : <Sparkles className="size-3.5" />}
                                                Refine
                                            </Button>
                                        </div>
                                    </CardContent>
                                </Card>

                                {/* AI Voice-Guided 1280x769 Thumbnail Studio */}
                                <Card>
                                    <CardHeader className="flex flex-col justify-between gap-2 pb-3 sm:flex-row sm:items-center">
                                        <div>
                                            <div className="flex flex-wrap items-center gap-2">
                                                <CardTitle className="flex items-center gap-2 text-base">
                                                    <ImageIcon className="size-4 text-indigo-500" />
                                                    AI Marketplace Thumbnail ({activeGen.cover_image_width ?? 1280}×
                                                    {activeGen.cover_image_height ?? 769})
                                                </CardTitle>
                                                {activeGen.image_provider === 'openrouter_ai' ? (
                                                    <Badge className="bg-emerald-600 text-[10px] text-white">
                                                        AI Generated · {activeGen.image_model_used}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="secondary" className="text-[10px]">
                                                        Offline Studio Fallback
                                                    </Badge>
                                                )}
                                            </div>
                                            <CardDescription className="mt-1 text-xs">
                                                Automatically attached to Step 5 Gallery when you save as Draft Gig. Use Voice below to design a
                                                brand-new AI thumbnail anytime.
                                            </CardDescription>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditingSection(editingSection === 'cover' ? null : 'cover')}
                                        >
                                            <Mic className="size-3.5 text-indigo-500" />
                                            {editingSection === 'cover' ? 'Hide Voice Designer' : 'Voice Thumbnail Designer'}
                                        </Button>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        {activeGen.image_error && activeGen.image_provider !== 'openrouter_ai' && (
                                            <div className="flex items-start gap-2 rounded-xl border border-amber-500/35 bg-amber-500/10 px-3.5 py-2.5 text-xs text-amber-800 dark:text-amber-200">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-500" />
                                                <span>
                                                    <strong>AI Image Fallback Notice:</strong> {activeGen.image_error}
                                                </span>
                                            </div>
                                        )}

                                        <div className="grid gap-4 lg:grid-cols-12">
                                            <div className="space-y-3 lg:col-span-7">
                                                {activeGen.cover_image_url && (
                                                    <img
                                                        src={activeGen.cover_image_url}
                                                        alt={activeGen.blueprint.title}
                                                        className="aspect-[1280/769] w-full rounded-xl border object-cover shadow-sm"
                                                    />
                                                )}

                                                {/* Switchable AI Thumbnail History Strip */}
                                                {activeGen.cover_history && activeGen.cover_history.length > 1 && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-muted-foreground text-[11px] font-semibold">
                                                            Generated Thumbnail Variants ({activeGen.cover_history.length}) — click to switch:
                                                        </p>
                                                        <div className="grid grid-cols-3 gap-2 sm:grid-cols-6">
                                                            {activeGen.cover_history.map((variant) => (
                                                                <button
                                                                    key={variant.path}
                                                                    type="button"
                                                                    disabled={selectingCoverPath !== null}
                                                                    onClick={() => selectCoverFromHistory(variant.path)}
                                                                    className={`group relative overflow-hidden rounded-lg border transition-all ${
                                                                        variant.is_active
                                                                            ? 'border-indigo-600 ring-2 ring-indigo-500/40'
                                                                            : 'opacity-75 hover:opacity-100'
                                                                    }`}
                                                                >
                                                                    <img
                                                                        src={variant.url}
                                                                        alt="Thumbnail variant"
                                                                        className="aspect-[1280/769] w-full object-cover"
                                                                    />
                                                                    {variant.is_active && (
                                                                        <span className="absolute right-1 bottom-1 rounded bg-indigo-600 px-1 py-0.5 text-[9px] font-bold text-white">
                                                                            Active
                                                                        </span>
                                                                    )}
                                                                </button>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </div>

                                            {/* Autonomous AI Art Direction Summary */}
                                            <div className="bg-muted/25 space-y-2.5 rounded-xl border p-3.5 text-xs lg:col-span-5">
                                                <p className="flex items-center gap-1.5 font-bold">
                                                    <Sparkles className="size-3.5 text-indigo-500" />
                                                    Autonomous AI Art Direction
                                                </p>
                                                {activeGen.art_direction ? (
                                                    <div className="space-y-2 text-[11px]">
                                                        {activeGen.art_direction.visual_concept && (
                                                            <div>
                                                                <p className="text-muted-foreground font-semibold uppercase">Concept</p>
                                                                <p className="mt-0.5 leading-relaxed">{activeGen.art_direction.visual_concept}</p>
                                                            </div>
                                                        )}
                                                        {activeGen.art_direction.focal_subject && (
                                                            <div>
                                                                <p className="text-muted-foreground font-semibold uppercase">Focal Subject</p>
                                                                <p className="mt-0.5">{activeGen.art_direction.focal_subject}</p>
                                                            </div>
                                                        )}
                                                        {activeGen.art_direction.lighting_mood && (
                                                            <div>
                                                                <p className="text-muted-foreground font-semibold uppercase">Lighting &amp; Mood</p>
                                                                <p className="mt-0.5">{activeGen.art_direction.lighting_mood}</p>
                                                            </div>
                                                        )}
                                                        {activeGen.art_direction.color_palette && (
                                                            <div>
                                                                <p className="text-muted-foreground font-semibold uppercase">Autonomous Palette</p>
                                                                <p className="mt-0.5">{activeGen.art_direction.color_palette}</p>
                                                            </div>
                                                        )}
                                                    </div>
                                                ) : (
                                                    <p className="text-muted-foreground text-[11px]">
                                                        Speak your gig title &amp; visual idea below to receive a custom AI Art Director brief and
                                                        commercial 16:9 thumbnail.
                                                    </p>
                                                )}
                                                {activeGen.voice_transcript && (
                                                    <div className="rounded-lg border bg-background/80 p-2 text-[11px]">
                                                        <p className="text-muted-foreground flex items-center gap-1 font-semibold">
                                                            <Mic className="size-3 text-indigo-500" /> Seller Voice Brief
                                                        </p>
                                                        <p className="mt-0.5 italic">&ldquo;{activeGen.voice_transcript}&rdquo;</p>
                                                    </div>
                                                )}
                                            </div>
                                        </div>

                                        {/* Voice Thumbnail Designer (Always accessible with 1 click or open by default when fallback/editing) */}
                                        {(editingSection === 'cover' || activeGen.image_provider !== 'openrouter_ai') && (
                                            <VoiceThumbnailStudio
                                                mode="generate"
                                                transcript={overviewVoiceTranscript}
                                                locale={overviewVoiceLocale}
                                                onTranscriptChange={setOverviewVoiceTranscript}
                                                onLocaleChange={setOverviewVoiceLocale}
                                                defaultTitle={activeGen.blueprint.title}
                                                categoryLabel={
                                                    activeGen.blueprint.subcategory_name || activeGen.blueprint.category_name
                                                }
                                                aiImageModel={quota.image_model}
                                                isAiImageActive={quota.is_ai_image_active}
                                                imageRemainingToday={quota.image_remaining_today}
                                                dailyImageLimit={quota.daily_image_limit}
                                                loading={voiceThumbLoading}
                                                onGenerate={generateVoiceThumbnail}
                                            />
                                        )}
                                    </CardContent>
                                </Card>

                                {/* SECTION 1: TITLE, CATEGORY & TAGS (ONE-CLICK INLINE EDIT) */}
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between gap-2 pb-3">
                                        <div>
                                            <CardTitle className="text-base">1. Gig Title, Category &amp; Search Tags</CardTitle>
                                            <CardDescription className="text-xs">
                                                {editDraft.category_name} → {editDraft.subcategory_name}
                                            </CardDescription>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditingSection(editingSection === 'overview' ? null : 'overview')}
                                        >
                                            <Edit3 className="size-3.5" />
                                            {editingSection === 'overview' ? 'Close' : '1-Click Edit'}
                                        </Button>
                                    </CardHeader>
                                    <CardContent>
                                        {editingSection === 'overview' ? (
                                            <div className="space-y-3 text-xs">
                                                <div className="space-y-1">
                                                    <Label>SEO Title (must start with &quot;I will &quot;, 15–80 chars)</Label>
                                                    <Input
                                                        value={editDraft.title}
                                                        maxLength={80}
                                                        onChange={(e) => setEditDraft({ ...editDraft, title: e.target.value })}
                                                    />
                                                </div>
                                                <div className="space-y-1">
                                                    <Label>Search Tags (comma separated, up to 5)</Label>
                                                    <Input
                                                        value={editDraft.tags.join(', ')}
                                                        onChange={(e) =>
                                                            setEditDraft({
                                                                ...editDraft,
                                                                tags: e.target.value
                                                                    .split(',')
                                                                    .map((s) => s.trim())
                                                                    .filter(Boolean)
                                                                    .slice(0, 5),
                                                            })
                                                        }
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={savingEdit}
                                                    onClick={saveInlineEdits}
                                                    className="bg-brand-600 text-white"
                                                >
                                                    <Save className="size-3.5" />
                                                    {savingEdit ? 'Recalculating Score...' : 'Save & Recalculate Mitlance Score'}
                                                </Button>
                                            </div>
                                        ) : (
                                            <div className="space-y-2.5">
                                                <h2 className="font-display text-lg font-bold">{activeGen.blueprint.title}</h2>
                                                <div className="flex flex-wrap gap-1.5">
                                                    {activeGen.blueprint.tags.map((tag) => (
                                                        <Badge key={tag} variant="secondary">
                                                            #{tag}
                                                        </Badge>
                                                    ))}
                                                </div>
                                            </div>
                                        )}
                                    </CardContent>
                                </Card>

                                {/* SECTION 2: 3-TIER PACKAGES & EXTRAS (ONE-CLICK INLINE EDIT) */}
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between gap-2 pb-3">
                                        <div>
                                            <CardTitle className="flex items-center gap-2 text-base">
                                                <Layers className="size-4 text-emerald-500" />
                                                2. Three-Tier Pricing &amp; Gig Extras
                                            </CardTitle>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditingSection(editingSection === 'pricing' ? null : 'pricing')}
                                        >
                                            <Edit3 className="size-3.5" />
                                            {editingSection === 'pricing' ? 'Close' : '1-Click Edit'}
                                        </Button>
                                    </CardHeader>
                                    <CardContent className="space-y-4">
                                        {editingSection === 'pricing' ? (
                                            <div className="space-y-4 text-xs">
                                                <div className="grid gap-3 md:grid-cols-3">
                                                    {(['basic', 'standard', 'premium'] as const).map((tier) => {
                                                        const pkg = editDraft.packages[tier];
                                                        return (
                                                            <div key={tier} className="space-y-2 rounded-xl border p-3">
                                                                <p className="font-bold uppercase">{tier}</p>
                                                                <Input
                                                                    value={pkg.name}
                                                                    onChange={(e) =>
                                                                        setEditDraft({
                                                                            ...editDraft,
                                                                            packages: {
                                                                                ...editDraft.packages,
                                                                                [tier]: { ...pkg, name: e.target.value },
                                                                            },
                                                                        })
                                                                    }
                                                                    placeholder="Tier name"
                                                                />
                                                                <Textarea
                                                                    rows={2}
                                                                    value={pkg.description}
                                                                    onChange={(e) =>
                                                                        setEditDraft({
                                                                            ...editDraft,
                                                                            packages: {
                                                                                ...editDraft.packages,
                                                                                [tier]: { ...pkg, description: e.target.value },
                                                                            },
                                                                        })
                                                                    }
                                                                />
                                                                <div className="grid grid-cols-2 gap-2">
                                                                    <div>
                                                                        <Label className="text-[10px]">Price ($ USD)</Label>
                                                                        <Input
                                                                            type="number"
                                                                            min={5}
                                                                            value={pkg.price_dollars}
                                                                            onChange={(e) =>
                                                                                setEditDraft({
                                                                                    ...editDraft,
                                                                                    packages: {
                                                                                        ...editDraft.packages,
                                                                                        [tier]: {
                                                                                            ...pkg,
                                                                                            price_dollars: Number(e.target.value),
                                                                                        },
                                                                                    },
                                                                                })
                                                                            }
                                                                        />
                                                                    </div>
                                                                    <div>
                                                                        <Label className="text-[10px]">Delivery Days</Label>
                                                                        <Input
                                                                            type="number"
                                                                            min={1}
                                                                            value={pkg.delivery_days}
                                                                            onChange={(e) =>
                                                                                setEditDraft({
                                                                                    ...editDraft,
                                                                                    packages: {
                                                                                        ...editDraft.packages,
                                                                                        [tier]: {
                                                                                            ...pkg,
                                                                                            delivery_days: Number(e.target.value),
                                                                                        },
                                                                                    },
                                                                                })
                                                                            }
                                                                        />
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        );
                                                    })}
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={savingEdit}
                                                    onClick={saveInlineEdits}
                                                    className="bg-brand-600 text-white"
                                                >
                                                    <Save className="size-3.5" />
                                                    {savingEdit ? 'Recalculating Score...' : 'Save Pricing & Recalculate Score'}
                                                </Button>
                                            </div>
                                        ) : (
                                            <>
                                                <div className="grid gap-3 md:grid-cols-3">
                                                    {(['basic', 'standard', 'premium'] as const).map((tier) => {
                                                        const pkg = activeGen.blueprint.packages[tier];
                                                        return (
                                                            <div key={tier} className="rounded-xl border p-4">
                                                                <div className="flex items-center justify-between gap-2">
                                                                    <span className="text-muted-foreground text-[11px] font-bold uppercase">
                                                                        {tier}
                                                                    </span>
                                                                    <span className="font-display text-lg font-extrabold text-emerald-600 dark:text-emerald-400">
                                                                        ${pkg.price_dollars}
                                                                    </span>
                                                                </div>
                                                                <p className="mt-1 text-sm font-bold">{pkg.name}</p>
                                                                <p className="text-muted-foreground mt-1 text-xs leading-relaxed">
                                                                    {pkg.description}
                                                                </p>
                                                                <p className="text-muted-foreground mt-3 flex items-center gap-2 border-t pt-2 text-[11px]">
                                                                    <Clock className="size-3" /> {pkg.delivery_days}d ·{' '}
                                                                    {pkg.revisions === null ? 'Unlimited rev.' : `${pkg.revisions} rev.`}
                                                                </p>
                                                            </div>
                                                        );
                                                    })}
                                                </div>

                                                {activeGen.blueprint.extras.length > 0 && (
                                                    <div className="space-y-1.5">
                                                        <p className="text-xs font-semibold">Profitable Gig Extras</p>
                                                        <div className="grid gap-2 sm:grid-cols-3">
                                                            {activeGen.blueprint.extras.map((ex, i) => (
                                                                <div key={i} className="bg-muted/25 rounded-lg border p-2.5 text-xs">
                                                                    <div className="flex items-center justify-between font-semibold">
                                                                        <span className="truncate">{ex.title}</span>
                                                                        <span className="text-emerald-600 dark:text-emerald-400">
                                                                            +${ex.price_dollars}
                                                                        </span>
                                                                    </div>
                                                                    <p className="text-muted-foreground mt-0.5 text-[11px]">{ex.description}</p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>
                                                )}
                                            </>
                                        )}
                                    </CardContent>
                                </Card>

                                {/* SECTION 3: DESCRIPTION, FAQS & BUYER REQUIREMENTS (ONE-CLICK INLINE EDIT) */}
                                <Card>
                                    <CardHeader className="flex flex-row items-center justify-between gap-2 pb-3">
                                        <CardTitle className="text-base">3. Conversion Description, FAQs &amp; Buyer Requirements</CardTitle>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() => setEditingSection(editingSection === 'copy' ? null : 'copy')}
                                        >
                                            <Edit3 className="size-3.5" />
                                            {editingSection === 'copy' ? 'Close' : '1-Click Edit'}
                                        </Button>
                                    </CardHeader>
                                    <CardContent className="space-y-5">
                                        {editingSection === 'copy' ? (
                                            <div className="space-y-4 text-xs">
                                                <div className="space-y-1">
                                                    <Label>Description HTML (supports &lt;h3&gt;, &lt;p&gt;, &lt;ul&gt;, &lt;li&gt;, &lt;strong&gt;)</Label>
                                                    <Textarea
                                                        rows={8}
                                                        value={editDraft.description_html}
                                                        onChange={(e) => setEditDraft({ ...editDraft, description_html: e.target.value })}
                                                        className="font-mono text-xs"
                                                    />
                                                </div>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    disabled={savingEdit}
                                                    onClick={saveInlineEdits}
                                                    className="bg-brand-600 text-white"
                                                >
                                                    <Save className="size-3.5" />
                                                    {savingEdit ? 'Recalculating Score...' : 'Save Copy & Recalculate Score'}
                                                </Button>
                                            </div>
                                        ) : (
                                            <>
                                                <div
                                                    className="prose prose-sm dark:prose-invert max-w-none rounded-xl border p-4"
                                                    dangerouslySetInnerHTML={{ __html: activeGen.blueprint.description_html }}
                                                />

                                                <div className="grid gap-4 md:grid-cols-2">
                                                    <div className="space-y-2">
                                                        <p className="text-xs font-bold">Frequently Asked Questions ({activeGen.blueprint.faqs.length})</p>
                                                        <div className="space-y-2">
                                                            {activeGen.blueprint.faqs.map((faq, idx) => (
                                                                <div key={idx} className="bg-muted/25 rounded-lg border p-3 text-xs">
                                                                    <p className="font-semibold">{faq.question}</p>
                                                                    <p className="text-muted-foreground mt-1 leading-relaxed">{faq.answer}</p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>

                                                    <div className="space-y-2">
                                                        <p className="text-xs font-bold">
                                                            Buyer Intake Requirements ({activeGen.blueprint.requirements.length})
                                                        </p>
                                                        <div className="space-y-2">
                                                            {activeGen.blueprint.requirements.map((req, idx) => (
                                                                <div key={idx} className="bg-muted/25 rounded-lg border p-3 text-xs">
                                                                    <div className="flex items-center justify-between gap-2">
                                                                        <Badge variant="outline" className="text-[10px]">
                                                                            {req.type.replace('_', ' ')}
                                                                        </Badge>
                                                                        <span className="text-muted-foreground text-[10px]">
                                                                            {req.is_required ? 'Required' : 'Optional'}
                                                                        </span>
                                                                    </div>
                                                                    <p className="mt-1.5 font-medium">{req.question}</p>
                                                                </div>
                                                            ))}
                                                        </div>
                                                    </div>
                                                </div>
                                            </>
                                        )}
                                    </CardContent>
                                </Card>
                            </div>
                        )}

                        {/* VIEW 3: SIDE-BY-SIDE MATHEMATICAL COMPARISON MATRIX (A vs B) */}
                        {activeView === 'compare' && (
                            <Card className="border-indigo-500/35">
                                <CardHeader>
                                    <CardTitle className="flex items-center gap-2 text-lg">
                                        <ArrowLeftRight className="size-5 text-indigo-500" />
                                        Side-by-Side Mathematical Gig Comparison
                                    </CardTitle>
                                    <CardDescription>
                                        Compare any two AI Gig versions — or pit an existing Mitlance Gig against a newly AI-generated blueprint —
                                        across all 7 deterministic scoring pillars.
                                    </CardDescription>
                                </CardHeader>
                                <CardContent className="space-y-5">
                                    <div className="grid gap-3 sm:grid-cols-11 sm:items-end">
                                        <div className="space-y-1 sm:col-span-5">
                                            <Label className="text-xs">Candidate A (Baseline)</Label>
                                            <select
                                                value={compareLeft}
                                                onChange={(e) => setCompareLeft(e.target.value)}
                                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                            >
                                                <option value="">Select Candidate A...</option>
                                                {compareOptions.map((o) => (
                                                    <option key={o.value} value={o.value}>
                                                        {o.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="space-y-1 sm:col-span-5">
                                            <Label className="text-xs">Candidate B (Challenger)</Label>
                                            <select
                                                value={compareRight}
                                                onChange={(e) => setCompareRight(e.target.value)}
                                                className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                            >
                                                <option value="">Select Candidate B...</option>
                                                {compareOptions.map((o) => (
                                                    <option key={o.value} value={o.value}>
                                                        {o.label}
                                                    </option>
                                                ))}
                                            </select>
                                        </div>
                                        <div className="sm:col-span-1">
                                            <Button
                                                type="button"
                                                disabled={loadingCompare || !compareLeft || !compareRight || compareLeft === compareRight}
                                                onClick={() => runCompare(compareLeft, compareRight)}
                                                className="w-full bg-indigo-600 text-white hover:bg-indigo-700"
                                            >
                                                {loadingCompare ? <RefreshCw className="size-4 animate-spin" /> : 'Go'}
                                            </Button>
                                        </div>
                                    </div>

                                    {compareData && (
                                        <div className="space-y-5">
                                            {/* Mathematical Winner Banner */}
                                            <div className="rounded-xl border border-emerald-500/35 bg-emerald-500/8 p-4">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <p className="font-display inline-flex items-center gap-2 text-base font-bold text-emerald-700 dark:text-emerald-300">
                                                        <Award className="size-5" />
                                                        {compareData.comparison.verdict_summary}
                                                    </p>
                                                    <Badge className="bg-emerald-600 text-white">
                                                        Forecast Rank Δ:{' '}
                                                        {compareData.comparison.ranking_forecast_delta >= 0 ? '+' : ''}
                                                        {compareData.comparison.ranking_forecast_delta}
                                                    </Badge>
                                                </div>
                                                <ul className="text-muted-foreground mt-2 space-y-1 text-xs">
                                                    {compareData.comparison.reasons.map((r, i) => (
                                                        <li key={i} className="flex items-center gap-1.5">
                                                            <CheckCircle2 className="size-3.5 shrink-0 text-emerald-500" />
                                                            {r}
                                                        </li>
                                                    ))}
                                                </ul>
                                            </div>

                                            {/* Candidate Cards Side-by-Side */}
                                            <div className="grid gap-4 md:grid-cols-2">
                                                {(
                                                    [
                                                        { side: 'A' as const, item: compareData.left },
                                                        { side: 'B' as const, item: compareData.right },
                                                    ] as const
                                                ).map(({ side, item }) => {
                                                    const isWinner = compareData.comparison.winner === side;
                                                    return (
                                                        <div
                                                            key={side}
                                                            className={`space-y-3 rounded-xl border p-4 ${
                                                                isWinner ? 'border-emerald-500/50 bg-emerald-500/5 ring-1 ring-emerald-500/25' : ''
                                                            }`}
                                                        >
                                                            <div className="flex items-center justify-between gap-2">
                                                                <Badge variant={isWinner ? 'default' : 'outline'}>
                                                                    Candidate {side}: {item.label}
                                                                </Badge>
                                                                <Badge className={gradeTone(item.score_grade)}>
                                                                    {item.score_total.toFixed(1)} / 100 ({item.score_grade})
                                                                </Badge>
                                                            </div>

                                                            {item.cover_image_url && (
                                                                <img
                                                                    src={item.cover_image_url}
                                                                    alt={item.blueprint.title}
                                                                    className="aspect-[1280/769] w-full rounded-lg border object-cover"
                                                                />
                                                            )}

                                                            <p className="font-display text-sm font-bold">{item.blueprint.title}</p>

                                                            <div className="grid grid-cols-3 gap-2 text-center text-xs">
                                                                {(['basic', 'standard', 'premium'] as const).map((t) => (
                                                                    <div key={t} className="bg-muted/30 rounded-lg border p-2">
                                                                        <p className="text-muted-foreground text-[10px] uppercase">{t}</p>
                                                                        <p className="font-display font-bold">
                                                                            ${item.blueprint.packages?.[t]?.price_dollars ?? '—'}
                                                                        </p>
                                                                        <p className="text-muted-foreground text-[10px]">
                                                                            {item.blueprint.packages?.[t]?.delivery_days ?? '—'}d
                                                                        </p>
                                                                    </div>
                                                                ))}
                                                            </div>

                                                            <div className="text-muted-foreground flex flex-wrap gap-2 text-[11px]">
                                                                <span>Tags: {item.blueprint.tags?.length ?? 0}</span>
                                                                <span>· Extras: {item.blueprint.extras?.length ?? 0}</span>
                                                                <span>· FAQs: {item.blueprint.faqs?.length ?? 0}</span>
                                                                <span>· Reqs: {item.blueprint.requirements?.length ?? 0}</span>
                                                            </div>

                                                            {item.kind === 'generation' && (
                                                                <div className="flex gap-2 pt-1">
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        className="flex-1"
                                                                        onClick={() => {
                                                                            setActiveGenId(item.id);
                                                                            setActiveView('overview');
                                                                        }}
                                                                    >
                                                                        Inspect &amp; Edit
                                                                    </Button>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        disabled={converting}
                                                                        onClick={() => convertToDraftWizard(item.id)}
                                                                        className="flex-1 bg-emerald-600 text-white hover:bg-emerald-700"
                                                                    >
                                                                        Convert to Draft
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            {/* 7-Pillar Mathematical Delta Table */}
                                            <div className="overflow-x-auto rounded-xl border">
                                                <table className="w-full text-left text-xs">
                                                    <thead className="bg-muted/40 border-b text-[11px] uppercase">
                                                        <tr>
                                                            <th className="px-3.5 py-2.5">Mitlance Scoring Pillar</th>
                                                            <th className="px-3 py-2.5 text-center">Weight</th>
                                                            <th className="px-3 py-2.5 text-right">Candidate A</th>
                                                            <th className="px-3 py-2.5 text-right">Candidate B</th>
                                                            <th className="px-3 py-2.5 text-right">Delta (B − A)</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody className="divide-y">
                                                        {compareData.comparison.pillar_deltas.map((row) => (
                                                            <tr key={row.key}>
                                                                <td className="px-3.5 py-2.5 font-medium">{row.label}</td>
                                                                <td className="text-muted-foreground px-3 py-2.5 text-center font-mono">
                                                                    {Math.round(row.weight * 100)}%
                                                                </td>
                                                                <td className="px-3 py-2.5 text-right font-mono">{row.score_a.toFixed(1)}</td>
                                                                <td className="px-3 py-2.5 text-right font-mono font-semibold">
                                                                    {row.score_b.toFixed(1)}
                                                                </td>
                                                                <td
                                                                    className={`px-3 py-2.5 text-right font-mono font-bold ${
                                                                        row.delta > 0.25
                                                                            ? 'text-emerald-600 dark:text-emerald-400'
                                                                            : row.delta < -0.25
                                                                              ? 'text-rose-500'
                                                                              : 'text-muted-foreground'
                                                                    }`}
                                                                >
                                                                    {row.delta > 0 ? `+${row.delta.toFixed(1)}` : row.delta.toFixed(1)}
                                                                </td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )}
                                </CardContent>
                            </Card>
                        )}
                    </div>
                </div>
            </div>
        </AppLayout>
    );
}
