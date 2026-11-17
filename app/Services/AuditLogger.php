<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $metadata
     */
    public function log(
        string $action,
        string $summary,
        ?User $actor = null,
        ?Model $auditable = null,
        ?int $impersonatedUserId = null,
        array $metadata = [],
        ?Request $request = null,
    ): AuditLog {
        $req = $request ?? (app()->bound('request') ? request() : null);

        return AuditLog::query()->create([
            'actor_id' => $actor?->id,
            'impersonated_user_id' => $impersonatedUserId,
            'action' => $action,
            'auditable_type' => $auditable !== null ? $auditable->getMorphClass() : null,
            'auditable_id' => $auditable?->getKey(),
            'summary' => mb_substr($summary, 0, 255),
            'metadata' => $metadata !== [] ? $metadata : null,
            'ip_address' => $req?->ip(),
            'user_agent' => $req?->userAgent() ? mb_substr((string) $req->userAgent(), 0, 255) : null,
            'created_at' => CarbonImmutable::now(),
        ]);
    }
}
