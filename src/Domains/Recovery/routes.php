<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\Recovery\Http\Controllers\RecoveryController;

Route::get('recoveries', [RecoveryController::class, 'index'])->name('recoveries.index');
