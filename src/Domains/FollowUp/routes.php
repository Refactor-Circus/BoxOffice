<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use RefactorCircus\BoxOffice\Domains\FollowUp\Http\Controllers\FollowUpController;

Route::get('follow-ups', [FollowUpController::class, 'index'])->name('follow-ups.index');
