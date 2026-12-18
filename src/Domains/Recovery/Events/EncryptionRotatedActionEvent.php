<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Recovery\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\Keystone\Contracts\ActionFinishedEvent;

/**
 * Encrypted columns were re-encrypted and blind indexes recomputed; rows changed by table key, plus token_hashes and consents.
 */
final class EncryptionRotatedActionEvent implements ActionFinishedEvent
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, int>  $counts
     */
    public function __construct(
        public array $counts,
    ) {}
}
