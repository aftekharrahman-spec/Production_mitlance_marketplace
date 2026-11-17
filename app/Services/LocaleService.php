<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;

class LocaleService
{
    /** @var list<string> */
    public const CODES = ['en', 'bn', 'es', 'ar'];

    /**
     * @return array<string, array{code: string, name: string, native: string, dir: 'ltr'|'rtl'}>
     */
    public function catalog(): array
    {
        return [
            'en' => ['code' => 'en', 'name' => 'English', 'native' => 'English', 'dir' => 'ltr'],
            'bn' => ['code' => 'bn', 'name' => 'Bengali', 'native' => 'বাংলা', 'dir' => 'ltr'],
            'es' => ['code' => 'es', 'name' => 'Spanish', 'native' => 'Español', 'dir' => 'ltr'],
            'ar' => ['code' => 'ar', 'name' => 'Arabic', 'native' => 'العربية', 'dir' => 'rtl'],
        ];
    }

    public function isSupported(string $code): bool
    {
        return in_array(strtolower(trim($code)), self::CODES, true);
    }

    /**
     * @return 'ltr'|'rtl'
     */
    public function directionFor(string $code): string
    {
        $catalog = $this->catalog();

        return $catalog[strtolower(trim($code))]['dir'] ?? 'ltr';
    }

    public function resolveForRequest(Request $request): string
    {
        $sessionLocale = $request->hasSession() ? $request->session()->get('locale') : null;
        if (is_string($sessionLocale) && $this->isSupported($sessionLocale)) {
            return strtolower($sessionLocale);
        }

        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $this->isSupported($user->locale)) {
            return strtolower($user->locale);
        }

        $fallback = (string) config('app.locale', 'en');

        return $this->isSupported($fallback) ? strtolower($fallback) : 'en';
    }

    public function setLocale(Request $request, string $code): string
    {
        $normalized = $this->isSupported($code) ? strtolower(trim($code)) : 'en';

        if ($request->hasSession()) {
            $request->session()->put('locale', $normalized);
        }

        /** @var User|null $user */
        $user = $request->user();
        if ($user !== null && $user->locale !== $normalized) {
            $user->forceFill(['locale' => $normalized])->save();
        }

        app()->setLocale($normalized);

        return $normalized;
    }

    /**
     * @return array{current: string, dir: 'ltr'|'rtl', native: string, available: list<array{code: string, name: string, native: string, dir: 'ltr'|'rtl'}>}
     */
    public function inertiaPayload(Request $request): array
    {
        $current = $this->resolveForRequest($request);
        $catalog = $this->catalog();
        $active = $catalog[$current] ?? $catalog['en'];

        return [
            'current' => $active['code'],
            'dir' => $active['dir'],
            'native' => $active['native'],
            'available' => array_values($catalog),
        ];
    }
}
