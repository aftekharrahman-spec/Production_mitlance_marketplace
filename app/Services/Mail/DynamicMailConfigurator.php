<?php

namespace App\Services\Mail;

use App\Mail\SmtpTestMail;
use App\Models\MailDeliveryLog;
use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Testing\Fakes\MailFake;
use Throwable;

class DynamicMailConfigurator
{
    private ?string $appliedSignature = null;

    private ?string $initialDefaultDriver = null;

    /**
     * Apply Admin-configured SMTP & mail transport settings cleanly at runtime.
     *
     * @param  array<string, mixed>|null  $overrideSettings
     */
    public function apply(?array $overrideSettings = null, bool $force = false): void
    {
        $this->initialDefaultDriver ??= (string) config('mail.default', 'log');

        if ($overrideSettings === null && $this->isMailFaked()) {
            return;
        }

        if ($overrideSettings === null) {
            try {
                $cfg = PlatformSetting::smtpSettings();
            } catch (Throwable) {
                return;
            }
        } else {
            $cfg = $overrideSettings;
        }

        if (! $force && ! (bool) ($cfg['enabled'] ?? false)) {
            if ($this->appliedSignature !== null && ! $this->isMailFaked()) {
                $defaultDriver = $this->initialDefaultDriver;
                config(['mail.default' => $defaultDriver]);
                Mail::forgetMailers();
                Mail::setDefaultDriver($defaultDriver);
                $this->appliedSignature = null;
            }

            return;
        }

        $password = $overrideSettings !== null && array_key_exists('password_plain', $overrideSettings)
            ? ($overrideSettings['password_plain'] ?: PlatformSetting::decryptedSmtpPassword())
            : PlatformSetting::decryptedSmtpPassword();

        $driver = in_array($cfg['driver'] ?? 'smtp', ['smtp', 'failover', 'log', 'sendmail'], true)
            ? (string) $cfg['driver']
            : 'smtp';

        $host = (string) ($cfg['host'] ?? '127.0.0.1');
        $port = (int) ($cfg['port'] ?? 587);
        $encryption = (string) ($cfg['encryption'] ?? 'tls');
        $username = (string) ($cfg['username'] ?? '');
        $timeout = max(5, min(60, (int) ($cfg['timeout_seconds'] ?? 15)));
        $verifyPeer = (bool) ($cfg['verify_peer'] ?? true);
        $fromAddress = (string) ($cfg['from_address'] ?? config('mail.from.address', 'hello@hirely.test'));
        $fromName = (string) ($cfg['from_name'] ?? config('mail.from.name', 'Mitlance Marketplace'));

        $signature = hash('sha256', json_encode([
            $driver,
            $host,
            $port,
            $encryption,
            $username,
            $password,
            $timeout,
            $verifyPeer,
            $fromAddress,
            $fromName,
            $cfg['reply_to_address'] ?? null,
            $cfg['reply_to_name'] ?? null,
        ], JSON_THROW_ON_ERROR));

        if (! $force && $this->appliedSignature === $signature) {
            return;
        }

        $scheme = ($encryption === 'ssl' || $port === 465) ? 'smtps' : 'smtp';

        config([
            'mail.default' => $driver,
            'mail.from.address' => $fromAddress,
            'mail.from.name' => $fromName,
            'mail.mailers.smtp' => array_merge(config('mail.mailers.smtp', []), [
                'transport' => 'smtp',
                'scheme' => $scheme,
                'host' => $host,
                'port' => $port,
                'encryption' => $encryption === 'none' ? null : $encryption,
                'username' => $username !== '' ? $username : null,
                'password' => $password,
                'timeout' => $timeout,
                'auto_tls' => $encryption !== 'none',
                'verify_peer' => $verifyPeer ? 1 : 0,
            ]),
            'mail.mailers.failover.mailers' => ['smtp', 'log'],
        ]);

        if (! $this->isMailFaked()) {
            Mail::forgetMailers();
            Mail::setDefaultDriver($driver);
        }

        $this->appliedSignature = $signature;
    }

    public function isEmailCategoryAllowed(string $category): bool
    {
        try {
            $cfg = PlatformSetting::smtpSettings();

            if (! $cfg['global_email_enabled']) {
                return false;
            }

            return (bool) ($cfg['email_categories'][$category] ?? true);
        } catch (Throwable) {
            return true;
        }
    }

    /**
     * Execute an explicit diagnostic SMTP send and persist telemetry.
     *
     * @param  array<string, mixed>|null  $overrideConfig
     * @return array{success: bool, mailer: string, latency_ms: int, error: string|null}
     */
    public function testDelivery(string $recipient, string $triggeredBy, ?array $overrideConfig = null): array
    {
        $saved = PlatformSetting::smtpSettings();
        $effective = $overrideConfig !== null ? array_merge($saved, $overrideConfig) : $saved;
        $driver = (string) ($effective['driver'] ?? 'smtp');
        $host = (string) ($effective['host'] ?? '127.0.0.1');
        $port = (int) ($effective['port'] ?? 587);
        $encryption = (string) ($effective['encryption'] ?? 'tls');

        $startNs = hrtime(true);
        $error = null;
        $success = false;

        $this->apply($effective, force: true);

        try {
            Mail::to($recipient)->sendNow(new SmtpTestMail(
                driver: $driver,
                host: $host,
                port: $port,
                encryption: $encryption,
                triggeredBy: $triggeredBy,
                sentAt: now()->toDateTimeString().' UTC',
            ));
            $success = true;
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 1000);
        } finally {
            // Always restore persisted platform/env configuration after probing.
            $this->appliedSignature = null;
            if (! $this->isMailFaked()) {
                Mail::forgetMailers();
                if ($saved['enabled']) {
                    $this->apply($saved, force: true);
                } else {
                    $defaultDriver = $this->initialDefaultDriver ?? (string) config('mail.default', 'log');
                    config(['mail.default' => $defaultDriver]);
                    Mail::setDefaultDriver($defaultDriver);
                }
            }
        }

        $latencyMs = (int) round((hrtime(true) - $startNs) / 1_000_000);

        $this->recordLog(
            mailer: $driver,
            recipientEmail: $recipient,
            subject: 'Mitlance SMTP Configuration Test',
            category: 'smtp_test',
            status: $success ? 'sent' : 'failed',
            latencyMs: $latencyMs,
            errorMessage: $error,
            meta: ['host' => $host, 'port' => $port, 'encryption' => $encryption, 'triggered_by' => $triggeredBy],
        );

        return [
            'success' => $success,
            'mailer' => $driver,
            'latency_ms' => $latencyMs,
            'error' => $error,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function recordLog(
        string $mailer,
        string $recipientEmail,
        string $subject,
        string $category,
        string $status,
        ?int $latencyMs = null,
        ?string $errorMessage = null,
        array $meta = [],
    ): void {
        try {
            MailDeliveryLog::query()->create([
                'mailer' => mb_substr($mailer, 0, 32),
                'recipient_email' => mb_substr($recipientEmail, 0, 160),
                'subject' => mb_substr($subject, 0, 200),
                'category' => mb_substr($category, 0, 50),
                'status' => $status,
                'latency_ms' => $latencyMs,
                'error_message' => $errorMessage,
                'meta' => $meta !== [] ? $meta : null,
            ]);
        } catch (Throwable) {
            // Never allow log persistence failures to break mail delivery.
        }
    }

    private function isMailFaked(): bool
    {
        $root = Mail::getFacadeRoot();

        return is_object($root) && get_class($root) === MailFake::class;
    }
}
