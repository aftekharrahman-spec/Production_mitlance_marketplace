import { cn } from '@/lib/utils';
import AppLogoIcon from './app-logo-icon';

export function LogoMark({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'from-brand-500 via-brand-600 shadow-glow relative flex aspect-square size-8 shrink-0 items-center justify-center overflow-hidden rounded-[10px] bg-gradient-to-br to-fuchsia-600 text-white',
                className,
            )}
        >
            <AppLogoIcon className="size-[60%]" />
            <span className="pointer-events-none absolute inset-0 rounded-[inherit] ring-1 ring-white/25 ring-inset" />
        </div>
    );
}

export default function AppLogo({ subtitle }: { subtitle?: string }) {
    return (
        <>
            <LogoMark />
            <div className="ms-1 grid flex-1 text-start leading-tight">
                <span className="font-display truncate text-[15px] font-bold tracking-tight">Hirely</span>
                {subtitle && <span className="text-muted-foreground truncate text-[11px] font-medium">{subtitle}</span>}
            </div>
        </>
    );
}
