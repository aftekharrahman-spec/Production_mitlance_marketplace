<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $project_job_id
 * @property int $seller_id
 * @property int $invited_by
 * @property string|null $message
 * @property CarbonImmutable|null $responded_at
 */
class ProjectJobInvitation extends Model
{
    protected $fillable = [
        'project_job_id',
        'seller_id',
        'invited_by',
        'message',
        'responded_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'responded_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<ProjectJob, $this>
     */
    public function job(): BelongsTo
    {
        return $this->belongsTo(ProjectJob::class, 'project_job_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'seller_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
