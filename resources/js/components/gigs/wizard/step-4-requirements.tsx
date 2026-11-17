import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import type { GigRequirementData, GigWizardData, RequirementType } from '@/types/gig';
import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, ClipboardList, LoaderCircle, Plus, Sparkles, Trash2 } from 'lucide-react';

const suggestedTemplates: GigRequirementData[] = [
    {
        question: 'Please describe your business, target audience, and main goals for this project.',
        type: 'free_text',
        options: [],
        allow_multiple: false,
        is_required: true,
    },
    {
        question: 'Attach any brand guidelines, wireframes, or reference files.',
        type: 'file',
        options: [],
        allow_multiple: false,
        is_required: false,
    },
];

export function Step4Requirements({ gig, onBack }: { gig: GigWizardData; onBack: () => void }) {
    const form = useForm({
        requirements: (gig.requirements?.length ? gig.requirements : [suggestedTemplates[0]]) as GigRequirementData[],
    });

    const addQuestion = () => {
        if (form.data.requirements.length >= 15) return;
        form.setData('requirements', [
            ...form.data.requirements,
            { question: '', type: 'free_text', options: [], allow_multiple: false, is_required: true },
        ]);
    };

    const addSuggested = () => {
        const remaining = 15 - form.data.requirements.length;
        if (remaining <= 0) return;
        form.setData('requirements', [...form.data.requirements, ...suggestedTemplates.slice(0, remaining)]);
    };

    const move = (idx: number, dir: -1 | 1) => {
        const target = idx + dir;
        if (target < 0 || target >= form.data.requirements.length) return;
        const copy = [...form.data.requirements];
        [copy[idx], copy[target]] = [copy[target], copy[idx]];
        form.setData('requirements', copy);
    };

    const update = (idx: number, patch: Partial<GigRequirementData>) => {
        const copy = [...form.data.requirements];
        copy[idx] = { ...copy[idx], ...patch };
        form.setData('requirements', copy);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('seller.gigs.update.step4', gig.id));
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader className="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                    <div>
                        <CardTitle className="flex items-center gap-2">
                            <ClipboardList className="text-brand-500 size-5" />
                            Buyer Requirements ({form.data.requirements.length} / 15)
                        </CardTitle>
                        <CardDescription>Questions buyers answer right after checkout before your delivery countdown begins.</CardDescription>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" size="sm" variant="outline" onClick={addSuggested}>
                            <Sparkles className="text-brand-500 size-3.5" /> Add Templates
                        </Button>
                        <Button type="button" size="sm" variant="secondary" disabled={form.data.requirements.length >= 15} onClick={addQuestion}>
                            <Plus className="size-3.5" /> Add Question
                        </Button>
                    </div>
                </CardHeader>

                <CardContent className="space-y-4">
                    {form.data.requirements.length === 0 && (
                        <div className="border-border bg-muted/20 rounded-xl border border-dashed p-6 text-center text-sm">
                            No requirements added yet. Buyers will jump straight into order delivery upon payment unless you add questions.
                        </div>
                    )}

                    {form.data.requirements.map((req, idx) => {
                        const errorsRecord = form.errors as Record<string, string | undefined>;
                        return (
                            <div key={idx} className="border-border/80 bg-muted/15 space-y-3 rounded-2xl border p-4">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <span className="text-muted-foreground text-xs font-semibold">Question #{idx + 1}</span>
                                    <div className="flex items-center gap-3">
                                        <div className="flex items-center gap-2">
                                            <Switch
                                                id={`req-required-${idx}`}
                                                checked={req.is_required}
                                                onCheckedChange={(v) => update(idx, { is_required: v })}
                                            />
                                            <Label htmlFor={`req-required-${idx}`} className="text-xs">
                                                Required
                                            </Label>
                                        </div>
                                        <div className="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7"
                                                disabled={idx === 0}
                                                onClick={() => move(idx, -1)}
                                            >
                                                <ArrowUp className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7"
                                                disabled={idx === form.data.requirements.length - 1}
                                                onClick={() => move(idx, 1)}
                                            >
                                                <ArrowDown className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="text-destructive size-7"
                                                onClick={() =>
                                                    form.setData(
                                                        'requirements',
                                                        form.data.requirements.filter((_, i) => i !== idx),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                </div>

                                <div className="grid gap-3 sm:grid-cols-12">
                                    <div className="sm:col-span-8">
                                        <Textarea
                                            rows={2}
                                            maxLength={400}
                                            placeholder="What info, files, or links do you need before starting?"
                                            value={req.question}
                                            onChange={(e) => update(idx, { question: e.target.value })}
                                        />
                                        <InputError message={errorsRecord[`requirements.${idx}.question`]} />
                                    </div>

                                    <div className="sm:col-span-4">
                                        <Select
                                            value={req.type}
                                            onValueChange={(v) =>
                                                update(idx, {
                                                    type: v as RequirementType,
                                                    options: v === 'multiple_choice' && req.options.length < 2 ? ['', ''] : req.options,
                                                })
                                            }
                                        >
                                            <SelectTrigger>
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                <SelectItem value="free_text">Free Text</SelectItem>
                                                <SelectItem value="multiple_choice">Multiple Choice</SelectItem>
                                                <SelectItem value="file">File / Attachment</SelectItem>
                                                <SelectItem value="url">Link / URL</SelectItem>
                                            </SelectContent>
                                        </Select>
                                    </div>
                                </div>

                                {req.type === 'multiple_choice' && (
                                    <div className="bg-background space-y-2 rounded-xl border p-3">
                                        <div className="flex items-center justify-between">
                                            <span className="text-xs font-semibold">Answer Options</span>
                                            <label className="flex cursor-pointer items-center gap-1.5 text-xs">
                                                <Checkbox
                                                    checked={req.allow_multiple}
                                                    onCheckedChange={(c) => update(idx, { allow_multiple: c === true })}
                                                />
                                                Allow multiple selections
                                            </label>
                                        </div>
                                        {req.options.map((opt, optIdx) => (
                                            <div key={optIdx} className="flex gap-2">
                                                <Input
                                                    maxLength={100}
                                                    placeholder={`Option ${optIdx + 1}`}
                                                    value={opt}
                                                    onChange={(e) => {
                                                        const nextOpts = [...req.options];
                                                        nextOpts[optIdx] = e.target.value;
                                                        update(idx, { options: nextOpts });
                                                    }}
                                                />
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    disabled={req.options.length <= 2}
                                                    onClick={() => update(idx, { options: req.options.filter((_, i) => i !== optIdx) })}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        ))}
                                        {req.options.length < 10 && (
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                onClick={() => update(idx, { options: [...req.options, ''] })}
                                            >
                                                <Plus className="size-3.5" /> Add Option
                                            </Button>
                                        )}
                                        <InputError message={errorsRecord[`requirements.${idx}.options`]} />
                                    </div>
                                )}
                            </div>
                        );
                    })}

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
