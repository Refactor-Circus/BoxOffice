<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice;

use Illuminate\Support\Facades\Route;
use LogicException;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeWebhookBuilder;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Idempotency\Support\RequestKey;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payment\Actions\CreatePaymentAction;
use RefactorCircus\BoxOffice\Domains\Payment\Data\ChargeOffSessionData;
use RefactorCircus\BoxOffice\Domains\Payment\Data\CreatePaymentData;
use RefactorCircus\BoxOffice\Domains\Payment\Enums\Initiator;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Domains\Payment\Support\StoredMethods;
use RefactorCircus\BoxOffice\Support\Audit\BoxOfficeAudit;

/**
 * The public entry point, behind the `BoxOffice` facade: the gateway
 * manager, the fake gateway for tests, mounting the API routes again and
 * charging a stored method off-session from host code.
 */
final class BoxOffice
{
    /**
     * The route name `chargeOffSession()` scopes its idempotency keys by.
     */
    public const string CHARGE_OFF_SESSION = 'box-office.charge-off-session';

    /**
     * The actor merchant-initiated payments are made by.
     */
    public const string MERCHANT = 'merchant';

    public function __construct(private readonly GatewayManager $gateways) {}

    /**
     * The configured gateways; `extend()` adds a driver.
     */
    public function gateways(): GatewayManager
    {
        return $this->gateways;
    }

    /**
     * A gateway by name, or the default one.
     */
    public function gateway(?string $name = null): Gateway
    {
        return $this->gateways->gateway($name);
    }

    /**
     * Swap every gateway for a scripted fake, for tests, and return it.
     */
    public function fake(): FakeGateway
    {
        return $this->gateways->fake();
    }

    /**
     * A builder of signed notifications for the fake gateway (the active
     * fake, or the gateway named `fake`).
     */
    public function fakeWebhook(): FakeWebhookBuilder
    {
        $gateway = $this->gateways->isFaked() ? $this->gateways->gateway() : $this->gateways->gateway('fake');

        if (! $gateway instanceof FakeGateway) {
            throw new LogicException('Fake webhooks need the fake gateway: call BoxOffice::fake() first.');
        }

        return $gateway->webhook();
    }

    /**
     * Mount the JSON API again under another prefix, middleware and name
     * prefix (D-16), beside the group `box-office.routes` registers: every
     * domain's `routes.php`, and Keen's history route while
     * `box-office.keen.history.routes` is true. Keep the name prefix under `box-office.` (such
     * as `box-office.billing.`) so errors still answer as problem documents,
     * and keep `api` (or `SubstituteBindings`) in the middleware so
     * `{payment}` binds.
     *
     * @param  list<string>  $middleware
     */
    public function routes(string $prefix, array $middleware = ['api', 'auth:api'], string $name = 'box-office.'): void
    {
        Route::prefix($prefix)->middleware($middleware)->name($name)->group(function (): void {
            foreach (self::routeFiles() as $file) {
                require $file;
            }

            BoxOfficeAudit::historyRoutes(BoxOfficeServiceProvider::KEY);
        });
    }

    /**
     * Every domain's API routes file.
     *
     * @return list<string>
     */
    public static function routeFiles(): array
    {
        $files = glob(__DIR__.'/Domains/*/routes.php');

        return $files === false ? [] : $files;
    }

    /**
     * Charge a stored method without the payer present (a merchant-initiated
     * transaction), from host code such as a scheduler (AC 21). The method
     * must have been saved under the agreement given (`subscription` or
     * `unscheduled`); its network transaction reference is sent. A repeated
     * call with the same `idempotency_key` returns the payment the first one
     * made.
     */
    public function chargeOffSession(ChargeOffSessionData $data): PaymentModel
    {
        $method = StoredMethods::find($data->method);
        $payer = new Payer($method->payer_type, $method->payer_id);

        return app(CreatePaymentAction::class)->execute(
            new CreatePaymentData(
                payableType: $data->payableType,
                payable: $data->payable,
                paymentMethod: ['stored' => $data->method],
                captureMethod: $data->captureMethod,
                agreement: $data->agreement,
            ),
            $payer,
            null,
            Initiator::Merchant,
            RequestKey::for(self::MERCHANT, self::CHARGE_OFF_SESSION, $data->idempotencyKey),
        );
    }
}
