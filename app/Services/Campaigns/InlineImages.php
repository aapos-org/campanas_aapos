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

        // Relative on purpose: the domain is added when the email is rendered (absolutize), so
        // images uploaded on localhost or through a tunnel keep working once the address changes.
        return '/storage/'.$path;
    }

    /**
     * Makes the app's own images absolute with the current APP_URL: social icons and uploaded
     * images saved with a relative path, and uploaded images saved earlier with another domain
     * (localhost, a tunnel) as long as the file is still on our disk.
     */
    public function absolutize(string $html): string
    {
        $base = rtrim((string) config('app.url'), '/');

        $html = (string) preg_replace('#(\ssrc\s*=\s*["\'])/(images/|storage/'.self::DIRECTORY.'/)#i', '$1'.$base.'/$2', $html);

        return (string) preg_replace_callback(
            '#(\ssrc\s*=\s*["\'])https?://[^"\'\s/]+/storage/('.self::DIRECTORY.'/[a-f0-9]{64}\.[a-z0-9]{2,5})(?=["\'])#i',
            fn (array $m): string => Storage::disk('public')->exists($m[2]) ? $m[1].$base.'/storage/'.$m[2] : $m[0],
            $html,
        );
    }

    private function store(string $base64): ?string
    {
        $bytes = base64_decode((string) preg_replace('/\s+/', '', $base64), true);

        return $bytes === false ? null : $this->storeBytes($bytes);
    }
}
