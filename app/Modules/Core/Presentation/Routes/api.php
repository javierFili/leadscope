<?php

use App\Modules\Core\Presentation\Http\Controllers\SystemController;
use Illuminate\Support\Facades\Route;

Route::get('activity', [SystemController::class, 'activity'])->name('activity.index');
Route::post('system/failed-jobs/{uuid}/retry', [SystemController::class, 'retryFailedJob'])->whereUuid('uuid')->name('system.failed-jobs.retry');
Route::delete('system/failed-jobs/{uuid}', [SystemController::class, 'forgetFailedJob'])->whereUuid('uuid')->name('system.failed-jobs.forget');
