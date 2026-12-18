<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Facades;

use Illuminate\Support\Facades\Facade;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ChargeOffSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;

/**
 * @method static GatewayManager gateways()
 * @method static Gateway gateway(string|null $name = null)
 * @method static FakeGateway fake()
 * @method static FakeWebhookBuilder fakeWebhook()
 * @method static void routes(string $prefix, list<string> $middleware = ['api', 'auth:api'], string $name = 'box-office.')
 * @method static PaymentModel chargeOffSession(ChargeOffSessionData $data)
 *
 * @see \RefactorCircus\BoxOffice\BoxOffice
 */
final class BoxOffice extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \RefactorCircus\BoxOffice\BoxOffice::class;
    }
}
