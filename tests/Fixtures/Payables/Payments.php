<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Payables;

use Illuminate\Database\Eloquent\Model;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodModel;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Facades\BoxOffice;
use RefactorCircus\BoxOffice\Tests\Fixtures\FollowUps\RecordingFollowUp;

/**
 * The payment tests' setup: the fixture payables and follow-up registered,
 * the fake gateway, and stored methods in the fake's gateway scope.
 */
final class Payments
{
    public static function setUp(): FakeGateway
    {
        InvoicePayable::reset();

        config()->set('box-office.payables', [
            'invoice' => InvoicePayable::class,
            'manual' => ManualCapturePayable::class,
            'yen' => YenPayable::class,
            'dinar' => DinarPayable::class,
        ]);
        config()->set('box-office.follow_ups.handlers', ['receipt' => RecordingFollowUp::class]);
        config()->set('box-office.return_urls.allowed_hosts', ['shop.example.com']);

        return BoxOffice::fake();
    }

    /**
     * The payer's customer in the fake gateway's scope.
     */
    public static function customer(Model $payer): CustomerModel
    {
        return CustomerModel::factory()->forPayer($payer)->create(['merchant_account' => '', 'environment' => 'test', 'gateway' => 'fake']);
    }

    /**
     * A stored card of the payer's, usable on the fake gateway.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function method(Model $payer, array $attributes = []): MethodModel
    {
        $customer = CustomerModel::query()
            ->where('payer_id', (string) $payer->getKey())
            ->where('merchant_account', '')
            ->first() ?? self::customer($payer);

        return MethodModel::factory()->create(['customer_id' => $customer->id, ...$attributes]);
    }

    /**
     * A card payment request body, as gateway-hosted fields send it.
     *
     * @param  list<string>  $invoices
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function body(array $invoices = ['INV-1'], array $extra = [], string $type = 'invoice'): array
    {
        return [
            'payable_type' => $type,
            'payable' => ['invoices' => $invoices],
            // A hosted-fields payload: no card data, encrypted or not (SAQ A).
            'payment_method' => ['gateway_payload' => ['type' => 'scheme', 'brand' => 'visa']],
            ...$extra,
        ];
    }
}
