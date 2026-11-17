import { spring } from '@/lib/motion';
import { cn } from '@/lib/utils';
import { motion } from 'motion/react';

interface SwitchProps {
    id?: string;
    checked: boolean;
    onCheckedChange: (checked: boolean) => void;
    disabled?: boolean;
    className?: string;
    'aria-label'?: string;
}

export function Switch({ id, checked, onCheckedChange, disabled = false, className, 'aria-label': ariaLabel }: SwitchProps) {
    return (
        <button
            id={id}
            type="button"
            role="switch"
            aria-checked={checked}
            aria-label={ariaLabel}
            disabled={disabled}
            onClick={() => onCheckedChange(!checked)}
            className={cn(
                'focus-visible:ring-ring relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border-2 border-transparent transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-hidden disabled:cursor-not-allowed disabled:opacity-50',
                checked ? 'bg-brand-600' : 'bg-input',
                className,
            )}
        >
            <motion.span
                layout
                transition={spring.snappy}
                className={cn(
                    'bg-background pointer-events-none block size-5 rounded-full shadow-sm ring-0',
                    checked ? 'translate-x-5' : 'translate-x-0',
                )}
            />
        </button>
    );
}
