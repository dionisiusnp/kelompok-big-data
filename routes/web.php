<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DataQualityController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\TopicController;
use App\Http\Controllers\TopicEvaluationController;
use App\Http\Controllers\TopicRatingController;
use App\Http\Controllers\TopicRunController;
use Illuminate\Support\Facades\Route;

Route::get('/', [DashboardController::class, 'index'])->name('dashboard.index');
Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard.index.alias');

Route::get('/data-quality', [DataQualityController::class, 'index'])->name('data-quality.index');
Route::get('/evaluation', [TopicEvaluationController::class, 'show'])->name('evaluation.show');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/logout', [AuthController::class, 'destroy'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
    Route::post('/topic-runs', [TopicRunController::class, 'store'])->name('topic-runs.store');
    Route::post('/topics/{topic}/ratings', [TopicRatingController::class, 'store'])->name('topics.ratings.store');
    Route::patch('/topics/{topic}', [TopicController::class, 'update'])->name('topics.update');
});
