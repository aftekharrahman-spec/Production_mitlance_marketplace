import { ImageCropDialog } from '@/components/gigs/image-crop-dialog';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { GigMediaData, GigWizardData } from '@/types/gig';
import { useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, FileText, Film, ImagePlus, LoaderCircle, MoveLeft, MoveRight, ShieldAlert, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';

function readCsrfHeaders(): Record<string, string> {
    const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
    const xsrf = document.cookie
        .split('; ')
        .find((r) => r.startsWith('XSRF-TOKEN='))
        ?.split('=')[1];
    return {
        Accept: 'application/json',
        ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf) } : {}),
    };
}

export function Step5Gallery({ gig, onBack }: { gig: GigWizardData; onBack: () => void }) {
    const [mediaList, setMediaList] = useState<GigMediaData[]>(gig.media ?? []);
    const [cropFile, setCropFile] = useState<File | null>(null);
    const [uploadingType, setUploadingType] = useState<'video' | 'pdf' | null>(null);

    const images = mediaList.filter((m) => m.type === 'image');
    const videos = mediaList.filter((m) => m.type === 'video');
    const pdfs = mediaList.filter((m) => m.type === 'pdf');

    const form = useForm({
        media_order: images.map((m) => m.id),
        originality_declared: gig.originality_declared ?? false,
    });

    const uploadDirect = async (file: File, type: 'video' | 'pdf', clientDuration?: number) => {
        setUploadingType(type);
        try {
            const body = new FormData();
            body.append('type', type);
            body.append('file', file);
            if (clientDuration !== undefined) {
                body.append('client_duration', String(Math.ceil(clientDuration)));
            }

            const res = await fetch(route('seller.gigs.media.store', gig.id), {
                method: 'POST',
                headers: readCsrfHeaders(),
                body,
            });

            const json = await res.json();
            if (!res.ok) {
                throw new Error(json?.errors?.file?.[0] ?? json?.message ?? 'Upload failed');
            }

            setMediaList((prev) => [...prev, json.media]);
            toast.success(`${type === 'video' ? 'Video' : 'PDF'} uploaded.`);
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Upload failed');
        } finally {
            setUploadingType(null);
        }
    };

    const handleVideoPick = (file: File | undefined) => {
        if (!file) return;
        if (file.size > 50 * 1024 * 1024) {
            toast.error('Video must be 50 MB or smaller.');
            return;
        }
        const url = URL.createObjectURL(file);
        const video = document.createElement('video');
        video.preload = 'metadata';
        video.onloadedmetadata = () => {
            const dur = video.duration;
            URL.revokeObjectURL(url);
            if (dur > 75) {
                toast.error(`Video is ${Math.ceil(dur)}s long. Maximum allowed is 75 seconds.`);
                return;
            }
            uploadDirect(file, 'video', dur);
        };
        video.onerror = () => {
            URL.revokeObjectURL(url);
            toast.error('Could not inspect video metadata. Please upload an MP4/MOV file.');
        };
        video.src = url;
    };

    const removeMedia = async (item: GigMediaData) => {
        try {
            const res = await fetch(route('seller.gigs.media.destroy', [gig.id, item.id]), {
                method: 'DELETE',
                headers: readCsrfHeaders(),
            });
            if (!res.ok) throw new Error('Delete failed');
            const next = mediaList.filter((m) => m.id !== item.id);
            setMediaList(next);
            form.setData(
                'media_order',
                next.filter((m) => m.type === 'image').map((m) => m.id),
            );
            toast.success('Removed media item.');
        } catch {
            toast.error('Could not delete media item.');
        }
    };

    const moveImage = (imgIdx: number, dir: -1 | 1) => {
        const imgs = mediaList.filter((m) => m.type === 'image');
        const others = mediaList.filter((m) => m.type !== 'image');
        const target = imgIdx + dir;
        if (target < 0 || target >= imgs.length) return;
        [imgs[imgIdx], imgs[target]] = [imgs[target], imgs[imgIdx]];
        setMediaList([...imgs, ...others]);
        form.setData(
            'media_order',
            imgs.map((i) => i.id),
        );
    };

    const submit = (e: React.FormEvent) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            media_order: mediaList.filter((m) => m.type === 'image').map((m) => m.id),
        }));
        form.put(route('seller.gigs.update.step5', gig.id));
    };

    return (
        <>
            <form onSubmit={submit} className="space-y-6">
                <Card>
                    <CardHeader>
                        <CardTitle>Gig Gallery</CardTitle>
                        <CardDescription>
                            Upload 1–3 high-resolution images (1280 × 769 px recommended), an optional short video (≤ 75s), and up to 2 PDF samples.
                        </CardDescription>
                    </CardHeader>

                    <CardContent className="space-y-6">
                        {/* Images */}
                        <div className="space-y-3">
                            <div className="flex items-center justify-between">
                                <Label className="text-sm font-semibold">Images ({images.length} / 3 · min 1 required)</Label>
                                <span className="text-muted-foreground text-xs">First image becomes your Gig Cover</span>
                            </div>

                            <div className="grid gap-4 sm:grid-cols-3">
                                {images.map((img, idx) => (
                                    <div key={img.id} className="border-border bg-muted/20 overflow-hidden rounded-xl border">
                                        <div className="relative aspect-[1280/769]">
                                            <img src={img.thumbnail_url ?? img.url} alt={img.original_name} className="size-full object-cover" />
                                            {idx === 0 && <Badge className="bg-brand-600 absolute top-2 left-2 text-white shadow-sm">Cover</Badge>}
                                        </div>
                                        <div className="flex items-center justify-between px-2.5 py-2 text-xs">
                                            <span className="text-muted-foreground truncate">
                                                {img.width}×{img.height}
                                            </span>
                                            <div className="flex items-center gap-0.5">
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7"
                                                    disabled={idx === 0}
                                                    onClick={() => moveImage(idx, -1)}
                                                >
                                                    <MoveLeft className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="size-7"
                                                    disabled={idx === images.length - 1}
                                                    onClick={() => moveImage(idx, 1)}
                                                >
                                                    <MoveRight className="size-3.5" />
                                                </Button>
                                                <Button
                                                    type="button"
                                                    variant="ghost"
                                                    size="icon"
                                                    className="text-destructive size-7"
                                                    onClick={() => removeMedia(img)}
                                                >
                                                    <Trash2 className="size-3.5" />
                                                </Button>
                                            </div>
                                        </div>
                                    </div>
                                ))}

                                {images.length < 3 && (
                                    <label className="border-border hover:border-brand-500/60 bg-muted/15 flex aspect-[1280/769] cursor-pointer flex-col items-center justify-center gap-2 rounded-xl border-2 border-dashed p-4 text-center transition">
                                        <ImagePlus className="text-brand-500 size-7" />
                                        <span className="text-xs font-semibold">Add &amp; Crop Image</span>
                                        <span className="text-muted-foreground text-[11px]">JPG/PNG/WebP · min 712×430</span>
                                        <input
                                            type="file"
                                            accept=".jpg,.jpeg,.png,.webp"
                                            className="hidden"
                                            onChange={(e) => {
                                                const picked = e.target.files?.[0];
                                                if (picked) setCropFile(picked);
                                                e.target.value = '';
                                            }}
                                        />
                                    </label>
                                )}
                            </div>
                        </div>

                        {/* Video & PDFs */}
                        <div className="grid gap-4 md:grid-cols-2">
                            {/* Video */}
                            <div className="border-border/70 space-y-3 rounded-xl border p-4">
                                <div className="flex items-center justify-between">
                                    <span className="flex items-center gap-1.5 text-sm font-semibold">
                                        <Film className="text-brand-500 size-4" />
                                        Showcase Video ({videos.length} / 1)
                                    </span>
                                    <span className="text-muted-foreground text-xs">MP4/MOV · ≤ 75s</span>
                                </div>

                                {videos[0] ? (
                                    <div className="space-y-2">
                                        <video src={videos[0].url} controls className="aspect-video w-full rounded-lg bg-black" />
                                        <div className="flex items-center justify-between text-xs">
                                            <span className="text-muted-foreground truncate">
                                                {videos[0].original_name} ({videos[0].duration_seconds ?? '?'}s)
                                            </span>
                                            <Button
                                                type="button"
                                                size="sm"
                                                variant="ghost"
                                                className="text-destructive"
                                                onClick={() => removeMedia(videos[0])}
                                            >
                                                <Trash2 className="size-3.5" /> Remove
                                            </Button>
                                        </div>
                                    </div>
                                ) : (
                                    <label className="border-border hover:border-brand-500/50 flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed py-6 text-xs font-medium">
                                        {uploadingType === 'video' ? (
                                            <LoaderCircle className="size-4 animate-spin" />
                                        ) : (
                                            <Upload className="text-brand-500 size-4" />
                                        )}
                                        <span>{uploadingType === 'video' ? 'Uploading video...' : 'Upload intro video (optional)'}</span>
                                        <input
                                            type="file"
                                            accept="video/mp4,video/quicktime"
                                            className="hidden"
                                            disabled={uploadingType !== null}
                                            onChange={(e) => {
                                                handleVideoPick(e.target.files?.[0]);
                                                e.target.value = '';
                                            }}
                                        />
                                    </label>
                                )}
                            </div>

                            {/* PDFs */}
                            <div className="border-border/70 space-y-3 rounded-xl border p-4">
                                <div className="flex items-center justify-between">
                                    <span className="flex items-center gap-1.5 text-sm font-semibold">
                                        <FileText className="text-brand-500 size-4" />
                                        Portfolio PDFs ({pdfs.length} / 2)
                                    </span>
                                    <span className="text-muted-foreground text-xs">Max 10 MB each</span>
                                </div>

                                <div className="space-y-2">
                                    {pdfs.map((pdf) => (
                                        <div
                                            key={pdf.id}
                                            className="bg-muted/30 flex items-center justify-between rounded-lg border px-3 py-2 text-xs"
                                        >
                                            <a href={pdf.url} target="_blank" rel="noreferrer" className="truncate font-medium underline">
                                                {pdf.original_name}
                                            </a>
                                            <Button
                                                type="button"
                                                size="icon"
                                                variant="ghost"
                                                className="text-destructive size-7"
                                                onClick={() => removeMedia(pdf)}
                                            >
                                                <Trash2 className="size-3.5" />
                                            </Button>
                                        </div>
                                    ))}

                                    {pdfs.length < 2 && (
                                        <label className="border-border hover:border-brand-500/50 flex cursor-pointer items-center justify-center gap-2 rounded-lg border border-dashed py-4 text-xs font-medium">
                                            {uploadingType === 'pdf' ? (
                                                <LoaderCircle className="size-4 animate-spin" />
                                            ) : (
                                                <Upload className="text-brand-500 size-4" />
                                            )}
                                            <span>{uploadingType === 'pdf' ? 'Uploading PDF...' : 'Attach PDF sample (optional)'}</span>
                                            <input
                                                type="file"
                                                accept="application/pdf"
                                                className="hidden"
                                                disabled={uploadingType !== null}
                                                onChange={(e) => {
                                                    const f = e.target.files?.[0];
                                                    if (f) uploadDirect(f, 'pdf');
                                                    e.target.value = '';
                                                }}
                                            />
                                        </label>
                                    )}
                                </div>
                            </div>
                        </div>

                        {/* Originality Declaration */}
                        <div className="border-border/70 bg-muted/20 rounded-xl border p-4">
                            <div className="flex items-start gap-3">
                                <Checkbox
                                    id="originality_declared"
                                    checked={form.data.originality_declared}
                                    onCheckedChange={(v) => form.setData('originality_declared', v === true)}
                                />
                                <div className="space-y-1">
                                    <Label htmlFor="originality_declared" className="cursor-pointer text-sm font-medium">
                                        I declare these materials are original and I hold the rights; no copyrighted or unoriginal templates.
                                    </Label>
                                    <p className="text-muted-foreground flex items-center gap-1.5 text-xs">
                                        <ShieldAlert className="size-3.5 text-amber-500" />
                                        Copyrighted or stolen templates may result in gig rejection or account suspension.
                                    </p>
                                </div>
                            </div>
                            <InputError message={form.errors.originality_declared || (form.errors as Record<string, string | undefined>).media} />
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

            <ImageCropDialog
                gigId={gig.id}
                file={cropFile}
                onClose={() => setCropFile(null)}
                onUploaded={(media) => {
                    setMediaList((prev) => [...prev, media]);
                }}
            />
        </>
    );
}
