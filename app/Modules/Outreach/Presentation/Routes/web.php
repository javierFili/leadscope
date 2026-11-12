<?php

use App\Modules\Outreach\Presentation\Http\Controllers\OutreachPageController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->group(function () {
    Route::get('/emails/compose/{company}', [OutreachPageController::class, 'compose'])->name('emails.compose');
    Route::get('/emails/drafts/{draft}/edit', [OutreachPageController::class, 'composer'])->name('emails.composer');
    Route::get('/emails/{box?}', [OutreachPageController::class, 'index'])->whereIn('box', ['drafts', 'review', 'approved', 'history'])->name('emails.index');
    Route::get('/email-templates', [OutreachPageController::class, 'templates'])->name('email-templates.index');
});
