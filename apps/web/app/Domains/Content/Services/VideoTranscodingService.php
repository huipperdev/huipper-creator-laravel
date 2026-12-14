<?php

namespace App\Domains\Content\Services;

use Illuminate\Support\Facades\Process;

/**
 * PRD Section 10: Production video transcoding & metadata-stripping adapter.
 * Uses ffprobe + ffmpeg when installed on the worker host (strips container metadata,
 * applies -movflags +faststart for instant playback, and extracts poster JPEG).
 * Falls back gracefully on local dev environments where ffmpeg is not installed.
 */
final class VideoTranscodingService
{
    /**
     * @return array{
     *     transcoded: bool,
     *     output_path: string|null,
     *     poster_path: string|null,
     *     width: int|null,
     *     height: int|null,
     *     duration_seconds: int|null,
     *     reason: string|null
     * }
     */
    public function transcode(string $inputPath, string $outputPath, string $posterPath): array
    {
        $ffmpeg = (string) config('services.media.ffmpeg_bin', env('FFMPEG_BIN', 'ffmpeg'));
        $ffprobe = (string) config('services.media.ffprobe_bin', env('FFPROBE_BIN', 'ffprobe'));

        if (! $this->binaryAvailable($ffmpeg)) {
            return [
                'transcoded' => false,
                'output_path' => null,
                'poster_path' => null,
                'width' => null,
                'height' => null,
                'duration_seconds' => null,
                'reason' => 'ffmpeg_unavailable',
            ];
        }

        $meta = $this->probeMetadata($ffprobe, $inputPath);

        if (! is_dir(dirname($outputPath))) {
            mkdir(dirname($outputPath), 0755, true);
        }

        $encode = Process::timeout(180)->run([
            $ffmpeg,
            '-y',
            '-i', $inputPath,
            '-map_metadata', '-1',
            '-c:v', 'libx264',
            '-preset', 'veryfast',
            '-crf', '23',
            '-movflags', '+faststart',
            '-c:a', 'aac',
            '-b:a', '128k',
            $outputPath,
        ]);

        if (! $encode->successful() || ! is_file($outputPath)) {
            return [
                'transcoded' => false,
                'output_path' => null,
                'poster_path' => null,
                'width' => $meta['width'],
                'height' => $meta['height'],
                'duration_seconds' => $meta['duration_seconds'],
                'reason' => 'ffmpeg_failed',
            ];
        }

        $posterCreated = false;
        $posterProc = Process::timeout(30)->run([
            $ffmpeg,
            '-y',
            '-i', $outputPath,
            '-ss', '00:00:01',
            '-vframes', '1',
            $posterPath,
        ]);
        if ($posterProc->successful() && is_file($posterPath)) {
            $posterCreated = true;
        }

        return [
            'transcoded' => true,
            'output_path' => $outputPath,
            'poster_path' => $posterCreated ? $posterPath : null,
            'width' => $meta['width'],
            'height' => $meta['height'],
            'duration_seconds' => $meta['duration_seconds'],
            'reason' => null,
        ];
    }

    private function binaryAvailable(string $binary): bool
    {
        try {
            $check = Process::timeout(5)->run([$binary, '-version']);

            return $check->successful();
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array{width: int|null, height: int|null, duration_seconds: int|null}
     */
    private function probeMetadata(string $ffprobe, string $inputPath): array
    {
        try {
            $probe = Process::timeout(15)->run([
                $ffprobe,
                '-v', 'quiet',
                '-print_format', 'json',
                '-show_format',
                '-show_streams',
                $inputPath,
            ]);
            if (! $probe->successful()) {
                return ['width' => null, 'height' => null, 'duration_seconds' => null];
            }

            $json = json_decode($probe->output(), true);
            $videoStream = collect($json['streams'] ?? [])->firstWhere('codec_type', 'video');
            $duration = isset($json['format']['duration']) ? (int) round((float) $json['format']['duration']) : null;

            return [
                'width' => isset($videoStream['width']) ? (int) $videoStream['width'] : null,
                'height' => isset($videoStream['height']) ? (int) $videoStream['height'] : null,
                'duration_seconds' => $duration,
            ];
        } catch (\Throwable) {
            return ['width' => null, 'height' => null, 'duration_seconds' => null];
        }
    }
}
