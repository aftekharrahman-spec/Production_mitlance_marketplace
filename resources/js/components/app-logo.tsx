import { cn } from '@/lib/utils';
import AppLogoIcon from './app-logo-icon';

export function LogoMark({ className }: { className?: string }) {
    return (
        <div
            className={cn(
                'relative flex aspect-square size-8 shrink-0 items-center justify-center overflow-hidden rounded-[10px] bg-gradient-to-br from-[#232c3b] via-[#1b2230] to-[#121822] text-white shadow-[0_0_0_1px_rgba(0,210,255,0.28),0_6px_20px_-4px_rgba(0,180,255,0.38)]',
                className,
            )}
        >
            <AppLogoIcon className="size-[78%]" />
            <span className="pointer-events-none absolute inset-0 rounded-[inherit] ring-1 ring-cyan-300/20 ring-inset" />
        </div>
    );
}

export function BrandWordmark({ className, lightText = false }: { className?: string; lightText?: boolean }) {
    return (
        <span className={cn('font-display font-extrabold tracking-tight uppercase', className)}>
            <span className={lightText ? 'text-white' : 'text-foreground'}>MIT</span>
            <span className="text-[#1eb5ff]">LANCE</span>
        </span>
    );
}

export default function AppLogo({ subtitle }: { subtitle?: string }) {
    return (
        <>
            <LogoMark />
            <div className="ms-1.5 grid flex-1 text-start leading-tight">
                <BrandWordmark className="truncate text-[15px]" />
                <span className="text-muted-foreground truncate text-[10px] font-semibold tracking-wider uppercase">
                    {subtitle ?? 'Connect · Collaborate · Create'}
                </span>
            </div>
        </>
    );
}
