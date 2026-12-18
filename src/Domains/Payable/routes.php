<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Payable\Http\Controllers\PayableController;

Route::get('payables/{type}', [PayableController::class, 'index'])->name('payables.index');
