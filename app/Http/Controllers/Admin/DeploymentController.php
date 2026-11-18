<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\DeploymentLog;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\DeploymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DeploymentController extends Controller
{
    public function index(Request $request, DeploymentService $deploymentService): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        return Inertia::render('admin/deployments/index', [
            'settings' => PlatformSetting::deploymentSettings(),
            'environment' => $deploymentService->inspectEnvironment(),
            'migrations' => $deploymentService->inspectMigrations(),
            'logs' => DeploymentLog::query()
                ->orderByDesc('id')
                ->limit(30)
                ->get()
                ->map(fn (DeploymentLog $log): array => [
                    'id' => $log->id,
                    'trigger_source' => $log->trigger_source,
                    'environment' => $log->environment,
                    'branch' => $log->branch,
                    'commit_sha' => $log->commit_sha,
                    'commit_message' => $log->commit_message,
                    'actor' => $log->actor,
                    'status' => $log->status,
                    'migrations_ran' => $log->migrations_ran ?? [],
                    'migrations_count' => $log->migrations_count,
                    'duration_ms' => $log->duration_ms,
                    'output_log' => $log->output_log,
                    'started_at' => $log->started_at?->toIso8601String(),
                    'finished_at' => $log->finished_at?->toIso8601String(),
                ])
                ->values(),
            'generatedKeyPair' => $request->session()->get('generated_ssh_key_pair'),
        ]);
    }

    public function updateSettings(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $validated = $request->validate([
            'provider' => ['required', 'string', Rule::in(['hostinger', 'vps', 'custom'])],
            'github_repo' => ['required', 'string', 'min:3', 'max:160'],
            'deploy_branch' => ['required', 'string', 'min:1', 'max:64'],
            'ssh_host' => ['nullable', 'string', 'max:190'],
            'ssh_port' => ['required', 'integer', 'min:1', 'max:65535'],
            'ssh_username' => ['nullable', 'string', 'max:120'],
            'ssh_target_dir' => ['required', 'string', 'min:2', 'max:255'],
            'php_binary' => ['required', 'string', 'min:2', 'max:160'],
            'composer_binary' => ['required', 'string', 'min:2', 'max:160'],
            'auto_migrate' => ['required', 'boolean'],
            'auto_optimize' => ['required', 'boolean'],
            'auto_health_check' => ['required', 'boolean'],
        ]);

        $current = PlatformSetting::deploymentSettings();

        $updated = [
            'provider' => (string) $validated['provider'],
            'github_repo' => trim((string) $validated['github_repo']),
            'deploy_branch' => trim((string) $validated['deploy_branch']),
            'ssh_host' => trim((string) ($validated['ssh_host'] ?? '')),
            'ssh_port' => (int) $validated['ssh_port'],
            'ssh_username' => trim((string) ($validated['ssh_username'] ?? '')),
            'ssh_target_dir' => trim((string) $validated['ssh_target_dir']),
            'php_binary' => trim((string) $validated['php_binary']),
            'composer_binary' => trim((string) $validated['composer_binary']),
            'auto_migrate' => (bool) $validated['auto_migrate'],
            'auto_optimize' => (bool) $validated['auto_optimize'],
            'auto_health_check' => (bool) $validated['auto_health_check'],
            'webhook_secret' => $current['webhook_secret'],
            'ssh_public_key' => $current['ssh_public_key'],
        ];

        PlatformSetting::setValue('deployment_settings', $updated);

        $audit->log(
            action: 'deployment.settings.updated',
            summary: "Updated Hostinger CI/CD SSH deployment configuration ({$updated['github_repo']} @ {$updated['deploy_branch']})",
            actor: $actor,
            metadata: [
                'provider' => $updated['provider'],
                'github_repo' => $updated['github_repo'],
                'deploy_branch' => $updated['deploy_branch'],
                'ssh_host' => $updated['ssh_host'],
                'ssh_port' => $updated['ssh_port'],
                'auto_migrate' => $updated['auto_migrate'],
            ],
        );

        return back()->with('success', __('Hostinger CI/CD & SSH deployment settings saved.'));
    }

    public function runPipeline(Request $request, DeploymentService $deploymentService, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $data = $request->validate([
            'mode' => ['nullable', 'string', Rule::in(['full', 'migrate_only', 'optimize_only', 'health_only'])],
        ]);

        $mode = (string) ($data['mode'] ?? 'full');

        $log = $deploymentService->executeDeployment([
            'source' => 'admin_panel',
            'actor' => $actor->name,
            'commit_message' => match ($mode) {
                'migrate_only' => 'Manual database migration execution from Admin CI/CD Console',
                'optimize_only' => 'Manual cache optimization & queue restart from Admin CI/CD Console',
                'health_only' => 'Manual system & zero-sum health check from Admin CI/CD Console',
                default => 'Full CI/CD pipeline (Migrate + Optimize + Health Check) from Admin Console',
            },
            'run_migrations' => in_array($mode, ['full', 'migrate_only'], true),
            'run_optimize' => in_array($mode, ['full', 'optimize_only'], true),
            'run_health_check' => in_array($mode, ['full', 'health_only'], true),
        ]);

        $audit->log(
            action: 'deployment.pipeline.executed',
            summary: "Executed CI/CD deployment pipeline #{$log->id} ({$mode}) — status: {$log->status}",
            actor: $actor,
            metadata: [
                'deployment_log_id' => $log->id,
                'mode' => $mode,
                'status' => $log->status,
                'migrations_count' => $log->migrations_count,
                'duration_ms' => $log->duration_ms,
            ],
        );

        if ($log->status !== 'succeeded') {
            return back()->with('error', __("Deployment pipeline #{$log->id} encountered an error. Check the console output log below."));
        }

        return back()->with('success', __("Deployment pipeline #{$log->id} succeeded in {$log->duration_ms} ms ({$log->migrations_count} new migration(s) applied)."));
    }

    public function generateSshKey(Request $request, DeploymentService $deploymentService, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $keyPair = $deploymentService->generateSshKeyPair('mitlance-hostinger-cicd');

        $audit->log(
            action: 'deployment.ssh_key.generated',
            summary: "Generated a new SSH deploy keypair ({$keyPair['algorithm']}) for Hostinger + GitHub Actions",
            actor: $actor,
            metadata: ['algorithm' => $keyPair['algorithm']],
        );

        return back()
            ->with('generated_ssh_key_pair', $keyPair)
            ->with('success', __('New SSH Deploy Keypair generated! Copy the Private Key to GitHub Secrets and the Public Key to Hostinger SSH Access.'));
    }

    public function rotateWebhookSecret(Request $request, DeploymentService $deploymentService, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $deploymentService->regenerateWebhookSecret();

        $audit->log(
            action: 'deployment.webhook_secret.rotated',
            summary: 'Rotated CI/CD deployment webhook secret',
            actor: $actor,
        );

        return back()->with('success', __('Deployment webhook secret rotated.'));
    }

    public function clearLogs(Request $request, AuditLogger $audit): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        abort_unless($actor->can(Permission::SettingsManage->value), 403);

        $deleted = DeploymentLog::query()->delete();

        $audit->log(
            action: 'deployment.logs.cleared',
            summary: "Cleared {$deleted} deployment log entries",
            actor: $actor,
        );

        return back()->with('success', __('Deployment history cleared.'));
    }

    /**
     * Public signed webhook endpoint for GitHub / Hostinger deployment triggers.
     */
    public function handleWebhook(Request $request, DeploymentService $deploymentService): JsonResponse
    {
        $settings = PlatformSetting::deploymentSettings();
        $expectedSecret = $settings['webhook_secret'];

        $providedToken = (string) ($request->header('X-Deploy-Token') ?? $request->input('token', ''));
        $hubSignature = (string) $request->header('X-Hub-Signature-256', '');

        $isValidToken = $providedToken !== '' && hash_equals($expectedSecret, $providedToken);
        $isValidHmac = false;

        if ($hubSignature !== '' && str_starts_with($hubSignature, 'sha256=')) {
            $computedHmac = 'sha256='.hash_hmac('sha256', $request->getContent(), $expectedSecret);
            $isValidHmac = hash_equals($computedHmac, $hubSignature);
        }

        if (! $isValidToken && ! $isValidHmac) {
            return response()->json([
                'message' => 'Invalid deployment webhook token or signature.',
            ], 403);
        }

        $ref = (string) $request->input('ref', '');
        $branch = $ref !== '' && str_starts_with($ref, 'refs/heads/')
            ? substr($ref, 11)
            : (string) $request->input('branch', $settings['deploy_branch']);

        $commitSha = (string) ($request->input('after') ?? $request->input('commit', ''));
        $commitMessage = (string) ($request->input('head_commit.message') ?? $request->input('message', 'Triggered via CI/CD Deployment Webhook'));
        $actor = (string) ($request->input('pusher.name') ?? $request->input('actor', 'github-webhook'));

        $log = $deploymentService->executeDeployment([
            'source' => 'webhook',
            'branch' => $branch,
            'commit_sha' => $commitSha !== '' ? $commitSha : null,
            'commit_message' => $commitMessage,
            'actor' => $actor,
        ]);

        return response()->json([
            'status' => $log->status,
            'deployment_id' => $log->id,
            'branch' => $log->branch,
            'commit_sha' => $log->commit_sha,
            'migrations_count' => $log->migrations_count,
            'migrations_ran' => $log->migrations_ran,
            'duration_ms' => $log->duration_ms,
        ], $log->status === 'succeeded' ? 200 : 500);
    }
}
