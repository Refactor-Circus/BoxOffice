<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Exceptions;

use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * Two amounts in different currencies were combined or compared, or an
 * amount does not match its payment's currency. Answers 422
 * `currency_mismatch`.
 */
final class CurrencyMismatchException extends BoxOfficeException implements ProblemException
{
    protected int $status = 422;

    public function __construct(string $message, public readonly string $expected, public readonly string $actual)
    {
        parent::__construct($message);
    }

    public static function between(string $expected, string $actual): self
    {
        return new self(sprintf('Amounts in [%s] and [%s] cannot be combined or compared.', $expected, $actual), $expected, $actual);
    }

    public function problemType(): string
    {
        return 'currency_mismatch';
    }

    /**
     * @return array{expected_currency: string, currency: string}
     */
    public function extensions(): array
    {
        return ['expected_currency' => $this->expected, 'currency' => $this->actual];
    }
}
