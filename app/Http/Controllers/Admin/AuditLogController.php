<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::AuditView->value), 403);

        $search = trim($request->string('q')->toString());
        $actionFilter = trim($request->string('action', 'all')->toString());
        $actorFilter = $request->string('actor_id', 'all')->toString();
        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $search).'%';

        $logs = AuditLog::query()
            ->with(['actor:id,name,email', 'impersonatedUser:id,name,username'])
            ->when($search !== '', function ($q) use ($like): void {
                $q->where(fn ($sq) => $sq->where('summary', 'like', $like)
                    ->orWhere('action', 'like', $like)
                    ->orWhere('ip_address', 'like', $like));
            })
            ->when($actionFilter !== 'all' && $actionFilter !== '', function ($q) use ($actionFilter): void {
                $prefix = str_replace(['%', '_'], ['\\%', '\\_'], $actionFilter).'%';
                $q->where('action', 'like', $prefix);
            })
            ->when($actorFilter !== 'all' && ctype_digit($actorFilter), fn ($q) => $q->where('actor_id', (int) $actorFilter))
            ->latest('id')
            ->paginate(30)
            ->withQueryString();

        $staffActors = User::query()
            ->where('is_staff', true)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])
            ->values();

        return Inertia::render('admin/audit/index', [
            'filters' => [
                'q' => $search,
                'action' => $actionFilter,
                'actor_id' => $actorFilter,
            ],
            'staffActors' => $staffActors,
            'logs' => collect($logs->items())->map(fn (AuditLog $log) => [
                'id' => $log->id,
                'action' => $log->action,
                'summary' => $log->summary,
                'actor_name' => $log->actor !== null ? $log->actor->name : 'System',
                'actor_email' => $log->actor?->email,
                'impersonated_name' => $log->impersonatedUser?->name,
                'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : null,
                'auditable_id' => $log->auditable_id,
                'metadata' => $log->metadata,
                'ip_address' => $log->ip_address,
                'created_at' => $log->created_at->toIso8601String(),
            ])->values(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'total' => $logs->total(),
                'prev_url' => $logs->previousPageUrl(),
                'next_url' => $logs->nextPageUrl(),
            ],
        ]);
    }
}
