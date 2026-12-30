<?php

use App\Http\Controllers\VuStudyController;
use App\Http\Controllers\SellerIntelligenceController;
use Illuminate\Support\Facades\Route;

// Personal token authentication is handled by the controller; no browser session or CSRF cookie is needed.
Route::post('/vu-study/sync', [VuStudyController::class, 'syncCompanion'])
    ->middleware('throttle:20,1')
    ->name('api.vu-study.sync');

Route::post('/seller-intelligence/extension-sync', [SellerIntelligenceController::class, 'syncExtension'])
    ->middleware('throttle:20,1')
    ->name('api.seller-intelligence.extension-sync');

Route::post('/seller-intelligence/keyword-sync', [SellerIntelligenceController::class, 'syncKeyword'])
    ->middleware('throttle:20,1')
    ->name('api.seller-intelligence.keyword-sync');
