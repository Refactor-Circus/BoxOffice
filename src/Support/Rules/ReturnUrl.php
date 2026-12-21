<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Where a shopper comes back to after a redirect (3-D Secure, a bank page):
 * an https URL with a host, without credentials or a fragment, on a host
 * listed in `box-office.return_urls.allowed_hosts` (default: the app URL's
 * host), so BoxOffice can never send a shopper to someone else's site.
 *
 * `withReference()` appends `box-office.return_urls.reference_key`
 * (default `payment`) set to the record's public id.
 */
final class ReturnUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! self::isAllowed($value)) {
            $fail('The :attribute must be an https URL on an allowed host, without credentials or a fragment.');
        }
    }

    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);

        if ($parts === false || str_contains($url, '#')) {
            return false;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower($parts['host'] ?? '');

        if ($scheme !== 'https' || $host === '' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return in_array($host, self::allowedHosts(), true);
    }

    /**
     * The URL with the reference parameter set to the public id.
     */
    public static function withReference(string $url, string $publicId): string
    {
        $key = config('box-office.return_urls.reference_key', 'payment');
        $key = is_string($key) && $key !== '' ? $key : 'payment';

        return $url.(str_contains($url, '?') ? '&' : '?').http_build_query([$key => $publicId]);
    }

    /**
     * The allowed hosts, lower case: the configured list, or the app URL's
     * host.
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = config('box-office.return_urls.allowed_hosts');

        if (! is_array($hosts) || $hosts === []) {
            $appUrl = config('app.url');
            $hosts = [is_string($appUrl) ? (string) parse_url($appUrl, PHP_URL_HOST) : ''];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $host): string => is_string($host) ? strtolower($host) : '',
            $hosts,
        ), static fn (string $host): bool => $host !== ''));
    }
}
