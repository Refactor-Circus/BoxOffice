<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Support\Approvals\Definitions;

use RefactorCircus\BoxOffice\Support\Approvals\ApprovalSummary;
use RefactorCircus\Guardian\Domains\Approval\Contracts\ApprovalDefinition as GuardianApprovalDefinition;
use RefactorCircus\Guardian\Domains\Approval\Data\ApprovalCodePolicy;
use RefactorCircus\Guardian\Domains\Approval\Data\ApprovalNotice;

/**
 * What BoxOffice's gated operations share as Guardian approval definitions:
 * every method Guardian offers, the config's code policy, no staff bypass
 * (the holder is always the person acting, D-14) and no opt-out (money
 * moves are never waved through). Each definition names its key, its
 * title, how it builds its parameters (`parameters()`, the exact request
 * the work runs with) and any summary lines of its own.
 */
abstract class ApprovalDefinition implements GuardianApprovalDefinition
{
    public const string KEY = '';

    public function key(): string
    {
        return static::KEY;
    }

    /**
     * @param  array<array-key, mixed>  $parameters
     * @return array<string, string>
     */
    public function summary(array $parameters): array
    {
        return ApprovalSummary::lines($parameters, $this->extraLines($parameters));
    }

    /**
     * @return list<string>
     */
    public function methods(): array
    {
        return ['passkey', 'totp', 'email', 'sms'];
    }

    public function minimumMethod(): ?string
    {
        return null;
    }

    public function codePolicy(): ?ApprovalCodePolicy
    {
        return null;
    }

    public function allowsStaffBypass(): bool
    {
        return false;
    }

    public function optOutNotice(): ?ApprovalNotice
    {
        return null;
    }

    /**
     * The definition's own summary lines, after the shared ones.
     *
     * @param  array<array-key, mixed>  $parameters
     * @return array<string, string>
     */
    protected function extraLines(array $parameters): array
    {
        return [];
    }

    /**
     * A string parameter as a summary line, when present.
     *
     * @param  array<array-key, mixed>  $parameters
     * @return array<string, string>
     */
    protected static function line(array $parameters, string $key, string $label): array
    {
        $value = $parameters[$key] ?? null;

        return is_string($value) && $value !== '' ? [$label => $value] : [];
    }
}
