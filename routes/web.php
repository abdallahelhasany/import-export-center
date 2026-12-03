<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ExportController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\ProductController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');

    Route::redirect('/', '/imports');

    Route::get('/imports', [ImportController::class, 'index'])->name('imports.index');
    Route::get('/imports/new', [ImportController::class, 'create'])->name('imports.create');
    Route::post('/imports', [ImportController::class, 'store'])->name('imports.store');
    Route::get('/imports/{run}/mapping', [ImportController::class, 'mapping'])->name('imports.mapping');
    Route::post('/imports/{run}/start', [ImportController::class, 'start'])->name('imports.start');
    Route::get('/imports/{run}', [ImportController::class, 'show'])->name('imports.show');
    Route::get('/imports/{run}/progress', [ImportController::class, 'progress'])->name('imports.progress');
    Route::post('/imports/{run}/resume', [ImportController::class, 'resume'])->name('imports.resume');
    Route::get('/imports/{run}/errors', [ImportController::class, 'errors'])->name('imports.errors');
    Route::delete('/imports/{run}', [ImportController::class, 'destroy'])->name('imports.destroy');

    Route::get('/products', [ProductController::class, 'index'])->name('products.index');
    Route::get('/export', [ExportController::class, 'create'])->name('exports.create');
    Route::post('/export', [ExportController::class, 'store'])->name('exports.store');
});
