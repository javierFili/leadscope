<?php

use App\Modules\Crm\Presentation\Http\Controllers\CrmPageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->get('/crm', [CrmPageController::class, 'pipeline'])->name('crm.pipeline');
