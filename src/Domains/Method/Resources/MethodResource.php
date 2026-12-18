<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Resources;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Illuminate\JsonSchema\Types\Type;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\Keystone\Http\Resources\JsonResource;

/**
 * A stored method as the API shows it: its public id, type, what may be
 * shown in clear (brand, last four, expiry, funding, issuer country, bank
 * name, account type), the network-token flag, the stored-credential
 * agreement, its label, the gateway it can be used with, and whether a
 * token event disabled it. Never the token, its blind index, the network
 * transaction reference, the gateway's fingerprint or the billing address.
 *
 * @mixin MethodModel
 */
final class MethodResource extends JsonResource
{
    /**
     * @return array<string, Type>
     */
    public static function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->string()->description('The method\'s public id (pm_...).')->required(),
            'type' => $schema->string()->description('card, bank_account, or a driver type such as sepa_debit.')->required(),
            'brand' => $schema->string()->nullable()->required(),
            'last_four' => $schema->string()->nullable()->required(),
            'expiry_month' => $schema->integer()->nullable()->required(),
            'expiry_year' => $schema->integer()->nullable()->required(),
            'funding' => $schema->string()->nullable()->required(),
            'issuer_country' => $schema->string()->nullable()->required(),
            'bank_name' => $schema->string()->nullable()->required(),
            'account_type' => $schema->string()->nullable()->required(),
            'network_token' => $schema->boolean()->required(),
            'agreement' => $schema->string()->enum(['card_on_file', 'subscription', 'unscheduled'])->nullable()->required(),
            'label' => $schema->string()->nullable()->required(),
            'gateway' => $schema->string()->required(),
            'disabled' => $schema->boolean()->description('A token event disabled it: it can no longer be charged.')->required(),
            'created_at' => $schema->string()->nullable()->required(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var MethodModel $method */
        $method = $this->resource;

        return [
            'id' => $method->public_id,
            'type' => $method->type,
            'brand' => $method->brand,
            'last_four' => $method->last4,
            'expiry_month' => $method->exp_month,
            'expiry_year' => $method->exp_year,
            'funding' => $method->funding,
            'issuer_country' => $method->issuer_country,
            'bank_name' => $method->bank_name,
            'account_type' => $method->account_type,
            'network_token' => $method->network_token,
            'agreement' => $method->agreement?->value,
            'label' => $method->label,
            'gateway' => $method->gateway,
            'disabled' => $method->isDisabled(),
            'created_at' => $method->created_at?->toIso8601String(),
        ];
    }
}
