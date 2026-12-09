<?php

namespace App\Services\Campaigns;

use Illuminate\Support\Facades\Storage;

/**
 * Email images must be links to a public address: Gmail and most clients do not show
 * images embedded as `data:` URIs, and Gmail clips messages over ~102 KB.
 *
 * Images pasted or inserted into the editor arrive embedded in base64. They are stored on
 * the public disk (content-addressed: the same image is stored once) and replaced by their
 * URL. Only real PNG/JPEG/GIF/WebP images are stored; anything else is left untouched.
 */
class InlineImages
{
    public const string DIRECTORY = 'email-images';

    public const int MAX_BYTES = 10 * 1024 * 1024;

    private const string PATTERN = '#data:image/(?:png|jpe?g|gif|webp);base64,([A-Za-z0-9+/=\s]+)#i';

    /** Last converted text: a send renders the same content for every recipient. */
    private ?string $lastKey = null;

    private string $lastResult = '';

    public static function contains(?string $text): bool
    {
        return $text !== null && stripos($text, 'data:image/') !== false;
    }

    public function extract(?string $text): ?string
    {
        if (! self::contains($text)) {
            return $text;
        }

        $key = sha1((string) $text);

        if ($this->lastKey !== $key) {
            $this->lastResult = preg_replace_callback(self::PATTERN, fn (array $m) => $this->store($m[1]) ?? $m[0], (string) $text) ?? (string) $text;
            $this->lastKey = $key;
        }

        return $this->lastResult;
    }

    /**
     * The editor's project data (GrapesJS) keeps image sources in nested arrays.
     *
     * @param  array<mixed>|null  $data
     * @return array<mixed>|null
     */
    public function extractDeep(?array $data): ?array
    {
        if ($data === null) {
            return null;
        }

        array_walk_recursive($data, function (mixed &$value): void {
            if (is_string($value) && self::contains($value)) {
                $value = $this->extract($value);
            }
        });

        return $data;
    }

    /** Stores the bytes of an image and returns its public URL, or null if they are not a valid image. */
    public function storeBytes(string $bytes): ?string
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            return null;
        }

        $info = @getimagesizefromstring($bytes);
        $extension = match ($info[2] ?? null) {
            IMAGETYPE_PNG => 'png',
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_GIF => 'gif',
            IMAGETYPE_WEBP => 'webp',
            default => null,
        };

        if ($extension === null) {
            return null;
        }

        $path = self::DIRECTORY.'/'.hash('sha256', $bytes).'.'.$extension;
        $disk = Storage::disk('public');

        if (! $disk->exists($path)) {
            $disk->put($path, $bytes);
        }

        return $disk->url($path);
    }

    private function store(string $base64): ?string
    {
        $bytes = base64_decode((string) preg_replace('/\s+/', '', $base64), true);

        return $bytes === false ? null : $this->storeBytes($bytes);
    }
}
