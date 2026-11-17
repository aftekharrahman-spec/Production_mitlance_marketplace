import { RichTextEditor } from '@/components/gigs/rich-text-editor';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { GigFaqData, GigWizardData } from '@/types/gig';
import { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowLeft, ArrowRight, ArrowUp, HelpCircle, LoaderCircle, Plus, Trash2 } from 'lucide-react';

export function Step3Description({ gig, onBack }: { gig: GigWizardData; onBack: () => void }) {
    const form = useForm({
        description_html: gig.description_html || '<p></p>',
        faqs: gig.faqs ?? ([] as GigFaqData[]),
    });

    const addFaq = () => {
        if (form.data.faqs.length >= 10) return;
        form.setData('faqs', [...form.data.faqs, { question: '', answer: '' }]);
    };

    const moveFaq = (idx: number, dir: -1 | 1) => {
        const target = idx + dir;
        if (target < 0 || target >= form.data.faqs.length) return;
        const copy = [...form.data.faqs];
        [copy[idx], copy[target]] = [copy[target], copy[idx]];
        form.setData('faqs', copy);
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.put(route('seller.gigs.update.step3', gig.id));
    };

    return (
        <form onSubmit={submit} className="space-y-6">
            <Card>
                <CardHeader>
                    <CardTitle>Description &amp; FAQs</CardTitle>
                    <CardDescription>Explain your workflow, deliverables, and why clients choose you (700–1,200 characters).</CardDescription>
                </CardHeader>

                <CardContent className="space-y-6">
                    <div className="space-y-2">
                        <Label>Detailed Gig Description</Label>
                        <RichTextEditor value={form.data.description_html} onChange={(html) => form.setData('description_html', html)} />
                        <InputError message={form.errors.description_html} />
                    </div>

                    <div className="border-border/70 space-y-3 rounded-2xl border p-4">
                        <div className="flex items-center justify-between">
                            <div>
                                <p className="flex items-center gap-1.5 text-sm font-semibold">
                                    <HelpCircle className="text-brand-500 size-4" />
                                    Frequently Asked Questions ({form.data.faqs.length} / 10)
                                </p>
                                <p className="text-muted-foreground text-xs">Answer common buyer doubts upfront.</p>
                            </div>
                            <Button type="button" size="sm" variant="outline" disabled={form.data.faqs.length >= 10} onClick={addFaq}>
                                <Plus className="size-3.5" /> Add FAQ
                            </Button>
                        </div>

                        {form.data.faqs.map((faq, idx) => {
                            const errorsRecord = form.errors as Record<string, string | undefined>;
                            return (
                                <div key={idx} className="bg-muted/20 space-y-2.5 rounded-xl border p-3.5">
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="text-muted-foreground text-xs font-semibold">FAQ #{idx + 1}</span>
                                        <div className="flex items-center gap-1">
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7"
                                                disabled={idx === 0}
                                                onClick={() => moveFaq(idx, -1)}
                                            >
                                                <ArrowUp className="size-3.5" />
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="size-7"
                                                disabled={idx === form.data.faqs.length - 1}
                                                onClick={() => moveFaq(idx, 1)}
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
                                                        'faqs',
                                                        form.data.faqs.filter((_, i) => i !== idx),
                                                    )
                                                }
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </div>
                                    </div>
                                    <Input
                                        maxLength={100}
                                        placeholder="Question (e.g. Do you include source files and deployment?)"
                                        value={faq.question}
                                        onChange={(e) => {
                                            const copy = [...form.data.faqs];
                                            copy[idx] = { ...copy[idx], question: e.target.value };
                                            form.setData('faqs', copy);
                                        }}
                                    />
                                    <InputError message={errorsRecord[`faqs.${idx}.question`]} />
                                    <Textarea
                                        rows={2}
                                        maxLength={300}
                                        placeholder="Clear, concise answer (≤ 300 chars)..."
                                        value={faq.answer}
                                        onChange={(e) => {
                                            const copy = [...form.data.faqs];
                                            copy[idx] = { ...copy[idx], answer: e.target.value };
                                            form.setData('faqs', copy);
                                        }}
                                    />
                                    <InputError message={errorsRecord[`faqs.${idx}.answer`]} />
                                </div>
                            );
                        })}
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
