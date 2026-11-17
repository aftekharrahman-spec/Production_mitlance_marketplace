<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts marketplace areas (buyer/seller dashboards) to non-staff accounts.
 * Staff are redirected to their own panel instead.
 */
class EnsureMarketplaceMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user?->isStaff()) {
            return redirect()->route($user->homeRoute());
        }

        return $next($request);
    }
}
