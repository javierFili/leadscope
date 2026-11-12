<?php

use App\Modules\Dashboard\Presentation\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/dashboard', [DashboardController::class, 'page'])->name('dashboard');
