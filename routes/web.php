<?php

use App\Http\Controllers\AdminAccountController;
use App\Http\Controllers\AdminAnalyticsController;
use App\Http\Controllers\AdminExportController;
use App\Http\Controllers\AdminReviewController;
use App\Http\Controllers\NamedCatalogController;
use App\Http\Controllers\PublicReviewController;
use App\Http\Controllers\QuestionController;
use App\Http\Controllers\SessionController;
use App\Http\Middleware\EnsureActiveAdmin;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicReviewController::class, 'create'])->name('home');
Route::post('/reviews', [PublicReviewController::class, 'store'])->name('reviews.store');
Route::get('/thank-you', [PublicReviewController::class, 'thanks'])->name('reviews.thanks');

Route::middleware('guest')->group(function (): void {
    Route::inertia('/login', 'auth/login')->name('login');
    Route::post('/login', [SessionController::class, 'store'])->name('login.store');
});

Route::middleware(['auth', EnsureActiveAdmin::class])->group(function (): void {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::prefix('admin')->name('admin.')->group(function (): void {
        Route::get('/dashboard', [AdminAnalyticsController::class, 'dashboard'])->name('dashboard');
        Route::get('/reports/export', AdminExportController::class)->name('reports.export');
        Route::get('/trainers/{trainer}/evaluation', [AdminAnalyticsController::class, 'trainer'])
            ->whereNumber('trainer')->name('trainers.evaluation');
        Route::get('/reviews', [AdminReviewController::class, 'index'])->name('reviews.index');
        Route::get('/reviews/{review}', [AdminReviewController::class, 'show'])->whereNumber('review')->name('reviews.show');
        Route::resource('accounts', AdminAccountController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::patch('/accounts/{account}/status', [AdminAccountController::class, 'status'])->name('accounts.status');

        Route::group(['prefix' => '{catalog}', 'as' => 'catalog.', 'where' => ['catalog' => 'trainers|trainings']], function (): void {
            Route::get('/', [NamedCatalogController::class, 'index'])->name('index');
            Route::get('/create', [NamedCatalogController::class, 'create'])->name('create');
            Route::post('/', [NamedCatalogController::class, 'store'])->name('store');
            Route::get('/{record}/edit', [NamedCatalogController::class, 'edit'])->whereNumber('record')->name('edit');
            Route::patch('/{record}', [NamedCatalogController::class, 'update'])->whereNumber('record')->name('update');
            Route::patch('/{record}/status', [NamedCatalogController::class, 'status'])->whereNumber('record')->name('status');
        });

        Route::resource('questions', QuestionController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::patch('/questions/{question}/status', [QuestionController::class, 'status'])->whereNumber('question')->name('questions.status');
        Route::patch('/questions/{question}/order', [QuestionController::class, 'order'])->whereNumber('question')->name('questions.order');
    });
});
