<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support;

use Illuminate\Support\Str;

/**
 * Public identifiers: a type prefix and a lowercase ULID, such as
 * `pay_01jfx3k9w2q4n8r6t0v5y7z1ab`. They are what the API, MCP, events and
 * gateways see; internal ids never leave the database. ULIDs sort by time
 * and carry no personal data.
 */
final class PublicId
{
    public const string CUSTOMER = 'cus';

    public const string METHOD = 'pm';

    public const string METHOD_SETUP = 'seti';

    public const string PAYMENT = 'pay';

    public const string CAPTURE = 'cap';

    public const string REFUND = 're';

    public const string DISPUTE = 'dp';

    public const string GATEWAY_EVENT = 'evt';

    /**
     * A new identifier with the prefix, such as `pay_01jfx...`.
     */
    public static function generate(string $prefix): string
    {
        return $prefix.'_'.strtolower((string) Str::ulid());
    }

    /**
     * Whether a string is a public identifier of the given type.
     */
    public static function matches(string $prefix, string $id): bool
    {
        return preg_match('/^'.preg_quote($prefix, '/').'_[0-9a-hjkmnp-tv-z]{26}$/', $id) === 1;
    }
}
