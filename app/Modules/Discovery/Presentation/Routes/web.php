<?php

use App\Modules\Discovery\Presentation\Http\Controllers\DiscoveryController;
use App\Modules\Discovery\Presentation\Http\Controllers\SectorController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/discovery', [DiscoveryController::class, 'index'])->name('discovery.index');
    Route::get('/discovery/{run}', [DiscoveryController::class, 'show'])->whereUuid('run')->name('discovery.show');
    Route::get('/sectors', [SectorController::class, 'page'])->name('discovery.sectors');
    Route::get('/benchmark', [DiscoveryController::class, 'benchmark'])->name('discovery.benchmark');
});
