import { type CurrencyOption, type SharedData } from '@/types';
import { router, usePage } from '@inertiajs/react';

const FALLBACK_CURRENCY: CurrencyOption = {
    code: 'USD',
    name: 'US Dollar',
    symbol: '$',
    rate: 1,
    decimals: 2,
};

export function useCurrency() {
    const { currency } = usePage<SharedData>().props;
    const active: CurrencyOption = currency ?? FALLBACK_CURRENCY;
    const available: CurrencyOption[] = currency?.available ?? [FALLBACK_CURRENCY];

    const formatUsd = (usdCents: number): string => {
        const major = usdCents / 100;
        return `$${major.toLocaleString('en-US', {
            minimumFractionDigits: usdCents % 100 === 0 ? 0 : 2,
            maximumFractionDigits: 2,
        })}`;
    };

    const formatDisplayMoney = (usdCents: number): string => {
        const converted = (usdCents / 100) * active.rate;
        return `${active.symbol}${converted.toLocaleString('en-US', {
            minimumFractionDigits: active.decimals,
            maximumFractionDigits: active.decimals,
        })}`;
    };

    const switchCurrency = (code: string) => {
        router.post(
            route('currency.update'),
            { currency: code },
            {
                preserveScroll: true,
                preserveState: true,
            },
        );
    };

    return {
        currency: active,
        availableCurrencies: available,
        isBaseUsd: active.code === 'USD',
        formatUsd,
        formatDisplayMoney,
        switchCurrency,
    };
}
