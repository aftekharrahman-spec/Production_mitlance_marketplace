<?php

namespace App\Http\Middleware;

use App\Services\LocaleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplyLocale
{
    public function __construct(
        private readonly LocaleService $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $this->locales->resolveForRequest($request);
        app()->setLocale($locale);

        return $next($request);
    }
}
