<?php

use App\Modules\Dashboard\Presentation\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('dashboard', [DashboardController::class, 'metrics'])->name('dashboard.metrics');
Route::get('processes', [DashboardController::class, 'processes'])->name('processes.index');
