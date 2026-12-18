<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payable\Services;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Contracts\Container\Container;
use RefactorCircus\BoxOffice\Domains\Payable\Contracts\Payable;
use RefactorCircus\BoxOffice\Domains\Payable\Exceptions\UnknownPayableTypeException;

/**
 * The payable types from `box-office.payables` (type name => class), each
 * resolved through the container so it may inject what it needs. Bound
 * scoped (Octane): the config is read per request.
 */
final class PayableRegistry
{
    public function __construct(
        private readonly Container $container,
        private readonly Repository $config,
    ) {}

    /**
     * @return array<string, class-string<Payable>>
     */
    public function all(): array
    {
        $payables = $this->config->get('box-office.payables');
        $types = [];

        foreach (is_array($payables) ? $payables : [] as $type => $class) {
            if (is_string($type) && is_string($class) && is_subclass_of($class, Payable::class)) {
                $types[$type] = $class;
            }
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    public function types(): array
    {
        return array_keys($this->all());
    }

    public function has(string $type): bool
    {
        return array_key_exists($type, $this->all());
    }

    /**
     * @throws UnknownPayableTypeException
     */
    public function get(string $type): Payable
    {
        $class = $this->all()[$type] ?? throw UnknownPayableTypeException::named($type);
        $payable = $this->container->make($class);

        return $payable instanceof Payable ? $payable : throw UnknownPayableTypeException::named($type);
    }

    /**
     * The type's rules for its `payable` input, keyed under `payable.`.
     *
     * @return array<string, mixed>
     */
    public function rulesFor(string $type): array
    {
        $class = $this->all()[$type] ?? null;

        if ($class === null) {
            return [];
        }

        $rules = [];

        foreach ($class::rules() as $key => $rule) {
            $rules['payable.'.$key] = $rule;
        }

        return $rules;
    }
}
