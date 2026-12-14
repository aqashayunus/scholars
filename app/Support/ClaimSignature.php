<?php

namespace App\Support;

use App\Models\Teacher;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A teacher's drawn claim signature (14 Dec 2026, Sisi): a PNG from the
 * signature pad, kept on the private "local" disk. Each save is a new file,
 * so claims signed earlier keep the signature they were signed with.
 */
class ClaimSignature
{
    public const DISK = 'local';

    private const MAX_BYTES = 300 * 1024;

    /** Fewer inked pixels than this is an accidental tap, not a signature. */
    private const MIN_INK_PIXELS = 150;

    /**
     * Check a "data:image/png;base64,..." signature and store it.
     *
     * @return string the stored path
     */
    public static function store(Teacher $teacher, string $dataUrl): string
    {
        $png = self::decode($dataUrl);

        $path = 'signatures/teacher-'.$teacher->id.'/'.Str::uuid().'.png';
        Storage::disk(self::DISK)->put($path, $png);

        return $path;
    }

    /** The stored signature as a data URI, for a page or a PDF; null if missing. */
    public static function dataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return 'data:image/png;base64,'.base64_encode((string) Storage::disk(self::DISK)->get($path));
    }

    private static function decode(string $dataUrl): string
    {
        $fail = fn (string $message) => throw ValidationException::withMessages(['signature' => $message]);

        if (! str_starts_with($dataUrl, 'data:image/png;base64,')) {
            $fail('The signature could not be read. Please draw it again.');
        }
        $png = base64_decode(substr($dataUrl, strlen('data:image/png;base64,')), true);
        if ($png === false || $png === '') {
            $fail('The signature could not be read. Please draw it again.');
        }
        if (strlen($png) > self::MAX_BYTES) {
            $fail('The signature image is too large. Please clear it and draw it again.');
        }

        $info = @getimagesizefromstring($png);
        if (! $info || $info[2] !== IMAGETYPE_PNG || $info[0] > 2000 || $info[1] > 1000 || $info[0] < 50 || $info[1] < 20) {
            $fail('The signature could not be read. Please draw it again.');
        }

        if (self::inkedPixels($png) < self::MIN_INK_PIXELS) {
            $fail('Please draw your signature before saving.');
        }

        return $png;
    }

    /** Counts non-transparent, non-white pixels (sampled every 2px for speed). */
    private static function inkedPixels(string $png): int
    {
        $img = @imagecreatefromstring($png);
        if ($img === false) {
            return 0;
        }

        $count = 0;
        $w = imagesx($img);
        $h = imagesy($img);
        for ($y = 0; $y < $h; $y += 2) {
            for ($x = 0; $x < $w; $x += 2) {
                $rgba = imagecolorat($img, $x, $y);
                $alpha = ($rgba >> 24) & 0x7F;           // 127 = fully transparent
                $light = (($rgba >> 16) & 0xFF) > 230 && (($rgba >> 8) & 0xFF) > 230 && ($rgba & 0xFF) > 230;
                if ($alpha < 100 && ! $light) {
                    $count++;
                }
            }
        }
        imagedestroy($img);

        return $count;
    }
}
