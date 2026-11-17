<?php

namespace App\Services;

use App\Models\Currency;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class CurrencyService
{
    /**
     * @return Collection<int, Currency>
     */
    public function activeCurrencies(): Collection
    {
        /** @var Collection<int, Currency> */
        return Cache::remember('currencies.active', 3600, function () {
            return Currency::query()
                ->where('is_active', true)
                ->orderByDesc('is_base')
                ->orderBy('code')
                ->get();
        });
    }

    public function findActive(string $code): ?Currency
    {
        $normalized = strtoupper(trim($code));

        return $this->activeCurrencies()->firstWhere('code', $normalized);
    }

    public function resolveForRequest(Request $request): Currency
    {
        $sessionCode = $request->hasSession() ? $request->session()->get('display_currency') : null;

        /** @var User|null $user */
        $user = $request->user();
        $candidate = is_string($sessionCode) && $sessionCode !== ''
            ? $sessionCode
            : ($user !== null ? $user->currency : 'USD');

        $found = $this->findActive((string) $candidate);
        if ($found !== null) {
            return $found;
        }

        return $this->findActive('USD') ?? Currency::query()->make([
            'code' => 'USD',
            'name' => 'US Dollar',
            'symbol' => '$',
            'rate_from_usd' => 1.0,
            'decimal_places' => 2,
            'is_base' => true,
            'is_active' => true,
        ]);
    }

    public function setDisplayCurrency(Request $request, Currency $currency): void
    {
        if ($request->hasSession()) {
            $request->session()->put('display_currency', $currency->code);
        }

        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $user->currency !== $currency->code) {
            $user->forceFill(['currency' => $currency->code])->save();
        }
    }

    /**
     * @return array{
     *     code: string,
     *     name: string,
     *     symbol: string,
     *     rate: float,
     *     decimals: int,
     *     available: list<array{code: string, name: string, symbol: string, rate: float, decimals: int}>
     * }
     */
    public function inertiaPayload(Request $request): array
    {
        $active = $this->resolveForRequest($request);

        return [
            'code' => $active->code,
            'name' => $active->name,
            'symbol' => $active->symbol,
            'rate' => $active->rate_from_usd,
            'decimals' => $active->decimal_places,
            'available' => $this->activeCurrencies()->map(fn (Currency $c) => [
                'code' => $c->code,
                'name' => $c->name,
                'symbol' => $c->symbol,
                'rate' => $c->rate_from_usd,
                'decimals' => $c->decimal_places,
            ])->values()->all(),
        ];
    }

    public function formatConverted(int $usdCents, Currency $currency): string
    {
        $major = ($usdCents / 100) * $currency->rate_from_usd;

        return $currency->symbol.number_format($major, $currency->decimal_places, '.', ',');
    }
}
