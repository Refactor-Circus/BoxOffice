<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * The gateway does not offer the operation (its driver does not implement
 * the capability, or withholds it). Answers 422 `operation_not_supported`.
 */
final class OperationNotSupportedException extends BoxOfficeException implements ProblemException
{
    protected int $status = 422;

    public function __construct(string $message, public readonly string $gateway, public readonly string $operation)
    {
        parent::__construct($message);
    }

    /**
     * @param  class-string  $capability
     */
    public static function for(string $gateway, string $capability): self
    {
        $operation = self::operationName($capability);

        return new self(sprintf('The [%s] gateway does not support [%s].', $gateway, $operation), $gateway, $operation);
    }

    public function problemType(): string
    {
        return 'operation_not_supported';
    }

    /**
     * @return array{gateway: string, operation: string}
     */
    public function extensions(): array
    {
        return ['gateway' => $this->gateway, 'operation' => $this->operation];
    }

    /**
     * `CapturesPayments` reads as `captures_payments`.
     */
    private static function operationName(string $capability): string
    {
        $basename = substr((string) strrchr('\\'.$capability, '\\'), 1);

        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $basename));
    }
}
