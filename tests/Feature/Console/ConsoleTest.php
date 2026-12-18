<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use RefactorCircus\BoxOffice\Domains\Payment\Models\PaymentModel;
use RefactorCircus\BoxOffice\Tests\Fixtures\Payables\Payments;

/**
 * BoxOffice's scheduled entries on a freshly resolved scheduler, as
 * "command or job name => cron expression".
 *
 * @return array<string, string>
 */
function boxOfficeSchedule(): array
{
    app()->forgetInstance(Schedule::class);

    $entries = [];

    foreach (app(Schedule::class)->events() as $event) {
        $name = $event instanceof CallbackEvent ? (string) $event->description : (string) $event->command;

        if (str_contains($name, 'box-office')) {
            $entries[preg_replace('/^.*(box-office:[\w:-]+).*$/', '$1', $name) ?? $name] = $event->expression;
        }
    }

    ksort($entries);

    return $entries;
}

/**
 * The last line a command printed.
 *
 * @param  array<string, mixed>  $parameters
 */
function lastLine(string $command, array $parameters = []): string
{
    Artisan::call($command, $parameters);

    $lines = array_values(array_filter(array_map(trim(...), explode("\n", Artisan::output())), static fn (string $line): bool => $line !== ''));

    return $lines === [] ? '' : $lines[count($lines) - 1];
}

it('registers every console command', function (string $command): void {
    expect(Artisan::all())->toHaveKey($command);
})->with([
    'box-office:dispatch-pending',
    'box-office:inspect',
    'box-office:webhooks',
    'box-office:webhooks:replay',
    'box-office:webhooks:prune',
    'box-office:idempotency:prune',
    'box-office:encryption:rotate',
    'box-office:recover',
    'box-office:release-claims',
]);

it('schedules the sweep every five minutes without overlapping, and the prunes hourly and daily', function (): void {
    config()->set('box-office.follow_ups.status.enabled', false);

    expect(boxOfficeSchedule())->toBe([
        'box-office:dispatch-pending' => '*/5 * * * *',
        'box-office:idempotency:prune' => '0 * * * *',
        'box-office:webhooks:prune' => '0 0 * * *',
    ]);

    $sweep = collect(app(Schedule::class)->events())->first(fn (Event $event): bool => str_contains((string) $event->command, 'box-office:dispatch-pending'));

    expect($sweep?->withoutOverlapping)->toBeTrue();
});

it('schedules the follow-up status checks only while they are on', function (): void {
    config()->set('box-office.follow_ups.status.enabled', true);

    expect(boxOfficeSchedule())->toHaveKey('box-office:follow-ups:check-status', '*/5 * * * *');
});

it('schedules nothing when the schedule is off', function (): void {
    config()->set('box-office.schedule.enabled', false);
    config()->set('box-office.follow_ups.status.enabled', true);

    expect(boxOfficeSchedule())->toBe([]);
});

it('says on its last line that a read-only command changed nothing', function (Closure $parameters, string $command): void {
    expect(lastLine($command, $parameters()))->toBe('Read-only: nothing was changed.');
})->with([
    'inspect' => [function (): array {
        Payments::setUp();

        return ['payment' => PaymentModel::factory()->create()->public_id];
    }, 'box-office:inspect'],
    'inspect, unknown payment' => [fn (): array => ['payment' => 'pay_missing'], 'box-office:inspect'],
    'webhooks' => [fn (): array => [], 'box-office:webhooks'],
    'webhooks, bad filter' => [fn (): array => ['--status' => 'nonsense'], 'box-office:webhooks'],
]);
