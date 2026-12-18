<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Services;

use Closure;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\Gateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Contracts\RefusalMessages;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Adyen\AdyenOptions;
use RefactorCircus\BoxOffice\Domains\Gateway\Drivers\Fake\FakeGateway;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\OperationNotSupportedException;
use RefactorCircus\BoxOffice\Domains\Gateway\Exceptions\UnknownGatewayException;

/**
 * Resolves the configured gateways by name.
 *
 * `box-office.gateways.{name}.driver` names each one's driver: `adyen` and
 * `fake` ship; `extend()` adds others. Gateways are built on first use and
 * kept per name. `fake()` swaps every gateway for one `FakeGateway`, as
 * Laravel's fakes do, so code under test reaches it whatever name it asks
 * for.
 *
 *     BoxOffice::gateways()->extend('stripe', fn (array $config, string $name) => new StripeGateway($name, $config));
 *     BoxOffice::gateways()->gateway('adyen-eu')->authorize($request, $key);
 */
final class GatewayManager
{
    /**
     * Gateways built so far, by name.
     *
     * @var array<string, Gateway>
     */
    private array $gateways = [];

    /**
     * Drivers added with extend(), by driver name.
     *
     * @var array<string, Closure(array<string, mixed>, string, Container): Gateway>
     */
    private array $creators = [];

    private ?FakeGateway $fake = null;

    public function __construct(private readonly Application $container) {}

    /**
     * The gateway with this name, or the default gateway.
     *
     * @throws UnknownGatewayException
     */
    public function gateway(?string $name = null): Gateway
    {
        if ($this->fake !== null) {
            return $this->fake;
        }

        $name ??= $this->defaultName();

        return $this->gateways[$name] ??= $this->resolve($name);
    }

    /**
     * The name of the default gateway (`box-office.default_gateway`).
     */
    public function defaultName(): string
    {
        $name = $this->config()->get('box-office.default_gateway');

        return is_string($name) && $name !== '' ? $name : 'fake';
    }

    /**
     * Add a driver. The creator gets the gateway's config entry, its name
     * and the container, and returns the gateway.
     *
     * @param  Closure(array<string, mixed>, string, Container): Gateway  $creator
     */
    public function extend(string $driver, Closure $creator): self
    {
        $this->creators[$driver] = $creator;

        return $this;
    }

    /**
     * Whether a gateway offers a capability: it implements the interface
     * and does not withhold it.
     *
     * @param  class-string  $capability
     */
    public function supports(string $capability, Gateway|string|null $gateway = null): bool
    {
        $gateway = $gateway instanceof Gateway ? $gateway : $this->gateway($gateway);

        return $gateway instanceof $capability && ! $gateway->capabilities()->withholds($capability);
    }

    /**
     * The gateway as one of its capabilities, or `OperationNotSupported`.
     *
     * @template TCapability of object
     *
     * @param  class-string<TCapability>  $capability
     * @return TCapability&Gateway
     *
     * @throws OperationNotSupportedException
     */
    public function capability(string $capability, Gateway|string|null $gateway = null): object
    {
        $gateway = $gateway instanceof Gateway ? $gateway : $this->gateway($gateway);

        if (! $gateway instanceof $capability || $gateway->capabilities()->withholds($capability)) {
            throw OperationNotSupportedException::for($gateway->name(), $capability);
        }

        return $gateway;
    }

    /**
     * Swap every gateway for a fake one and return it.
     */
    public function fake(?FakeGateway $fake = null): FakeGateway
    {
        return $this->fake = $fake ?? $this->makeFake('fake', $this->configFor('fake') ?? []);
    }

    public function isFaked(): bool
    {
        return $this->fake !== null;
    }

    /**
     * Forget built gateways (one, or all) and any fake, so the next call
     * reads the config again.
     */
    public function forget(?string $name = null): void
    {
        if ($name === null) {
            $this->gateways = [];
            $this->fake = null;

            return;
        }

        unset($this->gateways[$name]);
    }

    /**
     * The configured gateway names.
     *
     * @return list<string>
     */
    public function names(): array
    {
        $gateways = $this->config()->get('box-office.gateways');

        return is_array($gateways) ? array_values(array_filter(array_keys($gateways), is_string(...))) : [];
    }

    /**
     * @throws UnknownGatewayException
     */
    private function resolve(string $name): Gateway
    {
        $config = $this->configFor($name) ?? throw UnknownGatewayException::named($name);
        $driver = is_string($config['driver'] ?? null) ? $config['driver'] : '';

        if (isset($this->creators[$driver])) {
            return ($this->creators[$driver])($config, $name, $this->container);
        }

        return match ($driver) {
            'adyen' => new AdyenGateway(
                $name,
                AdyenOptions::fromConfig($config, $this->container->isProduction(), $this->retries()),
                $this->container->make(HttpFactory::class),
                $this->container->make(RefusalMessages::class),
            ),
            'fake' => $this->makeFake($name, $config),
            default => throw UnknownGatewayException::driver($name, $driver),
        };
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function makeFake(string $name, array $config): FakeGateway
    {
        return FakeGateway::fromConfig($name, $config);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function configFor(string $name): ?array
    {
        $config = $this->config()->get('box-office.gateways.'.$name);

        if (! is_array($config)) {
            return null;
        }

        /** @var array<string, mixed> $config */
        return $config;
    }

    private function retries(): int
    {
        $retries = $this->config()->get('box-office.gateway_retries', 2);

        return is_numeric($retries) ? max(0, (int) $retries) : 2;
    }

    private function config(): Repository
    {
        return $this->container->make(Repository::class);
    }
}
