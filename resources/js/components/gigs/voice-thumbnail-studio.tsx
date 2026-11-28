import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { Mic, MicOff, RefreshCw, Sparkles, Volume2, Wand2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

interface SpeechRecognitionAlternativeLike {
    transcript: string;
}

interface SpeechRecognitionResultLike {
    isFinal: boolean;
    0: SpeechRecognitionAlternativeLike;
}

interface SpeechRecognitionEventLike {
    resultIndex: number;
    results: {
        length: number;
        [index: number]: SpeechRecognitionResultLike;
    };
}

interface SpeechRecognitionErrorEventLike {
    error: string;
}

interface SpeechRecognitionLike {
    lang: string;
    continuous: boolean;
    interimResults: boolean;
    onresult: ((event: SpeechRecognitionEventLike) => void) | null;
    onerror: ((event: SpeechRecognitionErrorEventLike) => void) | null;
    onend: (() => void) | null;
    start: () => void;
    stop: () => void;
}

type SpeechRecognitionConstructor = new () => SpeechRecognitionLike;

declare global {
    interface Window {
        SpeechRecognition?: SpeechRecognitionConstructor;
        webkitSpeechRecognition?: SpeechRecognitionConstructor;
    }
}

export interface VoiceThumbnailPayload {
    voice_transcript: string;
    voice_locale: string;
    preferred_title: string;
    apply_suggested_title: boolean;
}

interface VoiceThumbnailStudioProps {
    mode: 'capture' | 'generate';
    transcript: string;
    locale: string;
    onTranscriptChange: (next: string) => void;
    onLocaleChange: (next: string) => void;
    defaultTitle?: string;
    categoryLabel?: string;
    aiImageModel?: string;
    isAiImageActive?: boolean;
    imageRemainingToday?: number;
    dailyImageLimit?: number;
    loading?: boolean;
    onGenerate?: (payload: VoiceThumbnailPayload) => Promise<void> | void;
}

const VOICE_PRESET_IDEAS = [
    {
        label: 'SaaS Web App (বাংলা)',
        locale: 'bn-BD',
        text: 'আমি একটি মডার্ন Laravel এবং React SaaS ওয়েব অ্যাপ ডেভেলপমেন্ট গিগ বানাতে চাই, থাম্বনেইলে প্রিমিয়াম ডার্ক ড্যাশবোর্ড মকআপ ও ক্লিন টেক লাইটিং থাকবে।',
    },
    {
        label: 'Luxury Logo Design',
        locale: 'en-US',
        text: 'I want a minimalist luxury brand logo design gig thumbnail with sculpted metallic monogram presentation, soft studio lighting, and clean gallery aesthetic.',
    },
    {
        label: 'Video Editing Studio',
        locale: 'bn-BD',
        text: 'আমার ইউটিউব ভিডিও এডিটিং ও কালার গ্রেডিং গিগের জন্য সিনেম্যাটিক স্টুডিও থাম্বনেইল চাই, টাইমলাইন ডিসপ্লে ও প্রফেশনাল ডায়নামিক লাইটিং সহ।',
    },
];

export default function VoiceThumbnailStudio({
    mode,
    transcript,
    locale,
    onTranscriptChange,
    onLocaleChange,
    defaultTitle = '',
    categoryLabel,
    aiImageModel,
    isAiImageActive = true,
    imageRemainingToday,
    dailyImageLimit,
    loading = false,
    onGenerate,
}: VoiceThumbnailStudioProps) {
    const [listening, setListening] = useState(false);
    const [interimText, setInterimText] = useState('');
    const [micError, setMicError] = useState<string | null>(null);
    const [preferredTitle, setPreferredTitle] = useState(defaultTitle);
    const [applySuggestedTitle, setApplySuggestedTitle] = useState(false);

    const recognitionRef = useRef<SpeechRecognitionLike | null>(null);
    const baseTranscriptRef = useRef<string>(transcript);

    const isSpeechSupported =
        typeof window !== 'undefined' && Boolean(window.SpeechRecognition || window.webkitSpeechRecognition);

    useEffect(() => {
        setPreferredTitle(defaultTitle);
    }, [defaultTitle]);

    useEffect(() => {
        return () => {
            try {
                recognitionRef.current?.stop();
            } catch {
                // Ignore stop errors on unmount
            }
        };
    }, []);

    const startListening = () => {
        if (!isSpeechSupported) {
            setMicError('Voice microphone is not supported in this browser — type your thumbnail idea directly below.');
            return;
        }

        const RecognitionCtor = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!RecognitionCtor) return;

        setMicError(null);
        baseTranscriptRef.current = transcript.trim();

        const rec = new RecognitionCtor();
        rec.lang = locale;
        rec.continuous = true;
        rec.interimResults = true;

        rec.onresult = (event: SpeechRecognitionEventLike) => {
            let finalChunk = '';
            let interimChunk = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const res = event.results[i];
                const piece = res[0]?.transcript ?? '';
                if (res.isFinal) {
                    finalChunk += piece + ' ';
                } else {
                    interimChunk += piece;
                }
            }

            if (finalChunk.trim() !== '') {
                const combined = [baseTranscriptRef.current, finalChunk.trim()].filter(Boolean).join(' ').trim();
                baseTranscriptRef.current = combined;
                onTranscriptChange(combined);
            }
            setInterimText(interimChunk);
        };

        rec.onerror = (event: SpeechRecognitionErrorEventLike) => {
            if (event.error === 'not-allowed') {
                setMicError('Microphone permission was denied. Please allow mic access or type your thumbnail instructions below.');
            } else if (event.error !== 'no-speech' && event.error !== 'aborted') {
                setMicError(`Voice recognition paused (${event.error}). You can retry or edit the text directly.`);
            }
            setListening(false);
            setInterimText('');
        };

        rec.onend = () => {
            setListening(false);
            setInterimText('');
        };

        try {
            recognitionRef.current = rec;
            rec.start();
            setListening(true);
        } catch {
            setMicError('Unable to start microphone right now. Please type your description below.');
            setListening(false);
        }
    };

    const stopListening = () => {
        try {
            recognitionRef.current?.stop();
        } catch {
            // Ignored
        }
        setListening(false);
        setInterimText('');
    };

    const handleTriggerGenerate = () => {
        if (!onGenerate || loading || transcript.trim().length < 4) return;
        if (listening) {
            stopListening();
        }
        void onGenerate({
            voice_transcript: transcript.trim(),
            voice_locale: locale,
            preferred_title: preferredTitle.trim(),
            apply_suggested_title: applySuggestedTitle,
        });
    };

    return (
        <div className="space-y-4 rounded-2xl border border-indigo-500/30 bg-gradient-to-br from-indigo-500/8 via-background to-emerald-500/8 p-4 sm:p-5">
            {/* Header Prompt */}
            <div className="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                <div className="space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <Badge className="bg-indigo-600 text-[10px] text-white">
                            <Volume2 className="mr-1 size-3" />
                            AI Voice Thumbnail Director
                        </Badge>
                        {aiImageModel && (
                            <Badge variant="outline" className="font-mono text-[10px]">
                                {isAiImageActive ? `OpenRouter AI · ${aiImageModel}` : aiImageModel}
                            </Badge>
                        )}
                        {typeof imageRemainingToday === 'number' && typeof dailyImageLimit === 'number' && (
                            <Badge variant="secondary" className="text-[10px]">
                                {imageRemainingToday}/{dailyImageLimit} AI images left today
                            </Badge>
                        )}
                    </div>
                    <h3 className="font-display text-base font-bold tracking-tight sm:text-lg">
                        “আপনার কোন ধরনের gig title চান, আমাদেরকে বলেন।”
                    </h3>
                    <p className="text-muted-foreground text-xs leading-relaxed">
                        Speak naturally in <strong>বাংলা</strong> or <strong>English</strong> — tell us your gig title, category
                        {categoryLabel ? ` (${categoryLabel})` : ''}, and what professional look you imagine. AI autonomously designs lighting,
                        colors &amp; 16:9 composition with zero rigid templates.
                    </p>
                </div>

                {/* Language Toggle */}
                <div className="flex shrink-0 items-center gap-1 rounded-lg border bg-background/80 p-1">
                    {[
                        { code: 'bn-BD', label: 'বাংলা' },
                        { code: 'en-US', label: 'English' },
                    ].map((opt) => (
                        <button
                            key={opt.code}
                            type="button"
                            onClick={() => {
                                if (listening) stopListening();
                                onLocaleChange(opt.code);
                            }}
                            className={`rounded-md px-2.5 py-1 text-xs font-semibold transition-colors ${
                                locale === opt.code
                                    ? 'bg-indigo-600 text-white'
                                    : 'text-muted-foreground hover:text-foreground'
                            }`}
                        >
                            {opt.label}
                        </button>
                    ))}
                </div>
            </div>

            {/* Tactile Voice Capture Control */}
            <div className="flex flex-col items-start gap-3 rounded-xl border bg-background/85 p-3.5 sm:flex-row sm:items-center">
                <button
                    type="button"
                    onClick={listening ? stopListening : startListening}
                    className={`relative flex size-14 shrink-0 items-center justify-center rounded-full text-white shadow-md transition-all ${
                        listening
                            ? 'bg-rose-600 ring-4 ring-rose-500/35 hover:bg-rose-700'
                            : 'bg-indigo-600 hover:scale-105 hover:bg-indigo-700'
                    }`}
                    aria-label={listening ? 'Stop voice recording' : 'Start voice recording'}
                >
                    {listening && (
                        <span className="absolute inset-0 animate-ping rounded-full bg-rose-500/45" />
                    )}
                    {listening ? <MicOff className="relative size-6" /> : <Mic className="relative size-6" />}
                </button>

                <div className="min-w-0 flex-1 space-y-1">
                    <div className="flex flex-wrap items-center gap-2">
                        <span className="text-xs font-bold">
                            {listening
                                ? locale === 'bn-BD'
                                    ? 'শুনছি... এখন আপনার গিগ টাইটেল ও থাম্বনেইল সম্পর্কে বলুন'
                                    : 'Listening live... describe your gig title & ideal thumbnail'
                                : locale === 'bn-BD'
                                  ? 'মাইক্রোফোনে ক্লিক করে বাংলা বা ইংরেজিতে বলুন'
                                  : 'Tap the microphone to describe your gig title & thumbnail by voice'}
                        </span>
                        {listening && (
                            <Badge className="animate-pulse bg-rose-600 text-[10px] text-white">REC LIVE</Badge>
                        )}
                    </div>
                    <p className="text-muted-foreground text-[11px]">
                        {interimText
                            ? `Hearing: "${interimText}"`
                            : 'No fixed templates or temperature sliders — our 2-stage AI Art Director crafts a custom commercial 1280×769 visual.'}
                    </p>
                </div>

                {transcript.trim() !== '' && (
                    <Button
                        type="button"
                        size="sm"
                        variant="ghost"
                        onClick={() => {
                            baseTranscriptRef.current = '';
                            onTranscriptChange('');
                        }}
                        className="text-muted-foreground h-8 text-xs"
                    >
                        Clear
                    </Button>
                )}
            </div>

            {micError && (
                <p className="rounded-lg border border-amber-500/35 bg-amber-500/10 px-3 py-2 text-xs text-amber-800 dark:text-amber-200">
                    {micError}
                </p>
            )}

            {/* Editable Transcript (Seamless Fallback + Precision Polish) */}
            <div className="space-y-1.5">
                <Label className="text-xs">Voice Transcript / Thumbnail Creative Brief (Editable)</Label>
                <Textarea
                    rows={3}
                    value={transcript}
                    onChange={(e) => {
                        baseTranscriptRef.current = e.target.value;
                        onTranscriptChange(e.target.value);
                    }}
                    placeholder={
                        locale === 'bn-BD'
                            ? 'উদাহরণ: আমি একটি প্রফেশনাল Shopify ই-কমার্স স্টোর ডিজাইন গিগ বানাতে চাই, থাম্বনেইলে ক্লিন ল্যাপটপ মকআপ আর প্রিমিয়াম স্টুডিও লাইট থাকবে...'
                            : 'e.g., I want a sleek Shopify e-commerce store design thumbnail featuring a floating frameless laptop showcase and warm studio lighting...'
                    }
                    className="bg-background text-xs"
                />
                <div className="flex flex-wrap items-center gap-1.5 pt-0.5">
                    <span className="text-muted-foreground text-[11px]">Quick examples:</span>
                    {VOICE_PRESET_IDEAS.map((idea) => (
                        <button
                            key={idea.label}
                            type="button"
                            onClick={() => {
                                onLocaleChange(idea.locale);
                                baseTranscriptRef.current = idea.text;
                                onTranscriptChange(idea.text);
                            }}
                            className="border-border bg-background hover:bg-muted/60 rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition-colors"
                        >
                            {idea.label}
                        </button>
                    ))}
                </div>
            </div>

            {/* Dedicated Generate Controls (Overview Mode) */}
            {mode === 'generate' && (
                <div className="space-y-3 border-t pt-3">
                    <div className="grid gap-3 sm:grid-cols-2 sm:items-end">
                        <div className="space-y-1">
                            <Label className="text-xs">Target Gig Title Context (Optional)</Label>
                            <Input
                                value={preferredTitle}
                                onChange={(e) => setPreferredTitle(e.target.value)}
                                placeholder="I will design a high-converting..."
                                className="bg-background h-9 text-xs"
                            />
                        </div>
                        <label className="bg-background/70 flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2 text-xs">
                            <Checkbox
                                checked={applySuggestedTitle}
                                onCheckedChange={(v) => setApplySuggestedTitle(Boolean(v))}
                            />
                            <span>Also polish &amp; update my Gig Title from voice</span>
                        </label>
                    </div>

                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <span className="text-muted-foreground inline-flex items-center gap-1.5 text-[11px]">
                            <Sparkles className="size-3.5 text-emerald-500" />
                            Previous thumbnails are automatically saved so you can compare &amp; switch in 1 click.
                        </span>
                        <Button
                            type="button"
                            disabled={
                                loading ||
                                transcript.trim().length < 4 ||
                                (typeof imageRemainingToday === 'number' && imageRemainingToday <= 0)
                            }
                            onClick={handleTriggerGenerate}
                            className="bg-indigo-600 text-white hover:bg-indigo-700"
                        >
                            {loading ? (
                                <>
                                    <RefreshCw className="size-4 animate-spin" />
                                    AI Art Directing &amp; Rendering Thumbnail...
                                </>
                            ) : (
                                <>
                                    <Wand2 className="size-4" />
                                    Generate Professional AI Thumbnail
                                </>
                            )}
                        </Button>
                    </div>
                </div>
            )}
        </div>
    );
}
