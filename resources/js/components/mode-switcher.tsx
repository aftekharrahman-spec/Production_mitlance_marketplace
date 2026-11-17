import { useAuth } from '@/hooks/use-auth';
import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { type AccountMode } from '@/types';
import { router } from '@inertiajs/react';
import { motion } from 'motion/react';
import { useState } from 'react';

const modes: { value: AccountMode; label: string }[] = [
    { value: 'buyer', label: 'Buying' },
    { value: 'seller', label: 'Selling' },
];

/** Segmented control that switches a marketplace account between buyer and seller mode. */
export function ModeSwitcher() {
    const { user } = useAuth();
    const [pending, setPending] = useState<AccountMode | null>(null);
    const current = pending ?? user.active_mode;

    const switchTo = (mode: AccountMode) => {
        if (mode === user.active_mode || pending) return;
        setPending(mode);
        router.put(route('account.mode.update'), { mode }, { preserveScroll: true, onFinish: () => setPending(null) });
    };

    return (
        <div
            role="radiogroup"
            aria-label="Account mode"
            className="bg-sidebar-accent/60 ring-sidebar-border relative grid grid-cols-2 rounded-lg p-1 ring-1 group-data-[collapsible=icon]:hidden"
        >
            {modes.map((mode) => {
                const active = current === mode.value;
                return (
                    <button
                        key={mode.value}
                        type="button"
                        role="radio"
                        aria-checked={active}
                        onClick={() => switchTo(mode.value)}
                        className={cn(
                            'relative z-10 rounded-md py-1.5 text-xs font-semibold transition-colors',
                            active ? 'text-foreground' : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {active && (
                            <motion.span
                                layoutId="mode-switcher-pill"
                                transition={spring.snappy}
                                className="bg-background shadow-soft absolute inset-0 -z-10 rounded-md"
                            />
                        )}
                        {mode.label}
                    </button>
                );
            })}
        </div>
    );
}
