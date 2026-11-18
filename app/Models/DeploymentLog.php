<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $trigger_source
 * @property string $environment
 * @property string $branch
 * @property string|null $commit_sha
 * @property string|null $commit_message
 * @property string|null $actor
 * @property string $status
 * @property array<int, string>|null $migrations_ran
 * @property int $migrations_count
 * @property int $duration_ms
 * @property string|null $output_log
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 */
class DeploymentLog extends Model
{
    protected $fillable = [
        'trigger_source',
        'environment',
        'branch',
        'commit_sha',
        'commit_message',
        'actor',
        'status',
        'migrations_ran',
        'migrations_count',
        'duration_ms',
        'output_log',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'migrations_ran' => 'array',
            'migrations_count' => 'integer',
            'duration_ms' => 'integer',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
