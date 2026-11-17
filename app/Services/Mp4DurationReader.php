<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/**
 * Reads video duration (seconds) using ffprobe when available, falling back
 * to a pure-PHP ISO BMFF (moov -> mvhd) atom parser for MP4/MOV files.
 */
class Mp4DurationReader
{
    public function readSeconds(string $filePath): ?int
    {
        if (! is_file($filePath) || ! is_readable($filePath)) {
            return null;
        }

        $ffprobeDuration = $this->tryFfprobe($filePath);
        if ($ffprobeDuration !== null) {
            return $ffprobeDuration;
        }

        return $this->parseIsoBmffDuration($filePath);
    }

    private function tryFfprobe(string $filePath): ?int
    {
        try {
            $process = new Process([
                'ffprobe',
                '-v',
                'error',
                '-show_entries',
                'format=duration',
                '-of',
                'default=noprint_wrappers=1:nokey=1',
                $filePath,
            ]);
            $process->setTimeout(5);
            $process->run();

            if ($process->isSuccessful()) {
                $seconds = trim($process->getOutput());
                if (is_numeric($seconds) && (float) $seconds > 0) {
                    return (int) ceil((float) $seconds);
                }
            }
        } catch (\Throwable) {
            // ffprobe binary not installed; fall back to native parser.
        }

        return null;
    }

    private function parseIsoBmffDuration(string $filePath): ?int
    {
        $handle = @fopen($filePath, 'rb');
        if (! $handle) {
            return null;
        }

        try {
            $fileSize = filesize($filePath) ?: 0;

            return $this->scanBoxes($handle, 0, $fileSize, 0);
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param  resource  $handle
     */
    private function scanBoxes($handle, int $offset, int $endOffset, int $depth): ?int
    {
        if ($depth > 4) {
            return null;
        }

        while ($offset + 8 <= $endOffset) {
            fseek($handle, $offset);
            $header = fread($handle, 8);
            if ($header === false || strlen($header) < 8) {
                return null;
            }

            /** @var array{size: int, type: string}|false $unpacked */
            $unpacked = unpack('Nsize/a4type', $header);
            if ($unpacked === false) {
                return null;
            }

            $size = $unpacked['size'];
            $type = $unpacked['type'];
            $headerSize = 8;

            if ($size === 1 && $offset + 16 <= $endOffset) {
                $ext = fread($handle, 8);
                if ($ext === false || strlen($ext) < 8) {
                    return null;
                }
                /** @var array{hi: int, lo: int}|false $extUnpacked */
                $extUnpacked = unpack('Nhi/Nlo', $ext);
                if ($extUnpacked === false) {
                    return null;
                }
                $size = ($extUnpacked['hi'] << 32) | $extUnpacked['lo'];
                $headerSize = 16;
            } elseif ($size === 0) {
                $size = $endOffset - $offset;
            }

            if ($size < $headerSize || $offset + $size > $endOffset) {
                return null;
            }

            if ($type === 'mvhd') {
                return $this->readMvhdDuration($handle, $offset + $headerSize, $size - $headerSize);
            }

            if ($type === 'moov') {
                $found = $this->scanBoxes($handle, $offset + $headerSize, $offset + $size, $depth + 1);
                if ($found !== null) {
                    return $found;
                }
            }

            $offset += $size;
        }

        return null;
    }

    /**
     * @param  resource  $handle
     */
    private function readMvhdDuration($handle, int $payloadOffset, int $payloadLength): ?int
    {
        if ($payloadLength < 20) {
            return null;
        }

        fseek($handle, $payloadOffset);
        $versionByte = fread($handle, 4);
        if ($versionByte === false || strlen($versionByte) < 4) {
            return null;
        }

        $version = ord($versionByte[0]);

        if ($version === 0) {
            $data = fread($handle, 16);
            if ($data === false || strlen($data) < 16) {
                return null;
            }
            /** @var array{c: int, m: int, timescale: int, duration: int}|false $vals */
            $vals = unpack('Nc/Nm/Ntimescale/Nduration', $data);
            if ($vals && $vals['timescale'] > 0) {
                return (int) ceil($vals['duration'] / $vals['timescale']);
            }
        } elseif ($version === 1 && $payloadLength >= 32) {
            $data = fread($handle, 28);
            if ($data === false || strlen($data) < 28) {
                return null;
            }
            /** @var array{timescale: int, d_hi: int, d_lo: int}|false $vals */
            $vals = unpack('x16/Ntimescale/Nd_hi/Nd_lo', $data);
            if ($vals && $vals['timescale'] > 0) {
                $duration = ($vals['d_hi'] << 32) | $vals['d_lo'];

                return (int) ceil($duration / $vals['timescale']);
            }
        }

        return null;
    }
}
