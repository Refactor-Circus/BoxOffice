<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Laravel\Pennant\Feature;
use RefactorCircus\BoxOffice\Mcp\Concerns\WriteTool;
use RefactorCircus\Keystone\Features\Features;

it('defines a flag for each of its features', function (): void {
    expect(Feature::defined())->toContain('box-office.api', 'box-office.mcp', 'box-office.history.api', 'box-office.history.mcp', 'box-office.cortex', 'box-office.webhooks', 'box-office.cards', 'box-office.bank-accounts', 'box-office.follow-up-status', 'box-office.mcp-writes');
});

it('answers 404 on the public webhook route, before anything else runs, while its flag is off', function (): void {
    $route = app('router')->getRoutes()->getByName('box-office.webhooks.receive');
    expect($route?->gatherMiddleware()[0])->toBe(app(Features::class)->middleware('box-office.webhooks')[0]);

    Feature::for(null)->deactivate('box-office.webhooks');

    $this->postJson(route('box-office.webhooks.receive', 'fake'))->assertNotFound();
});

it('offers the write tools to the one user whose flag is on', function (): void {
    $tool = new class
    {
        use WriteTool;

        public function offered(): bool
        {
            return $this->writable();
        }
    };

    Feature::for(null)->deactivate('box-office.mcp-writes');
    Feature::for($user = user())->activate('box-office.mcp-writes');

    expect($tool->offered())->toBeFalse();

    $this->actingAs($user);

    expect($tool->offered())->toBeTrue();
});

it('always schedules the follow-up status checks, which the flag then decides', function (): void {
    $names = array_map(fn (Event $event): ?string => $event->description, app(Schedule::class)->events());

    expect($names)->toContain('box-office:follow-ups:check-status');
});
