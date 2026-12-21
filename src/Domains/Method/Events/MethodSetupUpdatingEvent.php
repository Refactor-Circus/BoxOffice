<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Contracts\ModelLifecycleEvent;

/**
 * The MethodSetupModel `updating` Eloquent event.
 */
final class MethodSetupUpdatingEvent implements ModelLifecycleEvent
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(public MethodSetupModel $methodSetup) {}

    public function model(): Model
    {
        return $this->methodSetup;
    }

    public function hook(): string
    {
        return 'updating';
    }
}
