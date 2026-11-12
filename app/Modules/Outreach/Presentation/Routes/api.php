<?php

use App\Modules\Outreach\Presentation\Http\Controllers\DeliveryController;
use App\Modules\Outreach\Presentation\Http\Controllers\EmailDraftController;
use App\Modules\Outreach\Presentation\Http\Controllers\TemplateController;
use Illuminate\Support\Facades\Route;

Route::get('email-drafts', [EmailDraftController::class, 'index'])->name('email-drafts.index');
Route::get('email-drafts/{draft}', [EmailDraftController::class, 'show'])->name('email-drafts.show');
Route::patch('email-drafts/{draft}', [EmailDraftController::class, 'update'])->name('email-drafts.update');
Route::post('email-drafts/{draft}/versions/{version}/restore', [EmailDraftController::class, 'restore'])->whereNumber('version')->name('email-drafts.restore');
Route::post('email-drafts/{draft}/submit', [EmailDraftController::class, 'submit'])->name('email-drafts.submit');
Route::post('email-drafts/{draft}/review', [EmailDraftController::class, 'review'])->name('email-drafts.review');
Route::post('email-drafts/{draft}/comments', [EmailDraftController::class, 'comment'])->name('email-drafts.comment');
Route::post('email-drafts/{draft}/eligibility', [EmailDraftController::class, 'eligibility'])->name('email-drafts.eligibility');
Route::post('email-drafts/{draft}/send', [EmailDraftController::class, 'send'])->middleware('throttle:expensive-actions')->name('email-drafts.send');
Route::post('email-drafts/{draft}/assistant', [EmailDraftController::class, 'assistant'])->middleware('throttle:expensive-actions')->name('email-drafts.assistant');
Route::post('email-drafts/{draft}/assistant/{aiAnalysis}/apply', [EmailDraftController::class, 'applyAssistant'])->name('email-drafts.assistant.apply');
Route::post('email-drafts/{draft}/attachments', [EmailDraftController::class, 'attach'])->name('email-drafts.attach');
Route::delete('email-drafts/{draft}/attachments/{attachment}', [EmailDraftController::class, 'detach'])->whereNumber('attachment')->name('email-drafts.detach');
Route::get('email-templates', [TemplateController::class, 'index'])->name('email-templates.index');
Route::post('email-templates', [TemplateController::class, 'store'])->name('email-templates.store');
Route::patch('email-templates/{template}', [TemplateController::class, 'update'])->name('email-templates.update');
Route::get('email-deliveries', [DeliveryController::class, 'index'])->name('email-deliveries.index');
Route::post('email-deliveries/{delivery}/retry', [DeliveryController::class, 'retry'])->name('email-deliveries.retry');
