import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { router, useForm } from '@inertiajs/react';
import { MessageSquareReply, Star } from 'lucide-react';
import { useState } from 'react';

export interface ReviewItem {
    id: number;
    reviewer_id?: number;
    reviewer_name: string;
    reviewer_username?: string | null;
    reviewer_avatar?: string | null;
    reviewer_role?: string;
    country_code?: string | null;
    context_label?: string;
    gig_title?: string | null;
    overall_rating: number;
    rating_communication: number;
    rating_quality: number;
    rating_value: number;
    comment: string;
    reply: string | null;
    can_reply?: boolean;
    created_at: string | null;
}

function StarPicker({ label, value, onChange }: { label: string; value: number; onChange: (next: number) => void }) {
    return (
        <div className="space-y-1">
            <Label className="text-xs">{label}</Label>
            <div className="flex items-center gap-1">
                {[1, 2, 3, 4, 5].map((score) => (
                    <button
                        key={score}
                        type="button"
                        onClick={() => onChange(score)}
                        aria-label={`${label}: ${score} stars`}
                        className="rounded p-1 transition-transform hover:scale-110"
                    >
                        <Star className={`size-5 ${score <= value ? 'fill-amber-400 text-amber-400' : 'text-muted-foreground/40'}`} />
                    </button>
                ))}
            </div>
        </div>
    );
}

export function ReviewFormCard({ postUrl, title = 'Leave a Public Review' }: { postUrl: string; title?: string }) {
    const form = useForm({
        rating_communication: 5,
        rating_quality: 5,
        rating_value: 5,
        comment: '',
    });

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.post(postUrl, {
            preserveScroll: true,
            onSuccess: () => form.reset('comment'),
        });
    };

    return (
        <Card className="border-brand-500/30">
            <CardHeader>
                <CardTitle className="flex items-center gap-2 text-lg">
                    <Star className="size-5 fill-amber-400 text-amber-400" />
                    {title}
                </CardTitle>
                <CardDescription>Share an honest rating across communication, quality, and overall value.</CardDescription>
            </CardHeader>
            <CardContent>
                <form onSubmit={submit} className="space-y-4">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <StarPicker
                            label="Communication"
                            value={form.data.rating_communication}
                            onChange={(v) => form.setData('rating_communication', v)}
                        />
                        <StarPicker label="Quality of Work" value={form.data.rating_quality} onChange={(v) => form.setData('rating_quality', v)} />
                        <StarPicker label="Value & Speed" value={form.data.rating_value} onChange={(v) => form.setData('rating_value', v)} />
                    </div>

                    <div className="space-y-1.5">
                        <Label htmlFor="review-comment">Written Feedback</Label>
                        <Textarea
                            id="review-comment"
                            rows={3}
                            value={form.data.comment}
                            onChange={(e) => form.setData('comment', e.target.value)}
                            placeholder="Describe collaboration experience, deliverable quality, and timeliness..."
                        />
                        {form.errors.comment && <p className="text-xs text-rose-500">{form.errors.comment}</p>}
                    </div>

                    <Button type="submit" disabled={form.processing} className="bg-brand-600 hover:bg-brand-700 text-white">
                        {form.processing ? 'Publishing Review...' : 'Publish Public Review'}
                    </Button>
                </form>
            </CardContent>
        </Card>
    );
}

export function ReviewCard({ review }: { review: ReviewItem }) {
    const [replying, setReplying] = useState(false);
    const [replyText, setReplyText] = useState('');
    const [busy, setBusy] = useState(false);

    const submitReply = (e: React.FormEvent) => {
        e.preventDefault();
        if (busy) return;
        setBusy(true);
        router.post(
            route('reviews.reply', review.id),
            { reply: replyText },
            {
                preserveScroll: true,
                onSuccess: () => {
                    setReplying(false);
                    setReplyText('');
                },
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <div className="space-y-3 rounded-xl border p-4 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{review.reviewer_name}</span>
                    {review.country_code && <Badge variant="outline">{review.country_code}</Badge>}
                    {review.reviewer_role && (
                        <Badge variant="secondary" className="capitalize">
                            {review.reviewer_role}
                        </Badge>
                    )}
                    {review.context_label && <span className="text-muted-foreground text-xs">{review.context_label}</span>}
                </div>

                <span className="inline-flex items-center gap-1 font-bold text-amber-500">
                    <Star className="size-4 fill-amber-400 text-amber-400" />
                    {review.overall_rating.toFixed(1)}
                </span>
            </div>

            {review.gig_title && <p className="text-muted-foreground text-xs">{review.gig_title}</p>}

            <p className="leading-relaxed">{review.comment}</p>

            <div className="text-muted-foreground flex flex-wrap gap-3 text-xs">
                <span>Communication: {review.rating_communication}/5</span>
                <span>Quality: {review.rating_quality}/5</span>
                <span>Value: {review.rating_value}/5</span>
            </div>

            {review.reply && (
                <div className="bg-muted/40 border-brand-500/30 rounded-lg border-l-2 p-3 text-xs">
                    <p className="font-semibold">Public Response</p>
                    <p className="text-muted-foreground mt-1 leading-relaxed">{review.reply}</p>
                </div>
            )}

            {review.can_reply && !review.reply && (
                <div>
                    {!replying ? (
                        <Button type="button" size="sm" variant="outline" onClick={() => setReplying(true)}>
                            <MessageSquareReply className="size-3.5" />
                            Post Public Reply
                        </Button>
                    ) : (
                        <form onSubmit={submitReply} className="space-y-2 pt-1">
                            <Textarea
                                rows={2}
                                value={replyText}
                                onChange={(e) => setReplyText(e.target.value)}
                                placeholder="Write a polite public response to this review..."
                            />
                            <div className="flex gap-2">
                                <Button type="submit" size="sm" disabled={busy}>
                                    Publish Reply
                                </Button>
                                <Button type="button" size="sm" variant="ghost" onClick={() => setReplying(false)}>
                                    Cancel
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            )}
        </div>
    );
}
