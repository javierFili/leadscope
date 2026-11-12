<?php

use App\Modules\Settings\Presentation\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::patch('/settings/{group}', [SettingsController::class, 'update'])->whereIn('group', ['general', 'discovery', 'ai', 'website_analysis', 'email'])->name('settings.update');
});
