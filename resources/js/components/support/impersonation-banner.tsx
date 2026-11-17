import { Button } from '@/components/ui/button';
import { type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';
import { LogOut, ShieldAlert } from 'lucide-react';
import { useState } from 'react';

export function ImpersonationBanner() {
    const { impersonating } = usePage<SharedData>().props;
    const [stopping, setStopping] = useState(false);

    if (!impersonating?.active) {
        return null;
    }

    const handleStop = () => {
        if (stopping) return;
        setStopping(true);
        router.post(
            route('impersonate.stop'),
            {},
            {
                onFinish: () => setStopping(false),
            },
        );
    };

    return (
        <div className="border-b border-rose-500/40 bg-rose-600 px-4 py-2 text-xs text-white shadow-sm">
            <div className="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2 font-medium">
                    <ShieldAlert className="size-4 shrink-0" />
                    <span>
                        Audited Impersonation Active: Signed in as <strong>{impersonating.target_name}</strong> ({impersonating.target_email}) ·
                        Initiated by {impersonating.impersonator_name}
                    </span>
                </div>
                <Button
                    type="button"
                    size="sm"
                    variant="secondary"
                    disabled={stopping}
                    onClick={handleStop}
                    className="h-7 gap-1.5 bg-white text-rose-700 hover:bg-rose-50"
                >
                    <LogOut className="size-3.5" />
                    {stopping ? 'Exiting...' : 'Stop Impersonating'}
                </Button>
            </div>
        </div>
    );
}
