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
    Bot,
    CheckCircle2,
    Cpu,
    KeyRound,
    RefreshCw,
    ShieldCheck,
    Sparkles,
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
    allow_builtin_fallback: boolean;
    daily_limit_per_seller: number;
    max_tokens: number;
    temperature: number;
    system_guardrails: string;
    last_verified_at: string | null;
    last_verified_label: string | null;
    is_openrouter_configured: boolean;
    is_ready: boolean;
    curated_text_models: CuratedModel[];
    curated_image_models: CuratedModel[];
}

interface AiStats {
    total_generations: number;
    today_generations: number;
    converted_count: number;
    failed_count: number;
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
    title: string;
    score_total: number;
    score_grade: string;
    tokens: number;
    estimated_cost_usd: number;
    latency_ms: number;
    converted_gig_id: number | null;
    error_message: string | null;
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
    { name: 'Visual Merchandising', weight: '10%', formula: 'Verified 1280×769 high-DPI cover asset + prompt metadata alignment' },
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

    const form = useForm<{
        enabled: boolean;
        api_key: string;
        clear_api_key: boolean;
        base_url: string;
        primary_model: string;
        fallback_model: string;
        image_model: string;
        allow_builtin_fallback: boolean;
        daily_limit_per_seller: number;
        max_tokens: number;
        temperature: number;
        system_guardrails: string;
    }>({
        enabled: aiSettings.enabled,
        api_key: '',
        clear_api_key: false,
        base_url: aiSettings.base_url,
        primary_model: aiSettings.primary_model,
        fallback_model: aiSettings.fallback_model,
        image_model: aiSettings.image_model,
        allow_builtin_fallback: aiSettings.allow_builtin_fallback,
        daily_limit_per_seller: aiSettings.daily_limit_per_seller,
        max_tokens: aiSettings.max_tokens,
        temperature: aiSettings.temperature,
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

    return (
        <AppLayout breadcrumbs={breadcrumbs} panel="admin">
            <Head title="Mitlance AI Gig Architect — OpenRouter Control Center" />

            <div className="space-y-6 p-6">
                {/* Header */}
                <div className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="font-display text-2xl font-bold tracking-tight">Mitlance AI Gig Architect — OpenRouter Control</h1>
                            {!aiSettings.enabled ? (
                                <Badge variant="destructive">Paused</Badge>
                            ) : aiSettings.is_openrouter_configured ? (
                                <Badge className="bg-emerald-600 text-white">OpenRouter Live Connected</Badge>
                            ) : (
                                <Badge className="bg-indigo-600 text-white">Built-in Studio Fallback</Badge>
                            )}
                        </div>
                        <p className="text-muted-foreground mt-1 text-sm">
                            Super Admin encrypted vault for OpenRouter API credentials, model failover, cover image generation, seller quotas, and
                            mathematical Gig scoring telemetry.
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
                            <p className="text-muted-foreground text-xs font-medium">Draft Gigs Created</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold text-emerald-600 dark:text-emerald-400">
                                {stats.converted_count}
                            </p>
                            <p className="text-muted-foreground mt-1 text-xs">Always saved as Draft (never auto-published)</p>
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
                            <p className="text-muted-foreground text-xs font-medium">OpenRouter Token Spend</p>
                            <p className="font-display mt-1.5 text-2xl font-extrabold">${stats.total_cost_usd.toFixed(4)}</p>
                            <p className="text-muted-foreground mt-1 text-xs">{stats.total_tokens.toLocaleString()} total tokens</p>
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
                                    OpenRouter API Vault &amp; Model Governance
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
                                            <span className="text-sm font-semibold">Enable Mitlance AI Gig Architect for Sellers</span>
                                            <p className="text-muted-foreground text-xs">
                                                Exposes the interactive AI Gig Architect inside Create Gig and{' '}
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

                                    {/* Primary & Fallback Models */}
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="primary-model">Primary OpenRouter Model</Label>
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
                                                placeholder="e.g. anthropic/claude-3.5-sonnet"
                                                className="font-mono text-xs"
                                            />
                                        </div>

                                        <div className="space-y-1.5">
                                            <Label htmlFor="fallback-model">Automatic Failover Model</Label>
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

                                    {/* Cover Image Generation Model */}
                                    <div className="space-y-1.5">
                                        <Label htmlFor="image-model">Cover Image Generation Engine (1280×769)</Label>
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
                                            className="font-mono text-xs"
                                        />
                                    </div>

                                    {/* Quotas & Sampling */}
                                    <div className="grid gap-4 sm:grid-cols-3">
                                        <div className="space-y-1.5">
                                            <Label htmlFor="daily-limit">Daily Limit / Seller</Label>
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
                                            <Label htmlFor="max-tokens">Max Output Tokens</Label>
                                            <Input
                                                id="max-tokens"
                                                type="number"
                                                min={800}
                                                max={8000}
                                                value={form.data.max_tokens}
                                                onChange={(e) => form.setData('max_tokens', Number(e.target.value))}
                                            />
                                        </div>
                                        <div className="space-y-1.5">
                                            <Label htmlFor="temp">Temperature (0.0–1.2)</Label>
                                            <Input
                                                id="temp"
                                                type="number"
                                                step="0.05"
                                                min={0}
                                                max={1.2}
                                                value={form.data.temperature}
                                                onChange={(e) => form.setData('temperature', Number(e.target.value))}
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
                                            <span className="font-semibold">Allow Built-in Structured Studio Fallback</span>
                                            <p className="text-muted-foreground mt-0.5">
                                                If enabled, sellers still get instant market-benchmarked blueprints &amp; 1280×769 covers when no
                                                OpenRouter key is stored or if upstream has downtime. Disable for strict OpenRouter-only execution.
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
                                    Zero-Loophole AI Security Guardrails
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="space-y-2.5 text-xs">
                                {[
                                    'Never Auto-Publishes: AI conversions strictly create Draft Gigs (Steps 1–4); sellers must complete Originality, KYC/Tax & Admin Moderation.',
                                    'XSS & Contact Leak Scrubbing: HTMLPurifier + regex filters automatically strip scripts, emails, URLs, phone numbers & WhatsApp/Telegram.',
                                    'SSRF-Protected Image Pipeline: Remote image URLs must be HTTPS public IPs (RFC1918/loopback rejected) and verified via raster magic bytes.',
                                    'Strict Seller Isolation: All draft, refine, compare, and convert routes enforce ownership (HTTP 403 on cross-account access).',
                                    'Cost Governance: Per-seller daily quota + write throttle + max_tokens cap + automatic primary-to-fallback model failover.',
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
                            Recent AI Gig Architect Telemetry
                        </CardTitle>
                        <CardDescription>Auditable history of seller generations, mathematical scores, models, and draft conversions.</CardDescription>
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
