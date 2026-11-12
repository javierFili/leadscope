<?php

use App\Modules\Core\Presentation\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/activity', [SystemController::class, 'activityPage'])->name('activity.index');
    Route::get('/system/errors', [SystemController::class, 'errorsPage'])->name('system.errors');
});
