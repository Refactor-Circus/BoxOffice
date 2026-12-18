<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Data;

use RefactorCircus\Keystone\Data\Data;

/**
 * Input for a recovery (`box-office:recover`, AC 58): a preview unless
 * `apply`; to apply, the operator names themselves (`actor`), the evidence
 * they checked, the state they expect the record to be in, that the queue
 * workers are stopped, and exactly one confirmation: the gateway or remote
 * system holds the operation (`confirmed_present`) or does not
 * (`confirmed_absent`). `remote_reference` is the gateway's reference (or
 * the remote receipt for a follow-up) to record when it is present.
 */
final readonly class RecoveryData extends Data
{
    public function __construct(
        public bool $apply = false,
        public ?string $actor = null,
        public ?string $evidence = null,
        public ?string $expectedState = null,
        public bool $workersStopped = false,
        public bool $confirmedAbsent = false,
        public bool $confirmedPresent = false,
        public ?string $remoteReference = null,
    ) {}

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function rules(): array
    {
        return [
            'apply' => ['sometimes', 'boolean'],
            'actor' => ['sometimes', 'nullable', 'string', 'max:255'],
            'evidence' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'expected_state' => ['sometimes', 'nullable', 'string', 'max:32'],
            'workers_stopped' => ['sometimes', 'boolean'],
            'confirmed_absent' => ['sometimes', 'boolean'],
            'confirmed_present' => ['sometimes', 'boolean'],
            'remote_reference' => ['sometimes', 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * `absent`, `present`, or null unless exactly one was confirmed.
     */
    public function confirmation(): ?string
    {
        if ($this->confirmedAbsent === $this->confirmedPresent) {
            return null;
        }

        return $this->confirmedAbsent ? 'absent' : 'present';
    }
}
