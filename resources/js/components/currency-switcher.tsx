import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useCurrency } from '@/hooks/use-currency';
import { type SharedData } from '@/types';
import { usePage } from '@inertiajs/react';
import { Check, ChevronDown, Globe } from 'lucide-react';

export function CurrencySwitcher({ compact = false }: { compact?: boolean }) {
    const { featureFlags } = usePage<SharedData>().props;
    const { currency, availableCurrencies, switchCurrency } = useCurrency();

    if (featureFlags?.multi_currency_enabled === false) {
        return null;
    }

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className={compact ? 'h-8 gap-1.5 rounded-full px-2.5 text-xs font-medium' : 'gap-1.5 rounded-full text-xs font-medium'}
                    aria-label="Switch display currency"
                >
                    <Globe className="text-brand-500 size-3.5" />
                    <span>{currency.code}</span>
                    <ChevronDown className="size-3 opacity-60" />
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" className="w-56">
                <DropdownMenuLabel className="text-xs">Display Currency (Settled in USD)</DropdownMenuLabel>
                <DropdownMenuSeparator />
                {availableCurrencies.map((item) => {
                    const active = item.code === currency.code;
                    return (
                        <DropdownMenuItem
                            key={item.code}
                            onClick={() => switchCurrency(item.code)}
                            className="flex items-center justify-between text-xs"
                        >
                            <span>
                                <span className="font-semibold">{item.code}</span> · {item.name}
                            </span>
                            <span className="flex items-center gap-1.5 font-mono text-[11px]">
                                {item.symbol.trim()}
                                {active && <Check className="text-brand-500 size-3.5" />}
                            </span>
                        </DropdownMenuItem>
                    );
                })}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
