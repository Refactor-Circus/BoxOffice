<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Tests\Fixtures\Approvals;

use Illuminate\Contracts\Auth\Authenticatable;
use RefactorCircus\Guardian\Domains\TwoFactor\Contracts\DescribedOneTimeCodeChannel;
use RefactorCircus\Guardian\Domains\TwoFactor\Data\OneTimeCodeMessage;

/**
 * Guardian's one-time code channel in tests: keeps every code it is asked
 * to send, with the summary lines that state the action, and sends nothing.
 */
final class FakeCodeChannel implements DescribedOneTimeCodeChannel
{
    /**
     * @var list<array{type: string, destination: string, code: string, lines: array<string, string>}>
     */
    public array $sent = [];

    public function supports(string $type): bool
    {
        return in_array($type, ['email', 'sms'], true);
    }

    public function send(Authenticatable $user, string $type, string $destination, string $code): void
    {
        $this->sent[] = ['type' => $type, 'destination' => $destination, 'code' => $code, 'lines' => []];
    }

    public function sendDescribed(Authenticatable $user, string $type, string $destination, string $code, OneTimeCodeMessage $message): void
    {
        $this->sent[] = ['type' => $type, 'destination' => $destination, 'code' => $code, 'lines' => $message->lines];
    }

    /**
     * The last code sent.
     */
    public function lastCode(): string
    {
        return $this->sent[array_key_last($this->sent)]['code'] ?? '';
    }

    /**
     * The summary lines the last code was sent with.
     *
     * @return array<string, string>
     */
    public function lastLines(): array
    {
        return $this->sent[array_key_last($this->sent)]['lines'] ?? [];
    }
}
