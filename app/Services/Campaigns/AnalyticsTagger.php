<?php

namespace App\Services\Campaigns;

use App\Models\Campaign;
use App\Models\Organization;
use Illuminate\Support\Str;

/**
 * «Seguimiento de Google Analytics» (as in Mailchimp): adds utm_source, utm_medium and
 * utm_campaign to the links that point to the organization's own sites, so their visits show
 * up in Google Analytics by campaign. Links to other sites are left as they are, and so are
 * UTM parameters the link already has.
 *
 * Applied in the same way when links are registered and when each email is rendered, so the
 * click-tracking hashes match.
 */
class AnalyticsTagger
{
    /**
     * The organization's sites; when it has not configured any, the sender's domain.
     *
     * @return list<string>
     */
    public static function domains(Organization $organization, ?Campaign $campaign = null): array
    {
        $configured = array_values(array_filter(array_map(
            fn ($d) => self::normalizeDomain((string) $d),
            (array) ($organization->settings['analytics_domains'] ?? []),
        )));

        if ($configured !== []) {
            return $configured;
        }

        $email = $campaign->from_email ?? $organization->default_from_email;
        $domain = self::normalizeDomain(Str::after((string) $email, '@'));

        return $domain !== '' ? [$domain] : [];
    }

    public static function normalizeDomain(string $domain): string
    {
        $domain = strtolower(trim($domain));
        $domain = (string) preg_replace('#^[a-z]+://#', '', $domain);
        $domain = Str::before(Str::before($domain, '/'), ':');

        return (string) preg_replace('/^www\./', '', $domain);
    }

    /** «Boletín diciembre (copia)» → «BOLETIN_DICIEMBRE_COPIA», like Mailchimp's default title. */
    public static function defaultTitle(string $name): string
    {
        $title = strtoupper(trim((string) preg_replace('/[^A-Za-z0-9]+/', '_', Str::ascii($name)), '_'));

        return mb_substr($title !== '' ? $title : 'CAMPANA', 0, 100);
    }

    /**
     * @return array{utm_source: string, utm_medium: string, utm_campaign: string}
     */
    public static function parameters(Campaign $campaign): array
    {
        $audience = $campaign->usesPastedRecipients()
            ? Campaign::PASTED_LABEL
            : $campaign->sent_to['audience'] ?? $campaign->audience->name ?? 'campanas';

        return [
            'utm_source' => (string) $audience,
            'utm_medium' => 'email',
            'utm_campaign' => filled($campaign->ga_title) ? (string) $campaign->ga_title : self::defaultTitle($campaign->name),
        ];
    }

    public function tag(string $html, Campaign $campaign, Organization $organization): string
    {
        if (! $campaign->ga_tracking || $html === '') {
            return $html;
        }

        $domains = self::domains($organization, $campaign);

        if ($domains === []) {
            return $html;
        }

        $parameters = self::parameters($campaign);

        return (string) preg_replace_callback(
            '/(<a\b[^>]*?\bhref\s*=\s*)(["\'])(.*?)\2/is',
            function (array $m) use ($domains, $parameters) {
                $url = html_entity_decode(trim($m[3]), ENT_QUOTES | ENT_HTML5, 'UTF-8');

                if (! preg_match('#^https?://#i', $url) || str_contains($url, '{{') || ! $this->ownSite($url, $domains)) {
                    return $m[0];
                }

                return $m[1].$m[2].e($this->withParameters($url, $parameters)).$m[2];
            },
            $html,
        );
    }

    /**
     * @param  list<string>  $domains
     */
    private function ownSite(string $url, array $domains): bool
    {
        $host = self::normalizeDomain((string) parse_url($url, PHP_URL_HOST));

        foreach ($domains as $domain) {
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function withParameters(string $url, array $parameters): string
    {
        $fragment = '';

        if (str_contains($url, '#')) {
            [$url, $fragment] = explode('#', $url, 2);
            $fragment = '#'.$fragment;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $existing);
        $missing = array_diff_key($parameters, $existing);

        if ($missing === []) {
            return $url.$fragment;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query($missing, '', '&', PHP_QUERY_RFC3986).$fragment;
    }
}
