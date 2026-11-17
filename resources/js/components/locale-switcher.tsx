import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useI18n } from '@/lib/i18n';
import { Check, ChevronDown, Languages } from 'lucide-react';

export function LocaleSwitcher({ compact = false }: { compact?: boolean }) {
    const { locale, available, switchLocale } = useI18n();

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={compact ? 'h-8 gap-1.5 rounded-full px-2.5 text-xs font-medium' : 'gap-1.5 rounded-full text-xs font-medium'}
                    aria-label="Switch interface language"
                >
                    <Languages className="text-brand-500 size-3.5" />
                    <span className="uppercase">{locale}</span>
                    <ChevronDown className="size-3 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-52">
                <DropdownMenuLabel className="text-xs">Language &amp; Direction</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {available.map((item) => {
                    const active = item.code === locale;
                    return (
                        <DropdownMenuItem
                            key={item.code}
                            onClick={() => switchLocale(item.code)}
                            className="flex items-center justify-between text-xs"
                        >
                            <span>
                                <span className="font-semibold">{item.native}</span> <span className="text-muted-foreground">({item.name})</span>
                            </span>
                            <span className="flex items-center gap-1.5 font-mono text-[10px]">
                                <span className="text-muted-foreground uppercase">{item.dir}</span>
                                {active && <Check className="text-brand-600 size-3.5" />}
                            </span>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
