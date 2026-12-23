<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * The addresses Falcon answers to. Three kinds work at the same time:
 *
 * - local: localhost, private network IPs and names such as falcon.lan,
 *   always allowed and served over plain HTTP;
 * - the primary domain, used for links made outside a request;
 * - custom domains, further public names for the same school.
 */
final class Domains
{
    private const array LOCAL_SUFFIXES = ['.localhost', '.local', '.lan', '.home.arpa', '.internal', '.test'];

    public const int MAX_CUSTOM = 10;

    public static function primary(): ?string
    {
        $primary = Settings::get('primary_domain');

        return is_string($primary) && $primary !== '' ? $primary : null;
    }

    /**
     * @return list<string>
     */
    public static function custom(): array
    {
        $custom = Settings::get('custom_domains', []);

        return is_array($custom) ? array_values(array_filter($custom, 'is_string')) : [];
    }

    /**
     * Primary and custom domains, without duplicates.
     *
     * @return list<string>
     */
    public static function configured(): array
    {
        return array_values(array_unique(array_filter([self::primary(), ...self::custom()])));
    }

    public static function forcesHttps(): bool
    {
        return (bool) Settings::get('force_https', false);
    }

    /**
     * Turn what someone typed ("https://LMS.sekolah.sch.id/login") into a bare
     * host name, or null when it is not a usable domain.
     */
    public static function normalize(string $input): ?string
    {
        $host = Str::lower(trim($input));
        $host = (string) preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $host);
        $host = explode('/', $host)[0];
        $host = (string) preg_replace('/:\d+$/', '', $host);
        $host = rtrim($host, '.');

        $label = '[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?';

        if (strlen($host) > 253 || ! preg_match("/^(?:{$label}\.)+[a-z][a-z0-9-]{1,62}$/", $host)) {
            return null;
        }

        return $host;
    }

    /**
     * Names and addresses that only exist inside the school's own network.
     */
    public static function isLocal(string $host): bool
    {
        $host = Str::lower(trim($host, '[]'));

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        // A name without a dot (the computer's name) cannot be a public domain.
        return ! str_contains($host, '.') || Str::endsWith($host, self::LOCAL_SUFFIXES);
    }

    /**
     * A configured domain that is reached over the internet.
     */
    public static function isPublic(string $host): bool
    {
        $host = Str::lower($host);

        return ! self::isLocal($host) && in_array($host, self::configured(), true);
    }

    /**
     * Whether a request for this host name may be answered. Until a domain is
     * configured every name is accepted, so a fresh server is not locked out.
     */
    public static function isAllowed(string $host): bool
    {
        $host = Str::lower($host);

        return self::configured() === []
            || self::isLocal($host)
            || in_array($host, self::configured(), true)
            || in_array($host, (array) config('falcon.trusted_hosts'), true);
    }
}
