<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Webhook\Http\Controllers\WebhookController;

// Not named routes.php: BoxOffice::routes() mounts every domain's
// routes.php inside the authenticated API group, and these must stay
// outside it.
Route::post('{gateway}', [WebhookController::class, 'receive'])->name('receive');
Route::post('{gateway}/tokens', [WebhookController::class, 'receive'])->name('tokens');
