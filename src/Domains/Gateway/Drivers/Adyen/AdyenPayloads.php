<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen;

use RefactorCircus\BoxOffice\Domains\Gateway\Data\BillingAddress;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\BrowserInfo;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\ConfirmRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\EnhancedData;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\PaymentRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\SetupRequest;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\StoredCredential;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Agreement;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\CaptureMethod;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\StoredCredentialUsage;
use RefactorCircus\BoxOffice\Support\Money;

/**
 * Builds Checkout API v71 request bodies from the package's requests.
 *
 * Stored-credential flags: a customer-initiated payment is `Ecommerce`, a
 * merchant-initiated one `ContAuth`; whenever a credential is stored or
 * reused, `recurringProcessingModel` follows the agreement (`CardOnFile`,
 * `Subscription`, `UnscheduledCardOnFile`). A subsequent merchant-initiated
 * payment sends the first payment's network transaction reference.
 */
final class AdyenPayloads
{
    /**
     * Adyen's metadata takes at most 20 keys of at most 80 characters.
     */
    private const int METADATA_KEYS = 20;

    private const int METADATA_LENGTH = 80;

    /**
     * The keys of the client SDK's result `/payments/details` accepts.
     *
     * @var list<string>
     */
    private const array DETAILS_KEYS = ['details', 'paymentData', 'threeDSAuthenticationOnly'];

    /**
     * @return array<string, mixed>
     */
    public static function payment(PaymentRequest $request, AdyenOptions $options): array
    {
        $storing = $request->storesMethod();
        $credential = $request->storedCredential;

        $body = [
            'merchantAccount' => $options->merchantAccount,
            'amount' => self::amount($request->amount),
            'reference' => $request->merchantReference,
            'channel' => self::channel($request->channel),
            'shopperInteraction' => self::shopperInteraction($credential),
        ];

        if ($request->token !== null) {
            $body['paymentMethod'] = ['type' => 'scheme', 'storedPaymentMethodId' => $request->token];
        } elseif ($request->methodPayload !== null) {
            $body['paymentMethod'] = self::paymentMethod($request->methodPayload);
        }

        if ($request->customerReference !== null && ($storing || $request->token !== null)) {
            $body['shopperReference'] = $request->customerReference;
        }

        if ($storing) {
            $body['storePaymentMethod'] = true;
        }

        if ($storing || $request->token !== null || $credential->usage !== StoredCredentialUsage::None) {
            $body['recurringProcessingModel'] = self::recurringProcessingModel($credential->agreement);
        }

        $additionalData = [];

        if ($request->captureMethod === CaptureMethod::Manual) {
            $additionalData['manualCapture'] = 'true';
        }

        if ($credential->isMerchantInitiated() && $credential->isSubsequent() && $credential->networkTransactionReference !== null) {
            $additionalData['networkTxReference'] = $credential->networkTransactionReference;
        }

        if ($request->enhancedData !== null) {
            $additionalData = [...$additionalData, ...self::enhancedSchemeData($request->enhancedData)];
        }

        if ($additionalData !== []) {
            $body['additionalData'] = $additionalData;
        }

        return [
            ...$body,
            ...self::shopper($request->returnUrl, $request->browserInfo, $request->billingAddress, $request->email, $request->origin, $request->ipAddress, $options),
            ...self::metadata($request->metadata),
        ];
    }

    /**
     * A zero-amount authorisation that stores the method.
     *
     * @return array<string, mixed>
     */
    public static function setup(SetupRequest $request, AdyenOptions $options): array
    {
        return [
            'merchantAccount' => $options->merchantAccount,
            'amount' => ['value' => 0, 'currency' => $request->currency->code],
            'reference' => $request->merchantReference,
            'channel' => self::channel($request->channel),
            'paymentMethod' => self::paymentMethod($request->methodPayload),
            'shopperReference' => $request->customerReference,
            'shopperInteraction' => 'Ecommerce',
            'storePaymentMethod' => true,
            'recurringProcessingModel' => self::recurringProcessingModel($request->agreement),
            ...self::shopper($request->returnUrl, $request->browserInfo, $request->billingAddress, $request->email, $request->origin, $request->ipAddress, $options),
            ...self::metadata($request->metadata),
        ];
    }

    /**
     * The method as Adyen's `paymentMethod`. A raw-entry bank account in
     * BoxOffice's neutral shape (`type` `bank_account`, `account_number`,
     * `routing_number`, `account_type`, `holder_name`; sent only while
     * `box-office.methods.bank_account.raw_entry` is on) becomes Adyen's
     * ACH fields; anything else is the client SDK's payload as it came.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public static function paymentMethod(array $payload): array
    {
        if (($payload['type'] ?? null) !== 'bank_account' || ! isset($payload['account_number'])) {
            return $payload;
        }

        return array_filter([
            'type' => 'ach',
            'bankAccountNumber' => $payload['account_number'],
            'bankLocationId' => $payload['routing_number'] ?? null,
            'bankAccountType' => $payload['account_type'] ?? null,
            'ownerName' => $payload['holder_name'] ?? null,
        ], static fn (mixed $value): bool => $value !== null);
    }

    /**
     * A `/sessions` request: the payment without a method or browser,
     * which the drop-in collects.
     *
     * @return array<string, mixed>
     */
    public static function session(PaymentRequest $request, AdyenOptions $options): array
    {
        $body = self::payment($request, $options);

        unset($body['paymentMethod'], $body['browserInfo'], $body['shopperIP']);

        return $body;
    }

    /**
     * The client SDK's result, allow-listed.
     *
     * @return array<string, mixed>
     */
    public static function details(ConfirmRequest $request): array
    {
        return array_intersect_key($request->payload, array_flip(self::DETAILS_KEYS));
    }

    /**
     * @return array{value: int, currency: string}
     */
    public static function amount(Money $amount): array
    {
        return ['value' => $amount->minor, 'currency' => $amount->currencyCode()];
    }

    /**
     * Level 2/3 data as `enhancedSchemeData.*` additional data. Left out
     * as a whole when a line's unit price is not a whole number of minor
     * units: partial level 3 data is worse than none.
     *
     * @return array<string, string>
     */
    public static function enhancedSchemeData(EnhancedData $data): array
    {
        if (! $data->hasWholeUnitPrices()) {
            return [];
        }

        $fields = [
            'customerReference' => $data->customerReference,
            'totalTaxAmount' => $data->tax?->minor,
            'freightAmount' => $data->freight?->minor,
            'dutyAmount' => $data->duty?->minor,
            'destinationPostalCode' => $data->destinationPostalCode,
            'destinationCountryCode' => $data->destinationCountry,
            'destinationStateProvinceCode' => $data->destinationRegion,
            'shipFromPostalCode' => $data->shipFromPostalCode,
            'orderDate' => $data->orderDate?->format('dmy'),
        ];

        foreach ($data->lines as $index => $line) {
            $prefix = 'itemDetailLine'.($index + 1).'.';
            $fields[$prefix.'description'] = $line->description;
            $fields[$prefix.'productCode'] = $line->productCode;
            $fields[$prefix.'commodityCode'] = $line->commodityCode;
            $fields[$prefix.'quantity'] = $line->quantity;
            $fields[$prefix.'unitOfMeasure'] = $line->unitOfMeasure;
            $fields[$prefix.'unitPrice'] = $line->unitPrice();
            $fields[$prefix.'discountAmount'] = $line->discount?->minor;
            $fields[$prefix.'totalAmount'] = $line->total->minor;
        }

        $additionalData = [];

        foreach ($fields as $key => $value) {
            if ($value !== null && $value !== '') {
                $additionalData['enhancedSchemeData.'.$key] = (string) $value;
            }
        }

        return $additionalData;
    }

    /**
     * Adyen's `merchantRefundReason` for the package's refund reason.
     */
    public static function refundReason(?string $reason): ?string
    {
        return match ($reason) {
            'duplicate' => 'DUPLICATE',
            'fraudulent' => 'FRAUD',
            'requested_by_customer' => 'CUSTOMER REQUEST',
            'other' => 'OTHER',
            default => null,
        };
    }

    public static function shopperInteraction(StoredCredential $credential): string
    {
        return $credential->initiator === Initiator::Merchant ? 'ContAuth' : 'Ecommerce';
    }

    public static function recurringProcessingModel(?Agreement $agreement): string
    {
        return match ($agreement) {
            Agreement::Subscription => 'Subscription',
            Agreement::Unscheduled => 'UnscheduledCardOnFile',
            Agreement::CardOnFile, null => 'CardOnFile',
        };
    }

    private static function channel(string $channel): string
    {
        return match (strtolower($channel)) {
            'ios' => 'iOS',
            'android' => 'Android',
            default => 'Web',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private static function shopper(?string $returnUrl, ?BrowserInfo $browser, ?BillingAddress $address, ?string $email, ?string $origin, ?string $ipAddress, AdyenOptions $options): array
    {
        $body = [];

        if ($returnUrl !== null) {
            $body['returnUrl'] = $returnUrl;
        }

        if ($origin !== null) {
            $body['origin'] = $origin;
        }

        if ($browser !== null) {
            $body['browserInfo'] = array_filter([
                'userAgent' => $browser->userAgent,
                'acceptHeader' => $browser->acceptHeader,
                'language' => $browser->language,
                'colorDepth' => $browser->colorDepth,
                'screenHeight' => $browser->screenHeight,
                'screenWidth' => $browser->screenWidth,
                'timeZoneOffset' => $browser->timeZoneOffset,
                'javaEnabled' => $browser->javaEnabled,
            ], fn (mixed $value): bool => $value !== null);
        }

        if ($ipAddress !== null) {
            $body['shopperIP'] = $ipAddress;
        }

        if ($address !== null) {
            $body['billingAddress'] = array_filter([
                'street' => $address->line1,
                'houseNumberOrName' => $address->line2 ?? '',
                'city' => $address->city,
                'stateOrProvince' => $address->region,
                'postalCode' => $address->postalCode,
                'country' => $address->country,
            ], fn (?string $value): bool => $value !== null);
        }

        if ($options->sendShopperEmail && $email !== null) {
            $body['shopperEmail'] = $email;
        }

        return $body;
    }

    /**
     * @param  array<string, scalar|null>  $metadata
     * @return array{metadata?: array<string, string>}
     */
    private static function metadata(array $metadata): array
    {
        $values = [];

        foreach (array_slice($metadata, 0, self::METADATA_KEYS, true) as $key => $value) {
            if ($value !== null) {
                $values[mb_substr((string) $key, 0, self::METADATA_LENGTH)] = mb_substr(is_bool($value) ? ($value ? 'true' : 'false') : (string) $value, 0, self::METADATA_LENGTH);
            }
        }

        return $values === [] ? [] : ['metadata' => $values];
    }
}
