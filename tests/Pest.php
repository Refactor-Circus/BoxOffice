<?php

declare(strict_types=1);

use RefactorCircus\BoxOffice\Tests\TestCase;
use RefactorCircus\Standards\Pest\ArchPreset;
use Workbench\App\Models\User;
use Workbench\Database\Factories\UserFactory;

// Unit tests stay framework-free (testing/test-layers); Feature tests boot
// the package.
uses(TestCase::class)->in('Feature');

ArchPreset::register();

/**
 * A new workbench user, the default payer.
 */
function user(): User
{
    return UserFactory::new()->create();
}
