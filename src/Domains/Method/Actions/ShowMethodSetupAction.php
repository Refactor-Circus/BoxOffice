<?php

declare(strict_types=1);

namespace RefactorCircus\BoxOffice\Domains\Method\Actions;

use RefactorCircus\BoxOffice\Domains\Method\Models\MethodSetupModel;
use RefactorCircus\Keystone\Actions\Action;

/**
 * A method setup with the method it saved, if any. Reads only, so it has
 * no events.
 */
final class ShowMethodSetupAction extends Action
{
    protected function handle(MethodSetupModel $setup): MethodSetupModel
    {
        return $setup->loadMissing('method');
    }
}
