<?php

namespace App\Services\Campaigns;

/**
 * Completes links typed without a scheme («www.facebook.com», «amigosproobras.org/donar»,
 * «info@amigosproobras.org»). Outlook drops or disables a button whose href has no scheme,
 * and they could not be tracked either. Runs on save and again before sending.
 */
class LinkNormalizer
{
    private const string DOMAIN = '/^(?:www\.|(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,}(?=[:\/?#]|$))/i';

    private const string EMAIL = '/^[^\s@\/:]+@(?:[a-z0-9-]+\.)+[a-z]{2,}$/i';

    public static function normalize(string $html): string
    {
        return (string) preg_replace_callback(
            '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is',
            fn (array $m): string => $m[1].$m[2].self::url($m[3]).$m[2],
            $html,
        );
    }

    /** The href as typed in the editor (HTML-escaped) → the same href, completed if needed. */
    public static function url(string $href): string
    {
        $value = trim($href);

        if ($value === '' || preg_match('#^([a-z][a-z0-9+.-]*:|[\#/?{])#i', $value)) {
            return str_starts_with($value, '//') ? 'https:'.$value : $value;
        }

        if (preg_match(self::EMAIL, $value)) {
            return 'mailto:'.$value;
        }

        return preg_match(self::DOMAIN, $value) ? 'https://'.$value : $value;
    }
}
