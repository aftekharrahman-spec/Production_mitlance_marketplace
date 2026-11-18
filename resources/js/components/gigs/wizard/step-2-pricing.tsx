import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { ExtraType, GigExtraData, GigPackageData, GigWizardData, PackageFeatureTemplate, PackageTier } from '@/types/gig';
import { useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ArrowRight, LoaderCircle, Plus, Trash2, Zap } from 'lucide-react';

const tiers: { key: PackageTier; label: string; defaults: GigPackageData }[] = [
    {
        key: 'basic',
        label: 'Basic',
        defaults: {
            name: 'Starter Package',
            description: 'Essential core deliverable',
            delivery_days: 3,
            revisions: 2,
            price_dollars: 25,
            features: {},
        },
    },
    {
        key: 'standard',
        label: 'Standard',
        defaults: {
            name: 'Standard Package',
            description: 'Complete solution with extras',
            delivery_days: 5,
            revisions: 5,
            price_dollars: 75,
            features: {},
        },
    },
    {
        key: 'premium',
        label: 'Premium',
        defaults: {
            name: 'Pro Package',
            description: 'Full-scale priority delivery',
            delivery_days: 7,
            revisions: null,
            price_dollars: 150,
            features: {},
        },
    },
];

const extraPresets: { type: ExtraType; title: string; price: number; days: number }[] = [
    { type: 'extra_fast_delivery', title: 'Extra Fast Delivery', price: 25, days: -2 },
    { type: 'additional_revision', title: 'Additional Revision', price: 15, days: 1 },
    { type: 'source_files', title: 'Editable Source Files', price: 30, days: 0 },
    { type: 'commercial_use', title: 'Commercial Use License', price: 45, days: 0 },
];

export function Step2Pricing({
    gig,
    featureTemplates,
    onBack,
}: {
    gig: GigWizardData;
    featureTemplates: PackageFeatureTemplate[];
    onBack: () => void;
}) {
    const initialPackages: Record<PackageTier, GigPackageData> = {
        basic: gig.packages.basic ?? tiers[0].defaults,
        standard: gig.packages.standard ?? tiers[1].defaults,
        premium: gig.packages.premium ?? tiers[2].defaults,
    };

    const form = useForm({
        has_three_packages: gig.has_three_packages ?? true,
        packages: initialPackages,
        extras: gig.extras ?? ([] as GigExtraData[]),
    });

    const visibleTiers = form.data.has_three_packages ? tiers : [tiers[0]];

    const updatePkg = <K extends keyof GigPackageData>(tier: PackageTier, field: K, value: GigPackageData[K]) => {
        form.setData('packages', {
            ...form.data.packages,
            [tier]: { ...form.data.packages[tier], [field]: value },
        });
    };

    const updateFeature = (tier: PackageTier, key: string, value: boolean | number) => {
        const pkg = form.data.packages[tier];
        updatePkg(tier, 'features', { ...(pkg.features ?? {}), [key]: value });
    };

    const addExtra = (preset?: (typeof extraPresets)[number]) => {
        if (form.data.extras.length >= 10) return;
        form.setData('extras', [
            ...form.data.extras,
            {
                type: preset?.type ?? 'custom',
                package_tier: null,
                title: preset?.title ?? 'Custom Add-on',
                description: '',
                price_dollars: preset?.price ?? 20,
                extra_days: preset?.days ?? 0,
                is_enabled: true,
            },
        ]);
    };

    const priceOrderWarning =
        form.data.has_three_packages &&
        (form.data.packages.standard.price_dollars < form.data.packages.basic.price_dollars ||
            form.data.packages.premium.price_dollars < form.data.packages.standard.price_dollars);

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('seller.gigs.update.step2', gig.id));
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader className="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                    <div>
                        <CardTitle>Scope &amp; Pricing</CardTitle>
                        <CardDescription>Offer 3 structured tiers or a single starter package (minimum $5 USD).</CardDescription>
                    </div>
                    <div className="bg-muted/40 flex items-center gap-3 rounded-xl border px-3.5 py-2">
                        <Label htmlFor="three-pkgs" className="cursor-pointer text-xs font-semibold">
                            3-Package Mode
                        </Label>
                        <Switch
                            id="three-pkgs"
                            checked={form.data.has_three_packages}
                            onCheckedChange={(v) => form.setData('has_three_packages', v)}
                        />
                    </div>
                </CardHeader>

                <CardContent className="space-y-6">
                    {priceOrderWarning && (
                        <div className="flex items-center gap-2 rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-2.5 text-xs font-medium text-amber-700 dark:text-amber-300">
                            <AlertTriangle className="size-4 shrink-0" />
                            Prices must increase across tiers (Basic ≤ Standard ≤ Premium).
                        </div>
                    )}

                    <div className={`grid gap-4 ${form.data.has_three_packages ? 'md:grid-cols-3' : 'max-w-lg'}`}>
                        {visibleTiers.map((t) => {
                            const pkg = form.data.packages[t.key];
                            const errPrefix = `packages.${t.key}`;
                            const errorsRecord = form.errors as Record<string, string | undefined>;

                            return (
                                <div key={t.key} className="border-border/80 bg-muted/15 flex flex-col gap-3 rounded-2xl border p-4">
                                    <div className="flex items-center justify-between">
                                        <Badge variant={t.key === 'standard' ? 'default' : 'secondary'}>{t.label}</Badge>
                                        <span className="font-display text-lg font-bold text-emerald-600 dark:text-emerald-400">
                                            ${pkg.price_dollars}
                                        </span>
                                    </div>

                                    <div className="grid gap-1">
                                        <Label className="text-xs">Package Name (≤ 35)</Label>
                                        <Input maxLength={35} value={pkg.name} onChange={(e) => updatePkg(t.key, 'name', e.target.value)} />
                                        <InputError message={errorsRecord[`${errPrefix}.name`]} />
                                    </div>

                                    <div className="grid gap-1">
                                        <Label className="text-xs">What&apos;s Included (≤ 100)</Label>
                                        <Textarea
                                            rows={2}
                                            maxLength={100}
                                            value={pkg.description}
                                            onChange={(e) => updatePkg(t.key, 'description', e.target.value)}
                                        />
                                        <InputError message={errorsRecord[`${errPrefix}.description`]} />
                                    </div>

                                    <div className="grid grid-cols-2 gap-2">
                                        <div className="grid gap-1">
                                            <Label className="text-xs">Delivery (Days)</Label>
                                            <Input
                                                type="number"
                                                min={1}
                                                max={90}
                                                value={pkg.delivery_days}
                                                onChange={(e) => updatePkg(t.key, 'delivery_days', Math.max(1, Number(e.target.value) || 1))}
                                            />
                                        </div>

                                        <div className="grid gap-1">
                                            <Label className="text-xs">Revisions</Label>
                                            <Select
                                                value={pkg.revisions === null ? 'unlimited' : String(pkg.revisions)}
                                                onValueChange={(v) => updatePkg(t.key, 'revisions', v === 'unlimited' ? null : Number(v))}
                                            >
                                                <SelectTrigger>
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {[0, 1, 2, 3, 4, 5, 7, 10].map((n) => (
                                                        <SelectItem key={n} value={String(n)}>
                                                            {n}
                                                        </SelectItem>
                                                    ))}
                                                    <SelectItem value="unlimited">Unlimited</SelectItem>
                                                </SelectContent>
                                            </Select>
                                        </div>
                                    </div>

                                    {/* Subcategory Features */}
                                    {featureTemplates.length > 0 && (
                                        <div className="border-border/60 space-y-2 border-t pt-3">
                                            <p className="text-muted-foreground text-[11px] font-semibold uppercase">Deliverables</p>
                                            {featureTemplates.map((feat) => {
                                                const val = pkg.features?.[feat.key];
                                                if (feat.value_type === 'boolean') {
                                                    return (
                                                        <label key={feat.key} className="flex cursor-pointer items-center justify-between text-xs">
                                                            <span>{feat.label}</span>
                                                            <Checkbox
                                                                checked={Boolean(val)}
                                                                onCheckedChange={(c) => updateFeature(t.key, feat.key, c === true)}
                                                            />
                                                        </label>
                                                    );
                                                }
                                                return (
                                                    <div key={feat.key} className="flex items-center justify-between gap-2 text-xs">
                                                        <span>{feat.label}</span>
                                                        <Input
                                                            type="number"
                                                            min={0}
                                                            max={feat.max_value ?? 100}
                                                            className="h-7 w-16 text-right"
                                                            value={typeof val === 'number' ? val : 1}
                                                            onChange={(e) => updateFeature(t.key, feat.key, Math.max(0, Number(e.target.value) || 0))}
                                                        />
                                                    </div>
                                                );
                                            })}
                                        </div>
                                    )}

                                    <div className="mt-auto grid gap-1 border-t pt-3">
                                        <Label className="text-xs">Price (USD, min $5)</Label>
                                        <div className="relative">
                                            <span className="text-muted-foreground absolute top-1/2 left-3 -translate-y-1/2 text-sm">$</span>
                                            <Input
                                                type="number"
                                                min={5}
                                                max={10000}
                                                className="pl-7 font-semibold"
                                                value={pkg.price_dollars}
                                                onChange={(e) => updatePkg(t.key, 'price_dollars', Math.max(5, Number(e.target.value) || 5))}
                                            />
                                        </div>
                                        <InputError message={errorsRecord[`${errPrefix}.price_dollars`]} />
                                    </div>
                                </div>
                            );
                        })}
                    </div>

                    {/* Gig Extras */}
                    <div className="border-border/70 space-y-3 rounded-2xl border p-4">
                        <div className="flex flex-col justify-between gap-2 sm:flex-row sm:items-center">
                            <div>
                                <p className="flex items-center gap-1.5 text-sm font-semibold">
                                    <Zap className="size-4 text-amber-500" />
                                    Gig Extras ({form.data.extras.length} / 10)
                                </p>
                                <p className="text-muted-foreground text-xs">Optional paid upgrades buyers can add at checkout.</p>
                            </div>
                            <div className="flex flex-wrap gap-1.5">
                                {extraPresets.map((preset) => (
                                    <Button
                                        key={preset.type}
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        disabled={form.data.extras.length >= 10}
                                        onClick={() => addExtra(preset)}
                                    >
                                        + {preset.title}
                                    </Button>
                                ))}
                                <Button
                                    type="button"
                                    size="sm"
                                    variant="secondary"
                                    disabled={form.data.extras.length >= 10}
                                    onClick={() => addExtra()}
                                >
                                    <Plus className="size-3.5" /> Custom
                                </Button>
                            </div>
                        </div>

                        {form.data.extras.length > 0 && (
                            <div className="space-y-2.5 pt-1">
                                {form.data.extras.map((extra, idx) => (
                                    <div key={idx} className="bg-muted/25 grid gap-2 rounded-xl border p-3 sm:grid-cols-12 sm:items-center">
                                        <div className="sm:col-span-5">
                                            <Input
                                                maxLength={40}
                                                placeholder="Extra title"
                                                value={extra.title}
                                                onChange={(e) => {
                                                    const copy = [...form.data.extras];
                                                    copy[idx] = { ...copy[idx], title: e.target.value };
                                                    form.setData('extras', copy);
                                                }}
                                            />
                                        </div>
                                        <div className="sm:col-span-3">
                                            <div className="relative">
                                                <span className="text-muted-foreground absolute top-1/2 left-2.5 -translate-y-1/2 text-xs">$</span>
                                                <Input
                                                    type="number"
                                                    min={5}
                                                    max={2000}
                                                    className="pl-6"
                                                    value={extra.price_dollars}
                                                    onChange={(e) => {
                                                        const copy = [...form.data.extras];
                                                        copy[idx] = { ...copy[idx], price_dollars: Math.max(5, Number(e.target.value) || 5) };
                                                        form.setData('extras', copy);
                                                    }}
                                                />
                                            </div>
                                        </div>
                                        <div className="sm:col-span-3">
                                            <Input
                                                type="number"
                                                min={-30}
                                                max={30}
                                                value={extra.extra_days}
                                                onChange={(e) => {
                                                    const copy = [...form.data.extras];
                                                    copy[idx] = { ...copy[idx], extra_days: Number(e.target.value) || 0 };
                                                    form.setData('extras', copy);
                                                }}
                                                title="Days offset (negative = faster delivery)"
                                            />
                                        </div>
                                        <div className="flex justify-end sm:col-span-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    form.setData(
                                                        'extras',
                                                        form.data.extras.filter((_, i) => i !== idx),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </div>

                    <div className="flex justify-between border-t pt-4">
                        <Button type="button" variant="outline" onClick={onBack}>
                            <ArrowLeft className="size-4" /> Back
                        </Button>
                        <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 shadow-glow text-white">
                            {form.processing && <LoaderCircle className="size-4 animate-spin" />}
                            Save &amp; Continue
                            <ArrowRight className="size-4" />
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </form>
    );
}
