import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { cn } from '@/lib/utils';
import type { GigWizardData, TaxonomyCategory } from '@/types/gig';
import { useForm } from '@inertiajs/react';
import { ArrowRight, Info, LoaderCircle, Plus, Tag, X } from 'lucide-react';
import { useMemo, useState } from 'react';

const PREFIX = 'I will ';

export function Step1Overview({ gig, taxonomy, popularTags }: { gig: GigWizardData | null; taxonomy: TaxonomyCategory[]; popularTags: string[] }) {
    const initialRest = gig?.title?.startsWith(PREFIX) ? gig.title.slice(PREFIX.length) : (gig?.title ?? '');
    const [titleRest, setTitleRest] = useState(initialRest);
    const [tagInput, setTagInput] = useState('');

    const form = useForm({
        title: gig?.title ?? PREFIX,
        category_id: gig?.category_id ?? ('' as number | ''),
        subcategory_id: gig?.subcategory_id ?? ('' as number | ''),
        service_type_id: gig?.service_type_id ?? (null as number | null),
        metadata: (gig?.metadata ?? {}) as Record<number, number[]>,
        tags: gig?.tags ?? ([] as string[]),
    });

    const selectedCategory = useMemo(() => taxonomy.find((c) => c.id === Number(form.data.category_id)) ?? null, [taxonomy, form.data.category_id]);

    const selectedSubcategory = useMemo(
        () => selectedCategory?.subcategories.find((s) => s.id === Number(form.data.subcategory_id)) ?? null,
        [selectedCategory, form.data.subcategory_id],
    );

    const handleTitleChange = (raw: string) => {
        // Strip if user accidentally pastes "I will " at start
        const cleaned = raw.replace(/^i will\s+/i, '').slice(0, 80 - PREFIX.length);
        setTitleRest(cleaned);
        form.setData('title', `${PREFIX}${cleaned}`);
    };

    const addTag = (raw: string) => {
        const clean = raw
            .replace(/[^a-zA-Z0-9 ]/g, '')
            .trim()
            .slice(0, 20);
        if (clean.length < 2 || form.data.tags.length >= 5) return;
        if (form.data.tags.some((t) => t.toLowerCase() === clean.toLowerCase())) return;
        form.setData('tags', [...form.data.tags, clean]);
        setTagInput('');
    };

    const toggleMetadataOption = (attrId: number, optionId: number, type: 'single' | 'multi', max: number) => {
        const current = form.data.metadata[attrId] ?? [];
        let next: number[];

        if (type === 'single') {
            next = current.includes(optionId) ? [] : [optionId];
        } else if (current.includes(optionId)) {
            next = current.filter((id) => id !== optionId);
        } else {
            if (current.length >= max) return;
            next = [...current, optionId];
        }

        form.setData('metadata', { ...form.data.metadata, [attrId]: next });
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        if (gig) {
            form.put(route('seller.gigs.update.step1', gig.id));
        } else {
            form.post(route('seller.gigs.store.step1'));
        }
    };

    const totalLen = PREFIX.length + titleRest.trim().length;

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Gig Overview</CardTitle>
                    <CardDescription>Craft a keyword-rich title, choose your category, and configure discovery metadata.</CardDescription>
                </CardHeader>
                <CardContent className="space-y-6">
                    {/* Gig Title with locked prefix */}
                    <div className="space-y-2">
                        <div className="flex items-center justify-between">
                            <Label htmlFor="gig_title">Gig Title</Label>
                            <span
                                className={cn(
                                    'font-mono text-xs',
                                    totalLen >= 15 && totalLen <= 80 ? 'text-emerald-600 dark:text-emerald-400' : 'text-muted-foreground',
                                )}
                            >
                                {totalLen} / 80 chars
                            </span>
                        </div>
                        <div className="border-input focus-within:ring-ring flex items-center overflow-hidden rounded-lg border focus-within:ring-2">
                            <span className="bg-muted text-foreground border-r px-3 py-2.5 text-sm font-semibold select-none">I will</span>
                            <input
                                id="gig_title"
                                type="text"
                                value={titleRest}
                                onChange={(e) => handleTitleChange(e.target.value)}
                                maxLength={80 - PREFIX.length}
                                placeholder="architect and build a production Laravel + React SaaS"
                                className="bg-background placeholder:text-muted-foreground flex-1 px-3 py-2.5 text-sm focus:outline-hidden"
                            />
                        </div>
                        <p className="text-muted-foreground flex items-center gap-1.5 text-xs">
                            <Info className="text-brand-500 size-3.5" />
                            Include your main search keyword. Minimum 15 characters; no URLs, emails, or phone numbers.
                        </p>
                        <InputError message={form.errors.title} />
                    </div>

                    {/* Category -> Subcategory -> Service Type */}
                    <div className="grid gap-4 sm:grid-cols-3">
                        <div className="grid gap-1.5">
                            <Label>Category</Label>
                            <Select
                                value={form.data.category_id ? String(form.data.category_id) : ''}
                                onValueChange={(v) => {
                                    form.setData((prev) => ({
                                        ...prev,
                                        category_id: Number(v),
                                        subcategory_id: '',
                                        service_type_id: null,
                                        metadata: {},
                                    }));
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select category" />
                                </SelectTrigger>
                                <SelectContent>
                                    {taxonomy.map((cat) => (
                                        <SelectItem key={cat.id} value={String(cat.id)}>
                                            {cat.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.category_id} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label>Subcategory</Label>
                            <Select
                                disabled={!selectedCategory}
                                value={form.data.subcategory_id ? String(form.data.subcategory_id) : ''}
                                onValueChange={(v) => {
                                    form.setData((prev) => ({
                                        ...prev,
                                        subcategory_id: Number(v),
                                        service_type_id: null,
                                        metadata: {},
                                    }));
                                }}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select subcategory" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(selectedCategory?.subcategories ?? []).map((sub) => (
                                        <SelectItem key={sub.id} value={String(sub.id)}>
                                            {sub.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.subcategory_id} />
                        </div>

                        <div className="grid gap-1.5">
                            <Label>Service Type {selectedSubcategory?.service_type_required ? '*' : '(Optional)'}</Label>
                            <Select
                                disabled={!selectedSubcategory || selectedSubcategory.service_types.length === 0}
                                value={form.data.service_type_id ? String(form.data.service_type_id) : ''}
                                onValueChange={(v) => form.setData('service_type_id', Number(v))}
                            >
                                <SelectTrigger>
                                    <SelectValue placeholder="Select service type" />
                                </SelectTrigger>
                                <SelectContent>
                                    {(selectedSubcategory?.service_types ?? []).map((srv) => (
                                        <SelectItem key={srv.id} value={String(srv.id)}>
                                            {srv.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <InputError message={form.errors.service_type_id} />
                        </div>
                    </div>

                    {/* Dynamic Subcategory Metadata */}
                    {selectedSubcategory && selectedSubcategory.metadata_attributes.length > 0 && (
                        <div className="border-border/70 bg-muted/20 space-y-4 rounded-xl border p-4">
                            <div>
                                <p className="text-sm font-semibold">Gig Metadata</p>
                                <p className="text-muted-foreground text-xs">
                                    Attributes specific to {selectedSubcategory.name} that buyers filter by.
                                </p>
                            </div>

                            <div className="grid gap-4 md:grid-cols-2">
                                {selectedSubcategory.metadata_attributes.map((attr) => {
                                    const selected = form.data.metadata[attr.id] ?? [];
                                    const errKey = `metadata.${attr.id}` as keyof typeof form.errors;

                                    return (
                                        <div key={attr.id} className="space-y-2">
                                            <div className="flex items-center justify-between text-xs">
                                                <span className="font-semibold">
                                                    {attr.name} {attr.is_required ? '*' : ''}
                                                </span>
                                                <span className="text-muted-foreground">
                                                    {attr.selection_type === 'single' ? 'Pick 1' : `${selected.length} / ${attr.max_selections} max`}
                                                </span>
                                            </div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {attr.options.map((opt) => {
                                                    const active = selected.includes(opt.id);
                                                    return (
                                                        <button
                                                            key={opt.id}
                                                            type="button"
                                                            onClick={() =>
                                                                toggleMetadataOption(attr.id, opt.id, attr.selection_type, attr.max_selections)
                                                            }
                                                            className={cn(
                                                                'rounded-lg border px-2.5 py-1 text-xs font-medium transition',
                                                                active
                                                                    ? 'border-brand-500 bg-brand-600 text-white'
                                                                    : 'border-border bg-background hover:border-brand-500/40',
                                                            )}
                                                        >
                                                            {opt.label}
                                                        </button>
                                                    );
                                                })}
                                            </div>
                                            <InputError message={form.errors[errKey]} />
                                        </div>
                                    );
                                })}
                            </div>
                        </div>
                    )}

                    {/* Search Tags (up to 5) */}
                    <div className="space-y-2.5">
                        <div className="flex items-center justify-between">
                            <Label htmlFor="tag_input" className="flex items-center gap-1.5">
                                <Tag className="text-brand-500 size-4" />
                                Search Tags ({form.data.tags.length} / 5)
                            </Label>
                            <span className="text-muted-foreground text-xs">Use all 5 tags for best search visibility</span>
                        </div>

                        <div className="flex gap-2">
                            <Input
                                id="tag_input"
                                value={tagInput}
                                disabled={form.data.tags.length >= 5}
                                onChange={(e) => setTagInput(e.target.value)}
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' || e.key === ',') {
                                        e.preventDefault();
                                        addTag(tagInput);
                                    }
                                }}
                                placeholder={form.data.tags.length >= 5 ? 'Maximum 5 tags added' : 'Type a tag and press Enter...'}
                            />
                            <Button
                                type="button"
                                variant="outline"
                                disabled={form.data.tags.length >= 5 || tagInput.trim().length < 2}
                                onClick={() => addTag(tagInput)}
                            >
                                <Plus className="size-4" /> Add
                            </Button>
                        </div>

                        {form.data.tags.length > 0 && (
                            <div className="flex flex-wrap gap-2">
                                {form.data.tags.map((tag) => (
                                    <Badge key={tag} className="bg-brand-500/12 text-brand-700 dark:text-brand-300 gap-1.5 border-0 px-3 py-1">
                                        {tag}
                                        <button
                                            type="button"
                                            onClick={() =>
                                                form.setData(
                                                    'tags',
                                                    form.data.tags.filter((t) => t !== tag),
                                                )
                                            }
                                        >
                                            <X className="size-3" />
                                        </button>
                                    </Badge>
                                ))}
                            </div>
                        )}

                        <div className="flex flex-wrap items-center gap-1.5 pt-1 text-xs">
                            <span className="text-muted-foreground">Suggestions:</span>
                            {popularTags
                                .filter((pt) => !form.data.tags.some((t) => t.toLowerCase() === pt.toLowerCase()))
                                .slice(0, 6)
                                .map((pt) => (
                                    <button
                                        key={pt}
                                        type="button"
                                        disabled={form.data.tags.length >= 5}
                                        onClick={() => addTag(pt)}
                                        className="border-border hover:border-brand-500/50 text-muted-foreground hover:text-foreground rounded-full border px-2.5 py-0.5 transition disabled:opacity-40"
                                    >
                                        + {pt}
                                    </button>
                                ))}
                        </div>
                        <InputError message={form.errors.tags || (form.errors as Record<string, string | undefined>)['tags.0']} />
                    </div>

                    <div className="flex justify-end border-t pt-4">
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
