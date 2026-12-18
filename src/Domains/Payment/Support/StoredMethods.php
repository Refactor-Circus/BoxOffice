<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Method\Enums\MethodType;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;

/**
 * The checks a stored method passes before it is charged (AC 20), each a
 * field-keyed error under `payment_method`: it exists and belongs to the
 * payer, was saved in the gateway scope the payment is made in, is not
 * removed or disabled by a token event, and, for a card, has not expired
 * (a card is valid to the end of its expiry month). Callers check once
 * before the transaction and again on the locked row.
 */
final class StoredMethods
{
    public const string FIELD = 'payment_method';

    /**
     * The payer's method by public id, removed ones included (so the error
     * can say so).
     */
    public static function find(string $publicId, ?Payer $payer = null): MethodModel
    {
        $method = MethodModel::query()->withTrashed()->where('public_id', $publicId)->first();

        if (! $method instanceof MethodModel || ($payer !== null && ! $payer->owns($method))) {
            throw self::refuse('The selected payment method does not exist.');
        }

        return $method;
    }

    public static function assertUsable(MethodModel $method, Payer $payer, GatewayScope $scope, ?CarbonInterface $now = null): void
    {
        if (! $payer->owns($method)) {
            throw self::refuse('The selected payment method does not exist.');
        }

        if ($method->trashed()) {
            throw self::refuse('The selected payment method was removed.');
        }

        if ($method->isDisabled()) {
            throw self::refuse('The selected payment method is disabled.');
        }

        if (! $scope->equals(new GatewayScope($method->gateway, $method->merchant_account, $method->environment))) {
            throw self::refuse('The selected payment method cannot be used with this gateway.');
        }

        if (self::isExpired($method, $now ?? Carbon::now())) {
            throw self::refuse('The selected card has expired.');
        }
    }

    /**
     * Whether a card is past the end of its expiry month.
     */
    public static function isExpired(MethodModel $method, CarbonInterface $now): bool
    {
        if ($method->type !== MethodType::Card->value || $method->exp_month === null || $method->exp_year === null) {
            return false;
        }

        $endOfExpiry = Carbon::create($method->exp_year, $method->exp_month, 1)?->endOfMonth();

        return $endOfExpiry === null || $now->greaterThan($endOfExpiry);
    }

    private static function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages([self::FIELD => $message]);
    }
}
