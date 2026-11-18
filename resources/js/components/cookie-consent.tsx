import { Button } from '@/components/ui/button';
import { syncAnalyticsConsent } from '@/lib/analytics';
import { Link } from '@inertiajs/react';
import { ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';

const STORAGE_KEY = 'hirely_cookie_consent_v1';

export function CookieConsentBanner() {
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        try {
            if (!window.localStorage.getItem(STORAGE_KEY)) {
                setVisible(true);
            }
        } catch {
            // ignore storage errors
        }
    }, []);

    const accept = (mode: 'essential' | 'all') => {
        try {
            window.localStorage.setItem(STORAGE_KEY, JSON.stringify({ mode, accepted_at: new Date().toISOString() }));
        } catch {
            // ignore storage errors
        }
        syncAnalyticsConsent(mode);
        setVisible(false);
    };

    if (!visible) {
        return null;
    }

    return (
        <div className="border-border/80 bg-card/95 fixed inset-x-4 bottom-20 z-40 rounded-2xl border p-4 shadow-xl backdrop-blur-md sm:inset-x-auto sm:start-4 sm:bottom-4 sm:max-w-md">
            <div className="flex items-start gap-3">
                <ShieldCheck className="text-brand-600 mt-0.5 size-5 shrink-0" />
                <div className="space-y-2 text-xs">
                    <p className="font-semibold">Cookies &amp; Privacy Preferences</p>
                    <p className="text-muted-foreground leading-relaxed">
                        Mitlance uses essential security/CSRF cookies and optional locale/currency preferences. Review our{' '}
                        <Link href={route('pages.show', 'privacy')} className="text-brand-600 underline">
                            Privacy Policy
                        </Link>
                        .
                    </p>
                    <div className="flex flex-wrap items-center gap-2 pt-1">
                        <Button
                            type="button"
                            size="sm"
                            onClick={() => accept('all')}
                            className="bg-brand-600 hover:bg-brand-700 h-7 text-xs text-white"
                        >
                            Accept All
                        </Button>
                        <Button type="button" size="sm" variant="outline" onClick={() => accept('essential')} className="h-7 text-xs">
                            Essential Only
                        </Button>
                    </div>
                </div>
            </div>
        </div>
    );
}
