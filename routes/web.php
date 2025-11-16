<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\CsvUploadController;
use App\Http\Controllers\AuthController;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::get('/logout', [AuthController::class, 'logout']);

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/', [CsvUploadController::class, 'index']);
    Route::post('/upload', [CsvUploadController::class, 'upload']);
    Route::get('/status', [CsvUploadController::class, 'status']);
});
