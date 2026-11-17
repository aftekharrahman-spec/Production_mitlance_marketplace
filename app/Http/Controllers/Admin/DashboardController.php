<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\User;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role as SpatieRole;

class DashboardController extends Controller
{
    public function __invoke(): Response
    {
        $roleCounts = SpatieRole::withCount('users')->pluck('users_count', 'name');

        return Inertia::render('admin/dashboard', [
            'stats' => [
                'totalUsers' => User::marketplaceMembers()->count(),
                'sellers' => (int) ($roleCounts[Role::Seller->value] ?? 0),
                'buyers' => (int) ($roleCounts[Role::Buyer->value] ?? 0),
                'staff' => User::where('is_staff', true)->count(),
                'newThisWeek' => User::marketplaceMembers()->where('created_at', '>=', now()->subWeek())->count(),
            ],
            'recentUsers' => User::marketplaceMembers()
                ->latest()
                ->limit(6)
                ->get(['id', 'name', 'username', 'email', 'avatar_path', 'country_code', 'created_at']),
        ]);
    }
}
