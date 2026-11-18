<?php

use App\Enums\Role;
use App\Models\DeploymentLog;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\ReferenceDataSeeder;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(ReferenceDataSeeder::class);
});

test('admin can view the Hostinger CI/CD deployment dashboard and inspect database migrations', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();
    $buyer = User::factory()->buyer()->create();

    $this->actingAs($buyer)
        ->get(route('admin.deployments.index'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.deployments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/deployments/index')
            ->has('settings')
            ->has('environment')
            ->has('migrations', fn (Assert $m) => $m
                ->where('pending_count', 0)
                ->etc()
            )
            ->has('logs')
        );
});

test('admin can configure Hostinger SSH settings, generate an SSH deploy keypair, and rotate the webhook secret', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();

    $this->actingAs($admin)
        ->from('/admin/deployments')
        ->put(route('admin.deployments.settings.update'), [
            'provider' => 'hostinger',
            'github_repo' => 'aftekharrahman-spec/Production_mitlance_marketplace',
            'deploy_branch' => 'main',
            'ssh_host' => '145.223.88.101',
            'ssh_port' => 65002,
            'ssh_username' => 'u987654321',
            'ssh_target_dir' => '/home/u987654321/domains/mitlance.com/public_html',
            'php_binary' => '/opt/alt/php84/usr/bin/php',
            'composer_binary' => '/usr/local/bin/composer',
            'auto_migrate' => true,
            'auto_optimize' => true,
            'auto_health_check' => true,
        ])
        ->assertRedirect('/admin/deployments');

    $settings = PlatformSetting::deploymentSettings();
    expect($settings['ssh_host'])->toBe('145.223.88.101')
        ->and($settings['ssh_port'])->toBe(65002)
        ->and($settings['ssh_username'])->toBe('u987654321')
        ->and($settings['ssh_target_dir'])->toBe('/home/u987654321/domains/mitlance.com/public_html')
        ->and($settings['auto_migrate'])->toBeTrue();

    // Generate SSH keypair
    $this->actingAs($admin)
        ->from('/admin/deployments')
        ->post(route('admin.deployments.ssh-key'))
        ->assertRedirect('/admin/deployments')
        ->assertSessionHas('generated_ssh_key_pair');

    $afterKeySettings = PlatformSetting::deploymentSettings();
    expect($afterKeySettings['ssh_public_key'])->not->toBeNull()
        ->and($afterKeySettings['ssh_public_key'])->toContain('mitlance-hostinger-cicd');

    // Rotate webhook secret
    $oldSecret = $afterKeySettings['webhook_secret'];
    $this->actingAs($admin)
        ->from('/admin/deployments')
        ->post(route('admin.deployments.webhook-secret'))
        ->assertRedirect('/admin/deployments');

    expect(PlatformSetting::deploymentSettings()['webhook_secret'])->not->toBe($oldSecret);
});

test('admin can trigger the CI/CD pipeline from the dashboard and via php artisan deploy:run', function () {
    $admin = User::factory()->staff(Role::SuperAdmin)->create();

    $this->actingAs($admin)
        ->from('/admin/deployments')
        ->post(route('admin.deployments.run'), [
            'mode' => 'full',
        ])
        ->assertRedirect('/admin/deployments');

    $adminLog = DeploymentLog::query()->latest('id')->first();
    expect($adminLog)->not->toBeNull()
        ->and($adminLog->trigger_source)->toBe('admin_panel')
        ->and($adminLog->status)->toBe('succeeded')
        ->and($adminLog->output_log)->toContain('Running database migrations');

    // Also test the CLI command used by GitHub Actions over SSH
    $this->artisan('deploy:run', [
        '--source' => 'github_actions',
        '--branch' => 'main',
        '--commit' => 'e254acd998877',
        '--actor' => 'aftekharrahman-spec',
        '--message' => 'feat: add new database migration and deploy to Hostinger',
    ])->assertSuccessful();

    $cliLog = DeploymentLog::query()->latest('id')->first();
    expect($cliLog)->not->toBeNull()
        ->and($cliLog->trigger_source)->toBe('github_actions')
        ->and($cliLog->commit_sha)->toBe('e254acd998877')
        ->and($cliLog->actor)->toBe('aftekharrahman-spec')
        ->and($cliLog->status)->toBe('succeeded');
});

test('signed deployment webhook verifies token or GitHub HMAC signature and executes auto-migration pipeline', function () {
    $secret = PlatformSetting::deploymentSettings()['webhook_secret'];

    // 1. Invalid token should be rejected with 403
    $this->postJson(route('deploy.webhook'), [
        'ref' => 'refs/heads/main',
        'after' => '112233445566',
    ], [
        'X-Deploy-Token' => 'invalid_token_xyz',
    ])->assertForbidden();

    // 2. Valid X-Deploy-Token should trigger deployment and return 200
    $this->postJson(route('deploy.webhook'), [
        'ref' => 'refs/heads/main',
        'after' => '998877665544',
        'head_commit' => ['message' => 'Auto-deploy via X-Deploy-Token'],
        'pusher' => ['name' => 'hostinger-bot'],
    ], [
        'X-Deploy-Token' => $secret,
    ])->assertOk()
        ->assertJsonPath('status', 'succeeded')
        ->assertJsonPath('branch', 'main')
        ->assertJsonPath('commit_sha', '998877665544');

    // 3. Valid GitHub X-Hub-Signature-256 HMAC should also succeed
    $payload = json_encode([
        'ref' => 'refs/heads/main',
        'after' => 'aabbccddeeff',
        'head_commit' => ['message' => 'Auto-deploy via GitHub HMAC'],
        'pusher' => ['name' => 'github-actions'],
    ], JSON_THROW_ON_ERROR);

    $signature = 'sha256='.hash_hmac('sha256', $payload, $secret);

    $this->call(
        'POST',
        route('deploy.webhook'),
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE_256' => $signature,
        ],
        $payload
    )->assertOk()
        ->assertJsonPath('status', 'succeeded')
        ->assertJsonPath('commit_sha', 'aabbccddeeff');
});
