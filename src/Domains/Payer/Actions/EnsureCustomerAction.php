<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payer\Actions;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\CreatesCustomers;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Data\GatewayScope;
use RefactorCircus\BoxOffice\Domains\Gateway\Services\GatewayManager;
use RefactorCircus\BoxOffice\Domains\Payer\Contracts\CustomerReferences;
use RefactorCircus\BoxOffice\Domains\Payer\Data\Payer;
use RefactorCircus\BoxOffice\Domains\Payer\Events\CustomerEnsuredActionEvent;
use RefactorCircus\BoxOffice\Domains\Payer\Events\CustomerEnsuringActionEvent;
use RefactorCircus\BoxOffice\Domains\Payer\Events\CustomerEnsuringFailedActionEvent;
use RefactorCircus\BoxOffice\Domains\Payer\Models\CustomerModel;
use RefactorCircus\BoxOffice\Support\PublicId;
use RefactorCircus\BoxOffice\Support\Tables;
use RefactorCircus\Keystone\Actions\Action;
use Throwable;

/**
 * The payer's customer in a gateway scope, found or created, returned
 * locked when created here.
 *
 * Order: an existing row is returned at once. Otherwise the reference is
 * chosen (an opaque `cus_` ULID, the new row's public id, or what the class
 * named in `box-office.customers.reference` answers), and, for a gateway
 * with its own customer objects (`CreatesCustomers`), the customer is
 * created there first, outside any transaction, with the idempotency key
 * `{public id}:customer`; its id becomes the reference. Only then is the
 * row inserted, `insertOrIgnore` on the unique (payer, scope) index, and
 * read back under lock. Two first payments racing each insert their own
 * candidate; one row wins and both use it. The loser's gateway customer (on
 * a `CreatesCustomers` gateway) is left unused there: it holds no method
 * and no personal data.
 */
final class EnsureCustomerAction extends Action
{
    public function __construct(
        private readonly GatewayManager $gateways,
        private readonly Repository $config,
        private readonly Container $container,
    ) {}

    protected function handle(Payer $payer, Gateway $gateway): CustomerModel
    {
        $announced = [$payer->type, $payer->id, $gateway->scope()];

        CustomerEnsuringActionEvent::dispatch(...$announced);

        try {
            $customer = $this->perform($payer, $gateway);
        } catch (Throwable $exception) {
            CustomerEnsuringFailedActionEvent::dispatch($exception, ...$announced);

            throw $exception;
        }

        CustomerEnsuredActionEvent::dispatch($customer);

        return $customer;
    }

    private function perform(Payer $payer, Gateway $gateway): CustomerModel
    {
        $scope = $gateway->scope();
        $existing = $this->find($payer, $scope);

        if ($existing instanceof CustomerModel) {
            return $existing;
        }

        $publicId = PublicId::generate(PublicId::CUSTOMER);
        $reference = $this->reference($payer, $scope, $publicId);

        if ($this->gateways->supports(CreatesCustomers::class, $gateway)) {
            $reference = $this->gateways->capability(CreatesCustomers::class, $gateway)->createCustomer($reference, $publicId.':customer');
        }

        return Tables::db()->transaction(function () use ($payer, $scope, $publicId, $reference): CustomerModel {
            $now = Carbon::now();

            CustomerModel::query()->insertOrIgnore([
                'public_id' => $publicId,
                'payer_type' => $payer->type,
                'payer_id' => $payer->id,
                ...$scope->toArray(),
                'reference' => $reference,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $customer = $this->find($payer, $scope, lock: true) ?? CustomerModel::query()->where('public_id', $publicId)->firstOrFail();
            $customer->wasRecentlyCreated = $customer->public_id === $publicId;

            return $customer;
        });
    }

    private function find(Payer $payer, GatewayScope $scope, bool $lock = false): ?CustomerModel
    {
        $query = CustomerModel::query()
            ->where('payer_type', $payer->type)
            ->where('payer_id', $payer->id)
            ->where('gateway', $scope->gateway)
            ->where('merchant_account', $scope->account)
            ->where('environment', $scope->environment);

        return ($lock ? $query->lockForUpdate() : $query)->first();
    }

    /**
     * The opaque public id by default (`ulid`), or the configured class's
     * answer.
     */
    private function reference(Payer $payer, GatewayScope $scope, string $publicId): string
    {
        $resolver = $this->config->get('box-office.customers.reference', 'ulid');

        if (! is_string($resolver) || $resolver === '' || $resolver === 'ulid') {
            return $publicId;
        }

        $references = $this->container->make($resolver);

        return $references instanceof CustomerReferences ? $references->referenceFor($payer, $scope) : $publicId;
    }
}
