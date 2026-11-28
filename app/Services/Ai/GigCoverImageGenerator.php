<?php

namespace App\Services\Ai;

use App\Models\PlatformSetting;
use App\Support\StorageDisks;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Generates and safely stores 1280×769 marketplace-grade Gig Cover Images:
 *  1) Calls OpenRouter's lowest-cost AI image model (with dual-modality auto-routing + automatic fallback image model)
 *     using strict SSRF public-IP validation & raster magic-byte verification.
 *  2) Respects Super Admin's allow_builtin_fallback setting — falling back to Mitlance GD Studio ONLY when permitted
 *     and ALWAYS surfacing exact image_provider & image_error telemetry.
 */
class GigCoverImageGenerator
{
    public const WIDTH = 1280;

    public const HEIGHT = 769;

    private const MAX_REMOTE_BYTES = 8_388_608; // 8 MB for high-DPI AI PNGs

    public function __construct(
        private readonly OpenRouterClient $openRouter,
    ) {}

    /**
     * @param  array<string, mixed>  $blueprint
     * @param  array<string, mixed>|null  $artDirection
     * @return array{
     *     path: string,
     *     disk: string,
     *     width: int,
     *     height: int,
     *     model_used: string,
     *     image_provider: 'openrouter_ai'|'studio_fallback',
     *     prompt: string,
     *     estimated_cost_micros: int,
     *     image_error: string|null
     * }
     *
     * @throws ValidationException
     */
    public function generate(
        int $userId,
        array $blueprint,
        ?string $customPrompt = null,
        ?array $artDirection = null,
    ): array {
        $settings = PlatformSetting::aiAgentSettings();
        $disk = StorageDisks::publicMedia();

        $prompt = trim((string) (
            $customPrompt
            ?: ($artDirection['image_prompt'] ?? null)
            ?: ($blueprint['cover_prompt'] ?? '')
        ));

        if ($prompt === '') {
            $title = (string) ($blueprint['title'] ?? 'Professional Marketplace Service');
            $niche = (string) ($blueprint['subcategory_name'] ?? $blueprint['category_name'] ?? 'Digital Services');
            $prompt = "Award-winning 16:9 commercial freelance marketplace thumbnail for {$niche}: {$title}. Crisp studio lighting, sleek modern hero visual, harmonious autonomous palette, photorealistic editorial polish, zero watermarks, zero contact details.";
        }

        $imageError = null;
        $wantsAiImage = $settings['image_model'] !== 'built_in_studio' && $settings['image_model'] !== '';

        // 1. Real OpenRouter AI Image Generation (Primary + Fallback Image Model)
        if ($wantsAiImage) {
            try {
                $aiResult = $this->openRouter->generateImage($prompt);
                if ($aiResult !== null) {
                    $bytes = $this->resolveSafeImageBytes($aiResult['source']);
                    if ($bytes === null) {
                        $imageError = 'OpenRouter image asset was blocked by SSRF or size validation.';
                    } else {
                        $normalized = $this->normalizeImageBytes($bytes);
                        if ($normalized === null) {
                            $imageError = 'OpenRouter returned unreadable or unsupported image format.';
                        } else {
                            $path = "ai-gigs/{$userId}/".Str::uuid().'.png';
                            Storage::disk($disk)->put($path, $normalized['bytes']);

                            return [
                                'path' => $path,
                                'disk' => $disk,
                                'width' => $normalized['width'],
                                'height' => $normalized['height'],
                                'model_used' => $aiResult['model'],
                                'image_provider' => 'openrouter_ai',
                                'prompt' => $prompt,
                                'estimated_cost_micros' => $aiResult['estimated_cost_micros'],
                                'image_error' => null,
                            ];
                        }
                    }
                }
            } catch (Throwable $e) {
                $imageError = $e->getMessage();
            }

            if (! $settings['allow_builtin_fallback']) {
                throw ValidationException::withMessages([
                    'cover' => __('OpenRouter AI thumbnail generation failed: :msg', [
                        'msg' => $imageError ?? 'Unknown upstream error.',
                    ]),
                ]);
            }
        }

        // 2. Emergency / Offline 1280×769 Editorial Cover Studio (GD)
        $studioBytes = $this->renderEditorialStudioCover($blueprint);
        $path = "ai-gigs/{$userId}/".Str::uuid().'.png';
        Storage::disk($disk)->put($path, $studioBytes);

        return [
            'path' => $path,
            'disk' => $disk,
            'width' => self::WIDTH,
            'height' => self::HEIGHT,
            'model_used' => 'built_in_studio',
            'image_provider' => 'studio_fallback',
            'prompt' => $prompt,
            'estimated_cost_micros' => 0,
            'image_error' => $imageError,
        ];
    }

    /**
     * Validate & convert an OpenRouter test image source into a safe PNG data URI for Super Admin live preview.
     */
    public function verifyAndBuildPreviewDataUri(string $source): ?string
    {
        $bytes = $this->resolveSafeImageBytes($source);
        if ($bytes === null) {
            return null;
        }

        $normalized = $this->normalizeImageBytes($bytes, 640, 384);
        if ($normalized === null) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode($normalized['bytes']);
    }

    /**
     * Decode base64 image data URI OR safely fetch public HTTPS URL with strict SSRF IP filtering.
     */
    private function resolveSafeImageBytes(string $source): ?string
    {
        if (str_starts_with($source, 'data:image/')) {
            if (! preg_match('#^data:image/(png|jpeg|jpg|webp);base64,(.+)$#is', $source, $m)) {
                return null;
            }
            $decoded = base64_decode($m[2], true);
            if (! is_string($decoded) || $decoded === '' || strlen($decoded) > self::MAX_REMOTE_BYTES) {
                return null;
            }

            return $decoded;
        }

        if (! str_starts_with($source, 'https://')) {
            return null;
        }

        $host = parse_url($source, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        // SSRF defense: reject private, loopback, link-local, and reserved IPs
        $ips = @gethostbynamel($host);
        if (! is_array($ips) || $ips === []) {
            return null;
        }

        foreach ($ips as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return null;
            }
        }

        $resp = Http::timeout(25)->withOptions(['allow_redirects' => false])->get($source);
        if ($resp->failed()) {
            return null;
        }

        $body = $resp->body();
        if ($body === '' || strlen($body) > self::MAX_REMOTE_BYTES) {
            return null;
        }

        return $body;
    }

    /**
     * Verify real raster image magic bytes and aspect-preserving center-crop/resize to target PNG dimensions.
     *
     * @return array{bytes: string, width: int, height: int}|null
     */
    private function normalizeImageBytes(string $rawBytes, int $targetW = self::WIDTH, int $targetH = self::HEIGHT): ?array
    {
        $info = @getimagesizefromstring($rawBytes);
        if ($info === false) {
            return null;
        }

        $allowedMimes = ['image/png', 'image/jpeg', 'image/webp'];
        if (! in_array($info['mime'], $allowedMimes, true)) {
            return null;
        }

        if (! function_exists('imagecreatefromstring')) {
            return ['bytes' => $rawBytes, 'width' => (int) $info[0], 'height' => (int) $info[1]];
        }

        $src = @imagecreatefromstring($rawBytes);
        if (! $src) {
            return null;
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);

        // Aspect-preserving cover crop so AI artwork is NEVER stretched or squished
        $targetRatio = $targetW / $targetH;
        $srcRatio = $srcW / $srcH;

        $cropX = 0;
        $cropY = 0;
        $cropW = $srcW;
        $cropH = $srcH;

        if ($srcRatio > $targetRatio + 0.01) {
            $cropW = max(1, (int) round($srcH * $targetRatio));
            $cropX = (int) floor(($srcW - $cropW) / 2);
        } elseif ($srcRatio < $targetRatio - 0.01) {
            $cropH = max(1, (int) round($srcW / $targetRatio));
            $cropY = (int) floor(($srcH - $cropH) / 2);
        }

        $dst = imagecreatetruecolor($targetW, $targetH);
        if (! $dst) {
            imagedestroy($src);

            return null;
        }

        imagecopyresampled($dst, $src, 0, 0, $cropX, $cropY, $targetW, $targetH, $cropW, $cropH);
        ob_start();
        imagepng($dst, null, 6);
        $png = ob_get_clean();
        imagedestroy($src);
        imagedestroy($dst);

        if (! is_string($png) || $png === '') {
            return null;
        }

        return ['bytes' => $png, 'width' => $targetW, 'height' => $targetH];
    }

    /**
     * Render a crisp 1280×769 emergency offline marketplace cover PNG using PHP GD.
     *
     * @param  array<string, mixed>  $blueprint
     */
    private function renderEditorialStudioCover(array $blueprint): string
    {
        $theme = (string) ($blueprint['visual_theme'] ?? 'indigo');
        $palettes = [
            'indigo' => ['top' => [15, 23, 42], 'bot' => [30, 27, 75], 'acc1' => [79, 70, 229], 'acc2' => [56, 189, 248], 'pill' => [99, 102, 241]],
            'emerald' => ['top' => [6, 28, 26], 'bot' => [13, 51, 45], 'acc1' => [16, 185, 129], 'acc2' => [45, 212, 191], 'pill' => [5, 150, 105]],
            'violet' => ['top' => [24, 16, 44], 'bot' => [46, 16, 101], 'acc1' => [139, 92, 246], 'acc2' => [236, 72, 153], 'pill' => [124, 58, 237]],
            'amber' => ['top' => [28, 25, 23], 'bot' => [69, 26, 3], 'acc1' => [245, 158, 11], 'acc2' => [251, 146, 60], 'pill' => [217, 119, 6]],
            'slate' => ['top' => [15, 23, 42], 'bot' => [30, 41, 59], 'acc1' => [14, 165, 233], 'acc2' => [148, 163, 184], 'pill' => [2, 132, 199]],
        ];
        $pal = $palettes[$theme] ?? $palettes['indigo'];

        $im = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagealphablending($im, true);
        imagesavealpha($im, true);

        for ($y = 0; $y < self::HEIGHT; $y++) {
            $t = $y / max(1, self::HEIGHT - 1);
            $r = (int) round($pal['top'][0] + ($pal['bot'][0] - $pal['top'][0]) * $t);
            $g = (int) round($pal['top'][1] + ($pal['bot'][1] - $pal['top'][1]) * $t);
            $b = (int) round($pal['top'][2] + ($pal['bot'][2] - $pal['top'][2]) * $t);
            $col = imagecolorallocate($im, $r, $g, $b);
            imageline($im, 0, $y, self::WIDTH, $y, $col);
        }

        $gridCol = imagecolorallocatealpha($im, 255, 255, 255, 118);
        for ($gx = 80; $gx < self::WIDTH; $gx += 80) {
            imageline($im, $gx, 0, $gx, self::HEIGHT, $gridCol);
        }
        for ($gy = 80; $gy < self::HEIGHT; $gy += 80) {
            imageline($im, 0, $gy, self::WIDTH, $gy, $gridCol);
        }

        $orb1 = imagecolorallocatealpha($im, $pal['acc1'][0], $pal['acc1'][1], $pal['acc1'][2], 95);
        $orb2 = imagecolorallocatealpha($im, $pal['acc2'][0], $pal['acc2'][1], $pal['acc2'][2], 102);
        imagefilledellipse($im, 1020, 220, 520, 520, $orb1);
        imagefilledellipse($im, 1120, 580, 420, 420, $orb2);

        $cardBg = imagecolorallocatealpha($im, 15, 23, 42, 32);
        $cardBorder = imagecolorallocatealpha($im, 255, 255, 255, 92);
        imagefilledrectangle($im, 820, 120, 1200, 645, $cardBg);
        imagerectangle($im, 820, 120, 1200, 645, $cardBorder);

        $accentSolid = imagecolorallocate($im, $pal['acc1'][0], $pal['acc1'][1], $pal['acc1'][2]);
        $accent2Solid = imagecolorallocate($im, $pal['acc2'][0], $pal['acc2'][1], $pal['acc2'][2]);
        $white = imagecolorallocate($im, 248, 250, 252);
        $muted = imagecolorallocate($im, 203, 213, 225);
        $pillBg = imagecolorallocate($im, $pal['pill'][0], $pal['pill'][1], $pal['pill'][2]);

        imagefilledrectangle($im, 850, 156, 1170, 166, $accentSolid);

        $packages = is_array($blueprint['packages'] ?? null) ? $blueprint['packages'] : [];
        $tiers = [
            ['BASIC', '$'.((int) ($packages['basic']['price_dollars'] ?? 45)), 215],
            ['STANDARD', '$'.((int) ($packages['standard']['price_dollars'] ?? 115)), 340],
            ['PREMIUM', '$'.((int) ($packages['premium']['price_dollars'] ?? 245)), 465],
        ];
        $rowBg = imagecolorallocatealpha($im, 255, 255, 255, 112);
        foreach ($tiers as [$tLabel, $tPrice, $ry]) {
            imagefilledrectangle($im, 850, $ry, 1170, $ry + 96, $rowBg);
            imagerectangle($im, 850, $ry, 1170, $ry + 96, $cardBorder);
            imagestring($im, 4, 872, $ry + 20, $tLabel, $muted);
            imagestring($im, 5, 872, $ry + 50, $tPrice.' USD', $white);
            imagefilledellipse($im, 1134, $ry + 48, 28, 28, $accent2Solid);
        }

        $catText = strtoupper(Str::limit((string) ($blueprint['subcategory_name'] ?? $blueprint['category_name'] ?? 'MITLANCE PRO'), 32, ''));
        $pillW = max(200, min(520, strlen($catText) * 10 + 48));
        imagefilledrectangle($im, 76, 120, 76 + $pillW, 164, $pillBg);
        imagestring($im, 4, 98, 134, $catText, $white);

        $headline = (string) ($blueprint['cover_headline'] ?? preg_replace('/^I will\s+/i', '', (string) ($blueprint['title'] ?? 'Professional Marketplace Service')));
        $wrapped = wordwrap(Str::limit($headline, 72, ''), 24, "\n", true);
        $lines = array_slice(explode("\n", $wrapped), 0, 3);

        $textY = 210;
        foreach ($lines as $line) {
            $this->drawScaledText($im, trim($line), 76, $textY, 3, $white);
            $textY += 74;
        }

        $sub = (string) ($blueprint['cover_subheadline'] ?? 'Verified 3-Tier Delivery · Escrow Protected on Mitlance');
        $this->drawScaledText($im, Str::limit($sub, 52, ''), 76, 470, 2, $muted);

        $tags = is_array($blueprint['tags'] ?? null) ? array_slice($blueprint['tags'], 0, 3) : [];
        $tx = 76;
        foreach ($tags as $tag) {
            $label = '#'.strtoupper(Str::limit((string) $tag, 16, ''));
            $tw = strlen($label) * 9 + 26;
            if ($tx + $tw > 780) {
                break;
            }
            imagefilledrectangle($im, $tx, 545, $tx + $tw, 582, $rowBg);
            imagerectangle($im, $tx, 545, $tx + $tw, 582, $cardBorder);
            imagestring($im, 3, $tx + 12, 557, $label, $white);
            $tx += $tw + 14;
        }

        imagefilledrectangle($im, 0, self::HEIGHT - 64, self::WIDTH, self::HEIGHT, imagecolorallocatealpha($im, 2, 6, 23, 30));
        imagestring($im, 5, 76, self::HEIGHT - 41, 'MITLANCE STUDIO  |  ESCROW PROTECTED  |  3-TIER SERVICE BLUEPRINT', $muted);

        ob_start();
        imagepng($im, null, 6);
        $bytes = ob_get_clean();
        imagedestroy($im);

        return is_string($bytes) ? $bytes : '';
    }

    private function drawScaledText(\GdImage $dst, string $text, int $x, int $y, int $scale, int $color): void
    {
        if ($text === '') {
            return;
        }
        $font = 5;
        $charW = imagefontwidth($font);
        $charH = imagefontheight($font);
        $srcW = max(1, strlen($text) * $charW);
        $srcH = max(1, $charH);

        $tmp = imagecreatetruecolor($srcW, $srcH);
        imagealphablending($tmp, false);
        imagesavealpha($tmp, true);
        $transparent = imagecolorallocatealpha($tmp, 0, 0, 0, 127);
        imagefilledrectangle($tmp, 0, 0, $srcW, $srcH, $transparent);

        $rgb = imagecolorsforindex($dst, $color);
        $fg = imagecolorallocate($tmp, (int) $rgb['red'], (int) $rgb['green'], (int) $rgb['blue']);
        imagestring($tmp, $font, 0, 0, $text, $fg);

        imagecopyresized($dst, $tmp, $x, $y, 0, 0, $srcW * $scale, $srcH * $scale, $srcW, $srcH);
        imagedestroy($tmp);
    }
}
