<?php

namespace App\Console\Commands;

use App\Services\DeploymentService;
use Illuminate\Console\Command;

class RunDeploymentCommand extends Command
{
    protected $signature = 'deploy:run
                            {--source=cli : Trigger source (github_actions, webhook, admin_panel, cli)}
                            {--branch= : Deployed Git branch name}
                            {--commit= : Deployed Git commit SHA}
                            {--message= : Commit message or deployment description}
                            {--actor= : Actor or GitHub username}
                            {--skip-migrate : Skip running database migrations}
                            {--skip-optimize : Skip clearing/rebuilding caches}
                            {--skip-health : Skip running app:health-check}';

    protected $description = 'Execute the Mitlance CI/CD deployment pipeline (auto-migrations, cache optimization, queue restart, and health verification) and log the result.';

    public function handle(DeploymentService $deploymentService): int
    {
        $options = [
            'source' => (string) ($this->option('source') ?: 'cli'),
            'run_migrations' => ! (bool) $this->option('skip-migrate'),
            'run_optimize' => ! (bool) $this->option('skip-optimize'),
            'run_health_check' => ! (bool) $this->option('skip-health'),
        ];

        if (is_string($this->option('branch')) && trim($this->option('branch')) !== '') {
            $options['branch'] = trim($this->option('branch'));
        }
        if (is_string($this->option('commit')) && trim($this->option('commit')) !== '') {
            $options['commit_sha'] = trim($this->option('commit'));
        }
        if (is_string($this->option('message')) && trim($this->option('message')) !== '') {
            $options['commit_message'] = trim($this->option('message'));
        }
        if (is_string($this->option('actor')) && trim($this->option('actor')) !== '') {
            $options['actor'] = trim($this->option('actor'));
        }

        $log = $deploymentService->executeDeployment($options);

        if ($log->output_log) {
            $this->line($log->output_log);
        }

        if ($log->status !== 'succeeded') {
            $this->error("Deployment pipeline #{$log->id} failed ({$log->duration_ms} ms).");

            return self::FAILURE;
        }

        $this->info("Deployment pipeline #{$log->id} succeeded in {$log->duration_ms} ms ({$log->migrations_count} migration(s) applied).");

        return self::SUCCESS;
    }
}
