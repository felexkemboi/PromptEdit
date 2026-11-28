<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\Webhooks\PixelforgeWebhookController;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});

Route::get('/dashboard', function () {
    return Inertia::render('Dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)
    ->withoutMiddleware([VerifyCsrfToken::class]);

Route::middleware('auth')->group(function () {
    Route::get('/generate', [GenerateController::class, 'index'])->name('generate.index');
    Route::post('/generate/estimate', [GenerateController::class, 'estimate'])->name('generate.estimate');
    Route::post('/generate', [GenerateController::class, 'store'])->name('generate.store');

    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
});

Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->withoutMiddleware([VerifyCsrfToken::class]);

require __DIR__.'/auth.php';

use App\Http\Controllers\GenerateController;
use App\Http\Controllers\HistoryController;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

Route::middleware('auth')->group(function () {
    Route::get('/generate', [GenerateController::class, 'index'])->name('generate.index');
    Route::post('/generate/estimate', [GenerateController::class, 'estimate'])->name('generate.estimate');
    Route::post('/generate', [GenerateController::class, 'store'])->name('generate.store');

    Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
});
