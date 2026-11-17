<?php

namespace App\Services\Notifications;

use App\Models\PlatformSetting;
use App\Models\PushSubscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Pure-PHP standards-compliant Web Push Engine:
 * - RFC 8292: VAPID JWT ES256 signing
 * - RFC 8291: aes128gcm content encryption via ECDH P-256 + HKDF-SHA256 + AES-128-GCM
 */
class WebPushService
{
    private const P256_SPKI_PREFIX_HEX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /**
     * Resolve OpenSSL configuration path across Windows PHP binaries and Linux environments.
     *
     * @return array<string, mixed>
     */
    public static function openSslOptions(): array
    {
        $envConf = getenv('OPENSSL_CONF');
        if (is_string($envConf) && $envConf !== '' && file_exists($envConf)) {
            return ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $envConf];
        }

        $phpDir = dirname(PHP_BINARY);
        foreach ([$phpDir.'/extras/ssl/openssl.cnf', $phpDir.'/openssl.cnf'] as $candidate) {
            if (file_exists($candidate)) {
                return ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $candidate];
            }
        }

        return ['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC];
    }

    /**
     * Generate a fresh P-256 VAPID keypair.
     *
     * @return array{public_key: string, private_key_pem: string}
     */
    public function generateVapidKeyPair(): array
    {
        $opts = self::openSslOptions();
        $key = openssl_pkey_new($opts);
        if ($key === false) {
            throw new RuntimeException('Unable to generate ECDSA P-256 VAPID keypair via OpenSSL.');
        }

        $details = openssl_pkey_get_details($key);
        if (! is_array($details) || ! isset($details['ec']['x'], $details['ec']['y'])) {
            throw new RuntimeException('Unable to read EC point coordinates for VAPID public key.');
        }

        $x = str_pad((string) $details['ec']['x'], 32, "\x00", STR_PAD_LEFT);
        $y = str_pad((string) $details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
        $uncompressedPublic = "\x04".$x.$y;

        $privatePem = '';
        if (! openssl_pkey_export($key, $privatePem, null, $opts)) {
            throw new RuntimeException('Unable to export VAPID private PEM key.');
        }

        return [
            'public_key' => self::base64UrlEncode($uncompressedPublic),
            'private_key_pem' => $privatePem,
        ];
    }

    /**
     * Deliver a push payload to every active device belonging to a user.
     *
     * @param  array<string, mixed>  $payload
     * @return array{sent: int, failed: int}
     */
    public function sendToUser(User $user, array $payload, ?string $urgency = null, ?int $ttl = null): array
    {
        $sent = 0;
        $failed = 0;

        $subscriptions = $user->pushSubscriptions()->active()->get();
        foreach ($subscriptions as $sub) {
            $res = $this->sendToSubscription($sub, $payload, $urgency, $ttl);
            if ($res['success']) {
                $sent++;
            } else {
                $failed++;
            }
        }

        return ['sent' => $sent, 'failed' => $failed];
    }

    /**
     * Encrypt and transmit a single Web Push request cleanly.
     *
     * @param  array<string, mixed>  $payload
     * @return array{success: bool, status_code: int|null, error: string|null}
     */
    public function sendToSubscription(
        PushSubscription $subscription,
        array $payload,
        ?string $urgency = null,
        ?int $ttl = null,
    ): array {
        $settings = PlatformSetting::pushSettings();
        $publicKey = $settings['vapid_public_key'];
        $privatePem = PlatformSetting::decryptedVapidPrivateKey();

        if (! $publicKey || ! $privatePem) {
            return ['success' => false, 'status_code' => null, 'error' => 'VAPID keys are not configured.'];
        }

        try {
            $json = json_encode($payload, JSON_THROW_ON_ERROR);
            $encryptedBody = $this->encryptPayload(
                payload: $json,
                uaPublicBase64Url: $subscription->public_key,
                authSecretBase64Url: $subscription->decryptedAuthToken(),
            );

            $jwt = $this->signVapidJwt(
                endpoint: $subscription->endpoint,
                subject: $settings['subject'],
                privatePem: $privatePem,
            );

            $effectiveTtl = $ttl ?? $settings['default_ttl_seconds'];
            $effectiveUrgency = $urgency ?? $settings['default_urgency'];

            $response = Http::timeout(10)
                ->withHeaders([
                    'Authorization' => "vapid t={$jwt}, k={$publicKey}",
                    'Content-Encoding' => 'aes128gcm',
                    'TTL' => (string) $effectiveTtl,
                    'Urgency' => $effectiveUrgency,
                ])
                ->withBody($encryptedBody, 'application/octet-stream')
                ->post($subscription->endpoint);

            $status = $response->status();

            if ($response->successful()) {
                $subscription->forceFill([
                    'last_pushed_at' => CarbonImmutable::now(),
                    'failure_count' => 0,
                    'last_error' => null,
                ])->save();

                return ['success' => true, 'status_code' => $status, 'error' => null];
            }

            $expired = in_array($status, [404, 410], true);
            $nextFailures = $subscription->failure_count + 1;
            $err = "HTTP {$status}: ".mb_substr($response->body() ?: 'Push service rejected payload', 0, 220);

            $subscription->forceFill([
                'failure_count' => $nextFailures,
                'last_error' => $err,
                'is_active' => ! $expired && $nextFailures < 5,
            ])->save();

            return ['success' => false, 'status_code' => $status, 'error' => $err];
        } catch (Throwable $e) {
            $nextFailures = $subscription->failure_count + 1;
            $err = mb_substr($e->getMessage(), 0, 250);

            $subscription->forceFill([
                'failure_count' => $nextFailures,
                'last_error' => $err,
                'is_active' => $nextFailures < 5,
            ])->save();

            return ['success' => false, 'status_code' => null, 'error' => $err];
        }
    }

    /**
     * Encrypt notification JSON using RFC 8291 (`aes128gcm`) scheme.
     */
    public function encryptPayload(string $payload, string $uaPublicBase64Url, string $authSecretBase64Url): string
    {
        $uaPublic = self::base64UrlDecode($uaPublicBase64Url);
        $authSecret = self::base64UrlDecode($authSecretBase64Url);

        if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04") {
            throw new RuntimeException('Invalid client p256dh uncompressed EC public key.');
        }

        if (strlen($authSecret) !== 16) {
            throw new RuntimeException('Invalid client Web Push auth secret.');
        }

        $opts = self::openSslOptions();
        $asKey = openssl_pkey_new($opts);
        if ($asKey === false) {
            throw new RuntimeException('Failed to create ephemeral ECDH keypair.');
        }

        $asDetails = openssl_pkey_get_details($asKey);
        if (! is_array($asDetails) || ! isset($asDetails['ec']['x'], $asDetails['ec']['y'])) {
            throw new RuntimeException('Failed to read ephemeral ECDH public coordinates.');
        }

        $asPublic = "\x04"
            .str_pad((string) $asDetails['ec']['x'], 32, "\x00", STR_PAD_LEFT)
            .str_pad((string) $asDetails['ec']['y'], 32, "\x00", STR_PAD_LEFT);

        $uaPublicPem = self::rawP256PublicKeyToPem($uaPublic);
        $uaOpenSslPub = openssl_pkey_get_public($uaPublicPem);
        if ($uaOpenSslPub === false) {
            throw new RuntimeException('Unable to load client p256dh public key into OpenSSL.');
        }

        $sharedSecret = openssl_pkey_derive($uaOpenSslPub, $asKey, 32);
        if (! is_string($sharedSecret) || $sharedSecret === '') {
            throw new RuntimeException('ECDH shared secret derivation failed.');
        }

        $ikmInfo = "WebPush: info\x00".$uaPublic.$asPublic;
        $ikm = hash_hkdf('sha256', $sharedSecret, 32, $ikmInfo, $authSecret);

        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        $padded = $payload."\x02";
        $tag = '';
        $ciphertext = openssl_encrypt($padded, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($ciphertext === false) {
            throw new RuntimeException('AES-128-GCM encryption failed.');
        }

        $header = $salt.pack('N', 4096).chr(65).$asPublic;

        return $header.$ciphertext.$tag;
    }

    /**
     * Sign an ES256 VAPID JWT per RFC 8292.
     */
    public function signVapidJwt(string $endpoint, string $subject, string $privatePem, ?int $expiresAt = null): string
    {
        $parsed = parse_url($endpoint);
        $scheme = $parsed['scheme'] ?? 'https';
        $host = $parsed['host'] ?? '';
        $port = isset($parsed['port']) ? ":{$parsed['port']}" : '';
        $audience = "{$scheme}://{$host}{$port}";

        $header = self::base64UrlEncode(json_encode(['typ' => 'JWT', 'alg' => 'ES256'], JSON_THROW_ON_ERROR));
        $claims = self::base64UrlEncode(json_encode([
            'aud' => $audience,
            'exp' => $expiresAt ?? (time() + 43200),
            'sub' => $subject,
        ], JSON_THROW_ON_ERROR));

        $signingInput = "{$header}.{$claims}";
        $privateKey = openssl_pkey_get_private($privatePem);
        if ($privateKey === false) {
            throw new RuntimeException('Invalid VAPID private PEM key.');
        }

        $derSig = '';
        if (! openssl_sign($signingInput, $derSig, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Failed to sign VAPID JWT.');
        }

        $rawSig = self::derToRawEcdsa($derSig);

        return "{$signingInput}.".self::base64UrlEncode($rawSig);
    }

    public static function rawP256PublicKeyToPem(string $raw65BytePoint): string
    {
        $der = hex2bin(self::P256_SPKI_PREFIX_HEX).$raw65BytePoint;

        return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
    }

    public static function base64UrlEncode(string $binary): string
    {
        return rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    public static function base64UrlDecode(string $encoded): string
    {
        $padded = strtr($encoded, '-_', '+/');
        $mod = strlen($padded) % 4;
        if ($mod > 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }

        return (string) base64_decode($padded, true);
    }

    /**
     * Convert OpenSSL ASN.1 DER ECDSA signature into fixed 64-byte raw R || S format.
     */
    private static function derToRawEcdsa(string $der): string
    {
        if (strlen($der) < 8 || $der[0] !== "\x30") {
            throw new RuntimeException('Unexpected DER signature framing.');
        }

        $offset = 2;
        if (ord($der[1]) > 0x80) {
            $offset += ord($der[1]) - 0x80;
        }

        if ($der[$offset] !== "\x02") {
            throw new RuntimeException('Invalid DER integer tag for R.');
        }
        $rLen = ord($der[$offset + 1]);
        $r = substr($der, $offset + 2, $rLen);
        $offset += 2 + $rLen;

        if ($der[$offset] !== "\x02") {
            throw new RuntimeException('Invalid DER integer tag for S.');
        }
        $sLen = ord($der[$offset + 1]);
        $s = substr($der, $offset + 2, $sLen);

        $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
        $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);

        return substr($r, -32).substr($s, -32);
    }
}
