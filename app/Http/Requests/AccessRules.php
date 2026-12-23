<?php

namespace App\Http\Requests;

use App\Rules\DomainName;
use App\Support\Domains;

/**
 * The school name and address fields shared by the installer and the
 * administrator's settings page.
 */
final class AccessRules
{
    /**
     * @return array<string, array<mixed>>
     */
    public static function rules(): array
    {
        return [
            'school_name' => ['required', 'string', 'max:100', 'not_regex:/[\r\n\0]/'],
            'primary_domain' => ['nullable', 'string', 'max:300', new DomainName],
            'custom_domains' => ['array', 'max:'.Domains::MAX_CUSTOM],
            'custom_domains.*' => ['nullable', 'string', 'max:300', new DomainName],
            'force_https' => ['boolean'],
        ];
    }

    /**
     * The values as they are stored.
     *
     * @param  array<string, mixed>  $data  validated input
     * @return array{school_name: string, primary_domain: string|null, custom_domains: list<string>, force_https: bool}
     */
    public static function settings(array $data): array
    {
        $primary = isset($data['primary_domain']) ? Domains::normalize((string) $data['primary_domain']) : null;
        $custom = [];

        foreach ((array) ($data['custom_domains'] ?? []) as $domain) {
            $domain = is_string($domain) ? Domains::normalize($domain) : null;

            if ($domain !== null && $domain !== $primary) {
                $custom[] = $domain;
            }
        }

        $custom = array_values(array_unique($custom));

        // The first custom domain stands in when no primary domain was given.
        $primary ??= array_shift($custom);

        return [
            'school_name' => trim((string) $data['school_name']),
            'primary_domain' => $primary,
            'custom_domains' => $custom,
            'force_https' => $primary !== null && ! empty($data['force_https']),
        ];
    }
}
