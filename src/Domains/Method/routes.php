<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Method\Http\Controllers\MethodController;
use RefactorCircus\BoxOffice\Domains\Method\Http\Controllers\MethodSetupController;
use RefactorCircus\BoxOffice\Domains\Payment\PaymentServiceProvider;

Route::get('methods', [MethodController::class, 'index'])->name('methods.index');
Route::post('methods', [MethodController::class, 'store'])
    ->middleware(['throttle:'.PaymentServiceProvider::METHODS_LIMITER, RequireIdempotency::ALIAS])
    ->name('methods.store');
// Bound with removed methods, so a repeated DELETE replays its 204 rather
// than failing to bind; the request answers 404 for a removed one.
Route::delete('methods/{method:public_id}', [MethodController::class, 'destroy'])
    ->withTrashed()
    ->middleware(RequireIdempotency::ALIAS)
    ->name('methods.destroy');
Route::get('method-setups/{setup:public_id}', [MethodSetupController::class, 'show'])->name('method-setups.show');
Route::post('method-setups/{setup:public_id}/confirm', [MethodSetupController::class, 'confirm'])
    ->middleware(RequireIdempotency::ALIAS)
    ->name('method-setups.confirm');
