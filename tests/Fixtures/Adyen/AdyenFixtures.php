<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Adyen;

use Illuminate\Http\Request;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenSignature;
use RuntimeException;

/**
 * Recorded-shape Adyen Checkout v71 answers and webhooks, and helpers to
 * sign them. The HMAC key is the one from Adyen's published verification
 * example.
 */
final class AdyenFixtures
{
    public const string HMAC_KEY = '44782DEF547AAA06C910C43932B1EB0C71FC68D9D0C057550C48EC2ACF6BA056';

    public const string OTHER_KEY = '0123456789ABCDEF0123456789ABCDEF0123456789ABCDEF0123456789ABCDEF';

    public const string MERCHANT = 'TestMerchant';

    /**
     * @return array<string, mixed>
     */
    public static function json(string $name): array
    {
        $decoded = json_decode(self::raw($name), true);

        if (! is_array($decoded)) {
            throw new RuntimeException(sprintf('Fixture [%s] is not a JSON object.', $name));
        }

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    public static function raw(string $name): string
    {
        $contents = file_get_contents(__DIR__.'/'.$name.'.json');

        if ($contents === false) {
            throw new RuntimeException(sprintf('No fixture [%s].', $name));
        }

        return $contents;
    }

    /**
     * The AUTHORISATION notification with its item changed and signed.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function notification(array $item = [], string $key = self::HMAC_KEY, string $live = 'false'): array
    {
        $notification = self::json('notification-authorisation');
        /** @var array{NotificationRequestItem: array<string, mixed>} $wrapper */
        $wrapper = $notification['notificationItems'][0];

        return ['live' => $live, 'notificationItems' => [['NotificationRequestItem' => self::signItem([...$wrapper['NotificationRequestItem'], ...$item], $key)]]];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    public static function signItem(array $item, string $key = self::HMAC_KEY): array
    {
        /** @var array<string, mixed> $additionalData */
        $additionalData = is_array($item['additionalData'] ?? null) ? $item['additionalData'] : [];
        $additionalData['hmacSignature'] = AdyenSignature::sign(AdyenSignature::signingString($item), $key);

        return [...$item, 'additionalData' => $additionalData];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    public static function request(array $body, array $headers = []): Request
    {
        $server = [];

        foreach ($headers as $name => $value) {
            $server['HTTP_'.strtoupper(str_replace('-', '_', (string) $name))] = $value;
        }

        return Request::create('/box-office/webhooks/adyen', 'POST', server: ['CONTENT_TYPE' => 'application/json', ...$server], content: (string) json_encode($body));
    }

    /**
     * A token lifecycle webhook, signed over its raw body.
     *
     * @param  array<string, mixed>  $body
     */
    public static function tokenRequest(array $body, string $key = self::HMAC_KEY): Request
    {
        $raw = (string) json_encode($body);

        return Request::create('/box-office/webhooks/adyen', 'POST', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_HMACSIGNATURE' => (string) AdyenSignature::sign($raw, $key),
            'HTTP_PROTOCOL' => 'HmacSHA256',
        ], content: $raw);
    }
}
