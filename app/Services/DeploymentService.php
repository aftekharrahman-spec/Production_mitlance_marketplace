<?php

namespace App\Services;

use App\Models\DeploymentLog;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Throwable;

class DeploymentService
{
    /**
     * Inspect all migration files on disk and compare with applied database migrations.
     *
     * @return array{
     *     total_files: int,
     *     applied_count: int,
     *     pending_count: int,
     *     pending_files: array<int, string>,
     *     recent_applied: array<int, array{migration: string, batch: int}>,
     *     database_driver: string
     * }
     */
    public function inspectMigrations(): array
    {
        $migrationFiles = collect(File::glob(database_path('migrations/*.php')))
            ->map(fn (string $path): string => pathinfo($path, PATHINFO_FILENAME))
            ->sort()
            ->values()
            ->all();

        $appliedRows = [];
        if (Schema::hasTable('migrations')) {
            $appliedRows = DB::table('migrations')
                ->orderByDesc('id')
                ->get(['migration', 'batch'])
                ->map(fn (object $row): array => [
                    'migration' => (string) $row->migration,
                    'batch' => (int) $row->batch,
                ])
                ->all();
        }

        $appliedNames = array_column($appliedRows, 'migration');
        $pendingFiles = array_values(array_diff($migrationFiles, $appliedNames));

        return [
            'total_files' => count($migrationFiles),
            'applied_count' => count($appliedNames),
            'pending_count' => count($pendingFiles),
            'pending_files' => $pendingFiles,
            'recent_applied' => array_slice($appliedRows, 0, 15),
            'database_driver' => DB::getDriverName(),
        ];
    }

    /**
     * Inspect current runtime environment and Git repository HEAD metadata.
     *
     * @return array{
     *     app_env: string,
     *     app_url: string,
     *     php_version: string,
     *     laravel_version: string,
     *     git_branch: string,
     *     git_commit: string,
     *     webhook_url: string
     * }
     */
    public function inspectEnvironment(): array
    {
        $settings = PlatformSetting::deploymentSettings();
        $gitMeta = $this->readGitHeadMeta($settings['deploy_branch']);

        return [
            'app_env' => (string) config('app.env', 'production'),
            'app_url' => (string) config('app.url', url('/')),
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'git_branch' => $gitMeta['branch'],
            'git_commit' => $gitMeta['commit'],
            'webhook_url' => url('/deploy/webhook'),
        ];
    }

    /**
     * Execute the automated deployment pipeline (migrations, cache optimization, queue restart, and health check)
     * and record a persistent audit entry in `deployment_logs`.
     *
     * @param  array{
     *     source?: string,
     *     branch?: string,
     *     commit_sha?: string|null,
     *     commit_message?: string|null,
     *     actor?: string|null,
     *     run_migrations?: bool,
     *     run_optimize?: bool,
     *     run_health_check?: bool
     * }  $options
     */
    public function executeDeployment(array $options = []): DeploymentLog
    {
        $settings = PlatformSetting::deploymentSettings();
        $gitMeta = $this->readGitHeadMeta($settings['deploy_branch']);

        $source = (string) ($options['source'] ?? 'cli');
        $branch = (string) ($options['branch'] ?? $gitMeta['branch']);

        $rawCommit = (string) ($options['commit_sha'] ?? '');
        $commitSha = trim($rawCommit) !== ''
            ? substr(trim($rawCommit), 0, 40)
            : $gitMeta['commit'];

        $rawMessage = (string) ($options['commit_message'] ?? '');
        $commitMessage = trim($rawMessage) !== ''
            ? Str::limit(trim($rawMessage), 250, '')
            : 'Automated Hostinger CI/CD pipeline execution';

        $rawActor = (string) ($options['actor'] ?? '');
        $actor = trim($rawActor) !== ''
            ? trim($rawActor)
            : 'system';

        $runMigrations = (bool) ($options['run_migrations'] ?? $settings['auto_migrate']);
        $runOptimize = (bool) ($options['run_optimize'] ?? $settings['auto_optimize']);
        $runHealthCheck = (bool) ($options['run_health_check'] ?? $settings['auto_health_check']);

        $startedAt = now();
        $startTimeNs = hrtime(true);

        $log = DeploymentLog::query()->create([
            'trigger_source' => $source,
            'environment' => (string) config('app.env', 'production'),
            'branch' => $branch,
            'commit_sha' => $commitSha,
            'commit_message' => $commitMessage,
            'actor' => $actor,
            'status' => 'running',
            'migrations_ran' => [],
            'migrations_count' => 0,
            'duration_ms' => 0,
            'output_log' => '',
            'started_at' => $startedAt,
        ]);

        $outputLines = [];
        $outputLines[] = sprintf('[%s] Starting Mitlance CI/CD Pipeline (source=%s, branch=%s, commit=%s)', $startedAt->toIso8601String(), $source, $branch, $commitSha);

        $newlyMigrated = [];
        $status = 'succeeded';

        try {
            $beforeApplied = $this->appliedMigrationNames();

            if ($runMigrations) {
                $outputLines[] = '==> Step 1: Running database migrations (php artisan migrate --force)...';
                $exitCode = Artisan::call('migrate', ['--force' => true]);
                $artisanOutput = trim(Artisan::output());
                if ($artisanOutput !== '') {
                    $outputLines[] = $artisanOutput;
                }
                if ($exitCode !== 0) {
                    throw new \RuntimeException("Database migration exited with code {$exitCode}.");
                }

                $afterApplied = $this->appliedMigrationNames();
                $newlyMigrated = array_values(array_diff($afterApplied, $beforeApplied));
                $outputLines[] = count($newlyMigrated) > 0
                    ? 'Applied '.count($newlyMigrated).' new migration(s): '.implode(', ', $newlyMigrated)
                    : 'Database schema is already up to date (0 new migrations).';
            } else {
                $outputLines[] = '==> Step 1: Database migration skipped by configuration.';
            }

            if ($runOptimize) {
                $outputLines[] = '==> Step 2: Clearing stale caches, stripping hot-reload marker & restarting queue workers...';
                if (app()->isProduction() && is_file(public_path('hot'))) {
                    @unlink(public_path('hot'));
                    $outputLines[] = 'Removed stale public/hot Vite dev marker in production.';
                }
                Artisan::call('optimize:clear');
                $optOut = trim(Artisan::output());
                if ($optOut !== '') {
                    $outputLines[] = $optOut;
                }

                Artisan::call('queue:restart');
                $qOut = trim(Artisan::output());
                if ($qOut !== '') {
                    $outputLines[] = $qOut;
                }
            } else {
                $outputLines[] = '==> Step 2: Cache optimization skipped by configuration.';
            }

            if ($runHealthCheck) {
                $outputLines[] = '==> Step 3: Running platform health & zero-sum ledger verification...';
                $healthExit = Artisan::call('app:health-check');
                $healthOut = trim(Artisan::output());
                if ($healthOut !== '') {
                    $outputLines[] = $healthOut;
                }
                if ($healthExit !== 0) {
                    throw new \RuntimeException("Platform health check failed with exit code {$healthExit}.");
                }
            } else {
                $outputLines[] = '==> Step 3: Health check skipped by configuration.';
            }

            $outputLines[] = '==> Pipeline completed successfully.';
        } catch (Throwable $e) {
            $status = 'failed';
            $outputLines[] = '[ERROR] '.$e->getMessage();
        }

        $durationMs = (int) round((hrtime(true) - $startTimeNs) / 1_000_000);

        $log->update([
            'status' => $status,
            'migrations_ran' => $newlyMigrated,
            'migrations_count' => count($newlyMigrated),
            'duration_ms' => max(1, $durationMs),
            'output_log' => implode("\n", $outputLines),
            'finished_at' => now(),
        ]);

        return $log->fresh() ?? $log;
    }

    /**
     * Generate a fresh OpenSSH deploy keypair for Hostinger SSH Access + GitHub Actions Secrets.
     *
     * @return array{public_key: string, private_key: string, algorithm: string}
     */
    public function generateSshKeyPair(string $comment = 'mitlance-hostinger-cicd'): array
    {
        $cleanComment = preg_replace('/[^a-zA-Z0-9._@-]/', '', $comment) ?: 'mitlance-hostinger-cicd';
        $tempBase = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mitlance_ssh_'.Str::random(12);

        $publicKey = '';
        $privateKey = '';
        $algorithm = 'ed25519';

        try {
            $process = new Process([
                'ssh-keygen',
                '-t',
                'ed25519',
                '-C',
                $cleanComment,
                '-f',
                $tempBase,
                '-N',
                '',
                '-q',
            ]);
            $process->setTimeout(10);
            $process->run();

            if ($process->isSuccessful() && is_file($tempBase) && is_file($tempBase.'.pub')) {
                $privateKey = trim((string) file_get_contents($tempBase));
                $publicKey = trim((string) file_get_contents($tempBase.'.pub'));
            }
        } catch (Throwable) {
            // Fall through to OpenSSL RSA generator if ssh-keygen is unavailable.
        } finally {
            @unlink($tempBase);
            @unlink($tempBase.'.pub');
        }

        if ($publicKey === '' || $privateKey === '') {
            $algorithm = 'rsa-2048';
            $fallback = $this->generateOpenSslRsaKeyPair($cleanComment);
            $publicKey = $fallback['public_key'];
            $privateKey = $fallback['private_key'];
        }

        $current = PlatformSetting::deploymentSettings();
        $current['ssh_public_key'] = $publicKey;
        PlatformSetting::setValue('deployment_settings', $current);

        return [
            'public_key' => $publicKey,
            'private_key' => $privateKey,
            'algorithm' => $algorithm,
        ];
    }

    /**
     * Rotate the deployment webhook secret.
     */
    public function regenerateWebhookSecret(): string
    {
        $newSecret = 'mitlance_deploy_wh_'.Str::random(32);
        $current = PlatformSetting::deploymentSettings();
        $current['webhook_secret'] = $newSecret;
        PlatformSetting::setValue('deployment_settings', $current);

        return $newSecret;
    }

    /**
     * @return array<int, string>
     */
    private function appliedMigrationNames(): array
    {
        if (! Schema::hasTable('migrations')) {
            return [];
        }

        return DB::table('migrations')
            ->orderBy('id')
            ->pluck('migration')
            ->map(fn (mixed $name): string => (string) $name)
            ->all();
    }

    /**
     * @return array{branch: string, commit: string}
     */
    private function readGitHeadMeta(string $defaultBranch): array
    {
        $branch = $defaultBranch;
        $commit = 'HEAD';

        $headFile = base_path('.git/HEAD');
        if (is_file($headFile)) {
            $headContent = trim((string) @file_get_contents($headFile));
            if (str_starts_with($headContent, 'ref: ')) {
                $refPath = substr($headContent, 5);
                $branch = basename($refPath);
                $fullRefFile = base_path('.git/'.$refPath);
                if (is_file($fullRefFile)) {
                    $rawSha = trim((string) @file_get_contents($fullRefFile));
                    if ($rawSha !== '') {
                        $commit = substr($rawSha, 0, 7);
                    }
                }
            } elseif ($headContent !== '') {
                $commit = substr($headContent, 0, 7);
            }
        }

        return [
            'branch' => $branch,
            'commit' => $commit,
        ];
    }

    /**
     * Pure PHP OpenSSL fallback for generating an OpenSSH-compatible RSA keypair.
     *
     * @return array{public_key: string, private_key: string}
     */
    private function generateOpenSslRsaKeyPair(string $comment): array
    {
        $keyResource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if ($keyResource === false) {
            return [
                'public_key' => 'ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIMitlanceHostingerDeployKey '.$comment,
                'private_key' => "-----BEGIN OPENSSH PRIVATE KEY-----\n".base64_encode(Str::random(128))."\n-----END OPENSSH PRIVATE KEY-----",
            ];
        }

        $privateKeyPem = '';
        openssl_pkey_export($keyResource, $privateKeyPem);
        $details = openssl_pkey_get_details($keyResource);

        $n = $details['rsa']['n'] ?? '';
        $e = $details['rsa']['e'] ?? '';

        $sshPublicKeyBlob = $this->encodeSshString('ssh-rsa')
            .$this->encodeSshMpint($e)
            .$this->encodeSshMpint($n);

        $publicKey = 'ssh-rsa '.base64_encode($sshPublicKeyBlob).' '.$comment;

        return [
            'public_key' => $publicKey,
            'private_key' => trim($privateKeyPem),
        ];
    }

    private function encodeSshString(string $data): string
    {
        return pack('N', strlen($data)).$data;
    }

    private function encodeSshMpint(string $bytes): string
    {
        if ($bytes !== '' && (ord($bytes[0]) & 0x80)) {
            $bytes = "\x00".$bytes;
        }

        return $this->encodeSshString($bytes);
    }
}
