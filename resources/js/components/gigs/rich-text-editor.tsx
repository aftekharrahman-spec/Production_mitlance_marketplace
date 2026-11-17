import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import { AlertCircle, Bold, CheckCircle2, Heading3, Italic, List, ListOrdered, RemoveFormatting } from 'lucide-react';
import { useEffect, useRef } from 'react';

interface RichTextEditorProps {
    value: string;
    onChange: (html: string, plainTextLength: number) => void;
    minChars?: number;
    maxChars?: number;
}

export function extractPlainLength(html: string): number {
    if (typeof window === 'undefined') return 0;
    const withSpaces = html.replace(/<\/?(p|br|li|h3|h4|ul|ol|div)\b[^>]*>/gi, ' ');
    const el = document.createElement('div');
    el.innerHTML = withSpaces;
    const text = (el.textContent ?? '').replace(/\s+/g, ' ').trim();
    return text.length;
}

export function RichTextEditor({ value, onChange, minChars = 700, maxChars = 1200 }: RichTextEditorProps) {
    const editorRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const el = editorRef.current;
        if (el && el.innerHTML !== value) {
            el.innerHTML = value || '<p></p>';
        }
    }, [value]);

    const exec = (cmd: string, arg?: string) => {
        editorRef.current?.focus();
        document.execCommand(cmd, false, arg);
        emit();
    };

    const emit = () => {
        const html = editorRef.current?.innerHTML ?? '';
        onChange(html, extractPlainLength(html));
    };

    const count = extractPlainLength(value);
    const inRange = count >= minChars && count <= maxChars;
    const tooLong = count > maxChars;
    const progressPct = Math.min(100, Math.round((count / maxChars) * 100));

    return (
        <div className="space-y-2">
            <div className="border-input bg-background overflow-hidden rounded-xl border">
                {/* Toolbar */}
                <div className="border-border bg-muted/40 flex flex-wrap items-center gap-1 border-b px-2.5 py-2">
                    <Button type="button" variant="ghost" size="icon" className="size-8" title="Bold" onClick={() => exec('bold')}>
                        <Bold className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className="size-8" title="Italic" onClick={() => exec('italic')}>
                        <Italic className="size-4" />
                    </Button>
                    <Button type="button" variant="ghost" size="icon" className="size-8" title="Heading" onClick={() => exec('formatBlock', 'h3')}>
                        <Heading3 className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        title="Bullet List"
                        onClick={() => exec('insertUnorderedList')}
                    >
                        <List className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        title="Numbered List"
                        onClick={() => exec('insertOrderedList')}
                    >
                        <ListOrdered className="size-4" />
                    </Button>
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        className="size-8"
                        title="Clear Formatting"
                        onClick={() => exec('removeFormat')}
                    >
                        <RemoveFormatting className="size-4" />
                    </Button>
                </div>

                {/* Editable Area */}
                <div
                    ref={editorRef}
                    contentEditable
                    suppressContentEditableWarning
                    onInput={emit}
                    className="prose prose-sm dark:prose-invert min-h-[220px] max-w-none p-4 text-sm leading-relaxed focus:outline-hidden [&_h3]:text-base [&_h3]:font-bold [&_ol]:list-decimal [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:pl-5"
                />

                {/* Character Meter Footer */}
                <div className="border-border bg-muted/20 flex flex-col gap-2 border-t px-4 py-2.5 sm:flex-row sm:items-center sm:justify-between">
                    <div className="flex items-center gap-2 text-xs">
                        {inRange ? (
                            <span className="inline-flex items-center gap-1.5 font-semibold text-emerald-600 dark:text-emerald-400">
                                <CheckCircle2 className="size-3.5" />
                                Ideal length ({minChars}–{maxChars} chars)
                            </span>
                        ) : (
                            <span
                                className={cn(
                                    'inline-flex items-center gap-1.5 font-medium',
                                    tooLong ? 'text-destructive' : 'text-amber-600 dark:text-amber-400',
                                )}
                            >
                                <AlertCircle className="size-3.5" />
                                {tooLong
                                    ? `Trim ${count - maxChars} character(s) to stay under ${maxChars}`
                                    : `Add ${minChars - count} more character(s) to reach ${minChars}`}
                            </span>
                        )}
                    </div>

                    <div className="flex items-center gap-3">
                        <div className="bg-muted h-1.5 w-28 overflow-hidden rounded-full">
                            <div
                                className={cn('h-full transition-all', inRange ? 'bg-emerald-500' : tooLong ? 'bg-destructive' : 'bg-amber-500')}
                                style={{ width: `${progressPct}%` }}
                            />
                        </div>
                        <span
                            className={cn(
                                'font-mono text-xs font-semibold tabular-nums',
                                inRange ? 'text-emerald-600 dark:text-emerald-400' : tooLong ? 'text-destructive' : 'text-muted-foreground',
                            )}
                        >
                            {count} / {maxChars}
                        </span>
                    </div>
                </div>
            </div>
        </div>
    );
}
