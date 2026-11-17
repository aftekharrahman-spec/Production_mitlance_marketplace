import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import type { GigMediaData } from '@/types/gig';
import { Crop, LoaderCircle, ZoomIn } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';

const TARGET_W = 1280;
const TARGET_H = 769;
const MIN_W = 712;
const MIN_H = 430;

interface ImageCropDialogProps {
    gigId: number;
    file: File | null;
    onClose: () => void;
    onUploaded: (media: GigMediaData) => void;
}

export function ImageCropDialog({ gigId, file, onClose, onUploaded }: ImageCropDialogProps) {
    const canvasRef = useRef<HTMLCanvasElement>(null);
    const [img, setImg] = useState<HTMLImageElement | null>(null);
    const [zoom, setZoom] = useState(1);
    const [offset, setOffset] = useState({ x: 0, y: 0 });
    const [dragging, setDragging] = useState<{ startX: number; startY: number; origX: number; origY: number } | null>(null);
    const [uploading, setUploading] = useState(false);

    useEffect(() => {
        if (!file) {
            setImg(null);
            return;
        }
        const url = URL.createObjectURL(file);
        const image = new Image();
        image.onload = () => {
            if (image.naturalWidth < MIN_W || image.naturalHeight < MIN_H) {
                toast.error(`Image is ${image.naturalWidth}×${image.naturalHeight}px. Minimum required is ${MIN_W}×${MIN_H}px.`);
                URL.revokeObjectURL(url);
                onClose();
                return;
            }
            setZoom(1);
            setOffset({ x: 0, y: 0 });
            setImg(image);
        };
        image.onerror = () => {
            toast.error('Could not decode image file.');
            URL.revokeObjectURL(url);
            onClose();
        };
        image.src = url;
        return () => URL.revokeObjectURL(url);
    }, [file, onClose]);

    useEffect(() => {
        const canvas = canvasRef.current;
        if (!canvas || !img) return;
        const ctx = canvas.getContext('2d');
        if (!ctx) return;

        const previewW = 640;
        const previewH = 385;
        canvas.width = previewW;
        canvas.height = previewH;

        ctx.fillStyle = '#0f172a';
        ctx.fillRect(0, 0, previewW, previewH);

        const baseScale = Math.max(previewW / img.naturalWidth, previewH / img.naturalHeight);
        const scale = baseScale * zoom;
        const drawW = img.naturalWidth * scale;
        const drawH = img.naturalHeight * scale;

        const x = (previewW - drawW) / 2 + offset.x;
        const y = (previewH - drawH) / 2 + offset.y;
        ctx.drawImage(img, x, y, drawW, drawH);
    }, [img, zoom, offset]);

    const handleUpload = async () => {
        if (!img || !file) return;
        setUploading(true);

        try {
            const out = document.createElement('canvas');
            out.width = TARGET_W;
            out.height = TARGET_H;
            const ctx = out.getContext('2d');
            if (!ctx) throw new Error('Canvas unavailable');

            const baseScale = Math.max(TARGET_W / img.naturalWidth, TARGET_H / img.naturalHeight);
            const scale = baseScale * zoom;
            const drawW = img.naturalWidth * scale;
            const drawH = img.naturalHeight * scale;
            const ratio = TARGET_W / 640;
            const x = (TARGET_W - drawW) / 2 + offset.x * ratio;
            const y = (TARGET_H - drawH) / 2 + offset.y * ratio;

            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, TARGET_W, TARGET_H);
            ctx.drawImage(img, x, y, drawW, drawH);

            const blob = await new Promise<Blob | null>((resolve) => out.toBlob(resolve, 'image/jpeg', 0.92));
            if (!blob) throw new Error('Failed to export cropped image');

            const formData = new FormData();
            formData.append('type', 'image');
            const cleanBase = file.name.replace(/\.[^.]+$/, '');
            formData.append('file', blob, `${cleanBase}-1280x769.jpg`);

            const csrf = document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
            const xsrfCookie = document.cookie
                .split('; ')
                .find((r) => r.startsWith('XSRF-TOKEN='))
                ?.split('=')[1];

            const res = await fetch(route('seller.gigs.media.store', gigId), {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    ...(csrf ? { 'X-CSRF-TOKEN': csrf } : {}),
                    ...(xsrfCookie ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrfCookie) } : {}),
                },
                body: formData,
            });

            const json = await res.json();
            if (!res.ok) {
                const errMsg = json?.errors?.file?.[0] ?? json?.message ?? 'Upload failed';
                throw new Error(errMsg);
            }

            onUploaded(json.media);
            toast.success('Image cropped to 1280×769 and uploaded.');
            onClose();
        } catch (err) {
            toast.error(err instanceof Error ? err.message : 'Upload failed');
        } finally {
            setUploading(false);
        }
    };

    return (
        <Dialog open={file !== null && img !== null} onOpenChange={(o) => !o && !uploading && onClose()}>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle className="flex items-center gap-2">
                        <Crop className="text-brand-500 size-5" />
                        Crop Image to 1280 × 769
                    </DialogTitle>
                    <DialogDescription>
                        Drag to reposition and adjust zoom. Output is locked to Mitlance&apos;s recommended 1280×769 ratio.
                    </DialogDescription>
                </DialogHeader>

                <div className="space-y-4">
                    <div className="border-border overflow-hidden rounded-xl border bg-slate-950">
                        <canvas
                            ref={canvasRef}
                            className="aspect-[1280/769] w-full cursor-grab active:cursor-grabbing"
                            onMouseDown={(e) => setDragging({ startX: e.clientX, startY: e.clientY, origX: offset.x, origY: offset.y })}
                            onMouseMove={(e) => {
                                if (!dragging) return;
                                setOffset({
                                    x: dragging.origX + (e.clientX - dragging.startX),
                                    y: dragging.origY + (e.clientY - dragging.startY),
                                });
                            }}
                            onMouseUp={() => setDragging(null)}
                            onMouseLeave={() => setDragging(null)}
                        />
                    </div>

                    <div className="flex items-center gap-3">
                        <ZoomIn className="text-muted-foreground size-4 shrink-0" />
                        <Label htmlFor="crop-zoom" className="text-xs">
                            Zoom
                        </Label>
                        <input
                            id="crop-zoom"
                            type="range"
                            min={1}
                            max={2.5}
                            step={0.05}
                            value={zoom}
                            onChange={(e) => setZoom(parseFloat(e.target.value))}
                            className="accent-brand-600 flex-1"
                        />
                        <span className="text-muted-foreground w-12 text-right font-mono text-xs">{zoom.toFixed(2)}×</span>
                    </div>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" disabled={uploading} onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="button" disabled={uploading} onClick={handleUpload} className="bg-brand-600 hover:bg-brand-700 text-white">
                        {uploading && <LoaderCircle className="size-4 animate-spin" />}
                        Crop &amp; Upload
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
