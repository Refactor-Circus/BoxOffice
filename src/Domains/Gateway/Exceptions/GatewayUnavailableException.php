<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Gateway\Exceptions;

use RefactorCircus\BoxOffice\Exceptions\BoxOfficeException;
use RefactorCircus\BoxOffice\Support\Problems\ProblemException;

/**
 * The gateway could not be reached, or refused to be called, and nothing
 * changed there: the call can be tried again. Answers 503
 * `gateway_unavailable`.
 */
final class GatewayUnavailableException extends BoxOfficeException implements ProblemException
{
    protected int $status = 503;

    public function __construct(string $message, public readonly string $gateway = '')
    {
        parent::__construct($message);
    }

    public static function notSent(string $gateway): self
    {
        return new self(sprintf('The [%s] gateway could not be reached. Nothing was sent; try again.', $gateway), $gateway);
    }

    public static function misconfigured(string $gateway, string $reason): self
    {
        return new self(sprintf('The [%s] gateway is not configured correctly: %s', $gateway, $reason), $gateway);
    }

    public static function failed(string $gateway, string $operation): self
    {
        return new self(sprintf('The [%s] gateway could not %s. Nothing changed; try again.', $gateway, $operation), $gateway);
    }

    public function problemType(): string
    {
        return 'gateway_unavailable';
    }

    /**
     * @return array{gateway?: string}
     */
    public function extensions(): array
    {
        return $this->gateway === '' ? [] : ['gateway' => $this->gateway];
    }
}
