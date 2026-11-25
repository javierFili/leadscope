<?php

use App\Modules\Discovery\Presentation\Http\Controllers\DiscoveryController;
use Illuminate\Support\Facades\Route;

Route::get('discovery/cities', [DiscoveryController::class, 'cities'])->name('discovery.cities');
Route::get('discovery/options', [DiscoveryController::class, 'options'])->name('discovery.options');
Route::get('discovery-runs', [DiscoveryController::class, 'list'])->name('discovery-runs.index');
Route::post('discovery-runs', [DiscoveryController::class, 'store'])->middleware('throttle:expensive-actions')->name('discovery-runs.store');
Route::get('discovery-runs/active', [DiscoveryController::class, 'active'])->name('discovery-runs.active');
Route::get('discovery-runs/{run}', [DiscoveryController::class, 'details'])->name('discovery-runs.show');
Route::post('discovery-results/{item}/resolve', [DiscoveryController::class, 'resolve'])->name('discovery-results.resolve');
