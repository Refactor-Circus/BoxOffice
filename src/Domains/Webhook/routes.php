<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Webhook\Http\Controllers\GatewayEventController;

Route::get('gateway-events', [GatewayEventController::class, 'index'])->name('gateway-events.index');
Route::post('gateway-events/{event:public_id}/replay', [GatewayEventController::class, 'replay'])
    ->middleware(RequireIdempotency::ALIAS)
    ->name('gateway-events.replay');
