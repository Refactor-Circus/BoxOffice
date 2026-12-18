<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use RefactorCircus\BoxOffice\Domains\Idempotency\Actions\PruneIdempotencyKeysAction;
use RefactorCircus\BoxOffice\Domains\Idempotency\Events\IdempotencyKeysPrunedActionEvent;
use RefactorCircus\BoxOffice\Domains\Idempotency\Models\IdempotencyKeyModel;

it('deletes expired keys and abandoned locks older than the retention, and keeps the rest', function (): void {
    $expired = IdempotencyKeyModel::factory()->create(['locked_at' => null, 'response_status' => 201, 'expires_at' => now()->subMinute()]);
    $abandoned = IdempotencyKeyModel::factory()->create(['locked_at' => now()->subHours(25), 'expires_at' => now()->addDay()]);
    $completed = IdempotencyKeyModel::factory()->create(['locked_at' => null, 'response_status' => 201, 'expires_at' => now()->addHour()]);
    $running = IdempotencyKeyModel::factory()->create(['locked_at' => now()->subMinutes(5), 'expires_at' => now()->addDay()]);

    Event::fake([IdempotencyKeysPrunedActionEvent::class]);

    $pruned = app(PruneIdempotencyKeysAction::class)->execute();

    expect($pruned)->toBe(2)
        ->and(IdempotencyKeyModel::query()->pluck('id')->sort()->values()->all())->toBe([$completed->id, $running->id])
        ->and(IdempotencyKeyModel::query()->whereKey([$expired->id, $abandoned->id])->exists())->toBeFalse();

    Event::assertDispatched(IdempotencyKeysPrunedActionEvent::class, fn (IdempotencyKeysPrunedActionEvent $event): bool => $event->pruned === 2);
});
