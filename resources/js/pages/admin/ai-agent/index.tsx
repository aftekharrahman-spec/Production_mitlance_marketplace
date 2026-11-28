import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import AppLayout from '@/layouts/app-layout';
import { type BreadcrumbItem } from '@/types';
import { Head, useForm } from '@inertiajs/react';
import axios from 'axios';
import {
    Activity,
    AlertTriangle,
    Bot,
    CheckCircle2,
    Cpu,
    Image as ImageIcon,
    KeyRound,
    Mic,
    RefreshCw,
    ShieldCheck,
    Sparkles,
    Wand2,
    XCircle,
} from 'lucide-react';
import { useState } from 'react';

interface CuratedModel {
    id: string;
    label: string;
}

interface SafeAiSettings {
    enabled: boolean;
    has_api_key: boolean;
    api_key_masked: string | null;
    base_url: string;
    primary_model: string;
    fallback_model: string;
    image_model: string;
    fallback_image_model: string;
    allow_builtin_fallback: boolean;
    daily_limit_per_seller: number;
    daily_image_limit_per_seller: number;
    max_tokens: number;
    autonomous_sampling: boolean;
    system_guardrails: string;
    last_verified_at: string | null;
    last_verified_label: string | null;
    last_image_verified_at: string | null;
    last_image_verified_model: string | null;
    is_openrouter_configured: boolean;
    is_ai_image_active: boolean;
    is_ready: boolean;
    curated_text_models: CuratedModel[];
    curated_image_models: CuratedModel[];
}

interface AiStats {
    total_generations: number;
    today_generations: number;
    converted_count: number;
    failed_count: number;
    ai_image_count: number;
    studio_fallback_count: number;
    avg_score: number;
    total_tokens: number;
    total_cost_usd: number;
}

interface RecentGenRow {
    id: number;
    seller_name: string;
    seller_username: string | null;
    seller_email: string;
    version_number: number;
    status: string;
    mode: string;
    provider: string;
    model_used: string;
    image_model_used: string | null;
    image_provider: string;
    has_voice_brief: boolean;
    title: string;
    score_total: number;
    score_grade: string;
    tokens: number;
    estimated_cost_usd: number;
    latency_ms: number;
    converted_gig_id: number | null;
    error_message: string | null;
    image_error: string | null;
    created_at: string | null;
}

interface TestConnectionResponse {
    ok: boolean;
    message?: string;
    account?: {
        label: string;
        usage_usd: number;
        limit_usd: number | null;
        remaining_usd: number | null;
        is_free_tier: boolean;
        latency_ms: number;
    };
}

interface TestImageResponse {
    ok: boolean;
    message?: string;
    image?: {
        model: string;
        latency_ms: number;
        estimated_cost_usd: number;
        preview_data_uri: string;
    };
}

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Admin Console', href: '/admin' },
    { title: 'AI Agent (OpenRouter)', href: '/admin/ai-agent' },
];

const SCORING_PILLARS = [
    { name: 'SEO & Discoverability', weight: '20%', formula: 'Gaussian title length (58±16) + live category keyword overlap + 5 clean tags' },
    { name: 'Pricing & Tier Elasticity', weight: '20%', formula: 'Live category median/IQR Z-score + monotonic ladder (Basic < Standard < Premium)' },
    { name: 'Conversion Copy & Readability', weight: '15%', formula: 'Word optimality (160–420w) + Flesch-Kincaid Grade Level + structured lists' },
    { name: 'Offer Scope & Upsell Value', weight: '15%', formula: '3 distinct tiers + strategic Gig Extras upsell ratio + SLA realism' },
    { name: 'Buyer Trust & Intake Clarity', weight: '10%', formula: 'Substantive pre-purchase FAQs (4+) + structured intake requirements' },
    { name: 'Visual Merchandising', weight: '10%', formula: 'Verified 1280×769 OpenRouter AI thumbnail + autonomous Art Director brief' },
    { name: 'Mitlance Ranking Forecast', weight: '10%', formula: 'Phase 17 6-pillar quality forecast + live supply/demand competition index' },
];

export default function AdminAiAgentIndex({
    aiSettings,
    stats,
    recentGenerations,
}: {
    aiSettings: SafeAiSettings;
    stats: AiStats;
    recentGenerations: RecentGenRow[];
}) {
    const [testing, setTesting] = useState(false);
    const [testResult, setTestResult] = useState<TestConnectionResponse | null>(null);
    const [testingImage, setTestingImage] = useState(false);
    const [imageTestResult, setImageTestResult] = useState<TestImageResponse | null>(null);

    const form = useForm<{
        enabled: boolean;
        api_key: string;
        clear_api_key: boolean;
        base_url: string;
        primary_model: string;
        fallback_model: string;
        image_model: string;
        fallback_image_model: string;
        allow_builtin_fallback: boolean;
        daily_limit_per_seller: number;
        daily_image_limit_per_seller: number;
        max_tokens: number;
        system_guardrails: string;
    }>({
        enabled: aiSettings.enabled,
        api_key: '',
        clear_api_key: false,
        base_url: aiSettings.base_url,
        primary_model: aiSettings.primary_model,
        fallback_model: aiSettings.fallback_model,
        image_model: aiSettings.image_model,
        fallback_image_model: aiSettings.fallback_image_model,
        allow_builtin_fallback: aiSettings.allow_builtin_fallback,
        daily_limit_per_seller: aiSettings.daily_limit_per_seller,
        daily_image_limit_per_seller: aiSettings.daily_image_limit_per_seller,
        max_tokens: aiSettings.max_tokens,
        system_guardrails: aiSettings.system_guardrails,
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('admin.ai-agent.update'), {
            preserveScroll: true,
            onSuccess: () => {
                form.setData((prev) => ({ ...prev, api_key: '', clear_api_key: false }));
            },
        });
    };

    const testOpenRouter = async () => {
        setTesting(true);
        setTestResult(null);
        try {
            const resp = await axios.post<TestConnectionResponse>(route('admin.ai-agent.test'));
            setTestResult(resp.data);
        } catch (err) {
            if (axios.isAxiosError(err) && err.response?.data) {
                setTestResult(err.response.data as TestConnectionResponse);
            } else {
                setTestResult({ ok: false, message: 'Unable to reach OpenRouter API.' });
            }
        } finally {
            setTesting(false);
        }
    };

    const testImageModel = async () => {
        setTestingImage(true);
        setImageTestResult(null);
        try {
            const resp = await axios.post<TestImageResponse>(route('admin.ai-agent.test-image'), {
                image_model: form.data.image_model,
            });
            setImageTestResult(resp.data);
        } catch (err) {
            if (axios.isAxiosError(err) && err.response?.data) {
                setImageTestResult(err.response.data as TestImageResponse);
            } else {
                setImageTestResult({ ok: false, message: 'Unable to test OpenRouter AI image model.' });
            }
        } finally {
            setTestingImage(false);
        }
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Mitlance AI Gig Architect & Thumbnail Engine — OpenRouter Control" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Mitlance AI Gig Architect — OpenRouter Control</h1>
                            {!aiSettings.enabled ? (
                                <Badge variant="destructive">Paused</Badge>
                            ) : aiSettings.is_ai_image_active ? (
                                <Badge className="bg-emerald-600 text-white">OpenRouter Text + AI Image Live</Badge>
                            ) : aiSettings.is_openrouter_configured ? (
                                <Badge className="bg-amber-600 text-white">Text Live · Select AI Image Model</Badge>
                            ) : (
                                <Badge className="bg-indigo-600 text-white">Built-in Studio Fallback</Badge>
                            )}
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Super Admin encrypted vault for OpenRouter Text Architect models, lowest-cost AI Thumbnail Image models, autonomous AI
                            design, and seller usage quotas.
                        </p>
                    </div>
                </div>

                {/* KPI Strip */}
                <div className="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Total AI Blueprints</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">{stats.total_generations}</p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.today_generations} generated today</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">AI Thumbnails Rendered</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {stats.ai_image_count}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">
                                {stats.studio_fallback_count} offline fallback · {stats.converted_count} Draft Gigs
                            </p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">Avg Mathematical Score</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-indigo-600 dark:text-indigo-400">
                                {stats.avg_score > 0 ? `${stats.avg_score} / 100` : '—'}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.failed_count} failed runs logged</p>
                        </CardContent>
                    </Card>
                    <Card>
                        <CardContent className="p-5">
                            <p className="text-muted-foreground text-xs font-medium">OpenRouter Total Spend</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">${stats.total_cost_usd.toFixed(4)}</p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.total_tokens.toLocaleString()} text tokens + image runs</p>
                        </CardContent>
                    </Card>
                </div>

                {/* Main Grid */}
                <div className="grid gap-6 lg:grid-cols-12">
                    {/* Left: Encrypted Vault Form */}
                    <div className="space-y-6 lg:col-span-7">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-lg">
                                    <KeyRound className="text-brand-500 size-5" />
                                    OpenRouter API Vault, Text &amp; AI Image Governance
                                </CardTitle>
                                <CardDescription>
                                    Enter your OpenRouter API key once. Encrypted at rest with AES-256-CBC and strictly accessible only to Super
                                    Admin.
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <form onSubmit={submit} className="space-y-5">
                                    <label className="bg-muted/30 flex cursor-pointer items-start gap-3 rounded-xl border p-4">
                                        <Checkbox
                                            checked={form.data.enabled}
                                            onCheckedChange={(v) => form.setData('enabled', Boolean(v))}
                                            className="mt-0.5"
                                        />
                                        <div>
                                            <span className="text-sm font-semibold">Enable Mitlance AI Gig &amp; Voice Thumbnail Studio</span>
                                            <p className="text-muted-foreground text-xs">
                                                Exposes the interactive AI Gig Architect &amp; Voice Thumbnail Designer inside Create Gig and{' '}
                                                <code className="font-mono">/seller/gigs/ai-studio</code>.
                                            </p>
                                        </div>
                                    </label>

                                    {/* OpenRouter API Key */}
                                    <div className="space-y-1.5">
                                        <div className="flex items-center justify-between gap-2">
                                            <Label htmlFor="or-key">OpenRouter API Key (Encrypted)</Label>
                                            {aiSettings.has_api_key && (
                                                <Badge variant="outline" className="font-mono text-[11px] text-emerald-600 dark:text-emerald-400">
                                                    Stored: {aiSettings.api_key_masked}
                                                </Badge>
                                            )}
                                        </div>
                                        <Input
                                            id="or-key"
                                            type="password"
                                            autoComplete="new-password"
                                            value={form.data.api_key}
                                            onChange={(e) => form.setData('api_key', e.target.value)}
                                            placeholder={
                                                aiSettings.has_api_key
                                                    ? 'Leave blank to keep encrypted OpenRouter key unchanged'
                                                    : 'sk-or-v1-...'
                                            }
                                            className="font-mono text-xs"
                                        />
                                        {aiSettings.has_api_key && (
                                            <label className="text-muted-foreground flex items-center gap-2 pt-1 text-xs">
                                                <Checkbox
                                                    checked={form.data.clear_api_key}
                                                    onCheckedChange={(v) => form.setData('clear_api_key', Boolean(v))}
                                                />
                                                Remove stored OpenRouter API key
                                            </label>
                                        )}
                                        {form.errors.api_key && <p className="text-xs text-rose-500">{form.errors.api_key}</p>}
                                    </div>

                                    {/* Base URL */}
                                    <div className="space-y-1.5">
                                        <Label htmlFor="or-base">OpenRouter HTTPS Base URL</Label>
                                        <Input
                                            id="or-base"
                                            value={form.data.base_url}
                                            onChange={(e) => form.setData('base_url', e.target.value)}
                                            className="font-mono text-xs"
                                        />
                                        {form.errors.base_url && <p className="text-xs text-rose-500">{form.errors.base_url}</p>}
                                    </div>

                                    {/* Section 1: Text & Voice Art Direction Models */}
                                    <div className="space-y-3 rounded-xl border p-4">
                                        <div className="flex items-center justify-between gap-2">
                                            <p className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide">
                                                <Bot className="size-4 text-indigo-500" />
                                                1. Text Blueprint &amp; Voice Art Director Models
                                            </p>
                                            <Badge variant="secondary" className="text-[10px]">
                                                Copy, SEO &amp; Voice Processing
                                            </Badge>
                                        </div>
                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="primary-model">Primary OpenRouter Text Model</Label>
                                                <select
                                                    id="primary-model"
                                                    value={
                                                        aiSettings.curated_text_models.some((m) => m.id === form.data.primary_model)
                                                            ? form.data.primary_model
                                                            : '__custom__'
                                                    }
                                                    onChange={(e) => {
                                                        if (e.target.value !== '__custom__') {
                                                            form.setData('primary_model', e.target.value);
                                                        }
                                                    }}
                                                    className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                                >
                                                    {aiSettings.curated_text_models.map((m) => (
                                                        <option key={m.id} value={m.id}>
                                                            {m.label}
                                                        </option>
                                                    ))}
                                                    <option value="__custom__">Custom Model Slug (enter below)</option>
                                                </select>
                                                <Input
                                                    value={form.data.primary_model}
                                                    onChange={(e) => form.setData('primary_model', e.target.value)}
                                                    placeholder="e.g. openai/gpt-4o-mini"
                                                    className="font-mono text-xs"
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="fallback-model">Automatic Failover Text Model</Label>
                                                <select
                                                    id="fallback-model"
                                                    value={
                                                        aiSettings.curated_text_models.some((m) => m.id === form.data.fallback_model)
                                                            ? form.data.fallback_model
                                                            : '__custom__'
                                                    }
                                                    onChange={(e) => {
                                                        if (e.target.value !== '__custom__') {
                                                            form.setData('fallback_model', e.target.value);
                                                        }
                                                    }}
                                                    className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                                >
                                                    {aiSettings.curated_text_models.map((m) => (
                                                        <option key={m.id} value={m.id}>
                                                            {m.label}
                                                        </option>
                                                    ))}
                                                    <option value="__custom__">Custom Model Slug (enter below)</option>
                                                </select>
                                                <Input
                                                    value={form.data.fallback_model}
                                                    onChange={(e) => form.setData('fallback_model', e.target.value)}
                                                    placeholder="e.g. google/gemini-2.0-flash-001"
                                                    className="font-mono text-xs"
                                                />
                                            </div>
                                        </div>
                                    </div>

                                    {/* Section 2: Dedicated Lowest-Cost AI Thumbnail Image Engine */}
                                    <div className="space-y-3 rounded-xl border border-emerald-500/30 bg-emerald-500/4 p-4">
                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                            <p className="flex items-center gap-1.5 text-xs font-bold uppercase tracking-wide text-emerald-700 dark:text-emerald-300">
                                                <ImageIcon className="size-4" />
                                                2. OpenRouter AI Thumbnail Image Engine (1280×769)
                                            </p>
                                            <Badge className="bg-emerald-600 text-[10px] text-white">Lowest-Cost First · Dual-Modality</Badge>
                                        </div>

                                        {form.data.image_model === 'built_in_studio' && (
                                            <div className="flex items-start gap-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-2.5 text-xs text-amber-800 dark:text-amber-200">
                                                <AlertTriangle className="mt-0.5 size-4 shrink-0 text-amber-500" />
                                                <span>
                                                    <strong>Static GD Template Selected:</strong> Choose a real OpenRouter AI image model like{' '}
                                                    <code className="font-mono">black-forest-labs/flux.2-klein-4b</code> (~$0.014/img) so sellers
                                                    receive genuine AI-generated thumbnails.
                                                </span>
                                            </div>
                                        )}

                                        <div className="grid gap-4 sm:grid-cols-2">
                                            <div className="space-y-1.5">
                                                <Label htmlFor="image-model">Primary Lowest-Cost AI Image Model</Label>
                                                <select
                                                    id="image-model"
                                                    value={
                                                        aiSettings.curated_image_models.some((m) => m.id === form.data.image_model)
                                                            ? form.data.image_model
                                                            : '__custom__'
                                                    }
                                                    onChange={(e) => {
                                                        if (e.target.value !== '__custom__') {
                                                            form.setData('image_model', e.target.value);
                                                        }
                                                    }}
                                                    className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                                >
                                                    {aiSettings.curated_image_models.map((m) => (
                                                        <option key={m.id} value={m.id}>
                                                            {m.label}
                                                        </option>
                                                    ))}
                                                    <option value="__custom__">Custom OpenRouter Image Model Slug</option>
                                                </select>
                                                <Input
                                                    value={form.data.image_model}
                                                    onChange={(e) => form.setData('image_model', e.target.value)}
                                                    placeholder="black-forest-labs/flux.2-klein-4b"
                                                    className="font-mono text-xs"
                                                />
                                            </div>

                                            <div className="space-y-1.5">
                                                <Label htmlFor="fallback-image-model">Automatic Fallback AI Image Model</Label>
                                                <select
                                                    id="fallback-image-model"
                                                    value={
                                                        form.data.fallback_image_model === ''
                                                            ? '__none__'
                                                            : aiSettings.curated_image_models.some(
                                                                    (m) => m.id === form.data.fallback_image_model,
                                                                )
                                                              ? form.data.fallback_image_model
                                                              : '__custom__'
                                                    }
                                                    onChange={(e) => {
                                                        if (e.target.value === '__none__') {
                                                            form.setData('fallback_image_model', '');
                                                        } else if (e.target.value !== '__custom__') {
                                                            form.setData('fallback_image_model', e.target.value);
                                                        }
                                                    }}
                                                    className="border-input bg-background h-10 w-full rounded-md border px-3 text-xs"
                                                >
                                                    <option value="__none__">None (Primary Only)</option>
                                                    {aiSettings.curated_image_models
                                                        .filter((m) => m.id !== 'built_in_studio')
                                                        .map((m) => (
                                                            <option key={m.id} value={m.id}>
                                                                {m.label}
                                                            </option>
                                                        ))}
                                                    <option value="__custom__">Custom Fallback Image Model Slug</option>
                                                </select>
                                                <Input
                                                    value={form.data.fallback_image_model}
                                                    onChange={(e) => form.setData('fallback_image_model', e.target.value)}
                                                    placeholder="google/gemini-2.5-flash-image"
                                                    className="font-mono text-xs"
                                                />
                                            </div>
                                        </div>

                                        <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                                            <p className="text-muted-foreground text-[11px]">
                                                Auto-detects <code className="font-mono">modalities: [&apos;image&apos;]</code> for FLUX/diffusion &amp;{' '}
                                                <code className="font-mono">[&apos;image&apos;,&apos;text&apos;]</code> for Gemini/GPT-Image with
                                                automatic failover.
                                            </p>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="outline"
                                                disabled={testingImage || !aiSettings.has_api_key || form.data.image_model === 'built_in_studio'}
                                                onClick={testImageModel}
                                            >
                                                <Wand2 className={`size-3.5 ${testingImage ? 'animate-spin' : ''}`} />
                                                {testingImage ? 'Generating Live AI Probe...' : 'Test AI Image Model'}
                                            </Button>
                                        </div>

                                        {aiSettings.last_image_verified_at && aiSettings.last_image_verified_model && (
                                            <p className="text-[11px] font-medium text-emerald-700 dark:text-emerald-300">
                                                ✓ Last verified live AI image: <code className="font-mono">{aiSettings.last_image_verified_model}</code>{' '}
                                                at {new Date(aiSettings.last_image_verified_at).toLocaleString()}
                                            </p>
                                        )}
                                    </div>

                                    {/* Autonomous AI Creative Mode Notice (No Fixed Temperature!) */}
                                    <div className="flex items-start gap-3 rounded-xl border border-indigo-500/30 bg-indigo-500/8 p-3.5 text-xs">
                                        <Sparkles className="mt-0.5 size-4 shrink-0 text-indigo-500" />
                                        <div>
                                            <p className="font-semibold text-indigo-900 dark:text-indigo-200">
                                                Autonomous AI Creative Sampling Active (Zero Fixed Temperature)
                                            </p>
                                            <p className="text-muted-foreground mt-0.5">
                                                Fixed temperature overrides have been removed. Each OpenRouter model autonomously optimizes its own
                                                creative sampling, lighting, composition, and visual color harmony based on the seller&apos;s voice
                                                brief and gig category.
                                            </p>
                                        </div>
                                    </div>

                                    {/* Quotas & Token Cap */}
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="daily-limit">Daily Blueprint Limit / Seller</Label>
                                            <Input
                                                id="daily-limit"
                                                type="number"
                                                min={1}
                                                max={200}
                                                value={form.data.daily_limit_per_seller}
                                                onChange={(e) => form.setData('daily_limit_per_seller', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="daily-image-limit">Daily AI Image Limit / Seller</Label>
                                            <Input
                                                id="daily-image-limit"
                                                type="number"
                                                min={1}
                                                max={200}
                                                value={form.data.daily_image_limit_per_seller}
                                                onChange={(e) => form.setData('daily_image_limit_per_seller', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="max-tokens">Max Text Output Tokens</Label>
                                            <Input
                                                id="max-tokens"
                                                type="number"
                                                min={800}
                                                max={8000}
                                                value={form.data.max_tokens}
                                                onChange={(e) => form.setData('max_tokens', Number(e.target.value))}
                                            />
                                        </div>
                                    </div>

                                    <label className="bg-muted/30 flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 text-xs">
                                        <Checkbox
                                            checked={form.data.allow_builtin_fallback}
                                            onCheckedChange={(v) => form.setData('allow_builtin_fallback', Boolean(v))}
                                            className="mt-0.5"
                                        />
                                        <div>
                                            <span className="font-semibold">Allow Emergency Offline Fallback</span>
                                            <p className="text-muted-foreground mt-0.5">
                                                When enabled, Mitlance falls back to its built-in studio ONLY if OpenRouter has downtime or no API
                                                key is set, and transparently shows any image error. Uncheck for strict OpenRouter-AI-only execution.
                                            </p>
                                        </div>
                                    </label>

                                    <div className="space-y-1.5">
                                        <Label htmlFor="guardrails">Platform System Prompt Guardrails</Label>
                                        <Textarea
                                            id="guardrails"
                                            rows={3}
                                            value={form.data.system_guardrails}
                                            onChange={(e) => form.setData('system_guardrails', e.target.value)}
                                        />
                                    </div>

                                    <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            disabled={testing || !aiSettings.has_api_key}
                                            onClick={testOpenRouter}
                                        >
                                            <RefreshCw className={`size-4 ${testing ? 'animate-spin' : ''}`} />
                                            {testing ? 'Testing OpenRouter...' : 'Test OpenRouter Key & Credits'}
                                        </Button>

                                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                                            <ShieldCheck className="size-4" />
                                            {form.processing ? 'Encrypting & Saving...' : 'Save AI Agent Settings'}
                                        </Button>
                                    </div>
                                </form>

                                {testResult && (
                                    <div
                                        className={`mt-5 rounded-xl border p-4 text-xs ${
                                            testResult.ok
                                                ? 'border-emerald-500/35 bg-emerald-500/8 text-emerald-900 dark:text-emerald-100'
                                                : 'border-rose-500/35 bg-rose-500/8 text-rose-900 dark:text-rose-100'
                                        }`}
                                    >
                                        {testResult.ok && testResult.account ? (
                                            <div className="space-y-2">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="inline-flex items-center gap-1.5 font-bold">
                                                        <CheckCircle2 className="size-4 text-emerald-500" />
                                                        Verified OpenRouter Key: {testResult.account.label}
                                                    </span>
                                                    <Badge variant="outline">{testResult.account.latency_ms}ms</Badge>
                                                </div>
                                                <div className="grid gap-2 sm:grid-cols-3">
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Usage</p>
                                                        <p className="font-display font-bold">${testResult.account.usage_usd.toFixed(4)}</p>
                                                    </div>
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Remaining Credit</p>
                                                        <p className="font-display font-bold">
                                                            {testResult.account.remaining_usd !== null
                                                                ? `$${testResult.account.remaining_usd.toFixed(4)}`
                                                                : 'Unlimited / Pay-as-you-go'}
                                                        </p>
                                                    </div>
                                                    <div className="bg-background/70 rounded-lg border p-2.5">
                                                        <p className="text-muted-foreground text-[11px]">Tier</p>
                                                        <p className="font-semibold">
                                                            {testResult.account.is_free_tier ? 'Free Tier' : 'Paid Production'}
                                                        </p>
                                                    </div>
                                                </div>
                                            </div>
                                        ) : (
                                            <p className="inline-flex items-center gap-2 font-semibold">
                                                <XCircle className="size-4 text-rose-500" />
                                                {testResult.message ?? 'OpenRouter verification failed.'}
                                            </p>
                                        )}
                                    </div>
                                )}

                                {imageTestResult && (
                                    <div
                                        className={`mt-4 rounded-xl border p-4 text-xs ${
                                            imageTestResult.ok
                                                ? 'border-emerald-500/35 bg-emerald-500/8 text-emerald-900 dark:text-emerald-100'
                                                : 'border-rose-500/35 bg-rose-500/8 text-rose-900 dark:text-rose-100'
                                        }`}
                                    >
                                        {imageTestResult.ok && imageTestResult.image ? (
                                            <div className="space-y-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span className="inline-flex items-center gap-1.5 font-bold">
                                                        <CheckCircle2 className="size-4 text-emerald-500" />
                                                        Live AI Image Verified: <code className="font-mono">{imageTestResult.image.model}</code>
                                                    </span>
                                                    <div className="flex gap-1.5">
                                                        <Badge variant="outline">{imageTestResult.image.latency_ms}ms</Badge>
                                                        <Badge variant="outline">~${imageTestResult.image.estimated_cost_usd.toFixed(4)}</Badge>
                                                    </div>
                                                </div>
                                                <img
                                                    src={imageTestResult.image.preview_data_uri}
                                                    alt="OpenRouter Live AI Thumbnail Probe"
                                                    className="aspect-[1280/769] w-full max-w-md rounded-lg border object-cover shadow-sm"
                                                />
                                            </div>
                                        ) : (
                                            <p className="inline-flex items-center gap-2 font-semibold">
                                                <XCircle className="size-4 text-rose-500" />
                                                {imageTestResult.message ?? 'AI Image Model verification failed.'}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </CardContent>
                        </Card>
                    </div>

                    {/* Right: Mathematical Algorithm Specification & Security Guarantees */}
                    <div className="space-y-6 lg:col-span-5">
                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <Cpu className="text-brand-500 size-4" />
                                    7-Pillar Mathematical Scoring Engine
                                </CardTitle>
                                <CardDescription>
                                    100% deterministic server-side scoring benchmarked against live Mitlance category listings.
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="divide-y rounded-lg border text-xs">
                                {SCORING_PILLARS.map((p) => (
                                    <div key={p.name} className="p-3">
                                        <div className="flex items-center justify-between gap-2">
                                            <span className="font-semibold">{p.name}</span>
                                            <Badge variant="secondary" className="font-mono">
                                                {p.weight}
                                            </Badge>
                                        </div>
                                        <p className="text-muted-foreground mt-0.5 text-[11px]">{p.formula}</p>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>

                        <Card>
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-base">
                                    <ShieldCheck className="size-4 text-emerald-500" />
                                    Zero-Loophole AI &amp; Voice Image Guardrails
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-xs">
                                {[
                                    'Real OpenRouter Dual-Modality AI Imaging: Automatically routes pure diffusion (FLUX) with ["image"] and multimodal models (Gemini / GPT-Image) with ["image","text"] + automatic failover.',
                                    'Bilingual Voice Art Director: Distills Bengali (bn-BD) and English voice instructions into agency-grade 16:9 visual prompts while stripping off-platform contacts & prompt injections.',
                                    'Never Auto-Publishes: AI conversions strictly create Draft Gigs (Steps 1–4); sellers must complete Originality, KYC/Tax & Admin Moderation.',
                                    'SSRF-Protected Image Pipeline: Remote image URLs must resolve to public HTTPS IPs (RFC1918/loopback rejected), under 8MB, and pass real raster magic-byte & aspect-crop normalization.',
                                    'Cost Governance: Per-seller daily blueprint & AI image quotas + write throttle + max_tokens cap + automatic primary-to-fallback failover.',
                                ].map((line) => (
                                    <div key={line} className="flex items-start gap-2">
                                        <Sparkles className="mt-0.5 size-3.5 shrink-0 text-emerald-500" />
                                        <span className="text-muted-foreground leading-relaxed">{line}</span>
                                    </div>
                                ))}
                            </CardContent>
                        </Card>
                    </div>
                </div>

                {/* Recent AI Generations Audit Log */}
                <Card>
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 text-lg">
                            <Activity className="text-brand-500 size-5" />
                            Recent AI Gig &amp; Thumbnail Telemetry
                        </CardTitle>
                        <CardDescription>Auditable history of seller blueprints, real OpenRouter AI thumbnails, voice briefs, and draft conversions.</CardDescription>
                    </CardHeader>
                    <CardContent>
                        {recentGenerations.length > 0 ? (
                            <div className="divide-y rounded-lg border text-xs">
                                {recentGenerations.map((g) => (
                                    <div key={g.id} className="flex flex-col justify-between gap-2 p-3.5 sm:flex-row sm:items-center">
                                        <div className="space-y-0.5">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <Bot className="size-3.5 text-indigo-500" />
                                                <span className="font-semibold">{g.title}</span>
                                                <Badge variant="outline" className="uppercase">
                                                    v{g.version_number} · {g.mode}
                                                </Badge>
                                                {g.image_provider === 'openrouter_ai' ? (
                                                    <Badge className="bg-emerald-600/15 text-emerald-700 dark:text-emerald-300">
                                                        AI Image: {g.image_model_used}
                                                    </Badge>
                                                ) : (
                                                    <Badge variant="secondary">GD Fallback</Badge>
                                                )}
                                                {g.has_voice_brief && (
                                                    <Badge variant="outline" className="gap-1 text-indigo-600 dark:text-indigo-300">
                                                        <Mic className="size-3" /> Voice
                                                    </Badge>
                                                )}
                                                {g.converted_gig_id && (
                                                    <Badge className="bg-emerald-600 text-white">Draft Gig #{g.converted_gig_id}</Badge>
                                                )}
                                                {g.status === 'failed' && <Badge variant="destructive">Failed</Badge>}
                                            </div>
                                            <p className="text-muted-foreground">
                                                {g.seller_name} ({g.seller_email}) · <span className="font-mono">{g.model_used}</span> ·{' '}
                                                {g.latency_ms}ms · {g.tokens} tok (${g.estimated_cost_usd.toFixed(5)})
                                            </p>
                                            {g.error_message && <p className="text-rose-500">{g.error_message}</p>}
                                            {g.image_error && <p className="text-amber-600 dark:text-amber-400">Image fallback note: {g.image_error}</p>}
                                        </div>
                                        <div className="text-right">
                                            {g.status !== 'failed' && (
                                                <p className="font-display text-sm font-extrabold text-indigo-600 dark:text-indigo-400">
                                                    {g.score_total.toFixed(1)} / 100 ({g.score_grade})
                                                </p>
                                            )}
                                            <p className="text-muted-foreground text-[11px]">
                                                {g.created_at ? new Date(g.created_at).toLocaleString() : ''}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        ) : (
                            <p className="text-muted-foreground py-8 text-center text-sm">No seller AI Gig generations recorded yet.</p>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}
