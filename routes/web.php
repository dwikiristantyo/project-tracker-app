<?php

use App\Http\Controllers\PublicProjectPortalController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicProjectPortalController::class, 'createSubmission'])->name('portal.submit');
Route::get('/template-pengajuan.doc', [PublicProjectPortalController::class, 'downloadTemplate'])->name('portal.template');
Route::post('/pengajuan', [PublicProjectPortalController::class, 'storeSubmission'])
    ->middleware('throttle:10,1')
    ->name('portal.submit.store');
Route::get('/head-sign/proposal/{token}', [PublicProjectPortalController::class, 'showProposalHeadSign'])->name('portal.proposal.head-sign');
Route::get('/head-sign/proposal/{token}/document', [PublicProjectPortalController::class, 'downloadProposalForHead'])->name('portal.proposal.head-document');
Route::post('/head-sign/proposal/{token}', [PublicProjectPortalController::class, 'submitProposalHeadSign'])
    ->middleware('throttle:10,1')
    ->name('portal.proposal.head-sign.store');
Route::get('/progress/{token}', [PublicProjectPortalController::class, 'trackProgress'])->name('portal.progress');
Route::get('/fsd-sign/{signToken}', [PublicProjectPortalController::class, 'showFsdUpload'])->name('portal.fsd.upload');
Route::get('/fsd-sign/{signToken}/document', [PublicProjectPortalController::class, 'downloadFsdForUser'])->name('portal.fsd.document');
Route::post('/fsd-sign/{signToken}', [PublicProjectPortalController::class, 'submitFsdUpload'])
    ->middleware('throttle:10,1')
    ->name('portal.fsd.upload.store');
Route::get('/head-sign/fsd/{signToken}', [PublicProjectPortalController::class, 'showFsdHeadSign'])->name('portal.fsd.head-sign');
Route::get('/head-sign/fsd/{signToken}/document', [PublicProjectPortalController::class, 'downloadFsdForHead'])->name('portal.fsd.head-document');
Route::post('/head-sign/fsd/{signToken}', [PublicProjectPortalController::class, 'submitFsdHeadSign'])
    ->middleware('throttle:10,1')
    ->name('portal.fsd.head-sign.store');
Route::get('/uat/{accessToken}', [PublicProjectPortalController::class, 'showUat'])->name('portal.uat');
Route::post('/uat/{accessToken}', [PublicProjectPortalController::class, 'submitUat'])
    ->middleware('throttle:20,1')
    ->name('portal.uat.store');
