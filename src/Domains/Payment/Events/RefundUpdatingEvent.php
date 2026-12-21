<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Payment\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Payment\Models\RefundModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The RefundModel `updating` Eloquent event.
 */
final class RefundUpdatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public RefundModel $refund) {}

    public function model(): Model
    {
        return $this->refund;
    }

    public function hook(): string
    {
        return 'updating';
    }
}
