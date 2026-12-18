<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Idempotency\Http\Middleware\RequireIdempotency;
use RefactorCircus\BoxOffice\Domains\Payment\Http\Controllers\PaymentController;
use RefactorCircus\BoxOffice\Domains\Payment\PaymentServiceProvider;

Route::get('payments', [PaymentController::class, 'index'])->name('payments.index');
Route::post('payments', [PaymentController::class, 'store'])
    ->middleware(['throttle:'.PaymentServiceProvider::PAYMENTS_LIMITER, RequireIdempotency::ALIAS])
    ->name('payments.store');
Route::post('payments/sessions', [PaymentController::class, 'storeSession'])
    ->middleware(['throttle:'.PaymentServiceProvider::PAYMENTS_LIMITER, RequireIdempotency::ALIAS])
    ->name('payments.sessions.store');
Route::get('payments/{payment:public_id}', [PaymentController::class, 'show'])->name('payments.show');
Route::post('payments/{payment:public_id}/confirm', [PaymentController::class, 'confirm'])
    ->middleware(RequireIdempotency::ALIAS)
    ->name('payments.confirm');
Route::get('payments/{payment:public_id}/events', [PaymentController::class, 'events'])->name('payments.events.index');
